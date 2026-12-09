<?php

namespace App\Modules\Review;

use App\Modules\Notify\NotifyService;
use App\Modules\Reader\ReaderBase;
use App\Support\ApiError;
use App\Support\Clock;
use App\Support\Secrets;
use Illuminate\Support\Facades\DB;

/**
 * Y-07 yorum denetim kuyruğu (comment-moderation.service.ts, C9). Ön tarama yeşil ve iki taraf yetişkinse yorum zaten
 * yayımlanır; kuyruğa yalnızca sarı/kırmızı/taranmamış ve 18 yaş altı tarafı olan yorumlar (ve yanıtlar) düşer.
 * Moderatör ya da ortak havuzdan destek veren editör karar verir. Çocukla ilgili yorumlar üstte durur; ret gerekçesi
 * yorumcuya gösterilir.
 */
class CommentModerationService
{
    public const REJECT_REASONS = ['personal_attack', 'mockery', 'faith_questioning', 'personal_data', 'age_inappropriate', 'other'];

    public function __construct(private readonly ReviewBase $base, private readonly NotifyService $notify) {}

    private function staff(string $me): void
    {
        $this->base->need($me, 'comment_moderator', 'editor');
    }

    public function queue(string $me): array
    {
        $this->staff($me);
        $rules = $this->base->season()['rules'];
        $rows = DB::table('comments as c')->join('work_parts as p', 'p.id', '=', 'c.part_id')->join('works as w', 'w.id', '=', 'p.work_id')
            ->join('profiles as pr', 'pr.account_id', '=', 'c.author_account_id')->join('accounts as ca', 'ca.id', '=', 'c.author_account_id')
            ->join('accounts as wa', 'wa.id', '=', 'w.author_account_id')
            ->where('c.status', 'pending')
            // Kendi yorumu ve kendi eserine yazılan yorum moderatöre gösterilmez (karar da veremez)
            ->where('c.author_account_id', '!=', $me)->where('w.author_account_id', '!=', $me)
            ->orderBy('c.created_at')->limit(200)
            ->get(['c.id', 'c.parent_comment_id', 'c.liked_aspect', 'c.improvable_aspect', 'c.reply_body', 'c.screening_flag', 'c.created_at',
                'c.author_account_id', 'c.version', 'p.part_no', 'w.title', 'pr.pen_name', 'ca.birth_date as commenter_birth',
                'wa.birth_date as author_birth']);
        // Okurun kendi sildiği yorum ihlal sayılmaz; yalnızca moderatörün reddettiği ya da kaldırdığı
        $prior = $rows->isEmpty() ? collect() : DB::table('comments')->whereIn('author_account_id', $rows->pluck('author_account_id')->unique()->all())
            ->whereIn('status', ['rejected', 'removed'])->whereNotNull('moderated_by')->groupBy('author_account_id')
            ->selectRaw('author_account_id, COUNT(*) AS n')->pluck('n', 'author_account_id');
        $items = $rows->map(fn ($r) => ['commentId' => $r->id, 'kind' => $r->parent_comment_id ? 'reply' : 'comment',
            'likedAspect' => $r->liked_aspect, 'improvableAspect' => $r->improvable_aspect, 'replyBody' => $r->reply_body,
            'workTitle' => $r->title, 'partNo' => (int) $r->part_no, 'flag' => $r->screening_flag ?? 'unscanned', 'commenter' => $r->pen_name,
            'commenterMinor' => ReaderBase::age($r->commenter_birth) < 18, 'authorMinor' => ReaderBase::age($r->author_birth) < 18,
            'priorViolations' => (int) ($prior[$r->author_account_id] ?? 0), 'createdAt' => Clock::parse($r->created_at),
            'version' => (int) $r->version])
            // Çocukla ilgili olanlar üstte, kendi içinde en eski önce (sıralama kararlıdır)
            ->sortBy(fn ($i) => ($i['commenterMinor'] || $i['authorMinor']) ? 0 : 1)->values()->all();

        return ['size' => count($items), 'backlog' => count($items) >= $rules['commentQueueWarn'], 'items' => $items];
    }

    private function find(string $commentId): object
    {
        $c = Secrets::isUuid($commentId) ? DB::table('comments as c')->join('work_parts as p', 'p.id', '=', 'c.part_id')
            ->join('works as w', 'w.id', '=', 'p.work_id')->where('c.id', $commentId)
            ->first(['c.id', 'c.status', 'c.author_account_id', 'c.parent_comment_id', 'c.version', 'p.part_no', 'w.id as work_id', 'w.title',
                'w.author_account_id as work_author']) : null;

        return $c ?? throw ApiError::notFound();
    }

    /**
     * Çıkar çatışması: görevli kendi yorumuna, kendi eserine yazılan yoruma ya da çatışma beyan ettiği kişinin
     * (yorumcu ya da eser sahibi) yorumuna karar veremez, hak kaldıramaz.
     */
    private function findFor(string $me, string $commentId): object
    {
        $c = $this->find($commentId);
        if ($c->author_account_id === $me || $c->work_author === $me || DB::table('conflict_declarations')->where('declarer_account_id', $me)
            ->where('reason', '!=', 'none')->whereIn('subject_account_id', [$c->author_account_id, $c->work_author])->exists()) {
            throw ApiError::make(403, 'conflict_of_interest', t('api.moderation.conflict'));
        }

        return $c;
    }

    public function decide(string $me, string $commentId, string $decision, ?string $reason, int $version): void
    {
        $this->staff($me);
        if (! in_array($decision, ['publish', 'reject'], true)) {
            throw ApiError::make(422, 'validation', t('api.moderation.pickDecision'), ['decision' => t('api.moderation.pickDecision')]);
        }
        $reason = $reason === '' ? null : $reason;
        if ($decision === 'reject' && ! in_array($reason, self::REJECT_REASONS, true)) {
            throw ApiError::make(422, 'validation', t('api.moderation.reasonRequired'), ['reason' => t('api.moderation.reasonField')]);
        }
        $c = $this->findFor($me, $commentId);
        if ($c->status === 'pending' && (int) $c->version !== $version) {
            throw ApiError::make(409, 'comment_edited', t('api.moderation.edited'));
        }
        $ok = DB::transaction(function () use ($me, $commentId, $decision, $reason, $version) {
            $n = DB::table('comments')->where('id', $commentId)->where('status', 'pending')->where('version', $version)
                ->update(['status' => $decision === 'publish' ? 'published' : 'rejected', 'moderated_by' => $me, 'moderated_at' => Clock::db(),
                    'moderation_reason' => $decision === 'reject' ? $reason : null]);
            if (! $n) {
                return false;
            }
            ContentActions::audit($me, "comment.{$decision}", 'comment', $commentId, $decision === 'reject' ? $reason : null, 'comment_moderator');

            return true;
        });
        if (! $ok) {
            throw $this->find($commentId)->status === 'pending'
                ? ApiError::make(409, 'comment_edited', t('api.moderation.edited'))
                : ApiError::make(409, 'already_decided', t('api.moderation.alreadyDecided'));
        }
        // Yayımlanan yanıt, yorumu yazan okura bildirilir
        if ($decision === 'publish' && $c->parent_comment_id) {
            $parent = DB::table('comments')->where('id', $c->parent_comment_id)->value('author_account_id');
            if ($parent) {
                $this->notify->notifyDecision($parent, 'comment_reply',
                    ['workId' => $c->work_id, 'partNo' => (int) $c->part_no, 'workTitle' => $c->title, 'outcome' => 'reply'], "reply:{$c->parent_comment_id}");
            }
        }
    }

    /** Yorum hakkını kaldırır (C7: tekrarında süreli ya da süresiz). Yorumcu bu yorumun yazarıdır. `days` null: süresiz. */
    public function ban(string $me, string $commentId, ?int $days): void
    {
        $this->staff($me);
        if ($days !== null && ($days < 1 || $days > 3650)) {
            throw ApiError::make(422, 'validation', t('api.moderation.daysInvalid'), ['days' => t('api.moderation.daysField')]);
        }
        $c = $this->findFor($me, $commentId);
        DB::transaction(function () use ($me, $commentId, $days, $c) {
            DB::table('sanctions')->insert(['id' => Secrets::uuid(), 'account_id' => $c->author_account_id, 'kind' => 'comment_ban',
                'reason_code' => 'harmful_comment', 'subject_type' => 'comment', 'subject_id' => $commentId,
                'note_to_account' => $days === null ? t('api.moderation.banForever') : t('api.moderation.banDays', ['days' => $days]),
                'imposed_by' => $me, 'starts_at' => Clock::db(), 'ends_at' => $days === null ? null : Clock::db(Clock::now()->modify("+{$days} days"))]);
            ContentActions::audit($me, 'comment.ban', 'comment', $commentId,
                $days === null ? t('api.moderation.banForeverShort') : t('api.moderation.banDaysShort', ['days' => $days]), 'comment_moderator');
        });
    }

    public function safeguarding(string $me, string $commentId, array $b): void
    {
        $this->staff($me);
        $note = trim((string) ($b['note'] ?? ''));
        if (! in_array($b['concern'] ?? null, ['abuse', 'self_harm', 'bullying', 'grooming', 'other'], true)
            || ! in_array($b['severity'] ?? null, ['low', 'medium', 'high', 'urgent'], true) || mb_strlen($note) < 3 || mb_strlen($note) > 1000) {
            throw ApiError::make(422, 'validation', t('api.review.safeguardingInvalid'), ['note' => t('api.review.reasonField')]);
        }
        $c = $this->find($commentId);
        DB::table('safeguarding_cases')->insert(['id' => Secrets::uuid(), 'subject_account_id' => $c->author_account_id, 'source' => 'moderator',
            'source_ref_type' => 'comment', 'source_ref_id' => $commentId, 'concern' => $b['concern'], 'severity' => $b['severity'],
            'notes' => $note, 'opened_at' => Clock::db()]);
    }
}
