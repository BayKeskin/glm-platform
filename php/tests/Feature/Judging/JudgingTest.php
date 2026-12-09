<?php

namespace Tests\Feature\Judging;

use App\Support\Clock;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/** Tohumlanmış veritabanında baştan sona bir hakem turu (E3…E6; judging.test.ts). */
class JudgingTest extends JudgingCase
{
    public function test_hakem_turu_beyan_kod_dagitim_kor_puanlama_ucuncu_hakem_kilit_ve_sonuc(): void
    {
        $this->build('letter', 'everyone', 4, 3);
        [$j0, $j1, $j2, $j3] = $this->judges;
        // Beyan imzalanmadan atama görünmez ve dağıtım imzasız hakemi seçmez
        $this->assertSame(['signed' => false, 'rounds' => []], $this->judge->home($j0));
        foreach ([$j0, $j1, $j2] as $j) {
            $this->sign($j);
        }
        // dördüncü hakem birinci yazarı tanıyor
        $this->sign($j3, [['penName' => $this->pen($this->authors[0]), 'reason' => 'friendship']]);

        $this->assertSame('forbidden', $this->code(fn () => $this->rounds->save($j0, [])));
        $this->saveRound('preliminary', 2, 15, 2, '2026-06-01T00:00:00+03:00', '2099-06-20T00:00:00+03:00');
        $cat = fn () => collect($this->rounds->page($this->coord, $this->season)['categories'])->firstWhere('categoryId', $this->category);
        $roundId = $cat()['rounds'][0]['roundId'];
        $this->assertContains('no_codes', $cat()['rounds'][0]['blockers']);
        $this->assertSame('no_codes', $this->code(fn () => $this->rounds->open($this->coord, $roundId)));

        $this->rounds->codes($this->coord, $this->category);
        $this->assertSame(0, $this->rounds->distribute($this->coord, $roundId)['short']);
        $assigned = $this->assigned($roundId);
        $this->assertCount(6, $assigned);
        $this->assertFalse(collect($assigned)->contains(fn ($x) => $x->judge_account_id === $j3 && $x->work_id === $this->works[0]),
            'çatışma beyan edilen yazarın eseri o hakeme gitmez');
        $this->assertCount(3, $cat()['codeMap']);
        $this->rounds->open($this->coord, $roundId);

        // Kimliksiz görünüm: yazar rumuzu yanıtta hiç yok
        $first = $assigned[0];
        $view = $this->judge->work($first->judge_account_id, $first->blind_code);
        $this->assertNotEmpty($view['parts'][0]['body']);
        $json = json_encode($view, JSON_UNESCAPED_UNICODE);
        foreach ($this->authors as $a) {
            $this->assertStringNotContainsString($this->pen($a), $json, 'rumuz hakem ekranına sızmaz');
        }
        $this->assertSame('forbidden', $this->code(fn () => $this->judge->work($this->coord, $first->blind_code)));

        // Puanlar: ilk eser için 60 ve 95 (fark 35 > 15 → üçüncü hakem)
        $byCode = [];
        foreach ($assigned as $a) {
            $byCode[$a->blind_code][] = $a->judge_account_id;
        }
        $codeOf = fn ($w) => collect($assigned)->firstWhere('work_id', $w)->blind_code;
        [$c0, $c1, $c2] = array_map($codeOf, $this->works);
        [$a0, $b0] = $byCode[$c0];
        $this->judge->submit($a0, $c0, $this->scoreBody(60));
        $this->judge->submit($b0, $c0, $this->scoreBody(95));
        $tb = DB::table('judge_assignments')->where('round_id', $roundId)->where('blind_code', $c0)->where('is_tiebreak', true)->first(['id', 'judge_account_id']);
        $this->assertNotNull($tb, 'üçüncü hakem atandı');
        // Gönderilen puan kilitli; koordinatör kilidi açınca yeniden gönderilir
        $this->assertSame('locked', $this->code(fn () => $this->judge->submit($a0, $c0, $this->scoreBody(61))));
        $aId = (string) DB::table('judge_assignments')->where('round_id', $roundId)->where('judge_account_id', $a0)->where('blind_code', $c0)->value('id');
        $this->rounds->unlock($this->coord, $aId, 'Hakem ölçütü yanlış girdiğini bildirdi.');
        $this->judge->submit($a0, $c0, $this->scoreBody(62));
        $this->assertTrue(DB::table('audit_log')->where('action', 'judging.unlock')->where('subject_id', $aId)->exists(), 'kilit açma kayda düştü');
        $this->judge->submit($tb->judge_account_id, $c0, $this->scoreBody(80));

        // İkinci eser: doğruluk hatası işaretlendi; ilmî ekip doğrulamadan tur kilitlenmez
        [$a1, $b1] = $byCode[$c1];
        $this->judge->submit($a1, $c1, $this->scoreBody(90, ['seriousAccuracyError' => true, 'accuracyErrorNote' => 'Hadis kaynağı yanlış aktarılmış.']));
        $this->judge->submit($b1, $c1, $this->scoreBody(88));
        [$a2, $b2] = $byCode[$c2];
        $this->judge->submit($a2, $c2, $this->scoreBody(70));
        $this->judge->submit($b2, $c2, $this->scoreBody(72));
        $this->assertSame('accuracy_pending', $this->code(fn () => $this->rounds->lock($this->coord, $roundId, 'Süre doldu.')));
        $flag = collect($this->rounds->page($this->theologian, $this->season)['accuracyFlags'])->firstWhere('blindCode', $c1);
        $this->assertNotNull($flag);
        $this->assertSame('forbidden', $this->code(fn () => $this->rounds->accuracy($this->coord, $flag['assignmentId'], ['verdict' => 'confirmed', 'note' => 'Doğrulandı.'])));
        $this->rounds->accuracy($this->theologian, $flag['assignmentId'], ['verdict' => 'confirmed', 'note' => 'Kaynakta böyle değil.']);
        $this->rounds->lock($this->coord, $roundId, 'Bütün puanlar geldi.');
        // Kilitli turda puan değişmez (veritabanı da reddeder)
        try {
            DB::table('judge_scores')->where('assignment_id', $aId)->update(['theme_fit' => 1]);
            $this->fail('kilitli puan güncellendi');
        } catch (QueryException $e) {
            $this->assertStringContainsString('değiştirilemez', $e->getMessage());
        }

        // Sonuç: hesap, iki ayrı onay, ilan
        $this->results->compute($this->coord, $this->category, null);
        $rows = collect(collect($this->results->page($this->coord, $this->season)['categories'])->firstWhere('categoryId', $this->category)['rows']);
        $row = fn ($w) => $rows->firstWhere('workId', $w);
        $this->assertSame('accuracy_error', $row($this->works[1])['reason']);
        $this->assertEqualsWithDelta(80, $row($this->works[0])['judgeScore'], 1e-9, 'üç puanın ortancası (62, 80, 95)');
        $this->assertSame(1, $row($this->works[0])['rank']);
        $this->assertSame(2, $row($this->works[2])['rank']);
        $this->assertSame('not_approved', $this->code(fn () => $this->results->announce($this->coord, $this->category, Clock::now())));
        $this->results->approve($this->coord, $this->category, 'coordinator', null);
        $this->give($this->coord, 'data_officer');
        $this->assertSame('same_person', $this->code(fn () => $this->results->approve($this->coord, $this->category, 'data_officer', null)));
        $this->results->approve($this->dataOff, $this->category, 'data_officer', null);
        $this->results->announce($this->coord, $this->category, Clock::now()->modify('-1 second'));

        $pc = collect($this->reader->page(2026, $this->category)['categories'])->firstWhere('categoryId', $this->category);
        $this->assertSame('announced', $pc['state']);
        $this->assertSame([['first', $this->works[0]], ['second', $this->works[2]], ['readers_choice', $this->works[0]]], $this->publicAwards());
        // Yazarın dökümü: gerekçe kimliksiz, itiraz süresi açık
        $bd = $this->results->breakdown($this->authors[0], $this->works[0]);
        $this->assertTrue($bd['published']);
        $this->assertSame(1, $bd['rank']);
        foreach ($bd['rationales'] as $r) {
            $this->assertMatchesRegularExpression('/^[A-Z]$/', $r['label']);
        }
        $this->assertTrue($bd['appeal']['open']);
        $this->assertSame('not_found', $this->code(fn () => $this->results->breakdown($this->authors[1], $this->works[0])));
        $this->assertSame([['workId' => $this->works[0], 'title' => 'Sınama Eseri 0']], $this->results->mine($this->authors[0], 2026));

        // Ödül geri alma: kurul kararı şart; sıradaki eser yükselir ve ilan güncellenir
        $firstAward = collect($this->awards->page($this->coord, $this->season)['items'])
            ->first(fn ($a) => $a['categoryId'] === $this->category && $a['kind'] === 'first');
        $this->assertSame('no_board_case', $this->code(fn () => $this->awards->revoke($this->coord, $firstAward['awardId'],
            ['boardCaseId' => $firstAward['awardId'], 'reason' => 'Kurul kararı olmadan.'])));
        $bc = $this->boardCase($this->works[0]);
        $this->awards->revoke($this->coord, $firstAward['awardId'], ['boardCaseId' => $bc, 'reason' => 'Kurul intihali doğruladı.']);
        $pc2 = collect($this->reader->page(2026, $this->category)['categories'])->firstWhere('categoryId', $this->category);
        $this->assertSame([['first', $this->works[2], true], ['readers_choice', $this->works[2], true]],
            array_map(fn ($a) => [$a['kind'], $a['workId'], $a['promoted']], $pc2['awards']));
        $this->assertNotEmpty($pc2['updateNote']);
        $this->assertSame('award_revoked', DB::table('sanctions')->where('board_case_id', $bc)->value('kind'));
    }
}
