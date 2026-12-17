<?php

namespace App\Modules\Review;

use App\Modules\Admin\AdminBase;
use App\Support\Clock;
use Illuminate\Support\Facades\DB;

/**
 * Yıllık kademe değerlendirmesi (Taslak 4): son 12 ayın oylarına bakılır.
 * Yapımcı kademesi yeterli oyu (en az `minVotes`) ve ortalamayı (`minAvg`) tutturamazsa "dinlenmede" olur;
 * dinlenme bir yılı doldurup ölçüt hâlâ tutmuyorsa kademe düşer. Ölçütü tutturan dinlenmeden çıkar.
 * Yapımcı, en az `masterWorks` eseriyle `masterAvg` ortalamaya ulaşınca otomatik usta olur.
 * Eşikler `config/qlm.php` içindedir; karar veren insan değil ölçüttür, her değişiklik `audit_log`'a yazılır.
 */
class RankReviewService
{
    /** @return array{rested:int,demoted:int,cleared:int,promoted:int} */
    public function run(): array
    {
        $cfg = config('qlm.rank_review');
        $now = Clock::now();
        $since = Clock::db($now->modify('-12 months'));
        $out = ['rested' => 0, 'demoted' => 0, 'cleared' => 0, 'promoted' => 0];
        $rows = DB::table('account_crafts')->whereIn('rank', ['producer', 'master'])->get(['account_id', 'craft_code', 'rank', 'resting_since']);
        foreach ($rows as $c) {
            DB::transaction(function () use ($c, $cfg, $now, $since, &$out) {
                [$votes, $avg, $works] = $this->stats($c->account_id, $c->craft_code, $since);
                $passes = $votes >= $cfg['min_votes'] && $avg >= $cfg['min_avg'];
                $key = ['account_id' => $c->account_id, 'craft_code' => $c->craft_code];
                if ($passes) {
                    if ($c->resting_since) {
                        DB::table('account_crafts')->where($key)->update(['resting_since' => null]);
                        $this->audit('rank.rest_end', $c);
                        $out['cleared']++;
                    }
                    if ($c->rank === 'producer' && $works >= $cfg['master_works'] && $avg >= $cfg['master_avg']) {
                        DB::table('account_crafts')->where($key)->update(['rank' => 'master', 'granted_at' => Clock::db($now), 'granted_by' => null]);
                        $this->audit('rank.auto_master', $c);
                        $out['promoted']++;
                    }

                    return;
                }
                if (! $c->resting_since) {
                    DB::table('account_crafts')->where($key)->update(['resting_since' => Clock::db($now)]);
                    $this->audit('rank.rest', $c);
                    $out['rested']++;
                } elseif (Clock::parse($c->resting_since) <= $now->modify('-12 months')) {
                    $to = $c->rank === 'master' ? 'producer' : 'candidate';
                    DB::table('account_crafts')->where($key)->update(['rank' => $to, 'resting_since' => null, 'granted_at' => Clock::db($now), 'granted_by' => null]);
                    $this->audit('rank.demote', $c, ['to' => $to]);
                    $out['demoted']++;
                }
            });
        }

        return $out;
    }

    /** @return array{0:int,1:float,2:int} oy sayısı, 1–5 ortalama, yayımlanmış eser sayısı */
    private function stats(string $accountId, string $craft, string $since): array
    {
        $base = DB::table('votes as v')->join('works as w', 'w.id', '=', 'v.work_id')->join('genres as g', 'g.code', '=', 'w.genre_code')
            ->where('w.author_account_id', $accountId)->where('g.craft_code', $craft)->where('v.status', 'valid')->where('v.kind', 'three_question')
            ->where('v.created_at', '>=', $since);
        $r = (clone $base)->selectRaw('COUNT(*) n, AVG((v.q_theme + v.q_thought + v.q_recommend) / 3) a, COUNT(DISTINCT w.id) k')->first();
        $works = DB::table('works as w')->join('genres as g', 'g.code', '=', 'w.genre_code')->where('w.author_account_id', $accountId)
            ->where('g.craft_code', $craft)->whereNotNull('w.first_published_at')->count();

        return [(int) $r->n, (float) ($r->a ?? 0), $works];
    }

    private function audit(string $action, object $c, array $extra = []): void
    {
        AdminBase::audit(null, 'system', $action, 'account', $c->account_id,
            ['new' => ['craft' => $c->craft_code, 'rank' => $c->rank] + $extra, 'reason' => 'Yıllık kademe değerlendirmesi (Taslak 4)']);
    }
}
