<?php

namespace App\Modules\Works;

use App\Support\ApiError;
use App\Support\AppealWindow;
use App\Support\Clock;
use App\Support\Secrets;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * S-11 itiraz formu (appeal.service.ts, C5), yazar tarafı. Karar ya da yaptırım kimliği her çağrıda oturum sahibine
 * aitliği ve süresi açısından sunucuda yeniden denetlenir: bağlantıdaki kimliğe güvenilmez (H-15 ve S-06 bağlantıları).
 * İtirazın incelenmesi ve sonucun uygulanması yayın paneli tarafındadır (Y-06, Y-05).
 */
class AppealService
{
    public const MIN = 50;

    private const APPEALABLE = ['request_changes', 'reject', 'change_level'];

    /** Kimlik oturum sahibine ait bir karar ya da yaptırım değilse 404 (varlığı sızmaz). */
    private function subject(string $me, string $id): array
    {
        if (! Secrets::isUuid($id)) {
            throw ApiError::notFound();
        }
        $d = DB::table('review_decisions as d')->join('submissions as s', 's.id', '=', 'd.submission_id')
            ->join('work_parts as p', 'p.id', '=', 's.part_id')->join('works as w', 'w.id', '=', 'p.work_id')
            ->where('d.id', $id)->where('w.author_account_id', $me)
            ->first(['d.id', 'd.outcome', 'd.reason_code', 'd.note_to_author', 'd.created_at', 'd.decided_by', 'd.decider_kind', 'd.submission_id',
                's.part_id', 's.submitted_at', 'p.part_no', 'w.id as work_id', 'w.title', 'w.season_id']);
        if ($d) {
            $newer = DB::table('submissions')->where('part_id', $d->part_id)->where('id', '!=', $d->submission_id)
                ->where('submitted_at', '>', $d->submitted_at)->exists();
            // Zaman damgası veritabanında karşılaştırılır (mikrosaniye korunur).
            $later = DB::table('review_decisions')->where('submission_id', $d->submission_id)
                ->where('created_at', '>', $d->created_at)->exists();

            return ['type' => 'review_decision', 'id' => $d->id, 'title' => "{$d->title} · {$d->part_no}", 'outcome' => $d->outcome,
                'reasonCode' => $d->reason_code, 'note' => $d->note_to_author, 'decidedAt' => Clock::parse($d->created_at),
                'deciderId' => $d->decided_by, 'byBoard' => $d->decider_kind === 'board', 'seasonId' => $d->season_id,
                'workId' => $d->work_id, 'partNo' => (int) $d->part_no,
                'appealable' => in_array($d->outcome, self::APPEALABLE, true) && ! $newer && ! $later];
        }
        $sn = DB::table('sanctions')->where('id', $id)->where('account_id', $me)
            ->first(['id', 'kind', 'reason_code', 'note_to_account', 'starts_at', 'imposed_by', 'subject_type', 'subject_id', 'lifted_at']);
        if (! $sn) {
            return $this->result($me, $id);
        }
        $w = $sn->subject_type === 'work' && $sn->subject_id ? DB::table('works')->where('id', $sn->subject_id)->first(['id', 'title']) : null;

        return ['type' => 'sanction', 'id' => $sn->id, 'title' => $w?->title ?? '', 'outcome' => $sn->kind, 'reasonCode' => $sn->reason_code,
            'note' => $sn->note_to_account, 'decidedAt' => Clock::parse($sn->starts_at), 'deciderId' => $sn->imposed_by, 'byBoard' => false,
            'seasonId' => AppealWindow::sanctionSeasonId($sn), 'workId' => $w?->id, 'partNo' => null, 'appealable' => $sn->lifted_at === null];
    }

    /**
     * Sonuç itirazı (E6): konu eserin kendisidir (S-13'ten). Yalnızca ilan edilmiş sonuca, ilan tarihinden başlayan
     * sezon süresi içinde. Hesap hatası düzeltilir; hakem takdiri yeniden puanlanmaz (K-10).
     */
    private function result(string $me, string $id): array
    {
        $r = DB::table('work_results as r')->join('works as w', 'w.id', '=', 'r.work_id')->where('r.work_id', $id)->where('w.author_account_id', $me)
            ->first(['w.id', 'w.title', 'r.season_id', 'r.published_at', 'r.eligible', 'r.ineligible_reason']);
        if (! $r || ! $r->published_at || Clock::parse($r->published_at) > Clock::now()) {
            throw ApiError::notFound();
        }

        return ['type' => 'work_result', 'id' => $r->id, 'title' => $r->title, 'outcome' => $r->eligible ? 'result' : 'result_ineligible',
            'reasonCode' => null, 'note' => $r->ineligible_reason, 'decidedAt' => Clock::parse($r->published_at), 'deciderId' => null,
            'byBoard' => false, 'seasonId' => $r->season_id, 'workId' => $r->id, 'partNo' => null, 'appealable' => true];
    }

    private function existing(string $type, string $id): ?object
    {
        return DB::table('appeals')->where('subject_type', $type)->where('subject_id', $id)->first();
    }

    public function form(string $me, string $id): array
    {
        $s = $this->subject($me, $id);
        $win = AppealWindow::of($s['seasonId'], $s['decidedAt']);
        $a = $this->existing($s['type'], $s['id']);
        $state = $a ? match ($a->status) {
            'withdrawn' => 'withdrawn', 'submitted', 'under_review' => 'filed', default => 'resolved'
        } : (! $s['appealable'] ? 'not_appealable' : ($win['until'] <= Clock::now() ? 'closed_late' : 'open'));
        $guide = $s['reasonCode'] ? DB::table('publishing_guide_entries')->where('code', $s['reasonCode'])->orderByDesc('version')->value('title') : null;
        $left = $win['until']->getTimestamp() - Clock::now()->getTimestamp();

        return ['subjectId' => $s['id'], 'subjectType' => $s['type'], 'state' => $state, 'title' => $s['title'], 'outcome' => $s['outcome'],
            'reasonTitle' => $guide, 'note' => $s['note'], 'decidedAt' => $s['decidedAt'], 'deadlineAt' => $win['until'],
            'daysLeft' => max(0, (int) ceil($left / 86400)), 'workId' => $s['workId'], 'partNo' => $s['partNo'],
            'filed' => $a ? ['grounds' => $a->grounds, 'extra' => $a->extra, 'submittedAt' => Clock::parse($a->submitted_at),
                'resultStatus' => in_array($a->status, ['submitted', 'under_review'], true) ? null : $a->status,
                'resultNote' => $a->decision_note] : null];
    }

    public function file(string $me, string $id, string $grounds, ?string $extra): void
    {
        $s = $this->subject($me, $id);
        $grounds = trim($grounds);
        $extra = trim((string) $extra);
        $f = [];
        if (mb_strlen($grounds) < self::MIN || mb_strlen($grounds) > 4000) {
            $f['grounds'] = t('api.appeal.groundsField', ['min' => self::MIN]);
        }
        if (mb_strlen($extra) > 4000) {
            $f['extra'] = t('api.appeal.extraField');
        }
        if ($f) {
            throw ApiError::make(422, 'validation', t('api.appeal.formInvalid'), $f);
        }
        if (! $s['appealable']) {
            throw ApiError::make(409, 'not_appealable', t('api.appeal.notAppealable'));
        }
        $win = AppealWindow::of($s['seasonId'], $s['decidedAt']);
        if ($win['until'] <= Clock::now()) {
            throw ApiError::make(409, 'appeal_closed', t('api.appeal.closed'));
        }
        try {
            DB::transaction(function () use ($me, $s, $grounds, $extra, $win) {
                $appealId = Secrets::uuid();
                DB::table('appeals')->insert(['id' => $appealId, 'appellant_account_id' => $me, 'subject_type' => $s['type'], 'subject_id' => $s['id'],
                    'grounds' => $grounds, 'extra' => $extra === '' ? null : $extra, 'deadline_at' => Clock::db($win['until']),
                    'original_decider_id' => $s['deciderId'], 'submitted_at' => Clock::db()]);
                // Kurul kararına itiraz kurula döner; ilk kararı vermemiş editör kalmadıysa da kurula gider.
                // Sonuç itirazını koordinatör K-10'da inceler; yayın paneline ve kurula gitmez.
                if ($s['type'] === 'work_result') {
                    return;
                }
                $editors = $s['byBoard'] ? 0 : DB::table('staff_roles')->where('role', 'editor')->whereNull('revoked_at')
                    ->where(fn ($q) => $q->whereNull('valid_until')->orWhere('valid_until', '>', Clock::db()))
                    ->where('account_id', '!=', $s['deciderId'] ?? $me)->where('account_id', '!=', $me)->distinct()->count('account_id');
                if ($editors === 0) {
                    DB::table('board_cases')->insert(['id' => Secrets::uuid(), 'submission_id' => null, 'subject_type' => 'appeal',
                        'subject_id' => $appealId, 'reason' => 'appeal', 'is_urgent' => false, 'opened_by' => $me, 'opened_at' => Clock::db()]);
                    DB::table('appeals')->where('id', $appealId)->update(['status' => 'under_review']);
                }
            });
        } catch (UniqueConstraintViolationException) {
            throw ApiError::make(409, 'already_appealed', t('api.appeal.already'));
        }
    }

    public function withdraw(string $me, string $id): void
    {
        $s = $this->subject($me, $id);
        DB::transaction(function () use ($me, $s) {
            $a = DB::table('appeals')->where('subject_type', $s['type'])->where('subject_id', $s['id'])->where('appellant_account_id', $me)
                ->lockForUpdate()->first(['id', 'status']);
            if (! $a || ! in_array($a->status, ['submitted', 'under_review'], true)) {
                throw ApiError::make(409, 'not_open', t('api.appeal.nothingToWithdraw'));
            }
            $note = t('api.appeal.withdrawnNote');
            DB::table('appeals')->where('id', $a->id)->update(['status' => 'withdrawn', 'decided_at' => Clock::db(), 'decision_note' => $note]);
            DB::table('board_cases')->where('subject_type', 'appeal')->where('subject_id', $a->id)->where('status', 'open')
                ->update(['status' => 'decided', 'decided_at' => Clock::db(), 'outcome_note' => $note]);
        });
    }
}
