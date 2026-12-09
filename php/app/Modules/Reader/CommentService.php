<?php

namespace App\Modules\Reader;

use App\Modules\Ai\CommentScreener;
use App\Support\ApiError;
use App\Support\Clock;
use App\Support\Secrets;
use Illuminate\Support\Facades\DB;

/**
 * D4 yorum yazma, O-08 yorum listesi (comment.service.ts). Hiçbir yorum denetimsiz yayımlanmaz: önce beklemede
 * girer; ön tarama (C9, yapay zekâ geçidi P4) yeşil verirse ve iki taraf yetişkinse yayımlar, aksi hâlde moderatör
 * kuyruğuna (Y-07) düşer. Ön tarama bağlanana dek hepsi bekler.
 */
class CommentService
{
    public const MAX = 500;

    public function __construct(private readonly ReaderBase $base) {}

    private function ban(string $viewerId): ?object
    {
        $now = Clock::db();

        return DB::table('sanctions')->where('account_id', $viewerId)->where('kind', 'comment_ban')->whereNull('lifted_at')
            ->where('starts_at', '<=', $now)->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $now))
            ->orderByDesc('ends_at')->first(['ends_at']);
    }

    /** @return array{gate:string, bannedUntil:?string} */
    private function gate(object $ctx, ?string $viewerId): array
    {
        $done = fn (string $gate, ?string $until = null) => ['gate' => $gate, 'bannedUntil' => $until];
        if ($ctx->section === 'little_pens') {
            return $done('not_available');
        }
        if (! $viewerId) {
            return $done('guest');
        }
        if ($ctx->author_account_id === $viewerId || $this->base->isContributor($ctx->work_id, $viewerId)) {
            return $done('own_work');
        }
        $facts = $this->base->viewerFacts($viewerId, $ctx->season_id);
        if (! $facts) {
            return $done('guest');
        }
        if ($facts['suspended']) {
            return $done('suspended');
        }
        if ($facts['isJudge'] && ! $ctx->is_noncompeting) {
            return $done('judge');
        }
        if (! $facts['commentsAllowed']) {
            return $done('guardian_off');
        }
        if ($ban = $this->ban($viewerId)) {
            return $done('banned', ReaderBase::toDate($ban->ends_at));
        }
        $verified = DB::table('reading_progress')->where('account_id', $viewerId)->where('part_id', $ctx->part_id)
            ->where('verified_read', true)->exists();

        return $done($verified ? 'open' : 'needs_read');
    }

    public function list(string $partId, ?string $viewerId): array
    {
        $ctx = $this->base->partContext($partId);
        $this->base->requireLevel($ctx->level_code, $viewerId);
        $blocked = $viewerId ? DB::table('account_blocks')->where('blocker_account_id', $viewerId)->pluck('blocked_account_id')->flip()->all() : [];

        $rows = DB::table('comments as c')->join('reader_profiles as p', 'p.account_id', '=', 'c.author_account_id')
            ->where('c.part_id', $partId)->whereNull('c.parent_comment_id')
            ->where(fn ($q) => $viewerId
                ? $q->where('c.status', 'published')->orWhere(fn ($q) => $q->where('c.author_account_id', $viewerId)->whereIn('c.status', ['pending', 'rejected']))
                : $q->where('c.status', 'published'))
            ->orderByDesc('c.created_at')->limit(200)
            ->get(['c.id', 'c.author_account_id', 'c.liked_aspect', 'c.improvable_aspect', 'c.status', 'c.moderation_reason', 'c.created_at', 'p.pen_name'])
            ->filter(fn ($r) => $r->author_account_id === $viewerId || ! isset($blocked[$r->author_account_id]))->values();

        $replies = $rows->isEmpty() ? collect() : DB::table('comments as c')->join('reader_profiles as p', 'p.account_id', '=', 'c.author_account_id')
            ->whereIn('c.parent_comment_id', $rows->pluck('id'))->where('c.status', 'published')
            ->get(['c.parent_comment_id', 'c.reply_body', 'c.created_at', 'p.pen_name'])->keyBy('parent_comment_id');

        $items = $rows->map(function ($r) use ($viewerId, $replies) {
            $reply = $replies[$r->id] ?? null;

            return [
                'id' => $r->id, 'penName' => $r->pen_name, 'createdAt' => ReaderBase::toDate($r->created_at),
                'liked' => $r->liked_aspect, 'improvable' => $r->improvable_aspect, 'mine' => $r->author_account_id === $viewerId,
                'status' => $r->status, 'reason' => $r->status === 'rejected' ? $r->moderation_reason : null,
                'reply' => $reply ? ['penName' => $reply->pen_name, 'body' => $reply->reply_body ?? '', 'createdAt' => ReaderBase::toDate($reply->created_at)] : null,
            ];
        })->all();

        $g = $this->gate($ctx, $viewerId);
        $authorAge = $this->base->viewerAge($ctx->author_account_id);

        return [
            'items' => $items, 'gate' => $g['gate'], 'bannedUntil' => $g['bannedUntil'],
            'childWork' => ($authorAge !== null && $authorAge < 18) || ReaderBase::isChildLevel($ctx->level_code),
            'maxChars' => self::MAX,
        ];
    }

    public function write(string $partId, string $viewerId, ?string $liked, ?string $improvable): void
    {
        $ctx = $this->base->partContext($partId);
        $this->base->requireLevel($ctx->level_code, $viewerId);
        $g = $this->gate($ctx, $viewerId);
        if ($g['gate'] !== 'open') {
            throw ApiError::make(403, 'comment_closed', t('api.comment.gate_'.$g['gate']));
        }
        $liked = self::clean($liked);
        $improvable = self::clean($improvable);
        if ($liked === null && $improvable === null) {
            throw ApiError::make(400, 'validation', t('api.comment.empty'), ['liked' => t('api.comment.emptyField')]);
        }
        foreach (['liked' => $liked, 'improvable' => $improvable] as $k => $v) {
            if ($v !== null && mb_strlen($v) > self::MAX) {
                throw ApiError::make(400, 'validation', t('api.comment.tooLong', ['max' => self::MAX]), [$k => t('api.comment.tooLongField', ['max' => self::MAX])]);
            }
        }
        $premoderated = ($this->base->viewerAge($viewerId) ?? 18) < 18 || ($this->base->viewerAge($ctx->author_account_id) ?? 18) < 18;
        $values = [
            'liked_aspect' => $liked, 'improvable_aspect' => $improvable,
            'status' => 'pending', 'premoderated' => $premoderated, 'screening_flag' => 'unscanned',
            'moderated_by' => null, 'moderated_at' => null, 'moderation_reason' => null,
        ];
        $prev = DB::table('comments')->where('part_id', $partId)->where('author_account_id', $viewerId)
            ->whereNull('parent_comment_id')->where('status', '!=', 'removed')->first(['id']);
        if ($prev) {
            // Düzenleme yeniden denetlenir; sürüm artar: önceki metin için süren tarama ya da karar bu metne uygulanmaz.
            DB::table('comments')->where('id', $prev->id)->update([...$values, 'version' => DB::raw('version + 1')]);
            $id = $prev->id;
            $version = (int) DB::table('comments')->where('id', $id)->value('version');
        } else {
            $id = Secrets::uuid();
            $version = 1;
            DB::table('comments')->insert(['id' => $id, 'part_id' => $partId, 'author_account_id' => $viewerId,
                'created_at' => Clock::db(), ...$values]);
        }
        // Ön tarama (C9) hata verirse yorum beklemede kalır; yazma işlemi başarısız sayılmaz.
        try {
            app(CommentScreener::class)->screen($id, implode("\n", array_filter([
                $liked !== null ? t('api.comment.screenLiked', ['text' => $liked]) : null,
                $improvable !== null ? t('api.comment.screenImprovable', ['text' => $improvable]) : null,
            ])), $premoderated, $version, (int) $this->base->rules()['commentScreensPerHour']);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function remove(string $partId, string $viewerId): void
    {
        DB::table('comments')->where('part_id', $partId)->where('author_account_id', $viewerId)
            ->whereNull('parent_comment_id')->where('status', '!=', 'removed')->update(['status' => 'removed']);
    }

    private static function clean(?string $s): ?string
    {
        $s = trim((string) $s);

        return $s === '' ? null : $s;
    }
}
