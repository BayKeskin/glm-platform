<?php

namespace App\Modules\Works;

use App\Support\Clock;
use Illuminate\Support\Facades\DB;

/**
 * Eser durumu değişikliği. PostgreSQL'deki works_original_removal tetikleyicisinin karşılığı: MySQL tetikleyicisi
 * aynı tabloyu güncelleyemediği için asıl eser kaldırılınca çevirilerin kaldırılması burada yapılır.
 * Eser durumunu değiştiren her kod bu sınıfı kullanır (doğrudan UPDATE works SET status yazılmaz).
 */
final class WorkStatus
{
    public const REMOVED_STATES = ['removed', 'withdrawn', 'disqualified'];

    public static function set(string $workId, string $status, array $extra = []): void
    {
        DB::transaction(function () use ($workId, $status, $extra) {
            $old = DB::table('works')->where('id', $workId)->lockForUpdate()->first(['status', 'original_work_id']);
            if (! $old) {
                return;
            }
            DB::table('works')->where('id', $workId)->update(['status' => $status, ...$extra]);
            if ($old->original_work_id === null && $old->status !== $status && in_array($status, self::REMOVED_STATES, true)) {
                self::cascadeOriginalRemoval($workId);
            }
        });
    }

    /** Asıl eser kaldırılınca çeviri eserleri kaldırılır, etkin çeviri üstlenmeleri kapanır (G1). */
    public static function cascadeOriginalRemoval(string $originalWorkId): void
    {
        DB::table('works')->where('original_work_id', $originalWorkId)
            ->whereNotIn('status', ['removed', 'withdrawn'])->update(['status' => 'removed']);
        DB::table('translation_claims')->where('original_work_id', $originalWorkId)->where('status', 'active')
            ->update(['status' => 'revoked', 'ended_at' => Clock::db()]);
    }
}
