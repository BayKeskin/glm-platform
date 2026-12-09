<?php

namespace App\Modules\Review;

/**
 * Denetim kuralları (review/rules.ts). Süreler ve eşikler koda gömülmez: `seasons.rules` içinden okunur, anahtar yoksa
 * buradaki varsayılan kullanılır (docs/kararlar.md "Dilim 5").
 */
final class ReviewRules
{
    private const MAP = [
        'lockMinutes' => ['review_lock_minutes', 60], 'lockWarnMinutes' => ['review_lock_warn_minutes', 10],
        'similarityRed' => ['similarity_red', 0.5], 'similarityYellow' => ['similarity_yellow', 0.25],
        'aiLikelihoodYellow' => ['ai_likelihood_yellow', 0.7], 'nearDueHours' => ['review_near_due_hours', 4],
        'typoFixMaxChangePct' => ['typo_fix_max_change_pct', 3], 'rejectsToBoard' => ['rejects_to_board', 3],
        'changeRequestsToBoard' => ['change_requests_to_board', 3], 'metricsWaitingWarn' => ['metrics_waiting_warn', 50],
        'metricsTargetRateWarn' => ['metrics_target_rate_warn', 0.9], 'commentQueueWarn' => ['comment_queue_warn', 50],
        'reportPriorityCount' => ['report_priority_count', 5], 'reportAbuseDismissed' => ['report_abuse_dismissed', 3],
    ];

    /** @return array<string, int|float> */
    public static function from(mixed $raw): array
    {
        $r = is_string($raw) ? (json_decode($raw, true) ?: []) : (array) ($raw ?? []);
        $out = [];
        foreach (self::MAP as $k => [$key, $d]) {
            $v = $r[$key] ?? null;
            $out[$k] = (is_int($v) || is_float($v)) && $v >= 0 ? $v : $d;
        }

        return $out;
    }
}
