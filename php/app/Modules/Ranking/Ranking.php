<?php

namespace App\Modules\Ranking;

/**
 * Günlük liste hesabının saf kısmı (E1, ranking.ts). Girdi satırları work_daily_scores.inputs'ta saklanır; liste hatalı
 * bulunursa aynı girdilerle bu işlev yeniden çalıştırılır. Ağırlıklar ve eşikler dışarıdan gelir.
 *
 * Girdi: workId, reads, voteCount, voteAvg (0..1|null), continuation (0..1|null), editorAvg (0..1|null), missedDays, windowDays, serial, eligible,
 * submittedAt (ms), firstPublishedAt (ms|null). Parametre: wReads, wVotes, wContinuation, wConsistency, wEditor (0 olabilir), bonusPct, minVotes.
 */
final class Ranking
{
    private static function r5(float $n): float
    {
        return round($n * 1e5) / 1e5;
    }

    public static function scoreCategory(array $rows, array $p): array
    {
        $maxReads = max(0, ...array_map(fn ($r) => $r['reads'], $rows ?: [['reads' => 0]]));

        return array_map(function ($r) use ($p, $maxReads) {
            $read = $maxReads > 0 ? $r['reads'] / $maxReads : 0;
            $vote = $r['voteAvg'] !== null && $r['voteCount'] >= $p['minVotes'] ? (float) $r['voteAvg'] : 0.0;
            $cont = (float) ($r['continuation'] ?? 0);
            $editor = (float) ($r['editorAvg'] ?? 0);
            $cons = $r['serial'] ? max(0, 1 - $r['missedDays'] / max(1, $r['windowDays'])) : 1;
            $total = $p['wReads'] * $read + $p['wVotes'] * $vote + $p['wContinuation'] * $cont + $p['wConsistency'] * $cons + ($p['wEditor'] ?? 0) * $editor;
            if ($cons == 1) {
                $total *= 1 + $p['bonusPct'] / 100;
            }

            return ['workId' => $r['workId'], 'read' => self::r5($read), 'vote' => self::r5($vote), 'continuation' => self::r5($cont),
                'consistency' => self::r5($cons), 'editor' => self::r5($editor), 'total' => self::r5($total), 'eligible' => (bool) $r['eligible'],
                'submittedAt' => $r['submittedAt'], 'firstPublishedAt' => $r['firstPublishedAt'], 'reads' => $r['reads']];
        }, $rows);
    }

    /** Eşitlikte sırayla beğeni bileşeni, devam bileşeni, daha erken gönderim saati. */
    public static function byRank(array $a, array $b): int
    {
        return $b['total'] <=> $a['total'] ?: $b['vote'] <=> $a['vote'] ?: $b['continuation'] <=> $a['continuation']
            ?: $a['submittedAt'] <=> $b['submittedAt'] ?: strcmp($a['workId'], $b['workId']);
    }

    /** @return array{top10: array, new_works: array, readers_discovery: array} */
    public static function buildLists(array $scored, int $listDayStartMs, int $limit = 10): array
    {
        $ok = array_values(array_filter($scored, fn ($s) => $s['eligible']));
        $top = $ok;
        usort($top, [self::class, 'byRank']);
        $weekAgo = $listDayStartMs - 7 * 86_400_000;
        $fresh = array_values(array_filter($ok, fn ($s) => $s['firstPublishedAt'] !== null && $s['firstPublishedAt'] >= $weekAgo));
        usort($fresh, fn ($a, $b) => ($b['firstPublishedAt'] ?? 0) <=> ($a['firstPublishedAt'] ?? 0) ?: strcmp($a['workId'], $b['workId']));
        $reads = array_map(fn ($s) => $s['reads'], $ok);
        sort($reads);
        $median = $reads ? $reads[intdiv(count($reads) - 1, 2)] : 0;
        $disc = array_values(array_filter($ok, fn ($s) => $s['reads'] <= $median && $s['vote'] > 0));
        usort($disc, fn ($a, $b) => $b['vote'] <=> $a['vote'] ?: $a['submittedAt'] <=> $b['submittedAt'] ?: strcmp($a['workId'], $b['workId']));

        return ['top10' => array_slice($top, 0, $limit), 'new_works' => array_slice($fresh, 0, $limit),
            'readers_discovery' => array_slice($disc, 0, $limit)];
    }
}
