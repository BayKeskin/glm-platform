<?php

namespace App\Modules\Admin;

/**
 * Sezon kuralları ve liste formülü okuyucusu (rules.service.ts readRules/readFormula). Kurallar koda gömülmez:
 * varsayılan yalnızca boş sezon içindir; değerler seasons.rules ve ranking_formulas'tan gelir.
 */
final class AdminRules
{
    /** API alanı → seasons.rules anahtarı ve varsayılan. */
    public const KEYS = [
        'weeklyBreak' => ['weekly_break', 1], 'maxMissedDays' => ['max_missed_days', 3], 'minPartWords' => ['min_part_words', 300],
        'childWeeklyParts' => ['child_weekly_parts', 2], 'childUntilAge' => ['child_until_age', 14], 'typoFixHours' => ['typo_fix_hours', 24],
        'reviewTargetHours' => ['review_target_hours', 6], 'reviewDueHours' => ['review_due_hours', 24],
        'participationSerial' => ['participation_serial', 1], 'participationSingle' => ['participation_single', 1],
        'consistencyBonusPct' => ['consistency_bonus_pct', 5], 'judgeDivergence' => ['judge_divergence', 15],
    ];

    public static function rules(mixed $raw): array
    {
        $r = AdminBase::json($raw);
        $out = [];
        foreach (self::KEYS as $k => [$col, $d]) {
            $out[$k] = is_int($r[$col] ?? null) || is_float($r[$col] ?? null) ? $r[$col] : $d;
        }

        return $out;
    }

    public static function formula(?object $f): array
    {
        $p = AdminBase::json($f->params ?? null);

        return ['wVerifiedReads' => (float) ($f->w_verified_reads ?? 0.30), 'wVotes' => (float) ($f->w_votes ?? 0.30),
            'wContinuation' => (float) ($f->w_continuation ?? 0.10), 'wConsistency' => (float) ($f->w_consistency ?? 0.05), 'wEditor' => (float) ($f->w_editor ?? 0.25),
            'lookbackDays' => (int) ($f->lookback_days ?? 7),
            'likeWeight' => is_int($p['like_weight'] ?? null) || is_float($p['like_weight'] ?? null) ? $p['like_weight'] : 0.5];
    }
}
