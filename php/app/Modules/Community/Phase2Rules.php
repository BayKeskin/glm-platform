<?php

namespace App\Modules\Community;

/**
 * Faz 2 kuralları (phase2-rules.ts). Değerler seasons.rules içinden okunur (K-05); anahtar yoksa varsayılan.
 * Anahtar adları ve varsayımlar docs/kararlar.md "Dilim 11"de.
 */
final class Phase2Rules
{
    public static function of(mixed $raw): array
    {
        $r = is_string($raw) ? (json_decode($raw, true) ?: []) : (array) ($raw ?? []);
        $num = fn (string $k, float $d) => is_int($r[$k] ?? null) || is_float($r[$k] ?? null) ? ($r[$k] >= 0 ? $r[$k] : $d) : $d;
        $span = function (string $k, array $d) use ($r) {
            $v = $r[$k] ?? null;
            $ok = is_array($v) && count($v) === 2 && array_is_list($v)
                && array_reduce($v, fn ($c, $x) => $c && is_string($x) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $x), true);

            return $ok ? $v : $d;
        };

        return ['promotionMinCompleted' => $num('promotion_min_completed', 2), 'promotionMinAwards' => $num('promotion_min_awards', 1),
            'applicationsPerSeason' => $num('applications_per_season', 2), 'applicationQuorum' => max(1, $num('application_quorum', 2)),
            'anthologyResponseDays' => $num('anthology_response_days', 30), 'littlePenGuardianDays' => $num('little_pen_guardian_days', 14),
            'secondReviewPct' => $num('second_review_pct', 5), 'secondReviewShortReadSeconds' => $num('second_review_short_read_seconds', 120),
            'secondReviewNewEditorDays' => $num('second_review_new_editor_days', 60),
            'shiftMorning' => $span('shift_morning', ['08:00', '13:00']), 'shiftNoon' => $span('shift_noon', ['13:00', '18:00']),
            'shiftEvening' => $span('shift_evening', ['18:00', '23:00']), 'shiftNoShowMinutes' => $num('shift_no_show_minutes', 30),
            'translationLapseDays' => max(1, $num('translation_lapse_days', 30))];
    }
}
