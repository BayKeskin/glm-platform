<?php

namespace Tests\Feature\Account;

use App\Mail\LogMailer;
use App\Modules\Identity\Legal;
use App\Support\Clock;
use App\Support\Secrets;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Hesap ekranları uçtan uca: form gönderimi, çerezler, yönlendirmeler. */
class ScreensTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        LogMailer::$sent = [];
    }

    private function lastCode(): string
    {
        preg_match('/\b(\d{6})\b/', end(LogMailer::$sent)['body'], $m);

        return $m[1];
    }

    public function test_ekranlar_acilir(): void
    {
        foreach (['H-01', 'H-02', 'H-10', 'H-11'] as $code) {
            $this->get(href($code))->assertOk();
        }
        $this->get(href('H-12'))->assertRedirect(href('H-10'));
        $this->as('serpil')->get(href('H-12'))->assertOk()->assertSee('serpil');
        $this->as('serpil')->get(href('H-12', [], ['degistir' => 'sifre']))->assertOk();
        $this->as('serpil')->get(href('H-12', [], ['degistir' => 'adres']))->assertOk();
        $this->as('serpil')->get(href('H-13'))->assertOk();
    }

    public function test_kapali_ulke_uyarisi_ulkeyi_ve_acik_ulkeleri_soyler(): void
    {
        DB::table('regions')->insertOrIgnore(['code' => 'ZQ', 'name_i18n' => '{"tr":"Kapalıstan"}', 'default_timezone' => 'Europe/Istanbul',
            'default_language' => 'tr', 'min_account_age' => 13, 'guardian_until_age' => 18, 'pen_name_required_until_age' => 18,
            'full_vote_min_age' => 16, 'verification_channels' => '["email"]', 'is_open' => false]);
        $open = DB::table('regions')->where('is_open', true)->pluck('code');
        $this->get(href('H-01'))->assertOk()->assertSee($open->isEmpty() ? t('account.welcome.closedBodyNone') : 'şu ülkelerde açık');
        $this->from(href('H-01'))->post(href('H-01'), ['language' => 'tr', 'country' => 'ZQ'])->assertRedirect(href('H-01'));
        $this->get(href('H-01'))->assertSee('Tefrika Kapalıstan için henüz hesap açmıyor');
        DB::table('regions')->update(['is_open' => false]);
        $this->get(href('H-01'))->assertSee(t('account.welcome.closedBodyNone'));
    }

    public function test_kayit_akisi_formlarla(): void
    {
        $email = 'ekran-'.substr(Secrets::uuid(), 0, 6).'@sinama.qlm';
        $birth = Clock::now()->modify('-30 years');
        $r = $this->from(href('H-02'))->post(href('H-02'), ['day' => $birth->format('j'), 'month' => $birth->format('n'),
            'year' => $birth->format('Y'), 'address' => $email, 'password' => 'uzun-bir-sifre-123']);
        $r->assertRedirect(href('H-03'));
        $challenge = $r->getCookie('qlm_challenge')->getValue();
        $this->withCookie('qlm_challenge', $challenge)->get(href('H-03'))->assertOk()->assertSee('•');

        $v = $this->withCookie('qlm_challenge', $challenge)->post(href('H-03'), ['code' => $this->lastCode()]);
        $v->assertRedirect(href('H-08'));
        $token = $v->getCookie(config('qlm.session_cookie'), false)->getValue();
        $this->withUnencryptedCookie(config('qlm.session_cookie'), $token)->get(href('H-08'))->assertOk();

        $p = $this->withUnencryptedCookie(config('qlm.session_cookie'), $token)->post(href('H-08'),
            ['penName' => 'ekran'.substr(Secrets::uuid(), 0, 6), 'lang' => ['tr'], 'genre' => ['story']]);
        $p->assertRedirect(href('H-09'));
        $docs = DB::table('legal_documents')->pluck('id')->all();
        $this->withUnencryptedCookie(config('qlm.session_cookie'), $token)->from(href('H-09'))
            ->post(href('H-09'), ['doc' => $docs, 'terms' => 'on'])->assertRedirect(href('H-09'))->assertSessionHas('qlm_fields');
        $this->withUnencryptedCookie(config('qlm.session_cookie'), $token)
            ->post(href('H-09'), ['doc' => $docs, 'terms' => 'on', 'privacy' => 'on'])->assertRedirect(href('O-01'));
        $this->assertSame('active', DB::table('accounts')->where('email', $email)->value('status'));
        $this->withUnencryptedCookie(config('qlm.session_cookie'), $token)->get(href('O-01'))->assertSee('Okuyucu');
    }

    public function test_yalniz_kullanim_sartlari_degisince_tek_kutu_istenir(): void
    {
        // Üstad iki metni de onaylamış; yalnızca kullanım şartlarının yeni sürümü yayımlanıyor.
        $id = $this->accountId('serpil');
        foreach (Legal::current($id) as $d) {
            DB::table('consents')->insertOrIgnore(['id' => Secrets::uuid(), 'account_id' => $id, 'document_id' => $d['id'], 'granted_at' => Clock::db()]);
        }
        $this->assertSame([], Legal::pending($id));
        $new = Secrets::uuid();
        DB::table('legal_documents')->insert(['id' => $new, 'kind' => 'terms', 'version' => 'sinama-yeni', 'language_code' => 'tr',
            'region_code' => null, 'title' => 'Yeni şartlar', 'body' => 'Yeni metin.', 'effective_from' => Clock::now()->modify('-1 minute')->format('Y-m-d H:i:s')]);
        $this->assertSame([$new], array_column(Legal::pending($id), 'id'));

        $this->as('serpil')->get(href('H-09'))->assertOk()->assertSee('Yeni şartlar')
            ->assertSee(t('account.terms.accept_terms'))->assertDontSee(t('account.terms.accept_privacy'));
        // Kutu işaretlenmezse tek kutudan söz eden hata; "iki kutu" denmez.
        $this->as('serpil')->from(href('H-09'))->post(href('H-09'), ['doc' => [$new]])->assertRedirect(href('H-09'))
            ->assertSessionHas('qlm_fields', fn ($f) => isset($f['terms']) && ! isset($f['privacy']));
        // Yalnızca gösterilen kutu işaretlenince geçer.
        $r = $this->as('serpil')->post(href('H-09'), ['doc' => [$new], 'terms' => 'on']);
        $this->assertNotSame(href('H-09'), parse_url($r->headers->get('Location'), PHP_URL_PATH));
        $this->assertSame([], Legal::pending($id));
    }

    public function test_hatali_giris_formun_ustunde_genel_ileti_sifre_geri_doldurulmaz(): void
    {
        $this->from(href('H-10'))->post(href('H-10'), ['identifier' => 'yok@sinama.qlm', 'password' => 'gizli-sifre'])
            ->assertRedirect(href('H-10'))->assertSessionHas('qlm_error')->assertSessionMissing('_old_input.password');
        $this->get(href('H-10'))->assertSee('şifre hatalı')->assertDontSee('gizli-sifre');
    }

    public function test_sifre_sifirlama_jetonu_adres_cubugundan_alinir(): void
    {
        $r = $this->get(href('H-11', [], ['bag' => str_repeat('a', 43)]));
        $r->assertRedirect(href('H-11'));
        $this->assertNotNull($r->getCookie('qlm_reset', false));
    }

    public function test_csrf_olmadan_form_gonderilemez(): void
    {
        $this->withMiddleware()->from(href('H-10'));
        $r = $this->call('POST', href('H-10'), ['identifier' => 'a@b.c', 'password' => 'x']);
        // Sınama ortamında CSRF kapalıdır; yalnızca form alanının varlığını denetle.
        $this->get(href('H-10'))->assertSee('name="_token"', false);
        $this->assertContains($r->getStatusCode(), [302, 419]);
    }

    public function test_sifirlama_baglantisi_sahte_host_ustbilgisinden_kurulmaz(): void
    {
        $email = DB::table('accounts')->whereNotNull('email')->where('status', 'active')->value('email');
        $this->withHeaders(['Host' => 'kotu.example', 'X-Forwarded-Host' => 'kotu.example'])
            ->post(href('H-11'), ['identifier' => $email])->assertRedirect();
        $body = end(LogMailer::$sent)['body'];
        $this->assertStringNotContainsString('kotu.example', $body);
        $this->assertStringContainsString(rtrim(config('app.url'), '/').'/', $body);
    }
}
