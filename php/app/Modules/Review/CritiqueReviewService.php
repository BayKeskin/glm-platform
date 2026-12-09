<?php

namespace App\Modules\Review;

use App\Modules\Notify\NotifyService;
use App\Support\ApiError;
use App\Support\Clock;
use Illuminate\Support\Facades\DB;

/**
 * Y-14 eleştiri denetimi (critique-review.service.ts). Editör ya da koordinatör denetimdeki eleştiriyi yayımlar ya da
 * gerekçeyle düzeltme ister; kendi yazdığı eleştiriye karar veremez (değişmez kural 1: denetimsiz yayın yok).
 */
class CritiqueReviewService
{
    public function __construct(private readonly ReviewBase $base, private readonly NotifyService $notify) {}

    public function queue(string $accountId): array
    {
        $this->base->need($accountId, 'editor', 'coordinator');
        $rows = DB::table('critiques as c')->join('works as w', 'w.id', '=', 'c.work_id')
            ->join('profiles as p', 'p.account_id', '=', 'c.critic_account_id')
            ->where('c.status', 'in_review')->where('c.critic_account_id', '<>', $accountId)->orderBy('c.submitted_at')->limit(100)
            ->get(['c.id', 'w.title as work_title', 'p.pen_name', 'c.title', 'c.body', 'c.submitted_at']);

        return ['items' => $rows->map(fn ($r) => ['id' => $r->id, 'workTitle' => $r->work_title, 'critic' => $r->pen_name,
            'title' => $r->title, 'body' => $r->body, 'submittedAt' => $r->submitted_at])->all()];
    }

    public function decide(string $accountId, string $id, string $decision, ?string $note): void
    {
        $this->base->need($accountId, 'editor', 'coordinator');
        if ($decision === 'reject' && ! $note) {
            throw ApiError::make(422, 'validation', t('api.critique.rejectNote'), ['note' => t('api.critique.rejectNoteField')]);
        }
        $c = DB::table('critiques as c')->join('works as w', 'w.id', '=', 'c.work_id')->where('c.id', $id)->where('c.status', 'in_review')
            ->first(['c.id', 'c.critic_account_id', 'w.id as work_id', 'w.title', 'w.author_account_id']);
        if (! $c || $c->critic_account_id === $accountId) {
            throw ApiError::notFound();
        }
        $now = Clock::db();
        $n = DB::table('critiques')->where('id', $id)->where('status', 'in_review')->update($decision === 'publish'
            ? ['status' => 'published', 'reviewed_by' => $accountId, 'published_at' => $now, 'review_note' => $note, 'updated_at' => $now]
            : ['status' => 'rejected', 'reviewed_by' => $accountId, 'review_note' => $note, 'updated_at' => $now]);
        if (! $n) {
            throw ApiError::make(409, 'already_decided', t('api.critique.alreadyDecided'));
        }
        $p = ['workId' => $c->work_id, 'title' => $c->title, 'event' => $decision === 'publish' ? 'published' : 'rejected'];
        $this->notify->notifyDecision($c->critic_account_id, 'critique', $p, "crit-{$id}-{$decision}");
        if ($decision === 'publish') {
            $this->notify->notifyDecision($c->author_account_id, 'critique', [...$p, 'event' => 'about_you'], "crit-{$id}-author");
        }
    }
}
