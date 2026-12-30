<?php

namespace Tests\Feature;

use Tests\TestCase;

class SystemTest extends TestCase
{
    public function test_ana_sayfa_ve_guvenlik_basliklari(): void
    {
        $r = $this->get('/');
        $r->assertOk();
        $r->assertHeader('X-Frame-Options', 'DENY');
        $r->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString("script-src 'self'", $r->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('no-store', $r->headers->get('Cache-Control'));
        $r->assertSee('Tefrika');
    }

    public function test_css_ve_js_adresi_icerige_gore_surumludur(): void
    {
        $html = $this->get('/')->assertOk()->getContent();
        foreach (['css/base.css', 'css/home.css', 'js/qlm.js'] as $path) {
            $v = substr(md5_file(public_path($path)), 0, 10);
            $this->assertStringContainsString(asset($path).'?v='.$v.'"', $html);
        }
        $this->assertDoesNotMatchRegularExpression('/(href|src)="[^"]+\.(css|js)"/', $html);
    }

    public function test_bulunamayan_sayfa(): void
    {
        $this->get('/olmayan-bir-sayfa')->assertNotFound()->assertSee(t('notFound.title'));
    }

    public function test_kurulum_anahtarsiz_acilmaz(): void
    {
        $this->get('/kurulum')->assertOk()->assertDontSee(t('setup.checksTitle'));
        $this->post('/kurulum', ['key' => 'yanlis'])->assertForbidden()->assertSee(t('setup.wrongKey'));
    }

    public function test_kurulum_denetimi(): void
    {
        $r = $this->post('/kurulum', ['key' => 'sinama-anahtari']);
        $r->assertOk()->assertSee(t('setup.checksTitle'))->assertSee(t('setup.migrationsNone'));
        $r->assertSee(t('setup.checkTrigger'));
    }

    public function test_kurulum_deneme_siniri(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/kurulum', ['key' => 'yanlis'.$i]);
        }
        $this->post('/kurulum', ['key' => 'sinama-anahtari'])->assertStatus(429);
    }

    public function test_kurulum_kapaliyken_yok(): void
    {
        config(['qlm.setup_key' => '']);
        $this->get('/kurulum')->assertNotFound();
    }

    public function test_cikis_oturumu_kapatir(): void
    {
        $this->get('/cikis')->assertRedirect('/');
    }
}
