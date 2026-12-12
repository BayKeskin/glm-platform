<?php

namespace Tests\Unit;

use App\Modules\Works\StudioRules;
use App\Support\DocText;
use App\View\Prose;
use PHPUnit\Framework\TestCase;

/** Stüdyo kuralları ve düzenlilik (works/rules.test.ts) ile editör metni ↔ belge (contracts text). */
class StudioRulesTest extends TestCase
{
    private function cad(array $days, array $over = []): array
    {
        return StudioRules::cadence($over['today'] ?? '2027-03-12', $over['pace'] ?? 'daily', $days, $over['excluded'] ?? [],
            ['weeklyBreak' => 1, 'maxMissedDays' => 3]);
    }

    public function test_kurallar_seasons_rules_icinden_okunur_eksik_anahtar_varsayilana_duser(): void
    {
        $r = StudioRules::from(['weekly_break' => 2, 'typo_fix_hours' => 12]);
        $this->assertSame(2, $r['weeklyBreak']);
        $this->assertSame(12, $r['typoFixHours']);
        $this->assertSame(3, $r['maxMissedDays']);
    }

    public function test_gun_hesabi_hafta_basini_pazartesi_alir(): void
    {
        $this->assertSame('2027-03-08', StudioRules::weekStart('2027-03-12'));
        $this->assertSame('2027-02-28', StudioRules::addDays('2027-03-01', -1));
    }

    public function test_saat_diliminde_gun_ve_gun_baslangici(): void
    {
        $this->assertSame('2027-03-12', StudioRules::dayIn('Europe/Istanbul', '2027-03-11T21:30:00Z'));
        $this->assertSame('2027-03-11T21:00:00+00:00', StudioRules::dayStart('2027-03-12', 'Europe/Istanbul')->format('c'));
    }

    public function test_her_gun_gonderen_eser_listeden_cikmaz_ve_ara_kullanmaz(): void
    {
        $r = $this->cad(['2027-03-08', '2027-03-09', '2027-03-10', '2027-03-11', '2027-03-12'])['cadence'];
        $this->assertFalse($r['delisted']);
        $this->assertSame(0, $r['breakUsed']);
        $this->assertSame(3, $r['daysLeft']);
    }

    public function test_bir_bos_gun_ara_hakkidir_ikincisi_hakki_asar(): void
    {
        $one = $this->cad(['2027-03-08', '2027-03-10', '2027-03-11', '2027-03-12'])['cadence'];
        $this->assertSame(1, $one['breakUsed']);
        $this->assertFalse($one['overBreak']);
        $two = $this->cad(['2027-03-08', '2027-03-11', '2027-03-12'])['cadence'];
        $this->assertSame(2, $two['breakUsed']);
        $this->assertTrue($two['overBreak']);
    }

    public function test_ust_uste_uc_bos_gun_eseri_listeden_cikarir(): void
    {
        $r = $this->cad(['2027-03-08'])['cadence'];
        $this->assertTrue($r['delisted']);
        $this->assertSame(0, $r['daysLeft']);
        $warn = $this->cad(['2027-03-08', '2027-03-09'])['cadence'];
        $this->assertFalse($warn['delisted']);
        $this->assertSame(1, $warn['daysLeft']);
    }

    public function test_kesinti_gunu_sayilmaz_ve_seriyi_bozmaz(): void
    {
        $r = $this->cad(['2027-03-08'], ['excluded' => ['2027-03-10' => true]]);
        $this->assertFalse($r['cadence']['delisted']);
        $this->assertArrayNotHasKey('2027-03-10', $r['missed']);
    }

    public function test_gun_asiri_tempoda_iki_gunde_bir_gonderim_yeterlidir(): void
    {
        $r = $this->cad(['2027-03-08', '2027-03-10', '2027-03-12'], ['pace' => 'alternate'])['cadence'];
        $this->assertSame(0, $r['breakUsed']);
        $this->assertFalse($r['delisted']);
    }

    public function test_gonderim_yoksa_duzenlilik_hesaplanmaz(): void
    {
        $this->assertNull($this->cad([])['cadence']);
    }

    public function test_editor_metni_belgeye_ve_geri_doner(): void
    {
        $text = "## Ara başlık\n\nİlk *eğik* paragraf\nsürüyor.\n\n***\n\n{{alıntı:|Bakara 2:255|Allah, O'ndan başka ilah yoktur.}}";
        $doc = DocText::toDoc($text);
        $this->assertSame(['heading', 'paragraph', 'scene_break', 'scripture'], array_column($doc['content'], 'type'));
        $this->assertSame([['type' => 'italic']], $doc['content'][1]['content'][1]['marks']);
        $this->assertSame('İlk *eğik* paragraf sürüyor.', explode("\n\n", DocText::toText($doc))[1]);
        $this->assertNull($doc['content'][3]['sourceId']);
        $this->assertSame(11, DocText::words($doc));
        $marked = DocText::toDoc('Bir **kalın** ve ***ikisi*** ile *eğik* söz.');
        $nodes = $marked['content'][0]['content'];
        $this->assertSame([['type' => 'bold']], $nodes[1]['marks']);
        $this->assertSame([['type' => 'bold'], ['type' => 'italic']], $nodes[3]['marks']);
        $this->assertSame([['type' => 'italic']], $nodes[5]['marks']);
        $this->assertSame('Bir **kalın** ve ***ikisi*** ile *eğik* söz.', DocText::toText($marked));
        $this->assertStringContainsString('<strong>kalın</strong>', Prose::render($marked, false));
        $this->assertStringContainsString('<strong><em>ikisi</em></strong>', Prose::render($marked, false));
        $poem = DocText::toDoc("bir\niki\n\nüç", 'poetry');
        $this->assertSame(3, DocText::lines($poem));
    }
}
