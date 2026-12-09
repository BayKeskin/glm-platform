<?php

namespace App\Modules\Protection;

use App\Mail\Mailer;
use App\Modules\Admin\AdminBase;
use App\Modules\Admin\Check;
use App\Modules\Notify\NotifyService;
use App\Modules\Review\ContentActions;
use App\Support\ApiError;
use App\Support\Clock;
use App\Support\Secrets;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** K-13 (telif tarafı, copyright.service.ts): üçüncü kişi şikâyeti, yazarın açıklaması, karar ve kurula aktarma (F7, C7). */
class CopyrightService
{
    public function __construct(private readonly DataRequestsService $data, private readonly ContentActions $actions,
        private readonly NotifyService $notify, private readonly Mailer $mailer) {}

    public function list(): array
    {
        $rows = DB::table('copyright_claims as c')->join('works as w', 'w.id', '=', 'c.work_id')->join('profiles as p', 'p.account_id', '=', 'w.author_account_id')
            ->orderBy('c.created_at')->limit(200)
            ->get(['c.id', 'c.claimant_name', 'c.claimant_email', 'c.work_id', 'c.original_ref', 'c.detail', 'c.status', 'c.created_at',
                'c.explanation_requested_at', 'c.author_explanation', 'c.decision_note', 'c.board_case_id', 'c.claimant_notified_at',
                'w.title', 'w.status as work_status', 'p.pen_name']);
        $done = fn ($s) => (int) in_array($s, ['upheld', 'rejected'], true);

        return $rows->map(fn ($r) => ['id' => $r->id, 'claimantName' => $r->claimant_name, 'claimantEmail' => $r->claimant_email, 'workId' => $r->work_id,
            'workTitle' => $r->title, 'workStatus' => $r->work_status, 'authorPenName' => $r->pen_name, 'originalRef' => $r->original_ref,
            'detail' => $r->detail, 'status' => $r->status, 'createdAt' => Clock::parse($r->created_at),
            'explanationRequestedAt' => Clock::parse($r->explanation_requested_at), 'authorExplanation' => $r->author_explanation,
            'decisionNote' => $r->decision_note, 'boardCaseId' => $r->board_case_id, 'claimantNotified' => $r->claimant_notified_at !== null])
            ->sortBy(fn ($x) => $done($x['status']))->values()->all();
    }

    private function open(string $id, bool $lock = false): object
    {
        $q = DB::table('copyright_claims as c')->join('works as w', 'w.id', '=', 'c.work_id')->join('accounts as a', 'a.id', '=', 'w.author_account_id')
            ->where('c.id', AdminBase::uuid($id));
        $c = ($lock ? $q->lockForUpdate() : $q)->first(['c.id', 'c.status', 'c.work_id', 'c.claimant_email', 'c.explanation_requested_at', 'c.board_case_id',
            'w.title', 'w.status as work_status', 'a.email as author_email']) ?? throw ApiError::make(404, 'not_found', t('api.protection.claimMissing'));
        if (in_array($c->status, ['upheld', 'rejected'], true)) {
            throw ApiError::make(409, 'claim_closed', t('api.protection.claimClosed'));
        }

        return $c;
    }

    /** E-posta sağlayıcısı bağlanana dek gönderim günlüğe düşer; başarısızlık işlemi durdurmaz. */
    private function mail(?string $to, string $subject, string $body): bool
    {
        if (! $to) {
            return false;
        }
        try {
            $this->mailer->send('email', $to, $subject, $body);

            return true;
        } catch (\Throwable $e) {
            Log::warning('E-posta gönderilemedi: '.$e->getMessage());

            return false;
        }
    }

    public function askAuthor(string $me, string $id): void
    {
        $role = $this->data->actor($me);
        $c = DB::transaction(function () use ($me, $role, $id) {
            $c = $this->open($id, true);
            DB::table('copyright_claims')->where('id', $c->id)->update(['status' => 'reviewing', 'explanation_requested_at' => Clock::db(), 'handled_by' => $me]);
            AdminBase::audit($me, $role, 'copyright.ask_author', 'copyright_claim', $c->id);

            return $c;
        });
        $this->mail($c->author_email, t('api.protection.mailAskSubject'), t('api.protection.mailAskBody', ['title' => $c->title]));
    }

    /** Gövde: text. */
    public function explanation(string $me, string $id, array $b): void
    {
        $role = $this->data->actor($me);
        $text = Check::text($b['text'] ?? null, 'text', 3, 2000);
        DB::transaction(function () use ($me, $role, $id, $text) {
            $c = $this->open($id, true);
            if (! $c->explanation_requested_at) {
                throw ApiError::make(409, 'ask_author_first', t('api.protection.askFirst'));
            }
            DB::table('copyright_claims')->where('id', $c->id)->update(['author_explanation' => $text]);
            AdminBase::audit($me, $role, 'copyright.explanation', 'copyright_claim', $c->id);
        });
    }

    /** Gövde: decision (upheld|rejected), note. */
    public function decide(string $me, string $id, array $b): void
    {
        $role = $this->data->actor($me);
        $decision = Check::enum($b['decision'] ?? null, 'decision', ['upheld', 'rejected']);
        $note = Check::text($b['note'] ?? null, 'note', 3, 2000);
        $now = Clock::db();
        $c = DB::transaction(function () use ($me, $role, $id, $decision, $note, $now) {
            $c = $this->open($id, true);
            if ($decision === 'upheld' && ! $c->explanation_requested_at) {
                throw ApiError::make(409, 'ask_author_first', t('api.protection.askBeforeRemove'));
            }
            if ($decision === 'upheld' && in_array($c->work_status, ['active', 'completed', 'incomplete'], true)) {
                $this->actions->removeWork($c->work_id, $note, $me);
            }
            DB::table('copyright_claims')->where('id', $c->id)->update(['status' => $decision, 'decided_at' => $now, 'handled_by' => $me, 'decision_note' => $note]);
            AdminBase::audit($me, $role, "copyright.{$decision}", 'copyright_claim', $c->id,
                ['old' => ['status' => $c->status], 'new' => ['status' => $decision, 'workId' => $c->work_id], 'reason' => $note]);

            return $c;
        });
        if ($decision === 'upheld') {
            $this->notify->closeFollows($c->work_id, $c->title, 'removed');
        }
        $sent = $this->mail($c->claimant_email, t('api.protection.mailDecidedSubject'),
            t($decision === 'upheld' ? 'api.protection.mailUpheld' : 'api.protection.mailRejected', ['note' => $note]));
        if ($sent) {
            DB::table('copyright_claims')->where('id', $c->id)->update(['claimant_notified_at' => $now]);
        }
    }

    /** İntihal şüphesi: kurul dosyası açılır. Karar kurulundur; yaptırım K-14'ten kurul kararıyla uygulanır. */
    public function forward(string $me, string $id, array $b): void
    {
        $role = $this->data->actor($me);
        $note = Check::text($b['note'] ?? null, 'note', 3, 2000);
        DB::transaction(function () use ($me, $role, $id, $note) {
            $c = $this->open($id, true);
            if ($c->board_case_id) {
                throw ApiError::make(409, 'already_escalated', t('api.protection.alreadyForwarded'));
            }
            $caseId = Secrets::uuid();
            try {
                DB::table('board_cases')->insert(['id' => $caseId, 'subject_type' => 'work', 'subject_id' => $c->work_id, 'reason' => 'other',
                    'is_urgent' => false, 'opened_by' => $me, 'opened_at' => Clock::db(), 'outcome_note' => $note]);
            } catch (UniqueConstraintViolationException) {
                throw ApiError::make(409, 'already_escalated', t('api.protection.openBoardCase'));
            }
            DB::table('copyright_claims')->where('id', $c->id)->update(['board_case_id' => $caseId, 'status' => 'reviewing', 'handled_by' => $me]);
            AdminBase::audit($me, $role, 'copyright.forward', 'copyright_claim', $c->id, ['new' => ['boardCaseId' => $caseId], 'reason' => $note]);
        });
    }
}
