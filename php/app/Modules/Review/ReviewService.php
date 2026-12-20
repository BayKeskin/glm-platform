<?php

namespace App\Modules\Review;

use App\Modules\Admin\AdminBase;
use App\Modules\Notify\NotifyService;
use App\Support\ApiError;
use App\Support\Clock;
use App\Support\Diff;
use App\Support\Secrets;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/** C2 atama ve inceleme, C3 karar (review.service.ts). Yazarın kimliği yerine yalnızca rumuz döner. */
class ReviewService
{
    public const LEVELS = ['primary', 'middle', 'high', 'university', 'adult'];

    public const OUTCOMES = ['publish', 'request_changes', 'change_level', 'reject', 'escalate'];

    public const ESCALATE_REASONS = ['religious_dispute', 'borderline', 'repeat_violation', 'other'];

    public function __construct(private readonly ReviewBase $base, private readonly NotifyService $notify) {}

    // ------------------------------------------------------------ yardımcılar
    /** Editörün görmemesi gereken yazarlar: kendisi ve çıkar çatışması beyan ettikleri. */
    private function conflicted(string $editorId): array
    {
        return [$editorId, ...DB::table('conflict_declarations')->where('declarer_account_id', $editorId)
            ->where('reason', '!=', 'none')->whereNotNull('subject_account_id')->pluck('subject_account_id')->all()];
    }

    private function handedOff(string $editorId): array
    {
        return DB::table('audit_log')->where('action', 'review.handoff')->where('actor_account_id', $editorId)
            ->pluck('subject_id')->all();
    }

    /** Editör rehberin yürürlükteki sürümünü onayladı mı. Rehber boşsa kilit yoktur. */
    public function guideLocked(string $editorId, string $language = 'tr'): bool
    {
        $cur = (int) DB::table('publishing_guide_entries')->where('language_code', $language)
            ->where('effective_from', '<=', Clock::db())->max('version');
        if ($cur === 0) {
            return false;
        }

        return ! DB::table('guide_acknowledgements')->where('account_id', $editorId)->where('language_code', $language)
            ->where('version', '>=', $cur)->exists();
    }

    /** Küçük Kalemler (B9) yalnızca pedagoji uzmanlığı olan editöre görünür ve alınabilir. */
    private function pedagogue(string $editorId): bool
    {
        return $this->base->roles($editorId)->contains(fn ($r) => $r->role === 'editor' && in_array('pedagogy', $r->specialties, true));
    }

    private static function minutesLeft(?string $lastActivity, array $rules): int
    {
        if (! $lastActivity) {
            return (int) $rules['lockMinutes'];
        }

        return max(0, (int) ceil((Clock::parse($lastActivity)->getTimestamp() + $rules['lockMinutes'] * 60 - Clock::now()->getTimestamp()) / 60));
    }

    // ------------------------------------------------------------ Y-01
    public function queue(string $editorId, array $q = []): array
    {
        $this->base->need($editorId, 'editor');
        $pedagogue = $this->pedagogue($editorId);
        $this->base->releaseStale();
        $rules = $this->base->season()['rules'];
        if ($this->guideLocked($editorId)) {
            return ['guideLocked' => true, 'stats' => ['size' => 0, 'nearDue' => 0, 'mine' => 0], 'items' => []];
        }
        $off = $this->handedOff($editorId);
        $qb = DB::table('editor_queue as e')->join('works as w', 'w.id', '=', 'e.work_id')
            ->join('profiles as pr', 'pr.account_id', '=', 'w.author_account_id')->join('submissions as s', 's.id', '=', 'e.submission_id')
            ->where(fn ($x) => $x->whereNull('e.assigned_editor_id')->orWhere('e.assigned_editor_id', $editorId))
            ->whereNotIn('e.author_account_id', $this->conflicted($editorId))->orderBy('e.due_at');
        if (! $pedagogue) {
            $qb->where('w.section', '!=', 'little_pens');
        }
        if ($off) {
            $qb->whereNotIn('e.submission_id', $off);
        }
        foreach (['language' => 'e.language_code', 'level' => 'e.level_code', 'genre' => 'e.genre_code',
            'specialty' => 'e.required_specialty', 'kind' => 'e.kind'] as $k => $col) {
            if (! empty($q[$k])) {
                $qb->where($col, $q[$k]);
            }
        }
        $now = Clock::now()->getTimestamp();
        $items = $qb->limit(300)->get(['e.submission_id', 'e.kind', 'e.status', 'e.language_code', 'e.required_specialty', 'e.submitted_at',
            'e.target_at', 'e.due_at', 'e.assigned_editor_id', 'e.genre_code', 'e.level_code', 'e.part_no', 'e.word_count', 'e.flag',
            'w.title', 'pr.pen_name', 's.last_activity_at'])
            ->filter(fn ($r) => empty($q['flag']) || ($r->flag ?? 'unscanned') === $q['flag'])
            ->map(function ($r) use ($editorId, $rules, $now) {
                $mine = $r->assigned_editor_id === $editorId;

                return ['submissionId' => $r->submission_id, 'workTitle' => $r->title, 'partNo' => (int) $r->part_no,
                    'genre' => $r->genre_code, 'level' => $r->level_code, 'language' => $r->language_code, 'words' => (int) $r->word_count,
                    'flag' => $r->flag ?? 'unscanned', 'specialty' => $r->required_specialty, 'kind' => $r->kind, 'penName' => $r->pen_name,
                    'submittedAt' => Clock::parse($r->submitted_at), 'targetAt' => Clock::parse($r->target_at), 'dueAt' => Clock::parse($r->due_at),
                    'pastTarget' => Clock::parse($r->target_at)->getTimestamp() < $now,
                    'nearDue' => Clock::parse($r->due_at)->getTimestamp() - $now < $rules['nearDueHours'] * 3600,
                    'mine' => $mine, 'lockMinutesLeft' => $mine && $r->last_activity_at ? self::minutesLeft($r->last_activity_at, $rules) : null];
            })->values()->all();
        $c = collect($items);

        return ['guideLocked' => false, 'items' => $items, 'stats' => ['size' => $c->where('mine', false)->count(),
            'nearDue' => $c->where('nearDue', true)->count(), 'mine' => $c->where('mine', true)->count()]];
    }

    /** "Sıradakini ver": sınırı en yakın, bu editöre görünür gönderimi kilitler. */
    public function next(string $editorId): ?string
    {
        $page = $this->queue($editorId);
        if ($mine = collect($page['items'])->firstWhere('mine', true)) {
            return $mine['submissionId'];
        }
        foreach ($page['items'] as $it) {
            try {
                $this->take($editorId, $it['submissionId']);

                return $it['submissionId'];
            } catch (ApiError $e) {
                if ($e->status !== 409) {
                    throw $e;
                }
            }
        }

        return null;
    }

    /** İncelemeye al: atomik; başkası aldıysa ya da yazar geri aldıysa 409. */
    public function take(string $editorId, string $id): void
    {
        $this->base->need($editorId, 'editor');
        if ($this->guideLocked($editorId)) {
            throw ApiError::make(409, 'guide_unread', t('api.review.guideUnread'))->withGap('guide_unread');
        }
        DB::transaction(function () use ($editorId, $id) {
            $s = DB::table('submissions as s')->join('work_parts as p', 'p.id', '=', 's.part_id')->join('works as w', 'w.id', '=', 'p.work_id')
                ->where('s.id', $id)->lockForUpdate()->first(['s.id', 's.status', 's.assigned_editor_id', 'w.author_account_id', 'w.section'])
                ?? throw ApiError::notFound();
            if ($s->section === 'little_pens' && ! $this->pedagogue($editorId)) {
                throw ApiError::make(403, 'pedagogy_required', t('api.review.pedagogyRequired'));
            }
            if ($s->status === 'in_review' && $s->assigned_editor_id === $editorId) {
                return;
            }
            if (in_array($s->author_account_id, $this->conflicted($editorId), true)) {
                throw ApiError::forbidden();
            }
            // Devreden editör aynı gönderimi doğrudan bağlantıyla da alamaz (kuyruk yalnızca gizliyordu).
            if (in_array($id, $this->handedOff($editorId), true)) {
                throw ApiError::make(403, 'handed_off', t('api.review.handedOff'));
            }
            if ($s->status !== 'queued_review') {
                throw ApiError::make(409, 'not_available', t('api.review.notAvailable'));
            }
            $now = Clock::db();
            DB::table('submissions')->where('id', $id)->update(['status' => 'in_review', 'assigned_editor_id' => $editorId,
                'assigned_at' => $now, 'last_activity_at' => $now, 'read_started_at' => $now, 'read_end_at' => null]);
        });
    }

    // ------------------------------------------------------------ Y-02
    private function load(string $editorId, string $id): object
    {
        if (! Secrets::isUuid($id)) {
            throw ApiError::notFound();
        }
        $s = DB::table('submissions as s')->join('part_revisions as r', 'r.id', '=', 's.revision_id')
            ->join('work_parts as p', 'p.id', '=', 's.part_id')->join('works as w', 'w.id', '=', 'p.work_id')
            ->join('profiles as pr', 'pr.account_id', '=', 'w.author_account_id')
            // Küçük Kalemler: sergide görünecek olan çocuğun rumuzudur.
            ->leftJoin('little_pen_entries as lp', 'lp.work_id', '=', 'w.id')
            ->where('s.id', $id)
            ->first(['lp.child_pen_name', 's.id', 's.status', 's.kind', 's.part_id', 's.revision_id', 's.submitted_at', 's.target_at',
                's.due_at', 's.required_specialty', 's.assigned_editor_id', 's.last_activity_at', 's.read_end_at', 's.read_started_at',
                's.language_code', 'r.body_text', 'r.word_count', 'r.revision_no', 'p.part_no', 'p.title as part_title',
                'p.published_revision_id', 'w.id as work_id', 'w.title as work_title', 'w.synopsis', 'w.pending_synopsis',
                'w.pending_synopsis_at', 'w.first_published_at', 'w.genre_code', 'w.level_code', 'w.season_id', 'w.author_account_id',
                'pr.pen_name'])
            ?? throw ApiError::notFound();
        if (in_array($s->author_account_id, $this->conflicted($editorId), true)) {
            throw ApiError::forbidden();
        }

        return $s;
    }

    /** Kilit editörde değilse işlem yapılamaz; iş yapıldıkça kilit tazelenir. */
    private function mine(string $editorId, string $id, bool $touch = true): object
    {
        $this->base->need($editorId, 'editor');
        $s = $this->load($editorId, $id);
        if ($s->status !== 'in_review' || $s->assigned_editor_id !== $editorId) {
            throw ApiError::make(409, 'not_yours', t('api.review.notYours'));
        }
        if ($touch) {
            DB::table('submissions')->where('id', $id)->update(['last_activity_at' => Clock::db()]);
        }

        return $s;
    }

    public function detail(string $editorId, string $id): array
    {
        $this->base->need($editorId, 'editor');
        $s = $this->load($editorId, $id);
        $rules = $this->base->season()['rules'];
        $mine = $s->status === 'in_review' && $s->assigned_editor_id === $editorId;
        if (! $mine && $s->status === 'in_review') {
            throw ApiError::make(409, 'not_yours', t('api.review.otherEditor'));
        }
        if ($s->status === 'cancelled') {
            throw ApiError::make(410, 'withdrawn', t('api.review.withdrawn'));
        }
        if ($mine) {
            DB::table('submissions')->where('id', $id)->update(['last_activity_at' => Clock::db()]);
            $s->last_activity_at = Clock::db();
        }
        $passages = DB::table('submission_passages')->where('submission_id', $id)->orderBy('start_pos')
            ->get(['id', 'start_pos', 'end_pos', 'excerpt', 'note']);
        $prevParts = DB::table('work_parts')->where('work_id', $s->work_id)->where('part_no', '<', $s->part_no)->orderBy('part_no')
            ->get(['part_no', 'title', 'status']);
        $history = DB::table('review_decisions as d')->join('submissions as x', 'x.id', '=', 'd.submission_id')
            ->join('work_parts as p', 'p.id', '=', 'x.part_id')->join('works as w', 'w.id', '=', 'p.work_id')
            ->where('w.author_account_id', $s->author_account_id)->orderByDesc('d.created_at')->limit(10)
            ->get(['w.title', 'p.part_no', 'd.outcome', 'd.created_at']);
        $ai = DB::table('ai_declarations')->where('work_id', $s->work_id)->first();

        // Fark: yeniden gönderimde önceki sürümle, yazım düzeltmesinde yayındaki sürümle
        $against = match ($s->kind) {
            'typo_fix' => $s->published_revision_id,
            'resubmission' => DB::table('part_revisions')->where('part_id', $s->part_id)->where('revision_no', '<', $s->revision_no)
                ->orderByDesc('revision_no')->value('id'),
            default => null,
        };
        $prev = $against ? DB::table('part_revisions')->where('id', $against)->value('body_text') : null;
        $left = self::minutesLeft($s->last_activity_at, $rules);

        return [
            'submissionId' => $s->id, 'status' => $s->status, 'mine' => $mine, 'kind' => $s->kind, 'workId' => $s->work_id,
            'workTitle' => $s->work_title, 'synopsis' => $s->pending_synopsis ?? $s->synopsis,
            'synopsisNew' => ! $s->first_published_at || $s->pending_synopsis !== null,
            'penName' => $s->child_pen_name ?? $s->pen_name, 'partNo' => (int) $s->part_no, 'partTitle' => $s->part_title,
            'genre' => $s->genre_code, 'level' => $s->level_code, 'language' => $s->language_code, 'words' => (int) $s->word_count,
            'specialty' => $s->required_specialty, 'text' => $s->kind === 'typo_fix' ? null : $s->body_text,
            'diff' => $prev !== null ? Diff::words($prev, $s->body_text) : null,
            'report' => $this->reportOf($id, $s->revision_id),
            'passages' => $passages->map(fn ($p) => ['id' => $p->id, 'start' => (int) $p->start_pos, 'end' => (int) $p->end_pos,
                'excerpt' => $p->excerpt, 'note' => $p->note])->all(),
            'ai' => ['none' => (bool) ($ai->used_none ?? true), 'spellcheck' => (bool) ($ai->used_spellcheck ?? false),
                'ideation' => (bool) ($ai->used_ideation ?? false), 'other' => (bool) ($ai->used_other ?? false), 'detail' => $ai->detail ?? null],
            'previousParts' => $prevParts->map(fn ($p) => ['partNo' => (int) $p->part_no, 'title' => $p->title, 'status' => $p->status])->all(),
            'authorHistory' => $history->map(fn ($h) => ['workTitle' => $h->title, 'partNo' => (int) $h->part_no, 'outcome' => $h->outcome,
                'decidedAt' => Clock::parse($h->created_at)])->all(),
            'submittedAt' => Clock::parse($s->submitted_at), 'targetAt' => Clock::parse($s->target_at), 'dueAt' => Clock::parse($s->due_at),
            'lock' => $mine ? ['minutesLeft' => $left, 'warn' => $left <= $rules['lockWarnMinutes']] : null,
            'readEnded' => $s->read_end_at !== null,
            'score' => $this->scoreInfo($editorId, $s),
        ];
    }

    // ------------------------------------------------------------------ ölçütlü editör puanı (Tefrika önerisi §10)
    /** Ölçüt → ağırlık (yüzde). Tema ile bağ yoksa (Serbest Yol) ağırlığı konuyu işleme gücüne eklenir. */
    public const SCORE_CRITERIA = ['language_style' => 15, 'voice' => 15, 'depth' => 20, 'accuracy' => 15, 'flow' => 10, 'plot' => 15, 'theme_fit' => 10];

    /** Her eserin ilk bölümü ve her beşinci bölümü puanlanır. */
    public static function scoreRequired(int $partNo): bool
    {
        return $partNo === 1 || $partNo % 5 === 0;
    }

    /** Ağırlıklı toplam, 0-1 aralığında (5 üzerinden puanın 5'e bölümü). Girilmeyen tema puanının ağırlığı derinliğe eklenir. */
    public static function scoreTotal(array $v): float
    {
        $w = self::SCORE_CRITERIA;
        if (($v['theme_fit'] ?? null) === null) {
            $w['depth'] += $w['theme_fit'];
            $w['theme_fit'] = 0;
        }
        $t = 0.0;
        foreach ($w as $k => $weight) {
            $t += ((int) ($v[$k] ?? 0)) * $weight;
        }

        return round($t / 100 / 5, 3);
    }

    private function scoreInfo(string $editorId, object $s): array
    {
        $mine = DB::table('part_editor_scores')->where('part_id', $s->part_id)->where('editor_account_id', $editorId)->first();

        return ['required' => self::scoreRequired((int) $s->part_no), 'canScore' => $s->kind !== 'typo_fix',
            'values' => $mine ? array_intersect_key((array) $mine, self::SCORE_CRITERIA + ['note' => 1]) : null,
            'total' => $mine ? (float) $mine->total : null];
    }

    /** @param array<string,mixed> $body ölçüt anahtarları (1-5) ve note */
    public function saveScore(string $editorId, string $id, array $body): void
    {
        $s = $this->mine($editorId, $id);
        if ($s->kind === 'typo_fix') {
            throw ApiError::make(422, 'typo_fix', t('api.review.scoreTypo'));
        }
        $v = [];
        foreach (self::SCORE_CRITERIA as $k => $_) {
            $x = $body[$k] ?? null;
            if ($k === 'theme_fit' && ($x === null || $x === '')) {
                $v[$k] = null;

                continue;
            }
            if (! is_numeric($x) || (int) $x != $x || (int) $x < 1 || (int) $x > 5) {
                throw ApiError::make(400, 'validation', t('api.review.scoreRange'), [$k => t('api.review.scoreField')]);
            }
            $v[$k] = (int) $x;
        }
        $note = trim((string) ($body['note'] ?? ''));
        if (mb_strlen($note) < 10 || mb_strlen($note) > 1000) {
            throw ApiError::make(400, 'validation', t('api.review.scoreNote'), ['note' => t('api.review.scoreNoteField')]);
        }
        $row = [...$v, 'total' => self::scoreTotal($v), 'note' => $note, 'revision_id' => $s->revision_id, 'updated_at' => Clock::db()];
        $cur = DB::table('part_editor_scores')->where('part_id', $s->part_id)->where('editor_account_id', $editorId)->value('id');
        if ($cur) {
            DB::table('part_editor_scores')->where('id', $cur)->update($row);
        } else {
            DB::table('part_editor_scores')->insert([...$row, 'id' => Secrets::uuid(), 'part_id' => $s->part_id, 'editor_account_id' => $editorId,
                'created_at' => Clock::db()]);
        }
    }

    /** Gönderimin son tarama raporu ve ayet denetimi (Y-02, Y-05, Y-06). Rapor yoksa null. */
    public function reportOf(string $submissionId, string $revisionId): ?array
    {
        $r = DB::table('screening_reports')->where('submission_id', $submissionId)->orderByDesc('created_at')->first();
        if (! $r) {
            return null;
        }
        $cites = DB::table('scripture_citations')->where('revision_id', $revisionId)->orderBy('position_no')
            ->get(['cited_ref', 'quoted_text', 'match_status']);

        return ['flag' => $r->flag, 'note' => $r->editor_note, 'findings' => json_decode($r->findings, true) ?: [],
            'similarityMax' => $r->similarity_max === null ? null : (float) $r->similarity_max,
            'aiLikelihood' => $r->ai_likelihood === null ? null : (float) $r->ai_likelihood, 'suggestedLevel' => $r->suggested_level,
            'scripture' => $cites->map(fn ($c) => ['ref' => $c->cited_ref, 'quoted' => $c->quoted_text,
                'status' => match ($c->match_status) {
                    'matched' => 'matched', 'altered' => 'text_differs', default => 'unverified'
                }])->all()];
    }

    public function readEnd(string $editorId, string $id): void
    {
        $this->mine($editorId, $id);
        DB::table('submissions')->where('id', $id)->whereNull('read_end_at')->update(['read_end_at' => Clock::db()]);
    }

    /** @param list<array{start:int,end:int,note:string}> $passages */
    public function passages(string $editorId, string $id, array $passages): void
    {
        $s = $this->mine($editorId, $id);
        if ($s->kind === 'typo_fix') {
            throw ApiError::make(422, 'typo_fix', t('api.review.typoNoPassages'));
        }
        $len = mb_strlen($s->body_text);
        if (count($passages) > 50) {
            throw ApiError::make(422, 'bad_range', t('api.review.badRange'));
        }
        $rows = array_map(function ($p) use ($s, $id, $editorId, $len) {
            $note = trim((string) ($p['note'] ?? ''));
            if ($p['end'] > $len || $p['end'] <= $p['start'] || $p['start'] < 0 || $note === '' || mb_strlen($note) > 1000) {
                throw ApiError::make(422, 'bad_range', t('api.review.badRange'));
            }

            return ['id' => Secrets::uuid(), 'submission_id' => $id, 'start_pos' => $p['start'], 'end_pos' => $p['end'],
                'excerpt' => mb_substr(mb_substr($s->body_text, $p['start'], $p['end'] - $p['start']), 0, 600), 'note' => $note,
                'created_by' => $editorId, 'created_at' => Clock::db()];
        }, $passages);
        DB::transaction(function () use ($id, $rows) {
            DB::table('submission_passages')->where('submission_id', $id)->delete();
            if ($rows) {
                DB::table('submission_passages')->insert($rows);
            }
        });
    }

    /**
     * Tek pasaj notu (Y-02 not kâğıdı, otomatik kayıt): $passageId yoksa yeni not açılır, varsa notu güncellenir.
     * Boş not ya da $remove notu siler. Konumlar metnin kod noktası cinsindendir (mb_substr ile aynı).
     */
    public function passageNote(string $editorId, string $id, ?string $passageId, ?int $start, ?int $end, string $note, bool $remove = false): ?string
    {
        $s = $this->mine($editorId, $id);
        if ($s->kind === 'typo_fix') {
            throw ApiError::make(422, 'typo_fix', t('api.review.typoNoPassages'));
        }
        $note = trim($note);
        $own = fn () => DB::table('submission_passages')->where('submission_id', $id)->where('id', $passageId);
        if ($passageId !== null && ! $own()->exists()) {
            throw ApiError::notFound();
        }
        if ($remove || $note === '') {
            if ($passageId !== null) {
                $own()->delete();
            }

            return null;
        }
        if (mb_strlen($note) > 1000) {
            throw ApiError::make(422, 'validation', t('api.review.noteTooLong'), ['note' => t('api.review.noteTooLong')]);
        }
        if ($passageId !== null) {
            $own()->update(['note' => $note]);

            return $passageId;
        }
        $len = mb_strlen($s->body_text);
        if ($start === null || $end === null || $start < 0 || $end > $len || $end <= $start
            || DB::table('submission_passages')->where('submission_id', $id)->count() >= 50) {
            throw ApiError::make(422, 'bad_range', t('api.review.badRange'));
        }
        $pid = Secrets::uuid();
        DB::table('submission_passages')->insert(['id' => $pid, 'submission_id' => $id, 'start_pos' => $start, 'end_pos' => $end,
            'excerpt' => mb_substr(mb_substr($s->body_text, $start, $end - $start), 0, 600), 'note' => $note,
            'created_by' => $editorId, 'created_at' => Clock::db()]);

        return $pid;
    }

    /** Devret: kilit düşer, gönderim kuyruğa döner ve bu editöre bir daha verilmez. */
    public function handoff(string $editorId, string $id, string $reason): void
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 3 || mb_strlen($reason) > 500) {
            throw ApiError::make(422, 'validation', t('api.review.reasonRequired'), ['reason' => t('api.review.reasonField')]);
        }
        $this->mine($editorId, $id, false);
        DB::transaction(function () use ($editorId, $id, $reason) {
            DB::table('submissions')->where('id', $id)->update(['status' => 'queued_review', 'assigned_editor_id' => null,
                'assigned_at' => null, 'read_end_at' => null]);
            DB::table('audit_log')->insert(['actor_account_id' => $editorId, 'actor_role' => 'editor', 'action' => 'review.handoff',
                'subject_type' => 'submission', 'subject_id' => $id, 'reason' => $reason, 'created_at' => Clock::db()]);
        });
    }

    /** Koruma bildirimi: editör kuyruğundan bağımsız, koruma sorumlusuna vaka açar (F6). */
    public function safeguarding(string $editorId, string $id, array $b): void
    {
        $note = trim((string) ($b['note'] ?? ''));
        if (! in_array($b['concern'] ?? null, ['abuse', 'self_harm', 'bullying', 'grooming', 'other'], true)
            || ! in_array($b['severity'] ?? null, ['low', 'medium', 'high', 'urgent'], true) || mb_strlen($note) < 3 || mb_strlen($note) > 1000) {
            throw ApiError::make(422, 'validation', t('api.review.safeguardingInvalid'), ['note' => t('api.review.reasonField')]);
        }
        $s = $this->mine($editorId, $id);
        DB::table('safeguarding_cases')->insert(['id' => Secrets::uuid(), 'subject_account_id' => $s->author_account_id, 'source' => 'editor',
            'source_ref_type' => 'submission', 'source_ref_id' => $id, 'concern' => $b['concern'], 'severity' => $b['severity'],
            'notes' => $note, 'opened_at' => Clock::db()]);
    }

    // ------------------------------------------------------------ Y-03
    public function decisionContext(string $editorId, string $id): array
    {
        $s = $this->mine($editorId, $id);
        $rules = $this->base->season()['rules'];
        $rejects = $this->rejectsInSeason($s->author_account_id, $s->season_id);
        $open = $this->openLevels($s->work_id);
        $typo = $s->kind === 'typo_fix';

        return [
            'submissionId' => $id, 'kind' => $s->kind, 'workTitle' => $s->work_title, 'partNo' => (int) $s->part_no, 'level' => $s->level_code,
            'outcomes' => $typo ? ['publish', 'reject'] : self::OUTCOMES,
            'levels' => array_map(fn ($c) => ['code' => $c, 'open' => $c !== $s->level_code && in_array($c, $open, true)], self::LEVELS),
            'guide' => $this->guideList(), 'rejectsInSeason' => $rejects, 'changeRequests' => $this->changeRequests($s->part_id),
            'willEscalate' => $rejects + 1 >= $rules['rejectsToBoard'], 'readEnded' => $s->read_end_at !== null,
        ];
    }

    private function guideList(): array
    {
        return DB::table('publishing_guide_entries')->where('language_code', 'tr')->where('effective_from', '<=', Clock::db())
            ->orderBy('code')->orderByDesc('version')->get(['code', 'title'])->unique('code')
            ->map(fn ($r) => ['code' => $r->code, 'title' => $r->title])->values()->all();
    }

    private function rejectsInSeason(string $authorId, ?string $seasonId): int
    {
        return $seasonId ? DB::table('review_decisions as d')->join('submissions as s', 's.id', '=', 'd.submission_id')
            ->join('work_parts as p', 'p.id', '=', 's.part_id')->join('works as w', 'w.id', '=', 'p.work_id')
            ->where('w.author_account_id', $authorId)->where('w.season_id', $seasonId)->where('d.outcome', 'reject')
            ->where('s.kind', '!=', 'typo_fix')->count() : 0;
    }

    private function changeRequests(string $partId): int
    {
        return DB::table('review_decisions as d')->join('submissions as s', 's.id', '=', 'd.submission_id')
            ->where('s.part_id', $partId)->where('d.outcome', 'request_changes')->count();
    }

    /** Eserin kategorisiyle aynı tür, bölüm ve dilde bu sezon açık olan düzeyler. */
    private function openLevels(string $workId): array
    {
        $w = DB::table('works')->where('id', $workId)->first(['season_id', 'genre_code', 'section', 'language_code']);
        if (! $w->season_id) {
            return self::LEVELS;
        }

        return DB::table('categories')->where('season_id', $w->season_id)->where('genre_code', $w->genre_code)
            ->where('section', $w->section)->where('language_code', $w->language_code)->where('is_open', true)->pluck('level_code')->all();
    }

    /** DecisionBody doğrulaması (contracts). */
    private static function validateDecision(array $b): array
    {
        $txt = fn ($k, $max) => ($v = trim((string) ($b[$k] ?? ''))) === '' ? null : mb_substr($v, 0, $max);
        $d = ['outcome' => $b['outcome'] ?? null, 'reasonCode' => $txt('reasonCode', 40), 'noteToAuthor' => $txt('noteToAuthor', 2000),
            'newLevel' => $b['newLevel'] ?? null ?: null, 'levelReason' => $txt('levelReason', 1000), 'escalateReason' => $b['escalateReason'] ?? null ?: null,
            'urgent' => (bool) ($b['urgent'] ?? false), 'boardNote' => $txt('boardNote', 2000), 'internalNote' => $txt('internalNote', 2000)];
        $f = [];
        if (! in_array($d['outcome'], self::OUTCOMES, true)) {
            $f['outcome'] = t('api.review.pickOutcome');
        }
        if (in_array($d['outcome'], ['request_changes', 'reject'], true)) {
            $d['reasonCode'] ?? $f['reasonCode'] = t('api.review.needReason');
            $d['noteToAuthor'] ?? $f['noteToAuthor'] = t('api.review.needNote');
        }
        if ($d['outcome'] === 'change_level') {
            in_array($d['newLevel'], self::LEVELS, true) || $f['newLevel'] = t('api.review.needLevel');
            $d['levelReason'] ?? $f['levelReason'] = t('api.review.needLevelReason');
        }
        if ($d['outcome'] === 'escalate') {
            in_array($d['escalateReason'], self::ESCALATE_REASONS, true) || $f['escalateReason'] = t('api.review.needEscalate');
            $d['boardNote'] ?? $f['boardNote'] = t('api.review.needBoardNote');
        }
        if ($f) {
            throw ApiError::make(422, 'validation', t('api.studio.formInvalid'), $f);
        }

        return $d;
    }

    /** @return array{outcome:string, escalatedAutomatically:bool} */
    public function decide(string $editorId, string $id, array $body): array
    {
        $b = self::validateDecision($body);
        $pre = $this->mine($editorId, $id, false);
        if ($pre->read_end_at === null) {
            throw ApiError::make(409, 'read_required', t('api.review.readRequired'));
        }
        if ($pre->kind === 'typo_fix' && ! in_array($b['outcome'], ['publish', 'reject'], true)) {
            throw ApiError::make(422, 'typo_fix_outcome', t('api.review.typoOutcome'));
        }
        $rules = $this->base->season()['rules'];
        $outcome = $b['outcome'];
        $auto = false;
        $boardReason = $b['escalateReason'];
        $boardNote = $b['boardNote'];
        $newLevel = $b['newLevel'];
        if ($outcome === 'change_level' && ($newLevel === $pre->level_code || ! in_array($newLevel, $this->openLevels($pre->work_id), true))) {
            throw ApiError::make(409, 'level_closed', t('api.review.levelClosed'), ['newLevel' => t('api.review.levelClosedField')]);
        }
        // Üçüncü ret ve üçüncü düzeltme isteği kendiliğinden kurula gider
        if ($pre->kind !== 'typo_fix') {
            if ($outcome === 'reject' && ($n = $this->rejectsInSeason($pre->author_account_id, $pre->season_id)) + 1 >= $rules['rejectsToBoard']) {
                [$outcome, $auto, $boardReason] = ['escalate', true, 'repeat_violation'];
                $boardNote = t('api.review.autoRejectNote', ['n' => $n + 1, 'note' => $b['noteToAuthor']]);
            } elseif ($outcome === 'request_changes' && ($n = $this->changeRequests($pre->part_id)) + 1 >= $rules['changeRequestsToBoard']) {
                [$outcome, $auto, $boardReason] = ['escalate', true, 'other'];
                $boardNote = t('api.review.autoChangesNote', ['n' => $n + 1, 'note' => $b['noteToAuthor']]);
            }
        }

        $applied = DB::transaction(function () use ($editorId, $id, $pre, $b, $outcome, $newLevel, $boardReason, $boardNote) {
            // Karar anında yeniden kilitle: yazar bu arada geri aldıysa karar kaydedilmez
            $s = DB::table('submissions')->where('id', $id)->lockForUpdate()->first(['status', 'assigned_editor_id', 'read_started_at']);
            if ($s->status !== 'in_review' || $s->assigned_editor_id !== $editorId) {
                throw ApiError::make(409, 'not_yours', t('api.review.notYoursDecision'));
            }
            $part = DB::table('work_parts')->where('id', $pre->part_id)->lockForUpdate()->first(['id', 'part_no', 'work_id', 'is_final']);
            $now = Clock::now();
            if (in_array($outcome, ['publish', 'change_level'], true) && $pre->kind !== 'typo_fix' && $part->part_no > 1
                && DB::table('work_parts')->where('work_id', $part->work_id)->where('part_no', $part->part_no - 1)->value('status') !== 'published') {
                throw ApiError::make(409, 'previous_not_published', t('api.review.previousNotPublished'));
            }
            $readSeconds = $s->read_started_at ? max(0, $now->getTimestamp() - Clock::parse($s->read_started_at)->getTimestamp()) : null;
            DB::table('review_decisions')->insert(['id' => Secrets::uuid(), 'submission_id' => $id, 'decided_by' => $editorId,
                'decider_kind' => 'editor', 'outcome' => $outcome,
                'new_level_code' => $outcome === 'change_level' ? $newLevel : null,
                'previous_level_code' => $outcome === 'change_level' ? $pre->level_code : null,
                'reason_code' => $b['reasonCode'],
                'note_to_author' => match ($outcome) {
                    'change_level' => $b['levelReason'], 'escalate' => null, default => $b['noteToAuthor']
                },
                'internal_note' => $outcome === 'escalate' ? (implode("\n\n", array_filter([$boardNote, $b['internalNote']])) ?: null) : $b['internalNote'],
                'read_seconds' => $readSeconds, 'created_at' => Clock::db($now)]);
            DB::table('submissions')->where('id', $id)->update($outcome === 'escalate' ? ['status' => 'at_board']
                : ['status' => 'decided', 'decided_at' => Clock::db($now)]);
            $applied = $this->applyToPart($pre, $part, $outcome, $newLevel, $now, $pre->read_started_at ? Clock::parse($pre->read_started_at) : null);
            if ($outcome === 'escalate') {
                DB::table('board_cases')->insert(['id' => Secrets::uuid(), 'submission_id' => $id, 'subject_type' => 'submission',
                    'subject_id' => $id, 'reason' => $boardReason ?? 'other', 'is_urgent' => $b['urgent'], 'opened_by' => $editorId,
                    'opened_at' => Clock::db($now)]);
            }

            return $applied;
        });

        // Bildirimler işlem dışında: yazar kararı S-06'da görür, takipçiler yeni bölümü.
        $this->notify->notifyDecision($pre->author_account_id, $outcome === 'request_changes' ? 'changes_requested' : 'decision',
            ['workId' => $pre->work_id, 'partNo' => (int) $pre->part_no, 'workTitle' => $pre->work_title, 'outcome' => $outcome], "decision:{$id}");
        if ($applied['publishedPartId']) {
            $this->notify->notifyNewPart($applied['publishedPartId']);
        }
        if ($applied['completedWork']) {
            $this->notify->closeFollows($applied['completedWork']['id'], $applied['completedWork']['title'], 'completed');
        }

        return ['outcome' => $outcome, 'escalatedAutomatically' => $auto];
    }

    /**
     * Kararın bölüme etkisi (C3). Editör kararı ve kurul kararı aynı yolu kullanır; yayın durumunu korumak veritabanı
     * tetikleyicisinin işidir (yayın kararı şart). `seenAt`: editörün incelemeye aldığı an (bekleyen tanıtım için).
     *
     * @return array{publishedPartId:?string, completedWork:?array{id:string,title:string}}
     */
    public function applyToPart(object $pre, object $part, string $outcome, ?string $newLevel, DateTimeImmutable $now, ?DateTimeImmutable $seenAt = null): array
    {
        $out = ['publishedPartId' => null, 'completedWork' => null];
        if (in_array($outcome, ['publish', 'change_level'], true)) {
            if ($pre->kind === 'typo_fix') {
                DB::table('work_parts')->where('id', $part->id)->update(['published_revision_id' => $pre->revision_id]);

                return $out;
            }
            $hours = $this->typoHours($pre->season_id);
            DB::table('work_parts')->where('id', $part->id)->update(['status' => 'published', 'published_revision_id' => $pre->revision_id,
                'published_at' => Clock::db($now), 'typo_fix_until' => Clock::db($now->modify('+'.(int) round($hours * 3600).' seconds'))]);
            if ($outcome === 'change_level' && $newLevel) {
                LevelMove::move($pre->work_id, $newLevel);
            }
            $w = DB::table('works')->where('id', $pre->work_id)->first(['status', 'first_published_at', 'is_serial', 'title']);
            $done = $part->is_final || ! $w->is_serial;
            DB::table('works')->where('id', $pre->work_id)->update([
                'status' => $done ? 'completed' : ($w->status === 'draft' ? 'active' : $w->status),
                'first_published_at' => $w->first_published_at ?? Clock::db($now),
                ...($done ? ['completed_at' => Clock::db($now)] : [])]);
            if ($w->first_published_at === null) {
                $this->promoteOnFirstPublish($pre->work_id);
            }
            // Yayından sonra değiştirilen tanıtım bu bölümle birlikte denetlendi; editör incelemeye aldıktan sonra
            // değiştiyse editör görmemiştir, sonraki bölüme kalır. Kurul kararında (seenAt yok) sonraki bölüme kalır.
            if ($seenAt) {
                DB::table('works')->where('id', $pre->work_id)->whereNotNull('pending_synopsis')->where('pending_synopsis_at', '<=', Clock::db($seenAt))
                    ->update(['synopsis' => DB::raw('pending_synopsis'), 'pending_synopsis' => null, 'pending_synopsis_at' => null]);
            }
            $out['publishedPartId'] = $part->id;
            if ($done) {
                $out['completedWork'] = ['id' => $pre->work_id, 'title' => $w->title];
            }
        } elseif ($pre->kind !== 'typo_fix') {
            DB::table('work_parts')->where('id', $part->id)->update(['status' => match ($outcome) {
                'request_changes' => 'changes_requested', 'reject' => 'rejected', default => 'at_board'
            }]);
        }

        return $out;
    }

    /**
     * Tefrika önerisi §6: en az bir eseri denetimden geçip yayına uygun bulunan yazar adayı "yazar" kademesine geçer.
     * Kendiliğinden verilir (süresizdir), denetim kaydına yazılır; yazar adayı olmayana dokunmaz.
     */
    private function promoteOnFirstPublish(string $workId): void
    {
        $w = DB::table('works as w')->join('genres as g', 'g.code', '=', 'w.genre_code')->where('w.id', $workId)
            ->first(['w.author_account_id', 'g.craft_code']);
        if (! $w) {
            return;
        }
        $rank = DB::table('account_crafts')->where('account_id', $w->author_account_id)->where('craft_code', $w->craft_code)->value('rank');
        if ($rank !== null && $rank !== 'candidate') {
            return;
        }
        DB::table('account_crafts')->upsert([['account_id' => $w->author_account_id, 'craft_code' => $w->craft_code, 'rank' => 'producer',
            'granted_by' => null, 'granted_at' => Clock::db(), 'valid_until' => null]], ['account_id', 'craft_code'],
            ['rank', 'granted_by', 'granted_at', 'valid_until']);
        AdminBase::audit(null, 'system', 'rank.auto_promote', 'account', $w->author_account_id,
            ['new' => ['craft' => $w->craft_code, 'rank' => 'producer'], 'reason' => 'İlk eseri denetimden geçti (Taslak 4 §6)']);
    }

    private function typoHours(?string $seasonId): float
    {
        $r = $seasonId ? json_decode((string) DB::table('seasons')->where('id', $seasonId)->value('rules'), true) : null;
        $h = $r['typo_fix_hours'] ?? 24;

        return is_int($h) || is_float($h) ? (float) $h : 24.0;
    }
}
