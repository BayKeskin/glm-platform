<?php

namespace App\Modules\Works;

use App\Support\ApiError;
use App\Support\Clock;
use App\Support\DocText;
use App\Support\Secrets;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/** S-04: bölüm taslağı, otomatik kayıt, sürüm geçmişi, kaynak arama (draft.service.ts). */
class DraftService
{
    public const EDITABLE = ['draft', 'changes_requested'];

    public const OPEN = ['draft', 'active'];

    public const TITLE_MAX = 80;

    public const TEXT_MAX = 400000;

    public function __construct(private WorksBase $base) {}

    public static function genre(string $code): object
    {
        return DB::table('genres')->where('code', $code)->first() ?? throw ApiError::notFound();
    }

    public static function mode(object $g): string
    {
        return $g->editor_mode === 'poetry' ? 'poetry' : 'prose';
    }

    /** Kaydedilmemiş yeni bölümün numarası geçerli mi: bölümlü eserde sıradaki, tek parçada 1. */
    private function assertNewPartNo(object $w, int $partNo): void
    {
        if ($partNo < 1) {
            throw ApiError::notFound();
        }
        if (! in_array($w->status, self::OPEN, true)) {
            throw ApiError::make(409, 'work_closed', t('api.draft.workClosedNew'));
        }
        $last = (int) DB::table('work_parts')->where('work_id', $w->id)->max('part_no');
        if (! $w->is_serial ? $partNo !== 1 : $partNo !== $last + 1) {
            throw ApiError::notFound();
        }
        if ($w->is_serial && DB::table('work_parts')->where('work_id', $w->id)->where('is_final', true)
            ->whereNotIn('status', ['draft', 'rejected', 'changes_requested'])->exists()) {
            throw ApiError::make(409, 'work_closed', t('api.draft.finalSent'));
        }
    }

    public function state(string $accountId, string $workId, int $partNo): array
    {
        $w = $this->base->ownWork($accountId, $workId);
        $this->base->assertTranslationOpen($w);
        $g = self::genre($w->genre_code);
        $part = DB::table('work_parts')->where('work_id', $workId)->where('part_no', $partNo)->first();
        if (! $part) {
            $this->assertNewPartNo($w, $partNo);
        }
        $revs = $part ? DB::table('part_revisions')->where('part_id', $part->id)->orderByDesc('revision_no')
            ->get(['revision_no', 'kind', 'created_at', 'word_count', 'body']) : collect();
        $raw = $part->draft_body ?? $revs->first()?->body;
        $body = $raw ? json_decode($raw, true) : null;

        $editorNote = null;
        $passages = [];
        if ($part && $part->status === 'changes_requested') {
            $decision = DB::table('review_decisions as d')->join('submissions as s', 's.id', '=', 'd.submission_id')
                ->where('s.part_id', $part->id)->where('d.outcome', 'request_changes')->orderByDesc('d.created_at')
                ->first(['d.note_to_author', 'd.submission_id']);
            $editorNote = $decision->note_to_author ?? null;
            // Editörün işaretlediği yerler: metin sonradan değişebileceği için yazım ekranı yeri alıntıyla bulur.
            $passages = $decision ? DB::table('submission_passages')->where('submission_id', $decision->submission_id)
                ->whereNotNull('note')->orderBy('start_pos')->get(['id', 'excerpt', 'note'])
                ->map(fn ($p) => ['id' => $p->id, 'excerpt' => $p->excerpt, 'note' => $p->note])->all() : [];
        }

        // Sol sütun: eserin bölümleri ve "Bölüm ekle" (yeni bölüm numarası açılabiliyorsa).
        $siblings = DB::table('work_parts')->where('work_id', $workId)->orderBy('part_no')->get(['part_no', 'title', 'status', 'is_final']);
        $last = (int) $siblings->max('part_no');
        $finalSent = $siblings->contains(fn ($p) => $p->is_final && ! in_array($p->status, ['draft', 'rejected', 'changes_requested'], true));
        $addPartNo = in_array($w->status, self::OPEN, true) && ! $finalSent && ($w->is_serial || $last === 0)
            && ($part || $partNo !== $last + 1) ? $last + 1 : null;

        $season = $this->base->seasonOf($w->season_id);
        $theme = $season ? DB::table('themes')->where('season_id', $season['season']->id)
            ->where('language_code', $w->language_code)->first(['id', 'title', 'body']) : null;
        $guide = $theme ? DB::table('theme_resources')->where('theme_id', $theme->id)
            ->whereIn('kind', ['writing_guide', 'common_mistakes'])
            ->where(fn ($q) => $q->whereNull('genre_code')->orWhere('genre_code', $w->genre_code))
            ->orderBy('sort_order')->limit(5)->get(['title', 'body'])->all() : [];

        $previousEnd = null;
        if ($partNo > 1) {
            $prev = DB::table('work_parts')->where('work_id', $workId)->where('part_no', $partNo - 1)->first(['id', 'draft_body']);
            if ($prev) {
                $text = DB::table('part_revisions')->where('part_id', $prev->id)->orderByDesc('revision_no')->value('body_text')
                    ?? ($prev->draft_body ? DocText::toText(json_decode($prev->draft_body, true)) : '');
                $paras = array_values(array_filter(preg_split('/\n{2,}/', $text), fn ($p) => trim($p) !== ''));
                $previousEnd = mb_substr(implode("\n\n", array_slice($paras, -2)), -600) ?: null;
            }
        }

        $readOnly = $part ? ! in_array($part->status, self::EDITABLE, true) : false;

        return [
            'work' => $w,
            'workId' => $workId,
            'workTitle' => $w->title,
            'genre' => $w->genre_code,
            'mode' => self::mode($g),
            'partNo' => $partNo,
            'title' => $part->title ?? null,
            'status' => $part->status ?? null,
            'readOnly' => $readOnly || ! in_array($w->status, self::OPEN, true),
            'text' => $body ? DocText::toText($body) : '',
            'version' => (int) ($part->draft_version ?? 0),
            'savedAt' => ($part->draft_saved_at ?? null) ? Clock::parse($part->draft_saved_at) : null,
            'limits' => [
                'minWords' => $g->min_words,
                'maxWords' => $g->max_words,
                'maxLines' => $g->max_lines,
                'listMinWords' => $g->publish_mode === 'serial' ? $g->min_part_words : null,
            ],
            'titleMaxLength' => self::TITLE_MAX,
            'editorNote' => $editorNote,
            'passages' => $passages,
            'parts' => $siblings->map(fn ($p) => ['partNo' => (int) $p->part_no, 'title' => $p->title, 'status' => $p->status])->all(),
            'addPartNo' => $addPartNo,
            // Zamanlı gönderim gönderim anında engele takıldıysa bölüm taslağa döner; neden editörde yazılır.
            'scheduleFailed' => $part && $part->status === 'draft' && in_array($part->schedule_failed_reason, SubmitService::BLOCKERS, true)
                ? $part->schedule_failed_reason : null,
            'side' => ['theme' => $theme, 'guide' => $guide, 'previousEnd' => $previousEnd],
            'revisions' => $revs->map(fn ($r) => ['revisionNo' => (int) $r->revision_no, 'kind' => $r->kind,
                'createdAt' => Clock::parse($r->created_at), 'wordCount' => (int) $r->word_count])->all(),
            'canDelete' => $part && $part->status === 'draft' && $revs->isEmpty(),
        ];
    }

    /** Metni belgeye çevirir; kaynaktan seçilen alıntıların künye ve metni kaynak kaydından alınır. */
    public static function toDoc(string $text, string $mode, string $language): array
    {
        $doc = DocText::toDoc($text, $mode);
        foreach ($doc['content'] as &$b) {
            if ($b['type'] !== 'scripture' || ! $b['sourceId']) {
                continue;
            }
            $ok = preg_match('/^[0-9a-f-]{36}$/i', $b['sourceId'])
                ? DB::table('scripture_sources')->where('id', $b['sourceId'])->where('language_code', $language)
                    ->whereNotNull('verified_at')->whereNull('unusable_reason')->whereNull('replaced_by')
                    ->first(['id', 'ref_label', 'content_text'])
                : null;
            if ($ok) {
                $b['ref'] = $ok->ref_label;
                $b['meaning'] = $ok->content_text;
            } else {
                $b['sourceId'] = null;
            }
        }

        return $doc;
    }

    /** @return array{version:int, savedAt:\DateTimeImmutable, words:int, lines:int} */
    public function save(string $accountId, string $workId, int $partNo, array $b): array
    {
        $title = trim((string) ($b['title'] ?? '')) ?: null;
        $text = (string) ($b['text'] ?? '');
        $base = filter_var($b['baseVersion'] ?? null, FILTER_VALIDATE_INT);
        $f = [];
        if ($title !== null && mb_strlen($title) > self::TITLE_MAX) {
            $f['title'] = t('api.draft.titleTooLong', ['max' => self::TITLE_MAX]);
        }
        if (mb_strlen($text) > self::TEXT_MAX) {
            $f['text'] = t('api.studio.tooLong');
        }
        if ($base === false || $base < 0) {
            $f['baseVersion'] = t('api.studio.estimatedField');
        }
        if ($f) {
            throw ApiError::make(422, 'validation', t('api.studio.formInvalid'), $f);
        }
        $w = $this->base->ownWork($accountId, $workId);
        $doc = self::toDoc($text, self::mode(self::genre($w->genre_code)), $w->language_code);
        $now = Clock::now();
        $conflict = fn () => ApiError::make(409, 'draft_conflict', t('api.draft.conflict'));
        try {
            $version = DB::transaction(function () use ($w, $workId, $partNo, $title, $doc, $now, $base, $conflict) {
                $part = DB::table('work_parts')->where('work_id', $workId)->where('part_no', $partNo)->lockForUpdate()
                    ->first(['id', 'status', 'draft_version']);
                $json = json_encode($doc, JSON_UNESCAPED_UNICODE);
                if (! $part) {
                    $this->assertNewPartNo($w, $partNo);
                    if ($base !== 0) {
                        throw $conflict();
                    }
                    DB::table('work_parts')->insert(['id' => Secrets::uuid(), 'work_id' => $workId, 'part_no' => $partNo,
                        'title' => $title, 'is_final' => ! $w->is_serial, 'draft_body' => $json,
                        'draft_saved_at' => Clock::db($now), 'draft_version' => 1]);

                    return 1;
                }
                if (! in_array($part->status, self::EDITABLE, true)) {
                    throw ApiError::make(409, 'not_editable', t('api.draft.notEditable'));
                }
                if (! in_array($w->status, self::OPEN, true)) {
                    throw ApiError::make(409, 'work_closed', t('api.draft.workClosed'));
                }
                if ((int) $part->draft_version !== $base) {
                    throw $conflict();
                }
                $next = (int) $part->draft_version + 1;
                DB::table('work_parts')->where('id', $part->id)->update(['title' => $title, 'draft_body' => $json,
                    'draft_saved_at' => Clock::db($now), 'draft_version' => $next]);

                return $next;
            });
        } catch (QueryException $e) {
            // Aynı numaralı bölümü iki cihaz aynı anda açarsa ikincisi benzersizlik hatası alır.
            if (($e->errorInfo[1] ?? null) === 1062) {
                throw $conflict();
            }
            throw $e;
        }

        return ['version' => $version, 'savedAt' => $now, 'words' => DocText::words($doc), 'lines' => DocText::lines($doc)];
    }

    public function remove(string $accountId, string $workId, int $partNo): void
    {
        $this->base->ownWork($accountId, $workId);
        DB::transaction(function () use ($workId, $partNo) {
            $part = DB::table('work_parts')->where('work_id', $workId)->where('part_no', $partNo)->lockForUpdate()
                ->first(['id', 'status']) ?? throw ApiError::notFound();
            if ($part->status !== 'draft' || DB::table('part_revisions')->where('part_id', $part->id)->exists()) {
                throw ApiError::make(409, 'not_deletable', t('api.draft.notDeletable'));
            }
            DB::table('work_parts')->where('id', $part->id)->delete();
        });
    }

    /** Doğrulanmış, kullanılabilir ve güncel kaynaklarda arama (F8). */
    public static function scripture(string $q, string $language): array
    {
        $like = '%'.addcslashes(mb_substr(trim($q), 0, 100), '%_\\').'%';

        return DB::table('scripture_sources')->where('language_code', $language)
            ->whereNotNull('verified_at')->whereNull('unusable_reason')->whereNull('replaced_by')
            ->where(fn ($w) => $w->where('ref_label', 'like', $like)->orWhere('content_text', 'like', $like))
            ->orderBy('ref_label')->limit(8)->get(['id', 'kind', 'ref_label', 'content_text', 'translation_source'])
            ->map(fn ($r) => ['id' => $r->id, 'kind' => $r->kind, 'ref' => $r->ref_label, 'text' => $r->content_text,
                'translation' => $r->translation_source])->all();
    }
}
