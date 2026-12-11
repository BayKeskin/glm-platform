<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Beklenmeyen hata sayfası: oturum düşmüş gibi görünmez; yeni kod yüklenip göç uygulanmadığında
 * (K-06'da registration_invites.role yokken olduğu gibi) anlaşılır "güncelleme bekliyor" uyarısı çıkar.
 */
class ErrorPageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.debug' => false]);
        // Eksik sütun: göç uygulanmadan yüklenen kodun yaptığı sorgu.
        Route::middleware('web')->get('/_sinama/eksik-sutun', fn () => DB::table('registration_invites')->get(['olmayan_sutun']));
    }

    public function test_gocu_bekleyen_sorgu_hatasi_ustada_kurulum_ipucu_gosterir_oturum_gorunur_kalir(): void
    {
        DB::table('schema_migrations')->where('name', '0008_gorevli_davet.sql')->delete();

        $res = $this->as('serpil')->get('/_sinama/eksik-sutun')->assertStatus(503);
        $res->assertSee(t('error.migrationPending'))
            ->assertSee('0008_gorevli_davet.sql')
            ->assertSee('/kurulum')
            ->assertSee(t('error.incident', ['id' => '']), false)
            ->assertSee('hdr-name', false)->assertDontSee('hdr-login', false);
    }

    public function test_gocu_bekleyen_sorgu_hatasi_okura_ipucu_gostermez(): void
    {
        DB::table('schema_migrations')->where('name', '0008_gorevli_davet.sql')->delete();

        $this->as('zeynep')->get('/_sinama/eksik-sutun')->assertStatus(503)
            ->assertSee(t('error.migrationPending'))
            ->assertDontSee('0008_gorevli_davet.sql')
            ->assertDontSee('/kurulum');
        $this->getJson('/_sinama/eksik-sutun')->assertStatus(503)->assertJsonPath('error.code', 'migration_pending');
    }

    public function test_gocler_tamamken_beklenmeyen_hata_500_ve_oturum_gorunur_kalir(): void
    {
        $res = $this->as('serpil')->get('/_sinama/eksik-sutun')->assertStatus(500);
        $res->assertSee(t('error.internal'))->assertDontSee(t('error.migrationPending'));
        $res->assertSee('hdr-name', false)->assertDontSee('hdr-login', false);
    }
}
