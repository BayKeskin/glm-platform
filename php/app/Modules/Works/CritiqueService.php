<?php

namespace App\Modules\Works;

use App\Modules\Notify\NotifyService;
use App\Support\ApiError;
use App\Support\Clock;
use App\Support\Secrets;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * S-18 eleştirmen masası (G4; critique.service.ts). Eleştirmen görevi olan kullanıcı tamamlanmış ve sonucu ilan edilmiş
 * bir eser hakkında yazar ve denetime gönderir. Çıkar çatışması beyan ettiği ya da kendi yazdığı eserde yazamaz. Eserin
 * yazarının yayımlanmış eleştiriye tek bir yanıt hakkı vardır.
 */
class CritiqueService
{
    public function __construct(private readonly NotifyService $notify) {}

    private function needCritic(string $accountId): void
    {
        $ok = DB::table('staff_roles as r')->join('accounts as a', 'a.id', '=', 'r.account_id')
            ->where('r.account_id', $accountId)->where('r.role', 'critic')->whereNull('r.revoked_at')->where('a.status', 'active')
            ->where(fn ($q) => $q->whereNull('r.valid_until')->orWhere('r.valid_until', '>', Clock::db()))->exists();
        if (! $ok) {
            throw ApiError::forbidden();
        }
    }

    /** Eser eleştirilebilir mi: tamamlanmış; sonucu ilan edilmiş ya da yarışma dışı; yazarı yetişkin, eleştirmen değil, çatışma yok. */
    private function eligible(Builder $q, string $accountId): Builder
    {
        $now = Clock::db();
        $adultBorn = Clock::now()->modify('-18 years')->format('Y-m-d');

        return $q->where('works.status', 'completed')->whereNull('works.original_work_id')->where('works.section', '<>', 'little_pens')
            // Çocuk hesabının eseri eleştirilmez (değişmez kural 4): yazar 18 yaşını doldurmuş olmalı.
            ->whereExists(fn ($e) => $e->from('accounts as au')->whereColumn('au.id', 'works.author_account_id')->where('au.birth_date', '<=', $adultBorn))
            ->where('works.author_account_id', '<>', $accountId)
            ->where(fn ($o) => $o->whereNull('works.category_id')->orWhereExists(fn ($e) => $e->from('category_results as r')
                ->whereColumn('r.category_id', 'works.category_id')->whereNotNull('r.announced_at')->where('r.announced_at', '<=', $now)))
            ->whereNotExists(fn ($e) => $e->from('conflict_declarations as c')->where('c.declarer_account_id', $accountId)
                ->whereColumn('c.subject_account_id', 'works.author_account_id')->where('c.reason', '<>', 'none'))
            ->whereNotExists(fn ($e) => $e->from('critiques as k')->whereColumn('k.work_id', 'works.id')
                ->where('k.critic_account_id', $accountId)->whereNotIn('k.status', ['rejected', 'removed']));
    }

    public function desk(string $accountId): array
    {
        $this->needCritic($accountId);
        $mine = DB::table('critiques as c')->join('works as w', 'w.id', '=', 'c.work_id')->where('c.critic_account_id', $accountId)
            ->orderByDesc('c.updated_at')->limit(100)
            ->get(['c.id', 'c.work_id', 'w.title as work_title', 'c.title', 'c.body', 'c.status', 'c.review_note', 'c.reply_body', 'c.updated_at']);
        $elig = $this->eligible(DB::table('works')->join('profiles as p', 'p.account_id', '=', 'works.author_account_id'), $accountId)
            ->orderByDesc('works.completed_at')->limit(100)->get(['works.id', 'works.title', 'p.pen_name']);

        return ['mine' => $mine->map(fn ($r) => ['id' => $r->id, 'workId' => $r->work_id, 'workTitle' => $r->work_title, 'title' => $r->title,
            'body' => $r->body, 'status' => $r->status, 'reviewNote' => $r->review_note, 'replyBody' => $r->reply_body, 'updatedAt' => $r->updated_at])->all(),
            'eligible' => $elig->map(fn ($w) => ['workId' => $w->id, 'title' => $w->title, 'penName' => $w->pen_name])->all()];
    }

    /** @param array{workId:string, title:string, body:string} $b */
    public function create(string $accountId, array $b): string
    {
        $this->needCritic($accountId);
        if (! $this->eligible(DB::table('works')->where('works.id', $b['workId']), $accountId)->exists()) {
            throw ApiError::make(409, 'not_eligible', t('api.critique.notEligible'));
        }
        $id = Secrets::uuid();
        $now = Clock::db();
        DB::table('critiques')->insert(['id' => $id, 'critic_account_id' => $accountId, 'work_id' => $b['workId'], 'title' => $b['title'],
            'body' => $b['body'], 'created_at' => $now, 'updated_at' => $now]);

        return $id;
    }

    private function mineRow(string $accountId, string $id): object
    {
        return DB::table('critiques')->where('id', $id)->where('critic_account_id', $accountId)->first() ?? throw ApiError::notFound();
    }

    public function edit(string $accountId, string $id, string $title, string $body): void
    {
        $this->needCritic($accountId);
        $c = $this->mineRow($accountId, $id);
        $n = DB::table('critiques')->where('id', $c->id)->whereIn('status', ['draft', 'rejected'])
            ->update(['title' => $title, 'body' => $body, 'status' => 'draft', 'review_note' => null, 'updated_at' => Clock::db()]);
        if (! $n) {
            throw ApiError::make(409, 'not_editable', t('api.critique.notEditable'));
        }
    }

    public function submit(string $accountId, string $id): void
    {
        $this->needCritic($accountId);
        $c = $this->mineRow($accountId, $id);
        $now = Clock::db();
        $n = DB::table('critiques')->where('id', $c->id)->where('status', 'draft')
            ->update(['status' => 'in_review', 'submitted_at' => $now, 'updated_at' => $now]);
        if (! $n) {
            throw ApiError::make(409, 'not_draft', t('api.critique.notDraft'));
        }
    }

    /** Eser yazarının tek yanıtı: yalnızca yayımlanmış eleştiriye ve bir kez. */
    public function reply(string $accountId, string $id, string $body): void
    {
        $c = DB::table('critiques as c')->join('works as w', 'w.id', '=', 'c.work_id')->where('c.id', $id)
            ->where('w.author_account_id', $accountId)->first(['c.id', 'c.status', 'c.critic_account_id', 'w.id as work_id', 'w.title']);
        if (! $c || $c->status !== 'published') {
            throw ApiError::notFound();
        }
        $n = DB::table('critiques')->where('id', $id)->whereNull('reply_body')->update(['reply_body' => $body, 'replied_at' => Clock::db()]);
        if (! $n) {
            throw ApiError::make(409, 'already_replied', t('api.critique.alreadyReplied'));
        }
        $this->notify->notifyDecision($c->critic_account_id, 'critique', ['workId' => $c->work_id, 'title' => $c->title, 'event' => 'replied'],
            "crit-reply-{$id}");
    }
}
