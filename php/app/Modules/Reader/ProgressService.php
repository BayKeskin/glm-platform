<?php

namespace App\Modules\Reader;

use App\Support\Clock;
use Illuminate\Support\Facades\DB;

/**
 * D2 okuma doğrulaması (progress.service.ts). İstemci kaydırma derinliğini ve etkin süreyi bildirir; "gerçek okuma"
 * kararını yalnızca sunucu verir: yeterince ilerlenmiş ve bölüm uzunluğuna göre makul süre geçmiş olmalı.
 * Eşikler seasons.rules'tadır (EngagementRules).
 */
class ProgressService
{
    public function __construct(private readonly ReaderBase $base, private readonly BadgeService $badges) {}

    /** @return array{verified:bool, counted:bool} */
    public function record(string $partId, string $viewerId, int $scrollPct, int $activeSeconds): array
    {
        $ctx = $this->base->partContext($partId);
        $this->base->requireLevel($ctx->level_code, $viewerId);
        // Yazar ya da ortak yazar kendi eserini okursa sayılmaz.
        if ($ctx->author_account_id === $viewerId || $this->base->isContributor($ctx->work_id, $viewerId)) {
            return ['verified' => false, 'counted' => false];
        }
        $scrollPct = max(0, min(100, $scrollPct));
        $activeSeconds = max(0, min(3600, $activeSeconds));
        $rules = $this->base->rules();
        $tz = $this->base->season()?->timezone ?? 'Europe/Istanbul';
        $expected = ((int) $ctx->word_count / ReaderBase::WORDS_PER_MINUTE) * 60;
        $required = max($rules['readMinSeconds'], $expected * $rules['readMinTimeRatio']);

        $res = DB::transaction(function () use ($partId, $viewerId, $scrollPct, $activeSeconds, $rules, $required, $tz) {
            $prev = DB::table('reading_progress')->where('account_id', $viewerId)->where('part_id', $partId)->lockForUpdate()
                ->first(['max_scroll_pct', 'active_seconds', 'verified_read', 'updated_at']);
            $now = Clock::now();
            // İstemcinin bildirdiği süre, son bildirimden bu yana geçen gerçek süreyi aşamaz (sahte süre yok).
            $elapsed = $prev ? $now->getTimestamp() - Clock::parse($prev->updated_at)->getTimestamp() + 5 : 20;
            $delta = max(0, min($activeSeconds, (int) floor($elapsed)));
            $scroll = max((int) ($prev->max_scroll_pct ?? 0), $scrollPct);
            $seconds = (int) ($prev->active_seconds ?? 0) + $delta;
            $was = (bool) ($prev->verified_read ?? false);
            $verified = $was || ($scroll >= $rules['readMinScrollPct'] && $seconds >= $required);
            $newly = $verified && ! $was;
            $row = ['max_scroll_pct' => $scroll, 'active_seconds' => $seconds, 'verified_read' => $verified, 'updated_at' => Clock::db($now)];
            if ($newly) {
                $row['verified_at'] = Clock::db($now);
            }
            if ($prev) {
                DB::table('reading_progress')->where('account_id', $viewerId)->where('part_id', $partId)->update($row);
            } else {
                DB::table('reading_progress')->insert(['account_id' => $viewerId, 'part_id' => $partId, ...$row]);
            }
            if ($delta > 0 || $newly) {
                $day = ReaderBase::dayIn($tz, $now);
                DB::statement('INSERT INTO reader_daily_activity (account_id, activity_date, active_seconds, parts_read) VALUES (?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE active_seconds = active_seconds + ?, parts_read = parts_read + ?',
                    [$viewerId, $day, $delta, $newly ? 1 : 0, $delta, $newly ? 1 : 0]);
            }

            return ['verified' => $verified, 'delta' => $delta];
        });
        // Rozet (D7) işlemden sonra: sayılan gün eşiği geçtiyse basamak verilir.
        if ($res['delta'] > 0) {
            $this->badges->award($viewerId);
        }

        return ['verified' => $res['verified'], 'counted' => true];
    }
}
