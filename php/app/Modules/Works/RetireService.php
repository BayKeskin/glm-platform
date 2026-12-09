<?php

namespace App\Modules\Works;

use App\Modules\Identity\AuthService;
use App\Modules\Notify\NotifyService;
use App\Support\ApiError;
use App\Support\Clock;
use App\Support\Secrets;
use Illuminate\Support\Facades\DB;

/**
 * S-15 eseri geri çekme (retire.service.ts, B8). Geri alınamaz: eser okumadan ve listelerden kalkar, bekleyen
 * gönderimler iptal olur, oylar ve yorumlar okur görünümünden düşer (silinmez). Yarışma bittikten sonra eser hemen
 * kalkmaz; kaldırma talebi olarak veri sorumlusuna gider. Onay: eser adı ve şifre; şifre girişteki bekleme kuralıyla denetlenir.
 */
class RetireService
{
    public const GONE = ['withdrawn', 'removed', 'disqualified'];

    public const OPEN_SUBMISSIONS = ['queued_screening', 'screening', 'queued_review', 'in_review', 'at_board'];

    public function __construct(private readonly WorksBase $base, private readonly AuthService $auth, private readonly NotifyService $notify) {}

    private function ctx(object $w): array
    {
        $status = $w->season_id ? DB::table('seasons')->where('id', $w->season_id)->value('status') : null;

        return ['judging' => $status === 'judging', 'requestOnly' => in_array($status, ['results', 'archived'], true),
            'awarded' => DB::table('awards')->where('work_id', $w->id)->whereNull('revoked_at')->exists()];
    }

    public function context(string $me, string $workId): array
    {
        $w = $this->base->ownWork($me, $workId);

        return ['workId' => $workId, 'title' => $w->title, ...$this->ctx($w), 'alreadyGone' => in_array($w->status, self::GONE, true)];
    }

    /** @return array{mode:'withdrawn'|'requested'} */
    public function retire(string $me, string $workId, ?string $reason, string $titleConfirm, string $password): array
    {
        $w = $this->base->ownWork($me, $workId);
        if (in_array($w->status, self::GONE, true)) {
            throw ApiError::make(409, 'already_gone', t('api.retire.alreadyGone'));
        }
        $reason = trim((string) $reason);
        if (mb_strlen($reason) > 1000) {
            throw ApiError::make(422, 'validation', t('api.retire.reasonTooLong'), ['reason' => t('api.retire.reasonTooLong')]);
        }
        $reason = $reason === '' ? null : $reason;
        if (trim($titleConfirm) !== trim($w->title)) {
            throw ApiError::make(422, 'title_mismatch', t('api.retire.titleMismatch'), ['titleConfirm' => t('api.retire.titleField')]);
        }
        $hash = DB::table('accounts')->where('id', $me)->value('password_hash');
        $attempt = $this->auth->beginAttempt(Secrets::sha256("password:{$me}"));
        if ($password === '' || ! Secrets::verifyPassword($password, $hash)) {
            throw ApiError::make(422, 'bad_credentials', t('api.data.badPassword'), ['password' => t('api.data.badPasswordField')]);
        }
        $this->auth->settleAttempt($attempt);
        if ($this->ctx($w)['requestOnly']) {
            return $this->request($me, $w, $reason);
        }
        DB::transaction(function () use ($me, $workId, $reason) {
            if (in_array(DB::table('works')->where('id', $workId)->lockForUpdate()->value('status'), self::GONE, true)) {
                throw ApiError::make(409, 'already_gone', t('api.retire.alreadyGone'));
            }
            $now = Clock::db();
            DB::table('works')->where('id', $workId)->update(['status' => 'withdrawn', 'withdrawn_at' => $now, 'withdraw_reason' => $reason]);
            // Bekleyen gönderimler iptal; zamanlanmış ve taslak bölümler taslağa döner
            $ids = DB::table('submissions as s')->join('work_parts as p', 'p.id', '=', 's.part_id')->where('p.work_id', $workId)
                ->whereIn('s.status', self::OPEN_SUBMISSIONS)->pluck('s.id')->all();
            if ($ids) {
                DB::table('submissions')->whereIn('id', $ids)->update(['status' => 'cancelled']);
                DB::table('board_cases')->whereIn('submission_id', $ids)->where('status', 'open')
                    ->update(['status' => 'decided', 'decided_at' => $now, 'outcome_note' => t('api.retire.boardNote')]);
            }
            DB::table('work_parts')->where('work_id', $workId)->whereIn('status', ['scheduled', 'submitted', 'screening', 'in_review', 'at_board'])
                ->update(['status' => 'draft', 'scheduled_for' => null]);
            DB::table('audit_log')->insert(['actor_account_id' => $me, 'actor_role' => 'author', 'action' => 'work.withdraw', 'subject_type' => 'work',
                'subject_id' => $workId, 'reason' => $reason, 'created_at' => $now]);
        });
        $this->notify->closeFollows($workId, $w->title, 'withdrawn');

        return ['mode' => 'withdrawn'];
    }

    /** Yarışma bittikten sonra: eser listede kalır, talep veri sorumlusuna gider (B8). */
    private function request(string $me, object $w, ?string $reason): array
    {
        DB::transaction(function () use ($me, $w, $reason) {
            DB::table('accounts')->where('id', $me)->lockForUpdate()->value('id');
            if (DB::table('data_requests')->where('account_id', $me)->where('work_id', $w->id)->where('kind', 'work_removal')
                ->whereIn('status', ['open', 'in_progress'])->exists()) {
                throw ApiError::make(409, 'conflict', t('api.retire.requestExists'));
            }
            DB::table('data_requests')->insert(['id' => Secrets::uuid(), 'account_id' => $me, 'kind' => 'work_removal', 'work_id' => $w->id,
                'detail' => $reason, 'requested_at' => Clock::db(), 'due_at' => Clock::db(Clock::now()->modify('+30 days'))]);
        });

        return ['mode' => 'requested'];
    }
}
