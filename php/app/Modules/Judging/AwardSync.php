<?php

namespace App\Modules\Judging;

use App\Modules\Admin\AdminBase;
use App\Support\Clock;
use App\Support\Secrets;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Kategorinin ödüllerini saklı sonuçlardan yeniden türetir (E6; award-sync.ts). Kurulca geri alınan ödülün eseri ve
 * yarışmadan çıkarılan eser aday olmaz; sıradaki eser yükselir. Değişmeyen ödül yerinde kalır; yerini bırakan ödül
 * `superseded` gerekçesiyle kapanır, yenisi öncekine bağlanır. Yazmalar kategori kilidiyle sıraya girer.
 */
class AwardSync
{
    public const SUPERSEDED = 'superseded';

    /**
     * Eserin yolu (theme|free) ve ödül grubu: "Usta Kalemler" (usta yazar) ya da "Yeni Kalemler" (yazar adayı ve yazar).
     *
     * @param  list<string>  $workIds
     * @return array<string, array{path:string, group:string}>
     */
    public static function meta(array $workIds): array
    {
        if (! $workIds) {
            return [];
        }
        $rows = DB::table('works as w')->join('genres as g', 'g.code', '=', 'w.genre_code')
            ->leftJoin('account_crafts as c', fn ($j) => $j->on('c.account_id', '=', 'w.author_account_id')->on('c.craft_code', '=', 'g.craft_code'))
            ->whereIn('w.id', $workIds)->get(['w.id', 'w.path', 'c.rank']);
        $out = [];
        foreach ($rows as $r) {
            $out[$r->id] = ['path' => $r->path === 'free' ? 'free' : 'theme', 'group' => $r->rank === 'master' ? 'master' : 'new'];
        }

        return $out;
    }

    /** ContentActions ve SanctionsService için: $announce ise yeni ödül hemen ilan edilir. */
    public function sync(string $categoryId, bool $announce = true): array
    {
        $now = Clock::now();

        return DB::transaction(fn () => $this->derive($categoryId, $now, $announce ? $now : null));
    }

    /**
     * İşlem içinde çağrılır. `announceAt` boşsa yeni ödüller ilansızdır.
     *
     * @return list<string> ödülü değişen eserler (yazarlarına bildirim için)
     */
    public function derive(string $categoryId, DateTimeImmutable $now, ?DateTimeImmutable $announceAt): array
    {
        JudgingBase::lockCategory($categoryId);
        $cr = DB::table('category_results')->where('category_id', $categoryId)->first(['season_id', 'no_award', 'announce_at']);
        if (! $cr) {
            return [];
        }
        // İleri tarihli ilan beklerken yükselen ödül ilandan önce okura görünmez: ilan anı ikisinden geç olanı
        if ($announceAt && $cr->announce_at && Clock::parse($cr->announce_at) > $announceAt) {
            $announceAt = Clock::parse($cr->announce_at);
        }
        $rows = DB::table('work_results as r')->join('works as w', 'w.id', '=', 'r.work_id')->where('r.category_id', $categoryId)
            ->get(['r.work_id', 'r.reader_score', 'r.reader_vote_count', 'r.judge_score', 'r.regularity_bonus', 'r.combined_score',
                'r.shortlisted', 'r.eligible', 'r.breakdown', 'w.status']);
        $revokedByBoard = array_flip(DB::table('awards')->where('category_id', $categoryId)->whereNotNull('revoked_at')
            ->where(fn ($q) => $q->whereNull('revoke_reason')->orWhere('revoke_reason', '!=', self::SUPERSEDED))->pluck('work_id')->all());
        $finalHeld = $rows->contains(fn ($r) => (bool) $r->shortlisted);
        $meta = self::meta($rows->pluck('work_id')->all());
        $computed = $rows->map(fn ($r) => ['workId' => $r->work_id, 'path' => $meta[$r->work_id]['path'] ?? 'theme', 'group' => $meta[$r->work_id]['group'] ?? 'new',
            'readerScore' => $r->reader_score === null ? null : (float) $r->reader_score, 'voteCount' => (int) ($r->reader_vote_count ?? 0),
            'judgeScore' => $r->judge_score === null ? null : (float) $r->judge_score,
            'accuracyAvg' => (float) (AdminBase::json($r->breakdown)['accuracyAvg'] ?? 0), 'bonus' => (float) $r->regularity_bonus,
            'combined' => $r->combined_score === null ? null : (float) $r->combined_score, 'shortlisted' => (bool) $r->shortlisted,
            'eligible' => (bool) $r->eligible && ! isset($revokedByBoard[$r->work_id]) && $r->status !== 'disqualified',
            'reason' => null, 'rank' => null, 'tie' => false])->all();
        $computed = Results::rankAll($computed, $finalHeld);
        $desired = [];
        foreach (Results::placements($computed, $finalHeld, (bool) $cr->no_award) as $w => $ks) {
            foreach ($ks as $k) {
                $desired["{$k}|{$w}"] = true;
            }
        }
        $active = DB::table('awards')->where('category_id', $categoryId)->whereNull('revoked_at')->get(['id', 'kind', 'work_id']);
        $have = [];
        $changed = [];
        $freed = [];
        foreach ($active as $a) {
            $have["{$a->kind}|{$a->work_id}"] = true;
            if (! isset($desired["{$a->kind}|{$a->work_id}"])) {
                DB::table('awards')->where('id', $a->id)->update(['revoked_at' => Clock::db($now), 'revoke_reason' => self::SUPERSEDED]);
                $freed[$a->kind] = $a->id;
                $changed[$a->work_id] = true;
            }
        }
        // Aynı türde kurulca geri alınmış ödül varsa yükselen ödül ona bağlanır
        $lastRevoked = DB::table('awards')->where('category_id', $categoryId)->whereNotNull('revoked_at')->orderByDesc('revoked_at')
            ->get(['id', 'kind']);
        foreach (array_keys($desired) as $key) {
            if (isset($have[$key])) {
                continue;
            }
            [$kind, $workId] = explode('|', $key, 2);
            $from = $freed[$kind] ?? $lastRevoked->firstWhere('kind', $kind)?->id;
            DB::table('awards')->insert(['id' => Secrets::uuid(), 'season_id' => $cr->season_id, 'category_id' => $categoryId,
                'kind' => $kind, 'work_id' => $workId, 'announced_at' => $announceAt ? Clock::db($announceAt) : null, 'promoted_from' => $from]);
            $changed[$workId] = true;
        }

        return array_keys($changed);
    }
}
