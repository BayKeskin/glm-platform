<?php

namespace App\Modules\Works;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Stüdyo kuralları ve gün hesabı (works/rules.ts). Süreler ve sınırlar koda gömülmez: seasons.rules içinden okunur,
 * anahtar yoksa buradaki varsayılan kullanılır (anahtar adları docs/kararlar.md "Dilim 4").
 */
final class StudioRules
{
    /** @return array<string, int|float> */
    public static function from(mixed $raw): array
    {
        $r = is_string($raw) ? (json_decode($raw, true) ?: []) : (array) ($raw ?? []);
        $num = fn (string $k, int|float $d) => is_int($r[$k] ?? null) || is_float($r[$k] ?? null) ? ($r[$k] >= 0 ? $r[$k] : $d) : $d;

        return [
            'reviewTargetHours' => $num('review_target_hours', 6),
            'reviewDueHours' => $num('review_due_hours', 24),
            'typoFixHours' => $num('typo_fix_hours', 24),
            'weeklyBreak' => $num('weekly_break', 1),
            'maxMissedDays' => $num('max_missed_days', 3),
            'childWeeklyParts' => $num('child_weekly_parts', 2),
            'childUntilAge' => $num('child_until_age', 14),
            'participationSerial' => $num('participation_serial', 1),
            'participationSingle' => $num('participation_single', 1),
        ];
    }

    // ---------------------------------------------------------------- gün hesabı (YYYY-MM-DD)
    public static function addDays(string $day, int $n): string
    {
        return (new DateTimeImmutable($day.'T00:00:00Z'))->modify(($n >= 0 ? '+' : '').$n.' days')->format('Y-m-d');
    }

    public static function diffDays(string $a, string $b): int
    {
        return (int) round(((new DateTimeImmutable($a.'T00:00:00Z'))->getTimestamp() - (new DateTimeImmutable($b.'T00:00:00Z'))->getTimestamp()) / 86400);
    }

    /** Haftanın günü: 0 = pazartesi … 6 = pazar. */
    public static function weekday(string $day): int
    {
        return (int) (new DateTimeImmutable($day.'T00:00:00Z'))->format('N') - 1;
    }

    public static function weekStart(string $day): string
    {
        return self::addDays($day, -self::weekday($day));
    }

    /** Saat dilimindeki yerel gün. */
    public static function dayIn(string $tz, DateTimeImmutable|string $d): string
    {
        $d = is_string($d) ? new DateTimeImmutable($d, new DateTimeZone('UTC')) : $d;

        return $d->setTimezone(new DateTimeZone($tz))->format('Y-m-d');
    }

    /** Saat dilimindeki günün başlangıç anı (00:00 yerel), UTC. */
    public static function dayStart(string $day, string $tz): DateTimeImmutable
    {
        return (new DateTimeImmutable($day.' 00:00:00', new DateTimeZone($tz)))->setTimezone(new DateTimeZone('UTC'));
    }

    /**
     * Bir eserin düzenliliği (B6). Bir gün, o gün (gün aşırı tempoda önceki gün de) gönderim varsa "kapsanmış" sayılır;
     * kapsanmayan ve kesinti olmayan gün boştur. Bugün henüz bitmediğinden boş sayılmaz. Üst üste maxMissedDays boş gün
     * eseri listeden çıkarır; haftalık ara hakkını aşan boş gün süreklilik puanını düşürür.
     *
     * @param  string[]  $submissionDays
     * @param  array<string,bool>  $excluded
     * @return array{cadence:?array, missed:array<string,bool>, startsOn:?string}
     */
    public static function cadence(string $today, string $pace, array $submissionDays, array $excluded, array $rules): array
    {
        $step = $pace === 'alternate' ? 2 : 1;
        $subs = array_flip($submissionDays);
        $sorted = $submissionDays;
        sort($sorted);
        $first = $sorted[0] ?? null;
        $missed = [];
        if (! $first) {
            return ['cadence' => null, 'missed' => $missed, 'startsOn' => null];
        }
        $covered = function (string $d) use ($subs, $step) {
            for ($k = 0; $k < $step; $k++) {
                if (isset($subs[self::addDays($d, -$k)])) {
                    return true;
                }
            }

            return false;
        };
        for ($d = $first; $d < $today; $d = self::addDays($d, 1)) {
            if (! $covered($d) && ! isset($excluded[$d])) {
                $missed[$d] = true;
            }
        }
        $streak = 0;
        for ($d = self::addDays($today, -1); $d >= $first; $d = self::addDays($d, -1)) {
            if (isset($excluded[$d])) {
                continue;
            }
            if ($covered($d)) {
                break;
            }
            $streak++;
        }
        $ws = self::weekStart($today);
        $breakUsed = count(array_filter(array_keys($missed), fn ($d) => $d >= $ws));
        $past = array_values(array_filter($sorted, fn ($d) => $d <= $today));
        $last = $past ? end($past) : null;

        return [
            'cadence' => [
                'pace' => $pace,
                'daysSinceLast' => $last ? self::diffDays($today, $last) : null,
                'daysLeft' => max(0, (int) $rules['maxMissedDays'] - $streak),
                'delisted' => $streak >= $rules['maxMissedDays'],
                'breakLimit' => (int) $rules['weeklyBreak'],
                'breakUsed' => $breakUsed,
                'overBreak' => $breakUsed > $rules['weeklyBreak'],
            ],
            'missed' => $missed,
            'startsOn' => $first,
        ];
    }
}
