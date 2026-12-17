<?php

namespace App\Modules\Judging;

/**
 * Puan birleştirme ve sıralamanın saf kısmı (E4, E5; results.ts). Girdi veritabanından toplanır; aynı girdiyle her
 * zaman aynı sonuç çıkar (itiraz sonrası yeniden hesap ve ödül geri alma aynı işlevleri kullanır).
 */
final class Results
{
    /** Sezon kuralında hakem ölçüt ağırlıkları yoksa kullanılan varsayılan (E4). */
    public const DEFAULT_WEIGHTS = ['themeFit' => 0.10, 'accuracy' => 0.15, 'literaryValue' => 0.15, 'originality' => 0.15, 'readerImpact' => 0.10, 'depth' => 0.20, 'plot' => 0.15];

    /** Ölçüt → sütun / kural anahtarı. */
    public const COLS = ['themeFit' => 'theme_fit', 'accuracy' => 'accuracy', 'literaryValue' => 'literary_value',
        'originality' => 'originality', 'readerImpact' => 'reader_impact', 'depth' => 'depth', 'plot' => 'plot'];

    public const CHILD_LEVELS = ['primary', 'middle'];

    public const RATIONALE_MIN = 50;

    public const PLACES = ['first', 'second', 'third'];

    public static function isChild(string $level): bool
    {
        return in_array($level, self::CHILD_LEVELS, true);
    }

    /** `seasons.rules.judge_weights` → ölçüt ağırlıkları. Varsayılan yalnızca boş sezon içindir. */
    public static function weights(mixed $rules): array
    {
        $r = is_string($rules) ? (json_decode($rules, true) ?: []) : (array) ($rules ?? []);
        $raw = $r['judge_weights'] ?? null;
        $out = self::DEFAULT_WEIGHTS;
        if (is_array($raw)) {
            // Yedi ölçüte geçmeden kilitlenen sezonlarda yeni iki ölçütün ağırlığı yoktur: sıfır sayılır (toplam 1 kalır).
            foreach (['depth', 'plot'] as $new) {
                if (! array_key_exists($new, $raw)) {
                    $out[$new] = 0.0;
                }
            }
            foreach (self::COLS as $k => $col) {
                if (is_int($raw[$col] ?? null) || is_float($raw[$col] ?? null)) {
                    $out[$k] = (float) $raw[$col];
                }
            }
        }

        return $out;
    }

    /** Ağırlıklı toplam (0-100, iki ondalık). Girilmemiş ölçüt sayılmaz. */
    public static function weightedTotal(array $s, array $w): float
    {
        $t = 0.0;
        foreach (self::COLS as $k => $_) {
            $v = $s[$k] ?? null;
            if ((is_int($v) || is_float($v)) && is_finite((float) $v)) {
                $t += $v * $w[$k];
            }
        }

        return round($t, 2);
    }

    public static function r3(float $n): float
    {
        return round($n, 3);
    }

    public static function mean(array $xs): float
    {
        return $xs ? array_sum($xs) / count($xs) : NAN;
    }

    public static function median(array $xs): float
    {
        sort($xs);
        $m = intdiv(count($xs), 2);

        return count($xs) % 2 ? (float) $xs[$m] : ($xs[$m - 1] + $xs[$m]) / 2;
    }

    /** Ön elemede birleşik hakem puanı: üç ya da daha çok puan varsa ortanca, değilse ortalama. */
    public static function combineJudges(array $xs): ?float
    {
        return $xs === [] ? null : (count($xs) >= 3 ? self::median($xs) : self::mean($xs));
    }

    private static function reasonOf(array $r, array $p): ?string
    {
        return match (true) {
            $r['status'] === 'disqualified' => 'disqualified',
            $r['status'] !== 'completed' => 'incomplete',
            $r['noncompeting'] => 'noncompeting',
            $r['accuracyError'] => 'accuracy_error',
            $r['judgeScore'] === null => 'not_judged',
            $r['voteCount'] < $p['minVotes'] => 'min_votes',
            default => null,
        };
    }

    /**
     * Okur puanı: günlük başarı ve oy ortalamasının ortalaması (0-100); en az oy şartı sağlanmazsa hesaplanmaz.
     * Birleşik puan: kategori ağırlıklarıyla, üstüne düzenlilik ek puanı (bölümlü ve hiç gün kaçırmamış esere yüzde).
     *
     * @param  list<array>  $rows  workId,status,noncompeting,accuracyError,judgeScore,accuracyAvg,dailyAvg,voteAvg,voteCount,serial,regular,shortlisted
     * @param  array  $p  judgeWeight, readerWeight, bonusPct, minVotes, finalHeld
     */
    public static function compute(array $rows, array $p): array
    {
        $out = array_map(function (array $r) use ($p) {
            $reason = self::reasonOf($r, $p);
            $comps = array_map(fn ($x) => min(1, max(0, $x)), array_values(array_filter([$r['dailyAvg'], $r['voteAvg']], fn ($x) => $x !== null)));
            $reader = $r['voteCount'] >= $p['minVotes'] && $comps ? self::r3(self::mean($comps) * 100) : null;
            $combined = null;
            $bonus = 0.0;
            if ($reader !== null && $r['judgeScore'] !== null) {
                $base = $p['judgeWeight'] * $r['judgeScore'] + $p['readerWeight'] * $reader;
                $bonus = $r['serial'] && $r['regular'] ? self::r3($base * $p['bonusPct'] / 100) : 0.0;
                $combined = self::r3($base + $bonus);
            }

            return ['workId' => $r['workId'], 'readerScore' => $reader, 'voteCount' => $r['voteCount'],
                'judgeScore' => $r['judgeScore'] === null ? null : self::r3($r['judgeScore']),
                'accuracyAvg' => $r['accuracyAvg'] === null ? null : self::r3($r['accuracyAvg']), 'bonus' => $bonus,
                'combined' => $combined, 'shortlisted' => $r['shortlisted'], 'eligible' => $reason === null && $combined !== null,
                'reason' => $reason, 'rank' => null, 'tie' => false, 'path' => $r['path'] ?? 'theme', 'group' => $r['group'] ?? 'new'];
        }, $rows);

        return self::rankAll($out, $p['finalHeld']);
    }

    /** Eşitlik bozma: kısa liste önce (final yapıldıysa), birleşik puan, hakem puanı, içerik doğruluğu. */
    public static function cmp(bool $finalHeld): \Closure
    {
        return function (array $a, array $b) use ($finalHeld): int {
            foreach ([
                $finalHeld ? ((int) $b['shortlisted'] <=> (int) $a['shortlisted']) : 0,
                ($b['combined'] ?? 0) <=> ($a['combined'] ?? 0),
                ($b['judgeScore'] ?? 0) <=> ($a['judgeScore'] ?? 0),
                ($b['accuracyAvg'] ?? 0) <=> ($a['accuracyAvg'] ?? 0),
            ] as $c) {
                if ($c !== 0) {
                    return $c;
                }
            }

            return 0;
        };
    }

    /** Uygun eserlere yarışma sırası (1, 1, 3): bütün eşitlik bozucular aynıysa sıra paylaşılır. Girdi sırası korunur. */
    public static function rankAll(array $rows, bool $finalHeld): array
    {
        $c = self::cmp($finalHeld);
        $idx = array_keys(array_filter($rows, fn ($r) => $r['eligible']));
        usort($idx, fn ($i, $j) => $c($rows[$i], $rows[$j]));
        foreach ($idx as $n => $i) {
            $prev = $n > 0 ? $idx[$n - 1] : null;
            $next = $idx[$n + 1] ?? null;
            $samePrev = $prev !== null && $c($rows[$prev], $rows[$i]) === 0;
            $rows[$i]['rank'] = $samePrev ? $rows[$prev]['rank'] : $n + 1;
            $rows[$i]['tie'] = $samePrev || ($next !== null && $c($rows[$i], $rows[$next]) === 0);
        }
        foreach ($rows as $k => $r) {
            if (! $r['eligible']) {
                $rows[$k]['rank'] = null;
            }
        }

        return $rows;
    }

    /**
     * Ödül dağılımı: sıra 1-3 (eşitlikte paylaşılır); final yapıldıysa yalnızca kısa listedekiler. "Okurların Seçimi"
     * okur puanıyla (eşitlikte hakem puanı); kurulun "ödül yok" kararından bağımsızdır.
     *
     * @return array<string, list<string>> workId → ödül türleri
     */
    public static function placements(array $rows, bool $finalHeld, bool $noAward): array
    {
        $out = [];
        $el = array_values(array_filter($rows, fn ($r) => $r['eligible'] && $r['rank'] !== null));
        usort($el, fn ($a, $b) => $a['rank'] <=> $b['rank']);
        if (! $noAward) {
            // Tema Yolu'nda ilk üç, her grupta ("Yeni Kalemler", "Usta Kalemler") ayrı verilir; sıra, grup içindeki sıradır.
            // Serbest Yol eseri ilk üçe girmez, düzeyin Keşif Ödülü'ne aday olur (en üst sıradaki bir eser).
            $seen = [];
            $discovered = false;
            foreach ($el as $r) {
                if ($finalHeld && ! $r['shortlisted']) {
                    continue;
                }
                if (($r['path'] ?? 'theme') === 'free') {
                    if (! $discovered) {
                        $out[$r['workId']][] = 'discovery';
                        $discovered = true;
                    }

                    continue;
                }
                $g = $r['group'] ?? 'new';
                // Eşit sıradaki eserler grup içinde de aynı sırayı paylaşır (1, 1, 3).
                $p = $seen[$g] ?? ['n' => 0, 'rank' => null, 'pos' => 0];
                $p['n']++;
                $p['pos'] = $p['rank'] === $r['rank'] ? $p['pos'] : $p['n'];
                $p['rank'] = $r['rank'];
                $seen[$g] = $p;
                if ($k = self::PLACES[$p['pos'] - 1] ?? null) {
                    $out[$r['workId']][] = $k;
                }
            }
        }
        $rc = array_values(array_filter($el, fn ($r) => $r['readerScore'] !== null));
        usort($rc, fn ($a, $b) => ($b['readerScore'] <=> $a['readerScore']) ?: (($b['judgeScore'] ?? 0) <=> ($a['judgeScore'] ?? 0)));
        if ($top = $rc[0] ?? null) {
            foreach ($rc as $r) {
                if ($r['readerScore'] === $top['readerScore'] && $r['judgeScore'] === $top['judgeScore']) {
                    $out[$r['workId']][] = 'readers_choice';
                }
            }
        }

        return $out;
    }
}
