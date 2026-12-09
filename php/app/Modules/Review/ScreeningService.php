<?php

namespace App\Modules\Review;

use App\Modules\Ai\AiGateway;
use App\Support\Clock;
use App\Support\Diff;
use App\Support\Secrets;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * C1 yapay zekâ ön taraması (screening.service.ts, arka plan görevi). `queued_screening` kayıtlarını alır, raporu yazar
 * ve gönderimi editör kuyruğuna (`queued_review`) düşürür. Tarama başarısız olursa gönderim "taranmadı" işaretiyle
 * editöre gider: denetim hiçbir durumda durmaz.
 */
class ScreeningService
{
    private const MAX_ATTEMPTS = 3;

    public function __construct(private readonly AiGateway $ai) {}

    private static function clip(string $s, int $n = 400): string
    {
        return mb_strlen($s) > $n ? mb_substr($s, 0, $n - 1).'…' : $s;
    }

    /** Vadesi gelen gönderimleri sırayla işler; işlenen sayısını döndürür. */
    public function runDue(int $limit = 5): int
    {
        $this->recoverStuck();
        $n = 0;
        for (; $n < $limit; $n++) {
            $c = $this->claim();
            if (! $c) {
                break;
            }
            try {
                $this->process($c);
            } catch (\Throwable $e) {
                Log::error("Ön tarama başarısız ({$c['id']}): ".$e->getMessage());
                $this->fail($c);
            }
        }

        return $n;
    }

    private function claim(): ?array
    {
        return DB::transaction(function () {
            $row = DB::table('submissions')->where('status', 'queued_screening')->orderBy('due_at')->limit(1)
                ->lock('for update skip locked')->first(['id', 'part_id', 'revision_id', 'kind', 'language_code', 'screening_attempts']);
            if (! $row) {
                return null;
            }
            DB::table('submissions')->where('id', $row->id)->update(['status' => 'screening', 'screening_attempts' => $row->screening_attempts + 1,
                'last_activity_at' => Clock::db()]);
            DB::table('work_parts')->where('id', $row->part_id)->where('status', 'submitted')->update(['status' => 'screening']);

            return ['id' => $row->id, 'part_id' => $row->part_id, 'revision_id' => $row->revision_id, 'kind' => $row->kind,
                'language_code' => $row->language_code, 'attempts' => $row->screening_attempts + 1];
        });
    }

    /**
     * PHP'de işçi cron ile çalışır ve barındırma süreci yarıda kesebilir: 15 dakikadır "taranıyor"da kalan gönderim
     * (alınırken last_activity_at yazılır) yeniden kuyruğa girer ya da üçüncü denemede "taranmadı" ile editöre gider.
     */
    public function recoverStuck(): int
    {
        $cutoff = Clock::db(Clock::now()->modify('-15 minutes'));
        $rows = DB::table('submissions')->where('status', 'screening')
            ->where(fn ($q) => $q->whereNull('last_activity_at')->orWhere('last_activity_at', '<', $cutoff))
            ->get(['id', 'part_id', 'revision_id', 'kind', 'language_code', 'screening_attempts']);
        foreach ($rows as $r) {
            $this->fail(['id' => $r->id, 'part_id' => $r->part_id, 'revision_id' => $r->revision_id, 'kind' => $r->kind,
                'language_code' => $r->language_code, 'attempts' => (int) $r->screening_attempts]);
        }

        return $rows->count();
    }

    /** İşlenemeyen gönderim yeniden kuyruğa girer; üçüncü denemede "taranmadı" ile editöre gider. */
    private function fail(array $c): void
    {
        if ($c['attempts'] < self::MAX_ATTEMPTS) {
            DB::table('submissions')->where('id', $c['id'])->where('status', 'screening')->update(['status' => 'queued_screening']);

            return;
        }
        $this->finish($c, ['flag' => 'unscanned', 'note' => t('api.screening.failed'), 'findings' => [], 'similarityMax' => null,
            'aiLikelihood' => null, 'suggestedLevel' => null, 'aiCallId' => null]);
    }

    private function process(array $c): void
    {
        $info = DB::table('submissions as s')->join('part_revisions as r', 'r.id', '=', 's.revision_id')
            ->join('work_parts as p', 'p.id', '=', 's.part_id')->join('works as w', 'w.id', '=', 'p.work_id')
            ->where('s.id', $c['id'])
            ->first(['r.body_text', 'p.work_id', 'p.id as part_id', 'p.published_revision_id', 'w.author_account_id', 'w.level_code',
                'w.language_code as work_language']);
        $rules = ReviewRules::from(DB::table('works as w')->leftJoin('seasons as s', 's.id', '=', 'w.season_id')
            ->where('w.id', $info->work_id)->value('s.rules'));

        // Yazım düzeltmesinde yalnızca değişen kısım taranır
        $text = $info->body_text;
        if ($c['kind'] === 'typo_fix' && $info->published_revision_id) {
            $prev = DB::table('part_revisions')->where('id', $info->published_revision_id)->value('body_text');
            if ($prev !== null) {
                $text = implode("\n", array_map(fn ($o) => trim($o['text']),
                    array_filter(Diff::words($prev, $info->body_text), fn ($o) => $o['t'] === 'add')));
            }
        }

        $findings = [];
        $flag = 'green';
        $raise = function (array $f) use (&$findings, &$flag) {
            $findings[] = $f;
            if ($f['severity'] === 'high') {
                $flag = ScreeningAi::worst($flag, 'red');
            } elseif ($f['severity'] === 'medium') {
                $flag = ScreeningAi::worst($flag, 'yellow');
            }
        };

        // 1) Benzerlik (belirli hesap)
        $sim = $this->similarityFindings($c, $info, $text, $rules);
        foreach ($sim['findings'] as $f) {
            $raise($f);
        }

        // 2) Ayet ve hadis eşleşmesi (kaynak veritabanı)
        foreach (DB::table('scripture_citations')->where('revision_id', $c['revision_id'])->get(['quoted_text', 'match_status']) as $q) {
            if ($q->match_status !== 'matched') {
                $raise(['category' => 'scripture', 'severity' => 'medium', 'start' => null, 'end' => null,
                    'excerpt' => self::clip($q->quoted_text, 200),
                    'explanation' => t($q->match_status === 'altered' ? 'api.screening.scriptureAltered' : 'api.screening.scriptureUnverified'),
                    'match' => null]);
            }
        }

        // 3) Yapay zekâ (yalnızca işaret ve not)
        $note = $aiLikelihood = $suggestedLevel = $aiCallId = null;
        if (trim($text) === '') {
            $note = t('api.screening.nothingNew');
        } else {
            $res = $this->ai->run(['purpose' => 'screening', 'subjectType' => 'submission', 'subjectId' => $c['id'],
                'promptVersion' => ScreeningAi::PROMPT_VERSION, 'system' => ScreeningAi::SYSTEM,
                'input' => "Beyan edilen dil: {$c['language_code']}. Düzey: {$info->level_code}.\n\n".$text, 'maxTokens' => 2000]);
            $aiCallId = $res['callId'];
            $parsed = $res['ok'] ? ScreeningAi::parse($res['text']) : null;
            if (! $parsed) {
                $flag = ScreeningAi::worst($flag, 'unscanned');
                $note = t(match ($res['reason'] ?? null) {
                    'refused' => 'api.screening.refused', 'unavailable' => 'api.screening.off', 'budget' => 'api.screening.budget',
                    default => 'api.screening.noAnswer'
                });
            } else {
                $flag = ScreeningAi::worst($flag, $parsed['flag']);
                $note = $parsed['note'];
                $aiLikelihood = $parsed['ai_likelihood'];
                $suggestedLevel = $parsed['suggested_level'];
                foreach ($parsed['findings'] as $f) {
                    $at = ScreeningAi::locate($info->body_text, $f['excerpt']);
                    $raise(['category' => $f['category'], 'severity' => $f['severity'], 'start' => $at['start'] ?? null,
                        'end' => $at['end'] ?? null, 'excerpt' => $f['excerpt'], 'explanation' => $f['explanation'], 'match' => null]);
                    if ($f['category'] === 'safeguarding') {
                        // C1: koruma işareti editör kuyruğundan bağımsız, koruma sorumlusuna öncelikli vaka açar (F6).
                        DB::table('safeguarding_cases')->insert(['id' => Secrets::uuid(), 'subject_account_id' => $info->author_account_id,
                            'source' => 'ai_flag', 'source_ref_type' => 'submission', 'source_ref_id' => $c['id'],
                            'concern' => $f['concern'] ?? 'other',
                            'severity' => match ($f['severity']) {
                                'high' => 'urgent', 'medium' => 'medium', default => 'low'
                            },
                            'opened_at' => Clock::db()]);
                    }
                }
                if ($parsed['language_ok'] === false) {
                    $flag = ScreeningAi::worst($flag, 'yellow');
                    $findings[] = ['category' => 'language', 'severity' => 'medium', 'start' => null, 'end' => null, 'excerpt' => '',
                        'explanation' => t('api.screening.language'), 'match' => null];
                }
                if ($aiLikelihood !== null && $aiLikelihood >= $rules['aiLikelihoodYellow']) {
                    $flag = ScreeningAi::worst($flag, 'yellow');
                }
            }
        }

        $this->finish($c, ['flag' => $flag, 'note' => $note, 'findings' => $findings, 'similarityMax' => $sim['max'],
            'aiLikelihood' => $aiLikelihood, 'suggestedLevel' => $suggestedLevel, 'aiCallId' => $aiCallId]);
    }

    private function similarityFindings(array $c, object $info, string $text, array $rules): array
    {
        if (trim($text) === '') {
            return ['findings' => [], 'max' => null];
        }
        // Aday metinler: yayımlanmış başka eserler (aynı dil), yazarın kendi önceki bölümleri ve reddedilen içerikleri
        $published = DB::table('work_parts as p')->join('part_revisions as r', 'r.id', '=', 'p.published_revision_id')
            ->join('works as w', 'w.id', '=', 'p.work_id')->where('p.status', 'published')->where('w.language_code', $info->work_language)
            ->where('p.id', '!=', $c['part_id'])->orderByDesc('p.published_at')->limit(400)
            ->get(['r.body_text', 'w.title', 'w.author_account_id']);
        $rejected = DB::table('review_decisions as d')->join('submissions as s', 's.id', '=', 'd.submission_id')
            ->join('part_revisions as r', 'r.id', '=', 's.revision_id')->join('work_parts as p', 'p.id', '=', 's.part_id')
            ->join('works as w', 'w.id', '=', 'p.work_id')->where('d.outcome', 'reject')
            ->where('w.author_account_id', $info->author_account_id)->where('s.id', '!=', $c['id'])->limit(50)
            ->get(['r.body_text', 'w.title']);

        $out = [];
        $max = 0.0;
        $report = function (string $other, ?string $title, string $kind) use ($text, $rules, &$out, &$max) {
            $sim = Similarity::of($text, $other);
            if ($sim['ratio'] < $rules['similarityYellow']) {
                return;
            }
            $max = max($max, $kind === 'own' ? 0 : $sim['ratio']);
            $span = $sim['run'] ? Similarity::wordSpan($text, $sim['run']['start'], $sim['run']['length']) : null;
            $otherSpan = $sim['run'] && $sim['otherStart'] !== null ? Similarity::wordSpan($other, $sim['otherStart'], $sim['run']['length']) : null;
            $pct = (int) round($sim['ratio'] * 100);
            $out[] = [
                'category' => $kind === 'rejected' ? 'rejected_resubmitted' : 'plagiarism',
                'severity' => $kind === 'own' ? 'info' : ($kind === 'rejected' ? 'medium' : ($sim['ratio'] >= $rules['similarityRed'] ? 'high' : 'medium')),
                'start' => $span['start'] ?? null, 'end' => $span['end'] ?? null,
                'excerpt' => $span ? self::clip(mb_substr($text, $span['start'], $span['end'] - $span['start'])) : '',
                'explanation' => t('api.screening.sim_'.$kind, ['pct' => $pct]),
                'match' => $otherSpan ? ['title' => $kind === 'own' ? null : $title,
                    'excerpt' => self::clip(mb_substr($other, $otherSpan['start'], $otherSpan['end'] - $otherSpan['start']))] : null,
            ];
        };
        foreach ($published as $o) {
            $report($o->body_text, $o->title, $o->author_account_id === $info->author_account_id ? 'own' : 'other');
        }
        foreach ($rejected as $o) {
            $report($o->body_text, $o->title, 'rejected');
        }
        // En ağır üç bulgu yeter
        $order = ['high' => 3, 'medium' => 2, 'low' => 1, 'info' => 0];
        usort($out, fn ($a, $b) => $order[$b['severity']] <=> $order[$a['severity']]);

        return ['findings' => array_slice($out, 0, 3), 'max' => $max ?: null];
    }

    private function finish(array $c, array $r): void
    {
        DB::transaction(function () use ($c, $r) {
            // Yazar bu arada geri aldıysa rapor yazılmaz
            if (DB::table('submissions')->where('id', $c['id'])->lockForUpdate()->value('status') !== 'screening') {
                return;
            }
            DB::table('screening_reports')->insert(['id' => Secrets::uuid(), 'submission_id' => $c['id'], 'ai_call_id' => $r['aiCallId'],
                'flag' => $r['flag'], 'editor_note' => $r['note'], 'findings' => json_encode($r['findings'], JSON_UNESCAPED_UNICODE),
                'similarity_max' => $r['similarityMax'] === null ? null : round($r['similarityMax'], 3),
                'ai_likelihood' => $r['aiLikelihood'] === null ? null : round($r['aiLikelihood'], 3),
                'suggested_level' => $r['suggestedLevel'], 'created_at' => Clock::db()]);
            DB::table('submissions')->where('id', $c['id'])->update(['status' => 'queued_review']);
            DB::table('work_parts')->where('id', $c['part_id'])->where('status', '!=', 'published')->update(['status' => 'in_review']);
        });
    }
}
