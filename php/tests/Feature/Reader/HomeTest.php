<?php

namespace Tests\Feature\Reader;

use App\Http\Controllers\Reader\HomeController;
use App\Modules\Reader\HomeService;
use Tests\TestCase;

/** O-01 (home.service.test.ts karşılığı ve ekran). */
class HomeTest extends TestCase
{
    private function issue(string $corner, ?string $viewer = null): array
    {
        return app(HomeService::class)->issue(['corner' => $corner, 'level' => 'high', 'section' => 'everyone'], $viewer);
    }

    public function test_kapak_her_zaman_gunun_listesinin_birincisidir(): void
    {
        $i = $this->issue('tefrika');
        $this->assertCount(10, $i['top10']);
        $this->assertSame($i['top10'][0]['workId'], $i['cover']['workId']);
        $this->assertNull($i['cover']['continuePartNo']);
        $this->assertNull($i['empty']);
    }

    public function test_onaylanmis_icerik_yoksa_bos_durum_doner(): void
    {
        $i = $this->issue('siir');
        $this->assertNull($i['cover']);
        $this->assertSame('poem', $i['empty']['genre']);
    }

    public function test_rastgele_oneri_listede_olmaz_ve_gun_icinde_sabittir(): void
    {
        $a = $this->issue('tefrika');
        $b = $this->issue('tefrika');
        $ra = collect($a['columns'])->firstWhere('kind', 'random')['work'];
        $this->assertNotNull($ra);
        $this->assertNotContains($ra['workId'], array_column($a['top10'], 'workId'));
        $this->assertSame($ra['workId'], collect($b['columns'])->firstWhere('kind', 'random')['work']['workId']);
    }

    public function test_gecersiz_secim_varsayilana_doner(): void
    {
        $this->assertSame('tefrika', HomeController::query(['corner' => 'yok', 'level' => 'adult'])['corner']);
        $this->assertSame('high', HomeController::query(['corner' => 'yok', 'level' => 'adult'])['level']);
        $this->assertSame('deneme', HomeController::query(['corner' => 'deneme'])['corner']);
        $this->assertNull(HomeController::query(['date' => '2027-02-30'])['date']);
    }

    public function test_ana_sayfa_misafire_ve_uyeye_acilir(): void
    {
        $i = $this->issue('tefrika');
        $this->get('/')->assertOk()->assertSee($i['cover']['title'])->assertSee('Haftanın İlk 10’u', false);
        $this->get('/?corner=siir')->assertOk()->assertSee('Henüz yayınlamaya uygun veya onaylanmış bir eser bulunmamaktadır.')->assertSee('İlk yazan sen ol');
        $this->as('serpil')->get('/')->assertOk();
    }
}
