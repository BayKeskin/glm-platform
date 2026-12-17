<?php

namespace App\Modules\Ranking;

use App\Modules\Admin\AdminBase;
use App\Modules\Admin\AdminRules;
use App\Modules\Works\StudioRules as R;
use App\Support\Clock;
use App\Support\Secrets;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * E1 günlük liste hesabı (list.service.ts). Gün kapanınca (programın saat dilimine göre) her bölümün günlük toplamları,
 * her eserin dört bileşeni ve kategori listeleri çıkarılır; girdiler puanla birlikte saklanır. Elle sıralama ya da puan
 * girişi yoktur; var olan liste yalnızca K-08'den gerekçeyle düzeltilir.
 */
class ListService
{
    private const MAX_ATTEMPTS = 5;

    /** Şüpheli işaretli hesap (açık ya da doğrulanmış) okumada ve oyda sayılmaz. */
    private const NOT_FLAGGED = "NOT EXISTS (SELECT 1 FROM fraud_flags f WHERE f.subject_type = 'account' AND f.subject_id = %s AND f.status IN ('open', 'confirmed'))";

    public function __construct(private readonly AdminBase $base) {}

    public function context(string $seasonId): ?array
    {
        $s = $this->base->season($seasonId);
        $f = DB::table('ranking_formulas')->where('season_id', $s->id)->orderByDesc('version')->first();
        if (! $f) {
            return null;
        }
        $fm = AdminRules::formula($f);
        $rules = AdminRules::rules($s->rules);

        return ['id' => $s->id, 'tz' => $s->tz, 'rules' => $rules, 'formulaId' => $f->id, 'lookback' => $fm['lookbackDays'],
            'params' => ['wReads' => $fm['wVerifiedReads'], 'wVotes' => $fm['wVotes'], 'wContinuation' => $fm['wContinuation'],
                'wConsistency' => $fm['wConsistency'], 'wEditor' => $fm['wEditor'], 'bonusPct' => $rules['consistencyBonusPct'], 'minVotes' => 1]];
    }

    private static function ms(?string $t): ?int
    {
        return $t === null ? null : (int) (Clock::parse($t)->format('Uv'));
    }

    private function excluded(string $seasonId): array
    {
        return DB::table('season_excluded_days')->where('season_id', $seasonId)->pluck('excluded_on')
            ->mapWithKeys(fn ($d) => [substr((string) $d, 0, 10) => true])->all();
    }

    /** Eserin gönderim günleri (yerel): ilk gönderim, zamanlanmışta zamanlanan gün. */
    private static function subDays(iterable $parts, string $tz): array
    {
        $out = [];
        foreach ($parts as $p) {
            $d = $p->first_submitted_at ?? ($p->status === 'scheduled' ? $p->scheduled_for : null);
            if ($d) {
                $out[] = R::dayIn($tz, $d);
            }
        }

        return $out;
    }

    // ------------------------------------------------------------ bölüm günlük toplamları
    /** Günün bölüm toplamları. Aynı gün yeniden çağrılırsa üzerine yazar (aynı girdi, aynı sonuç). */
    public function ensureStats(array $ctx, string $day): void
    {
        $from = Clock::db(R::dayStart($day, $ctx['tz']));
        $to = Clock::db(R::dayStart(R::addDays($day, 1), $ctx['tz']));
        $parts = DB::table('work_parts as p')->join('works as w', 'w.id', '=', 'p.work_id')
            ->join('part_revisions as r', 'r.id', '=', 'p.published_revision_id')
            ->where('w.season_id', $ctx['id'])->where('p.status', 'published')->where('p.published_at', '<', $to)
            ->get(['p.id', 'p.work_id', 'p.part_no', 'r.word_count']);
        // Bölüm alt sınırının (K-05) altındaki bölüm o günün puanına sayılmaz.
        $counted = $parts->filter(fn ($p) => (int) $p->word_count >= $ctx['rules']['minPartWords'])->values();
        if ($counted->isEmpty()) {
            return;
        }
        $ids = $counted->pluck('id')->all();
        $badge = 'COALESCE((SELECT MAX(b.vote_weight) FROM account_badges ab JOIN badges b ON b.code = ab.badge_code WHERE ab.account_id = rp.account_id AND ab.season_id = ?), 1)';
        $reads = DB::table('reading_progress as rp')->whereIn('rp.part_id', $ids)->where('rp.verified_read', true)
            ->where('rp.verified_at', '>=', $from)->where('rp.verified_at', '<', $to)->whereRaw(sprintf(self::NOT_FLAGGED, 'rp.account_id'))
            ->groupBy('rp.part_id')->selectRaw("rp.part_id, COUNT(*) AS n, SUM({$badge}) AS w", [$ctx['id']])->get()->keyBy('part_id');
        $votes = DB::table('votes as v')->whereIn('v.part_id', $ids)->where('v.status', 'valid')
            ->whereRaw(sprintf(self::NOT_FLAGGED, 'v.account_id'))->where('v.created_at', '>=', $from)->where('v.created_at', '<', $to)
            ->groupBy('v.part_id')->selectRaw("v.part_id, COUNT(*) AS n,
                SUM(CASE WHEN v.kind = 'like' THEN 1.0 ELSE (v.q_theme + v.q_thought + v.q_recommend) / 15.0 END * v.weight) / NULLIF(SUM(v.weight), 0) AS avg")
            ->get()->keyBy('part_id');
        $byWork = $parts->groupBy('work_id');
        foreach ($counted as $p) {
            $cont = null;
            if ($p->part_no > 1 && ($prev = $byWork[$p->work_id]->firstWhere('part_no', $p->part_no - 1))) {
                $row = DB::selectOne('SELECT COUNT(*) AS prev, SUM(CASE WHEN EXISTS (SELECT 1 FROM reading_progress c WHERE c.account_id = a.account_id
                        AND c.part_id = ? AND c.verified_read AND c.verified_at < ?) THEN 1 ELSE 0 END) AS both_
                    FROM reading_progress a WHERE a.part_id = ? AND a.verified_read AND a.verified_at < ? AND '.sprintf(self::NOT_FLAGGED, 'a.account_id'),
                    [$p->id, $to, $prev->id, $to]);
                if ($row && (int) $row->prev > 0) {
                    $cont = (int) $row->both_ / (int) $row->prev;
                }
            }
            $rd = $reads[$p->id] ?? null;
            $vt = $votes[$p->id] ?? null;
            DB::table('part_daily_stats')->upsert([['part_id' => $p->id, 'stat_date' => $day, 'verified_readers' => (int) ($rd->n ?? 0),
                'weighted_readers' => (float) ($rd->w ?? 0), 'vote_count' => (int) ($vt->n ?? 0),
                'vote_avg' => $vt && $vt->avg !== null ? round((float) $vt->avg, 3) : null,
                'continuation_rate' => $cont === null ? null : round($cont, 4)]],
                ['part_id', 'stat_date'], ['verified_readers', 'weighted_readers', 'vote_count', 'vote_avg', 'continuation_rate']);
        }
    }

    // ------------------------------------------------------------ üç gün kuralı
    /**
     * Bölümlü, devam eden eserlerde üst üste maxMissedDays boş gün eseri listeden çıkarır; yeni bölüm gelince geri alır.
     * Yalnızca bu kuralla çıkarılanlara (three_day) dokunur.
     */
    public function refreshListed(array $ctx, string $day): array
    {
        $works = DB::table('works')->where('season_id', $ctx['id'])->where('is_serial', true)->where('status', 'active')
            ->get(['id', 'listed', 'delist_reason']);
        $n = ['delisted' => 0, 'relisted' => 0];
        if ($works->isEmpty()) {
            return $n;
        }
        $ex = $this->excluded($ctx['id']);
        $parts = DB::table('work_parts')->whereIn('work_id', $works->pluck('id')->all())
            ->get(['work_id', 'first_submitted_at', 'scheduled_for', 'status'])->groupBy('work_id');
        foreach ($works as $w) {
            $c = R::cadence(R::addDays($day, 1), 'daily', self::subDays($parts[$w->id] ?? [], $ctx['tz']), $ex,
                ['weeklyBreak' => $ctx['rules']['weeklyBreak'], 'maxMissedDays' => $ctx['rules']['maxMissedDays']])['cadence'];
            if (! $c) {
                continue;
            }
            if ($c['delisted'] && $w->listed) {
                DB::table('works')->where('id', $w->id)->update(['listed' => false, 'delist_reason' => 'three_day']);
                $n['delisted']++;
            } elseif (! $c['delisted'] && ! $w->listed && $w->delist_reason === 'three_day') {
                DB::table('works')->where('id', $w->id)->update(['listed' => true, 'delist_reason' => null]);
                $n['relisted']++;
            }
        }

        return $n;
    }

    // ------------------------------------------------------------ girdiler
    /** Kategori başına girdi satırları (pencere toplamları). $day hesaplanan gündür. */
    public function inputs(array $ctx, string $day): array
    {
        $start = R::addDays($day, -($ctx['lookback'] - 1));
        $to = R::dayStart(R::addDays($day, 1), $ctx['tz']);
        $out = [];
        foreach (DB::table('categories')->where('season_id', $ctx['id'])->where('is_open', true)->get(['id', 'min_votes']) as $c) {
            $out[$c->id] = ['rows' => [], 'minVotes' => (int) $c->min_votes];
        }
        $works = DB::table('works')->where('season_id', $ctx['id'])->whereNotNull('category_id')
            ->whereIn('status', ['active', 'completed', 'incomplete'])
            ->get(['id', 'category_id', 'is_serial', 'status', 'listed', 'is_noncompeting', 'first_published_at']);
        if ($works->isEmpty()) {
            return $out;
        }
        $parts = DB::table('work_parts as p')->leftJoin('part_revisions as r', 'r.id', '=', 'p.published_revision_id')
            ->whereIn('p.work_id', $works->pluck('id')->all())
            ->get(['p.id', 'p.work_id', 'p.status', 'p.published_at', 'p.first_submitted_at', 'p.scheduled_for', 'r.word_count']);
        $stats = DB::table('part_daily_stats')->whereIn('part_id', $parts->pluck('id')->all())
            ->where('stat_date', '>=', $start)->where('stat_date', '<=', $day)->get()->groupBy('part_id');
        $ex = $this->excluded($ctx['id']);
        $byWork = $parts->groupBy('work_id');
        // Editör puanı: puanlanmış bölümlerin ortalaması (0..1); puanlanmış bölümü olmayan eserde yok.
        $editors = DB::table('part_editor_scores as e')->join('work_parts as p', 'p.id', '=', 'e.part_id')
            ->whereIn('p.work_id', $works->pluck('id')->all())->groupBy('p.work_id')->selectRaw('p.work_id, AVG(e.total) AS a')->pluck('a', 'work_id')
            ->map(fn ($a) => (float) $a)->all();
        foreach ($works as $w) {
            if (! isset($out[$w->category_id])) {
                continue;
            }
            $mine = $byWork[$w->id] ?? collect();
            $counted = $mine->filter(fn ($p) => $p->status === 'published' && $p->published_at && Clock::parse($p->published_at) < $to
                && (int) ($p->word_count ?? 0) >= $ctx['rules']['minPartWords']);
            $st = $counted->flatMap(fn ($p) => $stats[$p->id] ?? []);
            $reads = (float) $st->sum(fn ($s) => (float) $s->weighted_readers);
            $vc = (int) $st->sum('vote_count');
            $vsum = (float) $st->sum(fn ($s) => $s->vote_avg === null ? 0 : (float) $s->vote_avg * (int) $s->vote_count);
            $conts = $st->pluck('continuation_rate')->filter(fn ($x) => $x !== null)->map(fn ($x) => (float) $x);
            $editorAvg = $editors[$w->id] ?? null;
            $days = self::subDays($mine, $ctx['tz']);
            $cad = $w->is_serial ? R::cadence(R::addDays($day, 1), 'daily', $days, $ex,
                ['weeklyBreak' => $ctx['rules']['weeklyBreak'], 'maxMissedDays' => $ctx['rules']['maxMissedDays']]) : null;
            $missed = $cad ? count(array_filter(array_keys($cad['missed']), fn ($d) => $d >= $start && $d <= $day)) : 0;
            $firstSub = $mine->pluck('first_submitted_at')->filter()->map(fn ($t) => self::ms($t))->min();
            $out[$w->category_id]['rows'][] = ['workId' => $w->id, 'reads' => $reads, 'voteCount' => $vc,
                'voteAvg' => $vc > 0 ? $vsum / $vc : null, 'continuation' => $conts->isNotEmpty() ? $conts->avg() : null, 'editorAvg' => $editorAvg,
                'missedDays' => $missed, 'windowDays' => $ctx['lookback'], 'serial' => (bool) $w->is_serial,
                'eligible' => (bool) $w->listed && ! $w->is_noncompeting && $counted->isNotEmpty(),
                'submittedAt' => $firstSub ?? self::ms($w->first_published_at) ?? 0, 'firstPublishedAt' => self::ms($w->first_published_at)];
        }

        return $out;
    }

    // ------------------------------------------------------------ günün işi
    /** $day (hesaplanan gün) için bütün kategorilerde listeleri üretir ve yayımlar (list_date = ertesi gün). */
    public function runDay(string $seasonId, string $day): int
    {
        $ctx = $this->context($seasonId);
        if (! $ctx) {
            return 0;
        }
        for ($k = $ctx['lookback'] - 1; $k >= 0; $k--) {
            $this->ensureStats($ctx, R::addDays($day, -$k));
        }
        $this->refreshListed($ctx, $day);
        $listDate = R::addDays($day, 1);
        $listStart = (int) R::dayStart($listDate, $ctx['tz'])->format('Uv');
        $made = 0;
        foreach ($this->inputs($ctx, $day) as $categoryId => ['rows' => $rows, 'minVotes' => $minVotes]) {
            $scored = Ranking::scoreCategory($rows, [...$ctx['params'], 'minVotes' => $minVotes]);
            $inputsBy = collect($rows)->keyBy('workId');
            DB::transaction(function () use ($scored, $inputsBy, $ctx, $day, $categoryId, $listDate, $listStart, &$made) {
                foreach ($scored as $s) {
                    $vals = ['formula_id' => $ctx['formulaId'], 'read_score' => $s['read'], 'vote_score' => $s['vote'],
                        'continuation_score' => $s['continuation'], 'consistency_score' => $s['consistency'], 'editor_score' => $s['editor'], 'total_score' => $s['total'],
                        'eligible' => $s['eligible'], 'inputs' => json_encode($inputsBy[$s['workId']])];
                    DB::table('work_daily_scores')->upsert([['work_id' => $s['workId'], 'stat_date' => $day, ...$vals]], ['work_id', 'stat_date'], array_keys($vals));
                }
                foreach (Ranking::buildLists($scored, $listStart) as $kind => $entries) {
                    $id = Secrets::uuid();
                    $ok = DB::table('daily_lists')->insertOrIgnore(['id' => $id, 'category_id' => $categoryId, 'list_date' => $listDate,
                        'kind' => $kind, 'formula_id' => $ctx['formulaId'], 'computed_at' => Clock::db(), 'published_at' => Clock::db()]);
                    if (! $ok) {
                        continue;
                    }
                    $made++;
                    if ($entries) {
                        DB::table('daily_list_entries')->insert(array_map(fn ($e, $i) => ['list_id' => $id, 'rank' => $i + 1,
                            'work_id' => $e['workId'], 'score' => $e['total']], $entries, array_keys($entries)));
                    }
                    if ($kind === 'top10') {
                        $this->notifyEntries($id, $entries, $listDate);
                    }
                }
            });
        }

        return $made;
    }

    /** Listeye giren eserin yazarına bildirim (E1 adım 5). */
    private function notifyEntries(string $listId, array $entries, string $listDate): void
    {
        if (! $entries) {
            return;
        }
        $rows = DB::table('works')->whereIn('id', array_column($entries, 'workId'))->get(['id', 'title', 'author_account_id']);
        DB::table('notifications')->insertOrIgnore($rows->map(fn ($w) => ['id' => Secrets::uuid(), 'account_id' => $w->author_account_id,
            'kind' => 'list_entry', 'channel' => 'in_app', 'payload' => json_encode(['workId' => $w->id, 'workTitle' => $w->title, 'date' => $listDate], JSON_UNESCAPED_UNICODE),
            'scheduled_for' => Clock::db(), 'sent_at' => Clock::db(), 'dedupe_key' => "list:{$listId}:{$w->id}"])->all());
    }

    /** Günün işi, kaydıyla: başarısızlık kaydedilir ve yeniden denenir; üçüncüde denetim kaydına uyarı yazılır. */
    public function runLogged(string $seasonId, string $day): string
    {
        $cur = DB::table('list_runs')->where('season_id', $seasonId)->where('stat_date', $day)->first();
        if ($cur && ($cur->status === 'done' || ($cur->status === 'failed' && $cur->attempts >= self::MAX_ATTEMPTS))) {
            return 'skipped';
        }
        $attempts = ($cur->attempts ?? 0) + 1;
        DB::table('list_runs')->upsert([['season_id' => $seasonId, 'stat_date' => $day, 'status' => 'running', 'attempts' => $attempts,
            'error' => null, 'started_at' => Clock::db(), 'finished_at' => null]], ['season_id', 'stat_date'], ['status', 'attempts', 'error', 'started_at', 'finished_at']);
        $where = fn () => DB::table('list_runs')->where('season_id', $seasonId)->where('stat_date', $day);
        try {
            $this->runDay($seasonId, $day);
            $where()->update(['status' => 'done', 'finished_at' => Clock::db()]);

            return 'done';
        } catch (Throwable $e) {
            $msg = mb_substr($e->getMessage(), 0, 500);
            Log::error("Liste işi başarısız ({$day}, deneme {$attempts}): {$msg}");
            $where()->update(['status' => 'failed', 'error' => $msg, 'finished_at' => Clock::db()]);
            if ($attempts === 3) {
                AdminBase::audit(null, 'system', 'ranking.run_failed', 'season', $seasonId, ['new' => ['day' => $day, 'error' => $msg]]);
            }

            return 'failed';
        }
    }

    /** Görev: programın saatiyle 06:00 geçince önceki günün listesini üretir; başarısızlar her turda yeniden denenir. */
    public function tick(?DateTimeImmutable $now = null): int
    {
        $now ??= Clock::now();
        $seasons = DB::table('seasons as s')->join('programs as p', 'p.id', '=', 's.program_id')
            ->whereIn('s.status', ['writing', 'completion', 'reading'])->get(['s.id', 's.writing_starts_at', 'p.timezone as tz']);
        $n = 0;
        foreach ($seasons as $s) {
            if ((int) $now->setTimezone(new DateTimeZone($s->tz))->format('G') < 6) {
                continue;
            }
            $day = R::addDays(R::dayIn($s->tz, $now), -1);
            if ($s->writing_starts_at && $day < R::dayIn($s->tz, $s->writing_starts_at)) {
                continue;
            }
            if ($this->runLogged($s->id, $day) === 'done') {
                $n++;
            }
        }

        return $n;
    }
}
