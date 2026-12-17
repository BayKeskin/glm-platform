<?php

namespace Tests\Unit;

use App\Modules\Judging\Results;
use App\Modules\Ranking\Ranking;
use PHPUnit\Framework\TestCase;

/** Günlük liste hesabının saf kısmı (ranking.test.ts). */
class RankingTest extends TestCase
{
    private const P = ['wReads' => 0.35, 'wVotes' => 0.35, 'wContinuation' => 0.2, 'wConsistency' => 0.1, 'bonusPct' => 5, 'minVotes' => 3];

    private static function row(string $id, array $o = []): array
    {
        return ['workId' => $id, 'reads' => 10, 'voteCount' => 5, 'voteAvg' => 0.8, 'continuation' => 0.5, 'missedDays' => 0, 'windowDays' => 7,
            'serial' => true, 'eligible' => true, 'submittedAt' => 1000, 'firstPublishedAt' => null, ...$o];
    }

    public function test_okuma_bileseni_kategorideki_en_yuksege_gore_olceklenir(): void
    {
        [$a, $b] = Ranking::scoreCategory([self::row('a', ['reads' => 10]), self::row('b', ['reads' => 5])], self::P);
        $this->assertEquals(1, $a['read']);
        $this->assertEquals(0.5, $b['read']);
    }

    public function test_en_az_oy_sartinin_altinda_begeni_bileseni_sifir_sayilir(): void
    {
        [$a] = Ranking::scoreCategory([self::row('a', ['voteCount' => 2])], self::P);
        $this->assertEquals(0, $a['vote']);
    }

    public function test_duzenlilik_ek_puani_yalnizca_bos_gunu_olmayan_eserde(): void
    {
        [$full, $miss] = Ranking::scoreCategory([self::row('a'), self::row('b', ['missedDays' => 1])], self::P);
        $this->assertGreaterThan($miss['total'], $full['total']);
        $plain = 0.35 + 0.35 * 0.8 + 0.2 * 0.5 + 0.1;
        $this->assertEquals(round($plain * 1.05 * 1e5) / 1e5, $full['total']);
    }

    public function test_editor_puani_bileseni_agirlikla_toplama_katilir(): void
    {
        $p = ['wReads' => 0.3, 'wVotes' => 0.3, 'wContinuation' => 0.1, 'wConsistency' => 0.05, 'wEditor' => 0.25, 'bonusPct' => 0, 'minVotes' => 3];
        [$hi, $lo] = Ranking::scoreCategory([self::row('a', ['editorAvg' => 0.9]), self::row('b', ['editorAvg' => 0.5])], $p);
        $this->assertEquals(0.9, $hi['editor']);
        $this->assertEqualsWithDelta(0.25 * 0.4, $hi['total'] - $lo['total'], 0.0001);
        [$none] = Ranking::scoreCategory([self::row('c')], $p);
        $this->assertEquals(0, $none['editor']);
    }

    public function test_hakem_olcut_agirliklari_yediye_tamamlanir_eski_sezonda_yeni_ikisi_sifirdir(): void
    {
        $this->assertEqualsWithDelta(1.0, array_sum(Results::DEFAULT_WEIGHTS), 0.0001);
        $this->assertCount(7, Results::COLS);
        $old = Results::weights(['judge_weights' => ['theme_fit' => 0.2, 'accuracy' => 0.2, 'literary_value' => 0.25, 'originality' => 0.2, 'reader_impact' => 0.15]]);
        $this->assertSame(0.0, $old['depth']);
        $this->assertSame(0.0, $old['plot']);
        $this->assertEqualsWithDelta(1.0, array_sum($old), 0.0001);
    }

    public function test_esitlikte_begeni_devam_sonra_erken_gonderim_sirayi_belirler(): void
    {
        $s = Ranking::scoreCategory([self::row('late', ['submittedAt' => 2000]), self::row('early', ['submittedAt' => 1000])], self::P);
        $this->assertSame(['early', 'late'], array_column(Ranking::buildLists($s, 0)['top10'], 'workId'));
    }

    public function test_uygun_olmayan_eser_listeye_girmez_ondan_az_eser_oldugu_kadar_yayimlanir(): void
    {
        $s = Ranking::scoreCategory([self::row('a'), self::row('b', ['eligible' => false])], self::P);
        $this->assertSame(['a'], array_column(Ranking::buildLists($s, 0)['top10'], 'workId'));
    }

    public function test_yeni_eserler_yalnizca_ilk_yedi_gundeki_eserleri_gosterir(): void
    {
        $day = strtotime('2027-03-12T00:00:00Z') * 1000;
        $s = Ranking::scoreCategory([self::row('yeni', ['firstPublishedAt' => $day - 2 * 86_400_000]),
            self::row('eski', ['firstPublishedAt' => $day - 30 * 86_400_000])], self::P);
        $this->assertSame(['yeni'], array_column(Ranking::buildLists($s, $day)['new_works'], 'workId'));
    }
}
