<?php

namespace Tests\Unit;

use App\Modules\Judging\Results;
use PHPUnit\Framework\TestCase;

/** Saf sonuç hesabı (results.ts): hakem puanı birleştirme, birleşik puan, uygunluk, eşitlik ve ödül dağılımı. */
class JudgingResultsTest extends TestCase
{
    private const PARAMS = ['judgeWeight' => 0.6, 'readerWeight' => 0.4, 'bonusPct' => 5, 'minVotes' => 3, 'finalHeld' => false];

    private static function input(array $o): array
    {
        return ['status' => 'completed', 'noncompeting' => false, 'accuracyError' => false, 'judgeScore' => 80, 'accuracyAvg' => 80,
            'dailyAvg' => 0.8, 'voteAvg' => 0.8, 'voteCount' => 5, 'serial' => true, 'regular' => false, 'shortlisted' => false, ...$o];
    }

    private static function by(array $rows): array
    {
        return array_column($rows, null, 'workId');
    }

    public function test_hakem_puani_ucte_ortanca_ikide_ortalama(): void
    {
        $this->assertEqualsWithDelta(85, Results::combineJudges([80, 90]), 1e-9);
        $this->assertEqualsWithDelta(85, Results::combineJudges([60, 90, 85]), 1e-9);
        $this->assertNull(Results::combineJudges([]));
    }

    public function test_birlesik_puan_agirliklar_duzenlilik_ve_uygunluk_nedenleri(): void
    {
        $by = self::by(Results::compute([
            self::input(['workId' => 'a', 'judgeScore' => 90, 'regular' => true]),
            self::input(['workId' => 'b', 'judgeScore' => 90]),
            self::input(['workId' => 'c', 'voteCount' => 2]),
            self::input(['workId' => 'd', 'accuracyError' => true]),
            self::input(['workId' => 'e', 'status' => 'incomplete']),
            self::input(['workId' => 'f', 'noncompeting' => true]),
            self::input(['workId' => 'g', 'judgeScore' => null]),
        ], self::PARAMS));
        $this->assertEqualsWithDelta(90.3, $by['a']['combined'], 1e-9, '0,6×90 + 0,4×80 = 86, %5 ek puan 4,3');
        $this->assertEqualsWithDelta(86, $by['b']['combined'], 1e-9);
        $this->assertSame(1, $by['a']['rank']);
        $this->assertSame(2, $by['b']['rank']);
        $this->assertSame('min_votes', $by['c']['reason']);
        $this->assertNull($by['c']['readerScore'], 'en az oy yoksa okur puanı hesaplanmaz');
        $this->assertSame('accuracy_error', $by['d']['reason']);
        $this->assertSame('incomplete', $by['e']['reason']);
        $this->assertSame('noncompeting', $by['f']['reason']);
        $this->assertSame('not_judged', $by['g']['reason']);
        $this->assertNull($by['d']['rank']);
    }

    public function test_esitlikte_hakem_puani_sonra_dogruluk_hepsi_ayniysa_sira_paylasilir(): void
    {
        $r = Results::compute([
            self::input(['workId' => 'x', 'judgeScore' => 90, 'dailyAvg' => 0.7, 'voteAvg' => 0.7]),
            self::input(['workId' => 'y', 'judgeScore' => 80, 'dailyAvg' => 0.85, 'voteAvg' => 0.85]),
            self::input(['workId' => 'p', 'judgeScore' => 70, 'accuracyAvg' => 70]),
            self::input(['workId' => 'q', 'judgeScore' => 70, 'accuracyAvg' => 70]),
        ], self::PARAMS);
        $by = self::by($r);
        $this->assertSame([1, 2, 3, 3], [$by['x']['rank'], $by['y']['rank'], $by['p']['rank'], $by['q']['rank']]);
        $this->assertTrue($by['p']['tie'] && $by['q']['tie']);
        $pl = Results::placements($r, false, false);
        $this->assertSame(['third'], $pl['p']);
        $this->assertSame(['third'], $pl['q']);
        $this->assertSame(['second', 'readers_choice'], $pl['y'], 'Okurların Seçimi yalnızca okur puanıyla');
        $none = Results::placements($r, false, true);
        $this->assertSame(['readers_choice'], array_merge(...array_values($none)), 'ödüle değer eser yok');
    }

    public function test_final_yapildiysa_odul_yalnizca_kisa_listeye(): void
    {
        $r = Results::compute([
            self::input(['workId' => 'k', 'judgeScore' => 70, 'shortlisted' => true]),
            self::input(['workId' => 'l', 'judgeScore' => 95, 'shortlisted' => false]),
        ], [...self::PARAMS, 'finalHeld' => true]);
        $this->assertSame(1, self::by($r)['k']['rank']);
        $pl = Results::placements($r, true, false);
        $this->assertSame(['first'], $pl['k']);
        $this->assertSame(['readers_choice'], $pl['l']);
    }

    public function test_kesif_odulu_ve_gruplarda_ayri_derece(): void
    {
        $r = Results::compute([
            self::input(['workId' => 'a', 'judgeScore' => 90, 'path' => 'theme', 'group' => 'new']),
            self::input(['workId' => 'b', 'judgeScore' => 80, 'path' => 'theme', 'group' => 'master']),
            self::input(['workId' => 'c', 'judgeScore' => 70, 'path' => 'theme', 'group' => 'new']),
            self::input(['workId' => 'f', 'judgeScore' => 95, 'path' => 'free', 'group' => 'new']),
            self::input(['workId' => 'g', 'judgeScore' => 60, 'path' => 'free', 'group' => 'new']),
        ], self::PARAMS);
        $pl = Results::placements($r, false, false);
        $this->assertSame('first', $pl['a'][0]);
        $this->assertSame('first', $pl['b'][0], 'Usta Kalemler kendi grubunda birinci');
        $this->assertSame('second', $pl['c'][0]);
        $this->assertSame('discovery', $pl['f'][0], 'Serbest Yol: Keşif Ödülü');
        $this->assertArrayNotHasKey('g', $pl);
    }
}
