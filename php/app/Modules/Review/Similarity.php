<?php

namespace App\Modules\Review;

/**
 * Benzerlik (similarity.ts): 5 kelimelik dizilerin (shingle) örtüşmesi. Yapay zekâ gerektirmez, belirlidir.
 * Oran, gönderilen metnin ne kadarının karşı metinde bulunduğudur (kapsanma). Konumlar karakter (kod noktası) cinsindendir.
 */
final class Similarity
{
    private const N = 5;

    /** @return string[] */
    public static function words(string $text): array
    {
        preg_match_all('/[\p{L}\p{N}]+/u', mb_strtolower(str_replace(['I', 'İ'], ['ı', 'i'], $text), 'UTF-8'), $m);

        return $m[0];
    }

    private static function grams(array $w): array
    {
        $out = [];
        for ($i = 0; $i + self::N <= count($w); $i++) {
            $out[] = implode(' ', array_slice($w, $i, self::N));
        }

        return $out;
    }

    /** @return array{ratio:float, run:?array{start:int,length:int}, otherStart:?int} */
    public static function of(string $a, string $b): array
    {
        $ag = self::grams(self::words($a));
        $bg = self::grams(self::words($b));
        if (! $ag || ! $bg) {
            return ['ratio' => 0.0, 'run' => null, 'otherStart' => null];
        }
        $idx = [];
        foreach ($bg as $i => $g) {
            $idx[$g] ??= $i;
        }
        $hits = 0;
        $best = ['start' => 0, 'len' => 0];
        $cur = ['start' => 0, 'len' => 0];
        $bestOther = $curOther = null;
        foreach ($ag as $i => $g) {
            $at = $idx[$g] ?? null;
            if ($at === null) {
                $cur = ['start' => $i + 1, 'len' => 0];
                $curOther = null;

                continue;
            }
            $hits++;
            if ($cur['len'] === 0) {
                $cur = ['start' => $i, 'len' => 1];
                $curOther = $at;
            } else {
                $cur['len']++;
            }
            if ($cur['len'] > $best['len']) {
                $best = $cur;
                $bestOther = $curOther;
            }
        }

        return ['ratio' => $hits / count($ag), 'run' => $best['len'] ? ['start' => $best['start'], 'length' => $best['len'] + self::N - 1] : null,
            'otherStart' => $bestOther];
    }

    /** Kelime konumundan özgün metindeki karakter aralığı. @return array{start:int,end:int}|null */
    public static function wordSpan(string $text, int $start, int $length): ?array
    {
        preg_match_all('/[\p{L}\p{N}]+/u', $text, $m, PREG_OFFSET_CAPTURE);
        $s = null;
        $e = 0;
        foreach ($m[0] as $i => [$w, $byte]) {
            if ($i === $start) {
                $s = mb_strlen(substr($text, 0, $byte));
            }
            if ($i === $start + $length - 1) {
                $e = mb_strlen(substr($text, 0, $byte)) + mb_strlen($w);
                break;
            }
        }

        return $s === null || $e <= $s ? null : ['start' => $s, 'end' => $e];
    }
}
