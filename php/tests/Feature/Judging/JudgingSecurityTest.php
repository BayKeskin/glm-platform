<?php

namespace Tests\Feature\Judging;

use App\Modules\Notify\NotifyService;
use App\Modules\Protection\SanctionsService;
use App\Support\Clock;
use Illuminate\Support\Facades\DB;

/**
 * Dilim 10 güvenlik gözden geçirmesi (security.test.ts): çıkar çatışması, kurul değişikliği, kilitten sonra değişiklik,
 * onayın hesaba bağlanması, ileri tarihli ilan, ödül geri alma yarışı, yarışmadan çıkarma ve okura görünen ödüller.
 */
class JudgingSecurityTest extends JudgingCase
{
    private function activeAwards()
    {
        return DB::table('awards')->where('category_id', $this->category)->whereNull('revoked_at')->get(['id', 'kind', 'work_id', 'announced_at']);
    }

    public function test_hakemlik_ve_sonuc_catisma_kilit_onay_ilan_ve_odul_butunlugu(): void
    {
        $this->build('poem', 'authors', 6, 4);
        // ---- ön eleme. j3 birinci yazarı tanıyor.
        $j3 = $this->judges[3];
        foreach ($this->judges as $j) {
            if ($j !== $j3) {
                $this->sign($j);
            }
        }
        $this->sign($j3, [['penName' => $this->pen($this->authors[0]), 'reason' => 'friendship']]);
        $this->saveRound('preliminary', 2, 100, 3, '2026-06-01T00:00:00+03:00', '2099-06-20T00:00:00+03:00');
        $prelimId = $this->roundId('preliminary');
        $this->rounds->codes($this->coord, $this->category);
        $this->rounds->distribute($this->coord, $prelimId);
        $this->rounds->open($this->coord, $prelimId);
        $assigned = collect($this->assigned($prelimId));
        $codes = array_map(fn ($w) => $assigned->firstWhere('work_id', $w)->blind_code, $this->works);

        // ---- puan gönderdikten sonra beyan edilen çatışma: puan sessizce sayılmaz, çekilme onayı bekler
        $late = $assigned->first(fn ($a) => $a->work_id === $this->works[1] && $a->judge_account_id !== $j3);
        $J = $late->judge_account_id;
        $this->judge->submit($J, $codes[1], $this->scoreBody(80));
        $this->sign($J, [['penName' => $this->pen($this->authors[1]), 'reason' => 'friendship']]);
        $pending = DB::table('judge_assignments')->where('id', $late->id)->first(['status', 'recusal_requested_at', 'recusal_reason']);
        $this->assertSame('submitted', $pending->status);
        $this->assertNotNull($pending->recusal_requested_at, 'sonradan beyan edilen çatışma çekilme isteği açar');
        $this->assertSame('known_author', $pending->recusal_reason);
        $this->assertSame('scores_missing', $this->code(fn () => $this->rounds->lock($this->coord, $prelimId, 'Deneme.')),
            'çekilme kararı verilmeden tur kilitlenmez');
        $this->rounds->recusal($this->coord, $late->id, true, 'Hakem yazarı tanıyor.');
        // Bütün etkin atamalar puanlanır (eser 0: 90, 1: 80, 2: 70, 3: 50 ve doğruluk işareti)
        $target = [90, 80, 70, 50];
        $open = DB::table('judge_assignments')->where('round_id', $prelimId)->whereIn('status', ['assigned', 'in_progress'])->get(['judge_account_id', 'blind_code']);
        foreach ($open as $a) {
            $w = array_search($a->blind_code, $codes, true);
            $this->judge->submit($a->judge_account_id, $a->blind_code, $this->scoreBody($target[$w],
                $w === 3 ? ['seriousAccuracyError' => true, 'accuracyErrorNote' => 'Ayet meali yanlış aktarılmış.'] : []));
        }
        $this->assertFalse(DB::table('judge_assignments')->where('round_id', $prelimId)->where('judge_account_id', $J)->where('blind_code', $codes[1])
            ->whereIn('status', ['assigned', 'in_progress', 'submitted'])->exists(), 'çatışan hakemin puanı etkin değil');
        $flags = collect($this->rounds->page($this->theologian, $this->season)['accuracyFlags'])->where('blindCode', $codes[3])->values();
        foreach ($flags as $f) {
            $this->rounds->accuracy($this->theologian, $f['assignmentId'], ['verdict' => 'dismissed', 'note' => 'Meal kabul edilebilir.']);
        }
        $this->rounds->lock($this->coord, $prelimId, 'Bütün puanlar geldi.');
        $this->assertSame('round_locked', $this->code(fn () => $this->rounds->accuracy($this->theologian, $flags[0]['assignmentId'],
            ['verdict' => 'confirmed', 'note' => 'Fikir değişti.'])), 'kilitli turda doğruluk kararı değişmez');

        // ---- final: kurulda kısa listedeki yazarla çatışan üye olamaz
        [$p0, $p1, $p2, $p3] = array_values(array_filter($this->judges, fn ($j) => $j !== $J && $j !== $j3));
        $this->saveRound('final', 3, 100, 3, '2026-07-01T00:00:00+03:00', '2099-07-20T00:00:00+03:00');
        $finalId = $this->roundId('final');
        $pens = fn (array $ids) => array_map(fn ($x) => $this->pen($x), $ids);
        $this->rounds->panel($this->coord, $this->category, $pens([$p0, $p1, $j3]));
        $this->assertSame('panel_conflict', $this->code(fn () => $this->rounds->distribute($this->coord, $finalId)));
        // Planlı finalde kurul değişince çıkan üyenin ataması kalmaz
        $this->rounds->panel($this->coord, $this->category, $pens([$p0, $p1, $p2]));
        $this->rounds->distribute($this->coord, $finalId);
        $this->rounds->panel($this->coord, $this->category, $pens([$p0, $p1, $p3]));
        $this->assertFalse(DB::table('judge_assignments')->where('round_id', $finalId)->where('judge_account_id', $p2)->exists(),
            'kuruldan çıkan üyenin final ataması silindi');
        $this->rounds->distribute($this->coord, $finalId);
        $this->rounds->open($this->coord, $finalId);
        $panel = [$p0, $p1, $p3];
        $shortlist = array_slice($codes, 0, 3);
        // Finalde yeniden atama kurul dışına çıkmaz (p2 hakem ama kurulda değil)
        $fx = (string) DB::table('judge_assignments')->where('round_id', $finalId)->where('judge_account_id', $p1)->value('id');
        foreach ([null, $this->pen($p2)] as $to) {
            $this->assertSame('no_candidate', $this->code(fn () => $this->rounds->reassign($this->coord, $fx, ['toPenName' => $to, 'reason' => 'Üye hastalandı.'])));
        }
        $this->assertSame('assigned', DB::table('judge_assignments')->where('id', $fx)->value('status'), 'başarısız yeniden atama eski atamayı bozmaz');
        foreach ($panel as $m) {
            foreach ($shortlist as $i => $c) {
                $this->judge->submit($m, $c, $this->scoreBody(90 - $i * 5), 'final');
            }
        }
        foreach ($panel as $m) {
            $this->judge->minutes($m, $finalId, false);
        }
        // Final puanının kilidi açılınca tutanak onayları düşer
        $fa = (string) DB::table('judge_assignments')->where('round_id', $finalId)->where('judge_account_id', $p0)->where('blind_code', $shortlist[0])->value('id');
        $this->rounds->unlock($this->coord, $fa, 'Üye puanı yanlış girdiğini bildirdi.');
        $this->assertSame(0, DB::table('final_minutes')->where('round_id', $finalId)->count(), 'puan değişince tutanak yeniden onaylanır');
        $this->judge->submit($p0, $shortlist[0], $this->scoreBody(91), 'final');
        foreach ($panel as $m) {
            $this->judge->minutes($m, $finalId, false);
        }
        $this->rounds->lock($this->coord, $finalId, 'Kurul tutanağı onaylandı.');

        // ---- onay, onaylayanın gördüğü hesaba bağlı
        $this->results->compute($this->coord, $this->category, null);
        $this->results->approve($this->coord, $this->category, 'coordinator', 1);
        $this->results->compute($this->coord, $this->category, null);
        $this->assertSame('stale_revision', $this->code(fn () => $this->results->approve($this->dataOff, $this->category, 'data_officer', 1)));
        $this->results->approve($this->coord, $this->category, 'coordinator', 2);
        $this->results->approve($this->dataOff, $this->category, 'data_officer', 2);

        // ---- geriye tarihli ilan itiraz süresini kısaltır: reddedilir
        $this->assertSame('past_date', $this->code(fn () => $this->results->announce($this->coord, $this->category, Clock::now()->modify('-1 hour'))));
        $future = Clock::now()->modify('+1 hour');
        $this->results->announce($this->coord, $this->category, $future);
        $this->assertSame([], $this->publicAwards(), 'ileri tarihli ilan zamanı gelmeden görünmez');
        // Başka kategori ilan edilmişken (tohumdaki hikâye/lise) bekleyen kategori listelenmez
        $listed = collect($this->reader->page(2026, null)['categories']);
        $this->assertTrue($listed->contains('state', 'announced'));
        $this->assertFalse($listed->contains('categoryId', $this->category), 'bekleyen kategori ipucu vermez');
        $this->assertFalse($listed->contains('state', 'held'));
        // Yazar bildirimi de ilan anında görünür
        $queued = DB::table('notifications')->where('account_id', $this->authors[0])->where('kind', 'result')->where('channel', 'in_app')->pluck('scheduled_for');
        $this->assertNotEmpty($queued);
        foreach ($queued as $q) {
            $this->assertGreaterThanOrEqual($future->getTimestamp() - 1, Clock::parse($q)->getTimestamp());
        }
        $this->assertFalse(collect(app(NotifyService::class)->list($this->authors[0])['items'])->contains('kind', 'result'));
        $this->assertFalse($this->results->breakdown($this->authors[0], $this->works[0])['published']);
        // İlan beklerken geri alınan ödülün yerine yükselen ödül de ilan anını bekler
        $first = $this->activeAwards()->firstWhere('kind', 'first');
        $this->assertSame($this->works[0], $first->work_id);
        $this->awards->revoke($this->coord, $first->id, ['boardCaseId' => $this->boardCase($this->works[0]), 'reason' => 'Kurul intihali doğruladı.']);
        foreach ($this->activeAwards() as $a) {
            $this->assertGreaterThanOrEqual($future->getTimestamp(), Clock::parse($a->announced_at)->getTimestamp(), 'yükselen ödül ilandan önce okura görünmez');
        }
        $this->assertSame([], $this->publicAwards());
        // İlan anı geldi (zamanı öne çek)
        $past = Clock::db(Clock::now()->modify('-1 minute'));
        DB::table('awards')->where('category_id', $this->category)->whereNotNull('announced_at')->update(['announced_at' => $past]);
        DB::table('category_results')->where('category_id', $this->category)->update(['announce_at' => $past, 'announced_at' => $past]);
        DB::table('work_results')->where('category_id', $this->category)->update(['published_at' => $past]);
        $shown = $this->publicAwards();
        $this->assertContains(['first', $this->works[1]], $shown);
        $this->assertContains(['second', $this->works[2]], $shown);
        $this->assertTrue($this->results->breakdown($this->authors[1], $this->works[1])['published']);

        // ---- yarışmadan çıkarma ödülü düşürür; kaldırılınca geri gelir
        $sanctions = app(SanctionsService::class);
        $dq = $this->boardCase($this->works[2]);
        $sanctions->apply($this->coord, ['penName' => $this->pen($this->authors[2]), 'kind' => 'disqualification', 'reasonCode' => 'plagiarism',
            'reason' => 'Kurul eserin yarışmadan çıkarılmasına karar verdi.', 'workId' => $this->works[2], 'boardCaseId' => $dq, 'days' => null]);
        $this->assertFalse(collect($this->publicAwards())->contains(fn ($x) => $x[1] === $this->works[2]), 'çıkarılan eserin ödülü okura görünmez');
        $sid = (string) DB::table('sanctions')->where('board_case_id', $dq)->value('id');
        $sanctions->lift($this->coord, $sid, ['reason' => 'İtiraz üzerine kurul kararını kaldırdı.']);
        $this->assertContains(['second', $this->works[2]], $this->publicAwards(), 'çıkarma kalkınca ödül geri gelir');

        // ---- yayından kaldırılan eserin ödülü herkese açık listede görünmez
        DB::table('works')->where('id', $this->works[1])->update(['status' => 'removed']);
        $this->assertFalse(collect($this->publicAwards())->contains(fn ($x) => $x[1] === $this->works[1]));
        DB::table('works')->where('id', $this->works[1])->update(['status' => 'completed']);

        // ---- ilandan sonra yeniden hesap: onaylanıp ilan edilene dek yazar yeni sayıları görmez
        $this->results->compute($this->coord, $this->category, 'Hesap hatası düzeltildi.');
        $this->assertFalse($this->results->breakdown($this->authors[1], $this->works[1])['published']);
        $this->assertSame([], $this->results->mine($this->authors[1], 2026));

        // ---- art arda iki geri alma aynı sıraya iki ödül çıkarmaz (satır kilidi; eşzamanlılık PHP'de sırayla sınanır)
        $act = $this->activeAwards();
        $a1 = $act->first(fn ($a) => $a->work_id === $this->works[1] && $a->kind === 'first');
        $a2 = $act->first(fn ($a) => $a->work_id === $this->works[2] && $a->kind === 'second');
        $c1 = $this->boardCase($this->works[1]);
        $c2 = $this->boardCase($this->works[2]);
        $this->awards->revoke($this->coord, $a1->id, ['boardCaseId' => $c1, 'reason' => 'Kurul kararı birinci.']);
        $this->awards->revoke($this->coord, $a2->id, ['boardCaseId' => $c2, 'reason' => 'Kurul kararı ikinci.']);
        $after = $this->activeAwards();
        foreach (array_slice($this->works, 0, 3) as $w) {
            $this->assertFalse($after->contains('work_id', $w), 'geri alınan eserler ödülsüz');
        }
        $kinds = $after->pluck('kind')->all();
        $this->assertSame(count($kinds), count(array_unique($kinds)), 'aynı türde iki ödül yok');
        // Aynı ödülü iki kez geri alma ikinci yaptırımı yazmaz
        $this->assertSame('revoked', $this->code(fn () => $this->awards->revoke($this->coord, $a1->id, ['boardCaseId' => $c1, 'reason' => 'Kurul kararı yine.'])));
    }
}
