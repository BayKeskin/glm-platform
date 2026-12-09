<?php

namespace App\Modules\Works;

use App\Modules\Ai\CommentScreener;
use App\Modules\Notify\NotifyService;
use App\Modules\Reader\ReaderBase;
use App\Support\ApiError;
use App\Support\Clock;
use App\Support\Secrets;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * S-10 yazarın yorum ekranı (author-comments.service.ts, B12). Yazar yalnızca kendi eserinin yayımlanmış yorumlarını
 * görür ve yanıtlar; yorum silemez. Yanıt da yorum gibi denetlenir (değişmez kural 1, C9): beklemede girer, ön tarama
 * yeşil ve iki taraf yetişkinse yayımlanır; aksi hâlde moderatör onayına (Y-07) düşer. "Yorumcunun yorumlarını gizle"
 * yalnızca yazarın kendi görünümünü süzer, yorum okura görünmeye devam eder.
 */
class AuthorCommentsService
{
    public const REPLY_MAX = 500;

    public function __construct(private readonly WorksBase $base, private readonly NotifyService $notify) {}

    public function list(string $accountId, ?string $workId = null): array
    {
        $works = DB::table('works')->where('author_account_id', $accountId)->whereIn('status', ['active', 'completed', 'incomplete'])
            ->orderByDesc('created_at')->get(['id', 'title']);
        if ($workId !== null) {
            if (! Secrets::isUuid($workId)) {
                throw ApiError::notFound();
            }
            $this->base->ownWork($accountId, $workId);
        }
        $chosen = $workId ?? $works->first()?->id;
        $empty = ['works' => $works->map(fn ($w) => ['workId' => $w->id, 'title' => $w->title])->all(), 'workId' => $chosen,
            'unanswered' => 0, 'parts' => []];
        if (! $chosen) {
            return $empty;
        }
        $rows = DB::table('comments as c')->join('work_parts as p', 'p.id', '=', 'c.part_id')->join('profiles as pr', 'pr.account_id', '=', 'c.author_account_id')
            ->where('p.work_id', $chosen)->whereNull('c.parent_comment_id')->where('c.status', 'published')
            ->whereNotExists(fn ($q) => $q->from('author_hidden_commenters as h')->whereColumn('h.commenter_account_id', 'c.author_account_id')
                ->where('h.author_account_id', $accountId))
            ->orderBy('p.part_no')->orderByDesc('c.created_at')
            ->get(['c.id', 'c.liked_aspect', 'c.improvable_aspect', 'c.created_at', 'p.part_no', 'p.title as part_title', 'pr.pen_name']);
        $replies = $rows->isEmpty() ? collect() : DB::table('comments')->whereIn('parent_comment_id', $rows->pluck('id')->all())
            ->where('author_account_id', $accountId)->get(['parent_comment_id', 'reply_body', 'status'])->keyBy('parent_comment_id');
        $parts = [];
        $unanswered = 0;
        foreach ($rows as $r) {
            $rep = $replies[$r->id] ?? null;
            if (! $rep) {
                $unanswered++;
            }
            $parts[$r->part_no] ??= ['partNo' => (int) $r->part_no, 'title' => $r->part_title, 'comments' => []];
            $parts[$r->part_no]['comments'][] = ['id' => $r->id, 'likedAspect' => $r->liked_aspect, 'improvableAspect' => $r->improvable_aspect,
                'commenter' => $r->pen_name, 'createdAt' => Clock::parse($r->created_at),
                'reply' => $rep ? ['body' => $rep->reply_body ?? '', 'status' => in_array($rep->status, ['published', 'pending'], true) ? $rep->status : 'rejected'] : null];
        }

        return [...$empty, 'unanswered' => $unanswered, 'parts' => array_values($parts)];
    }

    /** Yazarın kendi eserindeki, yayımlanmış ve ilk düzey bir yorum; değilse 404. */
    private function mine(string $accountId, string $commentId): object
    {
        $c = Secrets::isUuid($commentId) ? DB::table('comments as c')->join('work_parts as p', 'p.id', '=', 'c.part_id')
            ->join('works as w', 'w.id', '=', 'p.work_id')->where('c.id', $commentId)->whereNull('c.parent_comment_id')
            ->where('c.status', 'published')->where('w.author_account_id', $accountId)
            ->first(['c.id', 'c.part_id', 'c.author_account_id as commenter', 'p.part_no', 'p.work_id', 'w.title']) : null;

        return $c ?? throw ApiError::notFound();
    }

    public function reply(string $accountId, string $commentId, string $body): void
    {
        $c = $this->mine($accountId, $commentId);
        $body = trim($body);
        if ($body === '' || mb_strlen($body) > self::REPLY_MAX) {
            throw ApiError::make(422, 'validation', t('api.authorComments.bodyInvalid', ['max' => self::REPLY_MAX]),
                ['body' => t('api.authorComments.bodyField', ['max' => self::REPLY_MAX])]);
        }
        if (DB::table('comments')->where('parent_comment_id', $commentId)->exists()) {
            throw ApiError::make(409, 'already_replied', t('api.authorComments.already'));
        }
        $me = $this->base->author($accountId);
        $otherBirth = (string) DB::table('accounts')->where('id', $c->commenter)->value('birth_date');
        // Askıdaki ya da yorum hakkı kaldırılmış hesap yanıt da yazamaz.
        $now = Clock::db();
        $ban = DB::table('sanctions')->where('account_id', $accountId)->whereIn('kind', ['comment_ban', 'suspension'])->whereNull('lifted_at')
            ->where('starts_at', '<=', $now)->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $now))->exists();
        // Veli yorum yazmayı kapattıysa (V-02) çocuk kendi eserindeki yoruma da yanıt yazamaz.
        if (DB::table('notification_settings')->where('account_id', $accountId)->where('comments_allowed', false)->exists()) {
            throw ApiError::make(403, 'guardian_off', t('api.authorComments.guardianOff'));
        }
        if ($me['status'] !== 'active' || $ban) {
            throw ApiError::make(403, 'reply_closed', t('api.authorComments.closed'));
        }
        $premoderated = $me['age'] < 18 || ReaderBase::age($otherBirth) < 18;
        $id = Secrets::uuid();
        try {
            DB::table('comments')->insert(['id' => $id, 'part_id' => $c->part_id, 'author_account_id' => $accountId, 'parent_comment_id' => $commentId,
                'reply_body' => $body, 'status' => 'pending', 'premoderated' => $premoderated, 'screening_flag' => 'unscanned',
                'created_at' => Clock::db()]);
        } catch (UniqueConstraintViolationException) {
            throw ApiError::make(409, 'already_replied', t('api.authorComments.already'));
        }
        // Ön tarama hata verirse yanıt beklemede kalır; yazma işlemi başarısız sayılmaz.
        try {
            app(CommentScreener::class)->screen($id, t('api.authorComments.screenReply', ['text' => $body]), $premoderated);
        } catch (\Throwable $e) {
            report($e);
        }
        if (DB::table('comments')->where('id', $id)->value('status') === 'published') {
            $this->notify->notifyDecision($c->commenter, 'comment_reply',
                ['workId' => $c->work_id, 'partNo' => (int) $c->part_no, 'workTitle' => $c->title, 'outcome' => 'reply'], "reply:{$commentId}");
        }
    }

    public function hideCommenter(string $accountId, string $commentId): void
    {
        $c = $this->mine($accountId, $commentId);
        DB::table('author_hidden_commenters')->insertOrIgnore(['author_account_id' => $accountId, 'commenter_account_id' => $c->commenter]);
    }
}
