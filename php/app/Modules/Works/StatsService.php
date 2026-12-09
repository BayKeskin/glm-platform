<?php

namespace App\Modules\Works;

use App\Support\ApiError;
use App\Support\Clock;
use Illuminate\Support\Facades\DB;

/**
 * S-09: yazarın kendi eserinin sayıları (stats.service.ts). Okurların kimliği ve kimin hangi oyu verdiği hiçbir yerde
 * döndürülmez; yalnızca toplamlar ve ortalamalar vardır. En az oy sayısının (kategori kuralı) altında ortalama gösterilmez.
 */
class StatsService
{
    public function __construct(private readonly WorksBase $base) {}

    private static function round(?float $v, int $p = 100): ?float
    {
        return $v === null ? null : round($v * $p) / $p;
    }

    private static function day(?string $v): ?\DateTimeImmutable
    {
        if ($v === null || $v === '') {
            return null;
        }
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $v, new \DateTimeZone('UTC'));

        return $d && $d->format('Y-m-d') === $v ? $d : throw ApiError::make(422, 'validation', t('api.stats.badDate'), ['from' => t('api.stats.badDate')]);
    }

    public function stats(string $accountId, string $workId, ?string $fromQ = null, ?string $toQ = null): array
    {
        $w = $this->base->ownWork($accountId, $workId);
        $to = self::day($toQ) ?? new \DateTimeImmutable(Clock::now()->format('Y-m-d'), new \DateTimeZone('UTC'));
        $from = self::day($fromQ) ?? $to->modify('-29 days');
        if ($from > $to || $from < $to->modify('-366 days')) {
            throw ApiError::make(422, 'validation', t('api.stats.badRange'), ['from' => t('api.stats.badRange')]);
        }
        // Aralık [from, to+1 gün)
        [$f, $e] = [Clock::db($from), Clock::db($to->modify('+1 day'))];
        $minVotes = (int) (($w->category_id ? DB::table('categories')->where('id', $w->category_id)->value('min_votes') : null) ?? 1);
        $followers = DB::table('follows')->where('work_id', $workId)->count();
        $parts = DB::table('work_parts')->where('work_id', $workId)->where('status', 'published')->orderBy('part_no')->get(['id', 'part_no', 'title']);
        $readers = collect(DB::select('SELECT rp.part_id,
                SUM(rp.updated_at >= ? AND rp.updated_at < ?) AS started,
                SUM(rp.verified_read AND rp.updated_at >= ? AND rp.updated_at < ?) AS done,
                SUM(rp.verified_read AND rp.verified_at >= ? AND rp.verified_at < ?) AS verified
            FROM reading_progress rp JOIN work_parts p ON p.id = rp.part_id WHERE p.work_id = ? GROUP BY rp.part_id',
            [$f, $e, $f, $e, $f, $e, $workId]))->keyBy('part_id');
        $cont = collect(DB::select('SELECT cp.id AS part_id, COUNT(*) AS n
            FROM reading_progress prev
            JOIN work_parts pp ON pp.id = prev.part_id AND pp.work_id = ?
            JOIN work_parts cp ON cp.work_id = pp.work_id AND cp.part_no = pp.part_no + 1
            JOIN reading_progress cur ON cur.part_id = cp.id AND cur.account_id = prev.account_id AND cur.verified_read
            WHERE prev.verified_read AND prev.verified_at >= ? AND prev.verified_at < ? GROUP BY cp.id', [$workId, $f, $e]))->pluck('n', 'part_id');
        $votes = collect(DB::select("SELECT v.part_id, COUNT(*) AS n, AVG(v.q_theme) AS theme, AVG(v.q_thought) AS thought, AVG(v.q_recommend) AS recommend
            FROM votes v WHERE v.work_id = ? AND v.kind = 'three_question' AND v.status = 'valid' AND v.created_at >= ? AND v.created_at < ?
            GROUP BY v.part_id", [$workId, $f, $e]))->keyBy('part_id');
        $perPart = [];
        foreach ($parts->values() as $i => $p) {
            $r = $readers[$p->id] ?? null;
            $started = (int) ($r->started ?? 0);
            $prevVerified = $i > 0 ? (int) ($readers[$parts[$i - 1]->id]->verified ?? 0) : 0;
            $v = $votes[$p->id] ?? null;
            $n = (int) ($v->n ?? 0);
            $shown = $n >= $minVotes;
            $perPart[] = ['partNo' => (int) $p->part_no, 'title' => $p->title, 'verifiedReaders' => (int) ($r->verified ?? 0),
                'completionRate' => $started ? self::round(min(1, ((int) $r->done) / $started)) : null,
                'continuationRate' => $i > 0 && $prevVerified ? self::round(min(1, ((int) ($cont[$p->id] ?? 0)) / $prevVerified)) : null,
                'votes' => $n, 'theme' => $shown ? self::round((float) $v->theme, 10) : null,
                'thought' => $shown ? self::round((float) $v->thought, 10) : null, 'recommend' => $shown ? self::round((float) $v->recommend, 10) : null];
        }
        $totalVotes = (int) $votes->sum('n');
        $weighted = fn (string $k) => $totalVotes >= $minVotes && $totalVotes > 0
            ? self::round($votes->sum(fn ($r) => (int) $r->n * (float) $r->{$k}) / $totalVotes, 10) : null;
        $started = (int) $readers->sum('started');
        $done = (int) $readers->sum('done');
        $contRates = array_values(array_filter(array_column($perPart, 'continuationRate'), fn ($x) => $x !== null));
        $sanction = DB::table('sanctions')->where('account_id', $accountId)->where('kind', 'votes_invalidated')->where('subject_id', $workId)
            ->whereNull('lifted_at')->orderByDesc('starts_at')->value('id');

        return ['workId' => $workId, 'title' => $w->title, 'from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d'), 'followers' => $followers,
            'verifiedReaders' => array_sum(array_column($perPart, 'verifiedReaders')),
            'completionRate' => $started ? self::round(min(1, $done / $started)) : null,
            'continuationRate' => $contRates ? self::round(array_sum($contRates) / count($contRates)) : null,
            'votes' => $totalVotes, 'minVotes' => $minVotes, 'theme' => $weighted('theme'), 'thought' => $weighted('thought'),
            'recommend' => $weighted('recommend'), 'parts' => $perPart,
            'scores' => DB::table('work_daily_scores')->where('work_id', $workId)->whereBetween('stat_date', [$from->format('Y-m-d'), $to->format('Y-m-d')])
                ->orderBy('stat_date')->get()->map(fn ($s) => ['date' => substr((string) $s->stat_date, 0, 10), 'read' => (float) $s->read_score,
                    'vote' => (float) $s->vote_score, 'continuation' => (float) $s->continuation_score, 'consistency' => (float) $s->consistency_score,
                    'total' => (float) $s->total_score])->all(),
            'lists' => DB::table('daily_list_entries as e')->join('daily_lists as l', 'l.id', '=', 'e.list_id')->where('e.work_id', $workId)
                ->whereBetween('l.list_date', [$from->format('Y-m-d'), $to->format('Y-m-d')])->orderBy('l.list_date')
                ->get(['l.list_date', 'l.kind', 'e.rank'])->map(fn ($l) => ['date' => substr((string) $l->list_date, 0, 10), 'kind' => $l->kind,
                    'rank' => (int) $l->rank])->all(),
            'invalidVotes' => ['count' => DB::table('votes')->where('work_id', $workId)->where('status', 'invalid')->count(), 'sanctionId' => $sanction]];
    }
}
