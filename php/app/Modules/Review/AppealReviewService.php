<?php

namespace App\Modules\Review;

use App\Modules\Notify\NotifyService;
use App\Support\ApiError;
use App\Support\Clock;
use App\Support\Secrets;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Y-06 itiraz inceleme (appeal-review.service.ts, C5). İlk kararı veren kişi ekranı açamaz; itiraz, ilk kararı vermemiş
 * bir editöre ya da kurula gider. Sonuç burada uygulanır: ret kaldırıldıysa bölüm başka editörün kuyruğuna döner (ilk
 * gönderim saati korunur), yaptırım kaldırıldıysa haklar geri yüklenir. Kurul da sonucu aynı `applyResult` ile uygular.
 */
class AppealReviewService
{
    public const OPEN = ['submitted', 'under_review'];

    public const RESULTS = ['upheld', 'overturned', 'partially_overturned'];

    public function __construct(
        private readonly ReviewBase $base,
        private readonly ReviewService $review,
        private readonly ContentActions $actions,
        private readonly NotifyService $notify,
    ) {}

    private function open(string $me, string $appealId): object
    {
        $this->base->need($me, 'editor', 'coordinator');
        $a = Secrets::isUuid($appealId) ? DB::table('appeals')->where('id', $appealId)->first() : null;
        if (! $a || $a->subject_type === 'work_result') {
            throw ApiError::notFound();
        }
        if ($a->original_decider_id === $me || $a->appellant_account_id === $me) {
            throw ApiError::make(403, 'conflict_of_interest', t('api.appeal.ownDecision'));
        }
        if (DB::table('conflict_declarations')->where('declarer_account_id', $me)->where('reason', '!=', 'none')
            ->where('subject_account_id', $a->appellant_account_id)->exists()) {
            throw ApiError::make(403, 'conflict_of_interest', t('api.appeal.conflict'));
        }

        return $a;
    }

    /** İtirazın konusu: karar ve gönderimi ya da yaptırım. @return array{kind:'decision'|'sanction', row:object} */
    private function subject(object $a): array
    {
        if ($a->subject_type === 'review_decision') {
            $d = DB::table('review_decisions as d')->join('submissions as s', 's.id', '=', 'd.submission_id')
                ->join('work_parts as p', 'p.id', '=', 's.part_id')->join('works as w', 'w.id', '=', 'p.work_id')
                ->join('profiles as pr', 'pr.account_id', '=', 'w.author_account_id')->join('part_revisions as r', 'r.id', '=', 's.revision_id')
                ->where('d.id', $a->subject_id)
                ->first(['d.id', 'd.outcome', 'd.reason_code', 'd.note_to_author', 'd.created_at', 'd.decider_kind', 'd.new_level_code',
                    'd.previous_level_code', 'd.decided_by', 's.id as submission_id', 's.revision_id', 's.part_id', 'r.body_text', 'p.part_no',
                    'p.work_id', 'w.title', 'w.author_account_id', 'pr.pen_name']);

            return $d ? ['kind' => 'decision', 'row' => $d] : throw ApiError::notFound();
        }
        $s = DB::table('sanctions')->where('id', $a->subject_id)->first();

        return $s ? ['kind' => 'sanction', 'row' => $s] : throw ApiError::notFound();
    }

    private function title(object $a): string
    {
        $x = $this->subject($a);

        return $x['kind'] === 'decision' ? "{$x['row']->title} · {$x['row']->part_no}"
            : t('api.appeal.sanctionTitle', ['kind' => t('admin.sanctions.kind_'.$x['row']->kind)]);
    }

    /** Y-06 listesi (Y-04 yanında): sonuç itirazı K-10'da incelenir; kurula aktarılan itiraz listede görünmez. */
    public function list(string $me): array
    {
        $this->base->need($me, 'editor', 'coordinator');
        $rows = DB::table('appeals as a')->whereIn('a.status', self::OPEN)->whereIn('a.subject_type', ['review_decision', 'sanction'])
            ->where(fn ($q) => $q->whereNull('a.original_decider_id')->orWhere('a.original_decider_id', '!=', $me))
            ->where('a.appellant_account_id', '!=', $me)
            ->whereNotExists(fn ($q) => $q->from('board_cases as c')->whereColumn('c.subject_id', 'a.id')->where('c.subject_type', 'appeal')
                ->where('c.status', 'open'))
            ->orderBy('a.submitted_at')->get(['a.id', 'a.subject_type', 'a.subject_id', 'a.status', 'a.submitted_at']);

        return ['items' => $rows->map(fn ($r) => ['appealId' => $r->id, 'subjectType' => $r->subject_type, 'title' => $this->title($r),
            'submittedAt' => Clock::parse($r->submitted_at), 'status' => $r->status])->all()];
    }

    public function get(string $me, string $appealId): array
    {
        $a = $this->open($me, $appealId);
        $x = $this->subject($a);
        $base = ['appealId' => $a->id, 'subjectType' => $a->subject_type, 'status' => $a->status, 'submittedAt' => Clock::parse($a->submitted_at),
            'grounds' => $a->grounds, 'extra' => $a->extra,
            'result' => $a->decided_at ? ['note' => $a->decision_note ?? '', 'decidedAt' => Clock::parse($a->decided_at)] : null,
            'closed' => ! in_array($a->status, self::OPEN, true),
            'atBoard' => DB::table('board_cases')->where('subject_type', 'appeal')->where('subject_id', $a->id)->where('status', 'open')->exists()];
        if ($x['kind'] === 'sanction') {
            $s = $x['row'];

            return [...$base, 'title' => $this->title($a), 'penName' => null,
                'decision' => ['outcome' => $s->kind, 'reasonCode' => $s->reason_code, 'note' => $s->note_to_account,
                    'decidedAt' => Clock::parse($s->starts_at), 'byBoard' => false],
                'text' => null, 'report' => null, 'canEscalate' => true];
        }
        $d = $x['row'];

        return [...$base, 'title' => "{$d->title} · {$d->part_no}", 'penName' => $d->pen_name,
            'decision' => ['outcome' => $d->outcome, 'reasonCode' => $d->reason_code, 'note' => $d->note_to_author,
                'decidedAt' => Clock::parse($d->created_at), 'byBoard' => $d->decider_kind === 'board'],
            'text' => $d->body_text, 'report' => $this->review->reportOf($d->submission_id, $d->revision_id),
            'canEscalate' => $d->decider_kind !== 'board'];
    }

    public function result(string $me, string $appealId, string $result, string $reason): void
    {
        $this->open($me, $appealId);
        $reason = trim($reason);
        $f = [];
        if (! in_array($result, self::RESULTS, true)) {
            $f['result'] = t('api.appeal.resultField');
        }
        if (mb_strlen($reason) < 10 || mb_strlen($reason) > 2000) {
            $f['reason'] = t('api.appeal.reasonField');
        }
        if ($f) {
            throw ApiError::make(422, 'validation', t('api.appeal.resultInvalid'), $f);
        }
        DB::transaction(function () use ($appealId, $result, $reason, $me) {
            $a = DB::table('appeals')->where('id', $appealId)->lockForUpdate()->first();
            $hasBoard = DB::table('board_cases')->where('subject_type', 'appeal')->where('subject_id', $appealId)->where('status', 'open')->exists();
            if (! in_array($a->status, self::OPEN, true) || $hasBoard) {
                throw ApiError::make(409, 'not_open', t('api.appeal.notOpen'));
            }
            $this->applyResult($a, $result, $reason, $me);
        });
        $this->afterResult($appealId, $result);
    }

    public function escalate(string $me, string $appealId, ?string $note): void
    {
        $this->open($me, $appealId);
        $note = trim((string) $note);
        if (mb_strlen($note) > 1000) {
            throw ApiError::make(422, 'validation', t('api.appeal.escalateNote'), ['note' => t('api.appeal.noteField')]);
        }
        $note = $note === '' ? null : $note;
        try {
            DB::transaction(function () use ($appealId, $me, $note) {
                $a = DB::table('appeals')->where('id', $appealId)->lockForUpdate()->first(['id', 'status']);
                if (! in_array($a->status, self::OPEN, true)) {
                    throw ApiError::make(409, 'not_open', t('api.appeal.alreadyDecided'));
                }
                DB::table('board_cases')->insert(['id' => Secrets::uuid(), 'subject_type' => 'appeal', 'subject_id' => $appealId, 'reason' => 'appeal',
                    'is_urgent' => false, 'opened_by' => $me, 'opened_at' => Clock::db(), 'outcome_note' => $note]);
                DB::table('appeals')->where('id', $appealId)->update(['status' => 'under_review']);
                ContentActions::audit($me, 'appeal.escalate', 'appeal', $appealId, $note);
            });
        } catch (UniqueConstraintViolationException) {
            throw ApiError::make(409, 'already_escalated', t('api.appeal.alreadyEscalated'));
        }
    }

    /**
     * Sonucun yazarın durumuna etkisi (C5, C7). İşlem içinde çağrılır; ardından `afterResult` bildirimi gönderir.
     * `reviewerId` kurul kararında null'dır (kurul son mercidir).
     */
    public function applyResult(object $a, string $result, string $note, ?string $reviewerId): void
    {
        DB::table('appeals')->where('id', $a->id)->update(['status' => $result, 'decided_at' => Clock::db(), 'decision_note' => $note,
            'reviewer_account_id' => $reviewerId && $reviewerId !== $a->original_decider_id ? $reviewerId : null]);
        ContentActions::audit($reviewerId, "appeal.{$result}", 'appeal', $a->id, $note, $reviewerId ? 'editor' : 'board');
        if ($result === 'upheld') {
            return;
        }
        if ($a->subject_type === 'sanction') {
            if ($result !== 'overturned') {
                return; // kısmen: gerekçede yazılan düzenleme elle uygulanır (docs/kararlar.md)
            }
            $s = DB::table('sanctions')->where('id', $a->subject_id)->whereNull('lifted_at')->lockForUpdate()
                ->first(['id', 'kind', 'account_id', 'subject_type', 'subject_id']);
            if ($s) {
                DB::table('sanctions')->where('id', $s->id)->update(['lifted_at' => Clock::db()]);
                $this->actions->restoreForSanction($s);
            }

            return;
        }
        $d = DB::table('review_decisions as d')->join('submissions as s', 's.id', '=', 'd.submission_id')->where('d.id', $a->subject_id)
            ->first(['d.outcome', 'd.decided_by', 'd.new_level_code', 'd.previous_level_code', 's.id as submission_id', 's.part_id']);
        $part = DB::table('work_parts')->where('id', $d->part_id)->lockForUpdate()->first(['id', 'work_id']);
        if ($result === 'partially_overturned') {
            // Kısmen: ret düzeltme istenmesine döner; diğer sonuçlarda gerekçe yeterlidir.
            if ($d->outcome === 'reject') {
                DB::table('work_parts')->where('id', $part->id)->update(['status' => 'changes_requested']);
            }

            return;
        }
        if ($d->outcome === 'change_level') {
            if ($d->previous_level_code && $d->new_level_code) {
                LevelMove::move($part->work_id, $d->previous_level_code, $d->new_level_code);
            }

            return;
        }
        // Ret ya da düzeltme isteği kaldırıldı: başka bir editörün incelemesine girer, ilk gönderim saati geçerlidir.
        DB::table('submissions')->where('id', $d->submission_id)->update(['status' => 'queued_review', 'decided_at' => null,
            'assigned_editor_id' => null, 'assigned_at' => null, 'read_end_at' => null, 'last_activity_at' => null]);
        DB::table('work_parts')->where('id', $part->id)->update(['status' => 'in_review']);
        // İlk kararı veren aynı gönderimi yeniden görmesin (kuyruk bu kaydı süzgeç olarak okur)
        if ($d->decided_by) {
            ContentActions::audit($d->decided_by, 'review.handoff', 'submission', $d->submission_id, t('api.appeal.handoffNote'));
        }
    }

    /** Sonuç yazara bildirilir (kapatılamaz tür). */
    public function afterResult(string $appealId, string $result): void
    {
        $a = DB::table('appeals')->where('id', $appealId)->first(['appellant_account_id', 'subject_type', 'subject_id']);
        $payload = ['outcome' => $result, 'workTitle' => ''];
        if ($a->subject_type === 'review_decision') {
            $w = DB::table('review_decisions as d')->join('submissions as s', 's.id', '=', 'd.submission_id')
                ->join('work_parts as p', 'p.id', '=', 's.part_id')->join('works as w', 'w.id', '=', 'p.work_id')
                ->where('d.id', $a->subject_id)->first(['w.id', 'w.title', 'p.part_no']);
            if ($w) {
                $payload = ['outcome' => $result, 'workId' => $w->id, 'partNo' => (int) $w->part_no, 'workTitle' => $w->title];
            }
        }
        $this->notify->notifyDecision($a->appellant_account_id, 'appeal_result', $payload, "appeal:{$appealId}");
    }
}
