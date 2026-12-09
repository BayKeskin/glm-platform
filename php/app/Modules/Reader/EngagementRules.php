<?php

namespace App\Modules\Reader;

/**
 * Okur katılımı kuralları. Değerler seasons.rules içinden okunur (K-05 değiştirir); burada yalnızca anahtar
 * eksikse kullanılan varsayılanlar durur (değişmez kural 6).
 */
final class EngagementRules
{
    public const DEFAULTS = [
        'readMinScrollPct' => 90, 'readMinTimeRatio' => 0.35, 'readMinSeconds' => 10, 'voteChangeHours' => 24,
        'voteChildWeight' => 0.5, 'voteBurstCount' => 8, 'voteBurstMinutes' => 10, 'commentScreensPerHour' => 3,
        'reportsPerHour' => 20, 'badgeDayMinutes' => 10,
    ];

    private const KEYS = [
        'readMinScrollPct' => 'read_min_scroll_pct', 'readMinTimeRatio' => 'read_min_time_ratio',
        'readMinSeconds' => 'read_min_seconds', 'voteChangeHours' => 'vote_change_hours',
        'voteChildWeight' => 'vote_child_weight', 'voteBurstCount' => 'vote_burst_count',
        'voteBurstMinutes' => 'vote_burst_minutes', 'commentScreensPerHour' => 'comment_screens_per_hour',
        'reportsPerHour' => 'reports_per_hour', 'badgeDayMinutes' => 'badge_day_minutes',
    ];

    /** @return array<string, int|float> */
    public static function from(mixed $raw): array
    {
        $src = is_string($raw) ? (json_decode($raw, true) ?: []) : (array) ($raw ?? []);
        $out = self::DEFAULTS;
        foreach (self::KEYS as $k => $col) {
            $v = $src[$col] ?? null;
            if ((is_int($v) || is_float($v)) && is_finite($v) && $v >= 0) {
                $out[$k] = $v;
            }
        }

        return $out;
    }
}
