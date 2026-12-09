<?php

namespace App\Modules\Review;

use App\Modules\Judging\AwardSync;
use App\Modules\Notify\NotifyService;
use App\Support\ApiError;
use App\Support\Clock;
use App\Support\Secrets;
use Illuminate\Support\Facades\DB;

/**
 * Yayındaki içeriğe uygulanan kaldırma işlemleri (content-actions.ts, C6, C7). Şikâyet kuyruğu (Y-08) ve kurul (Y-05)
 * aynı yolu kullanır. Kaldırma kayıt bırakır: bölüm `unpublished`, yorum `removed`, eser `removed`; hiçbir şey silinmez.
 * Bütün yöntemler çağıranın açtığı işlem içinde çalışır; bildirim işlem dışında `notifyRemoval` ile gider.
 */
class ContentActions
{
    public function __construct(private readonly NotifyService $notify) {}

    /**
     * Yayındaki bölümü kaldırır ya da düzeltmeye açar (`changes_requested`: yazar düzeltip yeniden gönderir).
     * Bölümü onaylayan karar ikinci incelemeye alınır (C6 kriz satırı).
     *
     * @return array{authorId:string, workId:string, workTitle:string, partNo:int}
     */
    public function unpublishPart(string $partId, string $reason, string $actorId, string $mode = 'unpublished'): array
    {
        $p = DB::table('work_parts as p')->join('works as w', 'w.id', '=', 'p.work_id')->where('p.id', $partId)->lockForUpdate()
            ->first(['p.id', 'p.part_no', 'p.status', 'p.published_revision_id', 'w.id as work_id', 'w.title', 'w.author_account_id']);
        if ($p?->status !== 'published') {
            throw ApiError::make(409, 'not_published', t('api.board.partNotPublished'));
        }
        DB::table('work_parts')->where('id', $partId)->update(['status' => $mode, 'unpublished_at' => Clock::db(), 'unpublish_reason' => $reason,
            ...($mode === 'changes_requested' ? ['published_revision_id' => null] : [])]);
        // Yayımlama kararı yeniden bakılsın
        if ($p->published_revision_id) {
            $d = DB::table('review_decisions as d')->join('submissions as s', 's.id', '=', 'd.submission_id')
                ->where('s.revision_id', $p->published_revision_id)->whereIn('d.outcome', ['publish', 'change_level'])
                ->orderByDesc('d.created_at')->value('d.id');
            if ($d) {
                DB::table('second_reviews')->insertOrIgnore(['id' => Secrets::uuid(), 'decision_id' => $d]);
            }
        }
        self::audit($actorId, $mode === 'unpublished' ? 'content.unpublish' : 'content.request_changes', 'part', $partId, $reason);

        return ['authorId' => $p->author_account_id, 'workId' => $p->work_id, 'workTitle' => $p->title, 'partNo' => (int) $p->part_no];
    }

    /** Kaldırma sonrası yazara bildirim (işlem dışında çağrılır). */
    public function notifyRemoval(array $r, string $kind, string $key): void
    {
        $this->notify->notifyDecision($r['authorId'], $kind,
            ['workId' => $r['workId'], 'partNo' => $r['partNo'], 'workTitle' => $r['workTitle'], 'outcome' => 'removed'], $key);
    }

    public function removeComment(string $commentId, string $reason, string $actorId): void
    {
        $n = DB::table('comments')->where('id', $commentId)->where('status', 'published')
            ->update(['status' => 'removed', 'moderated_by' => $actorId, 'moderated_at' => Clock::db(), 'moderation_reason' => $reason]);
        if (! $n) {
            throw ApiError::make(409, 'not_published', t('api.board.commentNotPublished'));
        }
        self::audit($actorId, 'comment.remove', 'comment', $commentId, $reason);
    }

    public function removeWork(string $workId, string $reason, string $actorId): void
    {
        $n = DB::table('works')->where('id', $workId)->whereIn('status', ['active', 'completed', 'incomplete'])->update(['status' => 'removed']);
        if (! $n) {
            throw ApiError::make(409, 'not_published', t('api.board.workNotPublished'));
        }
        self::audit($actorId, 'content.remove_work', 'work', $workId, $reason);
    }

    /** Yaptırım kaldırılırken eşlik eden geri yüklemeler (C7); yaptırımın kendisi çağıranda kapatılır. */
    public function restoreForSanction(object $s): void
    {
        if ($s->kind === 'suspension') {
            $other = DB::table('sanctions')->where('account_id', $s->account_id)->where('kind', 'suspension')->whereNull('lifted_at')->exists();
            // Velinin dondurduğu çocuk hesabı yaptırım kalkınca da askıda kalır (V-02).
            $frozen = DB::table('guardian_links')->where('child_account_id', $s->account_id)->where('status', 'approved')
                ->whereNotNull('frozen_at')->exists();
            if (! $other && ! $frozen) {
                DB::table('accounts')->where('id', $s->account_id)->where('status', 'suspended')->update(['status' => 'active']);
            }
        }
        if ($s->subject_type !== 'work' || ! $s->subject_id) {
            return;
        }
        if ($s->kind === 'disqualification') {
            DB::table('works')->where('id', $s->subject_id)->where('status', 'disqualified')
                ->update(['status' => DB::raw("(CASE WHEN completed_at IS NULL THEN 'active' ELSE 'completed' END)")]);
            // Çıkarma kalkınca ilan edilmiş kategorinin ödülleri yeniden türetilir (P6: AwardSync).
            $this->resyncAwards(DB::table('work_results as r')->join('category_results as c', 'c.category_id', '=', 'r.category_id')
                ->where('r.work_id', $s->subject_id)->whereNotNull('c.announced_at')->pluck('r.category_id')->all());
        }
        if ($s->kind === 'votes_invalidated') {
            DB::table('votes')->where('work_id', $s->subject_id)->where('status', 'invalid')->update(['status' => 'valid']);
        }
        if ($s->kind === 'award_revoked') {
            // Kurulca geri alınan ödül geri gelir; yerine yükselen ödül sıra yeniden türetilince kapanır (E6).
            $q = DB::table('awards')->where('work_id', $s->subject_id)->whereNotNull('revoked_at')
                ->where('revoke_reason', '!=', self::SUPERSEDED);
            $cats = (clone $q)->pluck('category_id')->filter()->all();
            $q->update(['revoked_at' => null, 'revoke_reason' => null]);
            $this->resyncAwards($cats);
        }
    }

    /** Ödülün yerine başkası yükseldiğinde yazılan gerekçe (award-sync.ts SUPERSEDED). */
    public const SUPERSEDED = 'superseded';

    /**
     * Kategorinin ödüllerini yeniden türetir (award-sync.ts); $announce ise yeni ödül hemen ilan edilir.
     *
     * @param  list<string>  $categoryIds
     */
    public function resyncAwards(array $categoryIds, bool $announce = true): void
    {
        // Ödül türetimi hakemlik ve sonuç diliminde (P6) bağlanır; o güne dek ilanlı kategori yoktur.
        if ($categoryIds && class_exists(AwardSync::class)) {
            foreach (array_unique($categoryIds) as $c) {
                app(AwardSync::class)->sync($c, $announce);
            }
        }
    }

    public static function audit(?string $actor, string $action, string $type, ?string $id, ?string $reason, string $role = 'editor', ?array $new = null): void
    {
        DB::table('audit_log')->insert(['actor_account_id' => $actor, 'actor_role' => $role, 'action' => $action, 'subject_type' => $type,
            'subject_id' => $id, 'reason' => $reason, 'new_data' => $new === null ? null : json_encode($new, JSON_UNESCAPED_UNICODE),
            'created_at' => Clock::db()]);
    }
}
