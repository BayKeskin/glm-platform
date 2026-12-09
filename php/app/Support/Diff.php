<?php

namespace App\Support;

use SplFixedArray;

/**
 * Kelime düzeyinde fark (contracts/studio/diff.ts). S-07'de yazarın fark görünümü ve yazım düzeltmesi eşiği (B5);
 * Y-02'de editörün gördüğü fark. Boşluklar korunur: her parça bir sözcük ya da bir boşluk dizisidir.
 */
final class Diff
{
    /** Orta bölüm bu boyutu aşarsa ayrıntılı eşleme yapılmaz (PHP belleği için TS'deki 4 milyondan düşük). */
    private const MAX_CELLS = 1_000_000;

    /** @return string[] */
    private static function tokens(string $s): array
    {
        preg_match_all('/\s+|[^\s]+/u', $s, $m);

        return $m[0];
    }

    /** @return list<array{t:string, text:string}> */
    public static function words(string $before, string $after): array
    {
        $a = self::tokens($before);
        $b = self::tokens($after);
        $lo = 0;
        while ($lo < count($a) && $lo < count($b) && $a[$lo] === $b[$lo]) {
            $lo++;
        }
        $ea = count($a);
        $eb = count($b);
        while ($ea > $lo && $eb > $lo && $a[$ea - 1] === $b[$eb - 1]) {
            $ea--;
            $eb--;
        }
        $midA = array_slice($a, $lo, $ea - $lo);
        $midB = array_slice($b, $lo, $eb - $lo);
        $ops = [];
        $push = function (string $t, string $text) use (&$ops) {
            if ($text === '') {
                return;
            }
            $k = count($ops) - 1;
            if ($k >= 0 && $ops[$k]['t'] === $t) {
                $ops[$k]['text'] .= $text;
            } else {
                $ops[] = ['t' => $t, 'text' => $text];
            }
        };
        $push('same', implode('', array_slice($a, 0, $lo)));
        $n = count($midA);
        $m = count($midB);
        if ($n * $m > self::MAX_CELLS || $n === 0 || $m === 0) {
            $push('del', implode('', $midA));
            $push('add', implode('', $midB));
        } else {
            // En uzun ortak altdizi (tam tablo, geriye izleme için)
            $w = $m + 1;
            $tbl = new SplFixedArray(($n + 1) * $w);
            for ($i = $n; $i >= 0; $i--) {
                for ($j = $m; $j >= 0; $j--) {
                    $tbl[$i * $w + $j] = $i === $n || $j === $m ? 0
                        : ($midA[$i] === $midB[$j] ? $tbl[($i + 1) * $w + $j + 1] + 1 : max($tbl[($i + 1) * $w + $j], $tbl[$i * $w + $j + 1]));
                }
            }
            $i = 0;
            $j = 0;
            while ($i < $n && $j < $m) {
                if ($midA[$i] === $midB[$j]) {
                    $push('same', $midA[$i]);
                    $i++;
                    $j++;
                } elseif ($tbl[($i + 1) * $w + $j] >= $tbl[$i * $w + $j + 1]) {
                    $push('del', $midA[$i++]);
                } else {
                    $push('add', $midB[$j++]);
                }
            }
            while ($i < $n) {
                $push('del', $midA[$i++]);
            }
            while ($j < $m) {
                $push('add', $midB[$j++]);
            }
        }
        $push('same', implode('', array_slice($a, $ea)));

        return $ops;
    }

    /**
     * Değişiklik oranı: değişen sözcüklerin (silinen ile eklenenin büyüğü) eski sözcük sayısına oranı.
     *
     * @return array{added:int, removed:int, changed:int, ratio:float}
     */
    public static function stats(array $ops): array
    {
        $added = $removed = $old = 0;
        foreach ($ops as $o) {
            $n = DocText::countWords($o['text']);
            if ($o['t'] === 'add') {
                $added += $n;
            } else {
                $old += $n;
                if ($o['t'] === 'del') {
                    $removed += $n;
                }
            }
        }
        $changed = max($added, $removed);

        return ['added' => $added, 'removed' => $removed, 'changed' => $changed,
            'ratio' => $old === 0 ? ($changed > 0 ? 1.0 : 0.0) : $changed / $old];
    }
}
