<?php

namespace Tests\Feature\Guardian;

use App\Mail\LogMailer;
use App\Support\Clock;
use App\Support\Secrets;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Yaş ve veli ekranları (H-04…H-07, H-14, H-15, V-01, V-03). Tohumda: `kayra` veli onayı bekleyen çocuk
 * (velisi `can`, jeton dev-veli-onayi), `ayse` onaylanmış velisi olduğu `defne`nin velisi, `askida` askıdaki hesap.
 */
class GuardianScreensTest extends TestCase
{
    private const TOKEN = 'dev-veli-onayi';

    protected function setUp(): void
    {
        parent::setUp();
        // Tohumdaki davetin süresi içinde kalınsın.
        Clock::freeze(new DateTimeImmutable('2026-12-09T10:00:00+03:00'));
        LogMailer::$sent = [];
    }

    private function kayraLink()
    {
        return DB::table('guardian_links')->where('child_account_id', $this->accountId('kayra'));
    }

    public function test_yas_engeli_ve_veli_bilgisi_sayfalari(): void
    {
        $this->get(href('H-04'))->assertOk()->assertSee(t('guardian.age.title'));
        $this->get(href('H-05'))->assertRedirect(href('H-10'));
        // Etkin hesap veli adımına girmez
        $this->as('zeynep')->get(href('H-05'))->assertRedirect(href('O-01'));
        $this->as('kayra')->get(href('H-06'))->assertOk()->assertSee(t('guardian.waiting.title'));
    }

    public function test_cocuk_daveti_degistirir_ve_bekleme_sayfasina_doner(): void
    {
        $h05 = href('H-05');
        $this->as('kayra')->from($h05)->post($h05, ['contact' => 'kayra@ornek.qlm', 'relationship' => 'mother'])
            ->assertRedirect($h05)->assertSessionHas('qlm_error', t('api.guardian.sameAddress'));
        $this->as('kayra')->post($h05, ['contact' => 'yeni-veli@sinama.qlm', 'relationship' => 'mother'])->assertRedirect(href('H-06'));
        $this->assertSame(1, $this->kayraLink()->where('status', 'pending')->count());
        $this->assertStringContainsString('/veli-onayi/', end(LogMailer::$sent)['body']);
        // Eski bağlantı artık açılmaz
        $this->get(href('H-07', ['token' => self::TOKEN]))->assertOk()->assertSee(t('guardian.consent.expiredTitle'));
    }

    public function test_veli_onay_sayfasi_hesap_ister_ve_onayla_cocuk_etkinlesir(): void
    {
        $h07 = href('H-07', ['token' => self::TOKEN]);
        $this->get($h07)->assertOk()->assertHeader('Referrer-Policy', 'no-referrer')->assertSee('kayra');
        $form = ['name' => 'Can Yılmaz', 'declareGuardian' => 'on', 'acceptPrivacy' => 'on', 'acceptTerms' => 'on', 'acceptContest' => 'on'];
        // Hesapsız onay verilmez; eksik kutu da kabul edilmez
        $this->from($h07)->post($h07, $form)->assertRedirect($h07)->assertSessionHas('qlm_error', t('api.guardian.accountNeeded'));
        $this->as('can')->from($h07)->post($h07, [...$form, 'acceptContest' => null])->assertRedirect($h07)
            ->assertSessionHas('qlm_error', t('guardian.consent.errors.incomplete'));
        // Çocuk kendi onayını veremez
        $this->as('kayra')->from($h07)->post($h07, $form)->assertSessionHas('qlm_error', t('api.guardian.childCannot'));
        $this->as('can')->post($h07, $form)->assertRedirect(href('H-07', ['token' => self::TOKEN], ['sonuc' => 'onaylandi']));
        $this->assertSame('active', DB::table('accounts')->where('id', $this->accountId('kayra'))->value('status'));
        $this->as('can')->get(href('V-01'))->assertOk()->assertSee('kayra');
    }

    public function test_veli_hesap_secimi_giris_ya_da_kayda_yonlendirir(): void
    {
        $h07 = href('H-07', ['token' => self::TOKEN]);
        $this->post($h07.'/hesap', ['target' => 'login'])->assertRedirect(href('H-10'));
        $this->post($h07.'/hesap', ['target' => 'register'])->assertRedirect(href('H-01'));
    }

    public function test_veli_reddi_ve_hesabin_kapatilmasi(): void
    {
        $h07 = href('H-07', ['token' => self::TOKEN]);
        $this->post($h07.'/reddet')->assertRedirect(href('H-07', ['token' => self::TOKEN], ['sonuc' => 'reddedildi']));
        $this->as('kayra')->get(href('H-06'))->assertOk()->assertSee(t('guardian.waiting.rejectedTitle'));
        $this->as('kayra')->post(href('H-06').'/kapat')->assertRedirect(href('O-01'));
        $this->assertSame('closed', DB::table('accounts')->where('id', $this->accountId('kayra'))->value('status'));
    }

    public function test_bozuk_jeton_bulunamaz(): void
    {
        $this->get(href('H-07', ['token' => 'kisa']))->assertNotFound();
    }

    public function test_veli_paneli_ve_onaylar_baskasina_kapali(): void
    {
        $this->get(href('V-01'))->assertRedirect(href('H-10'));
        $this->as('ayse')->get(href('V-01'))->assertOk()->assertSee('defne');
        $this->as('zeynep')->get(href('V-01'))->assertOk()->assertDontSee('defne');
        $link = (string) DB::table('guardian_links')->where('guardian_account_id', $this->accountId('ayse'))->where('status', 'approved')->value('id');
        $req = Secrets::uuid();
        DB::table('guardian_requests')->insert(['id' => $req, 'link_id' => $link, 'kind' => 'workshop', 'due_at' => Clock::db(Clock::now()->modify('+3 days'))]);
        $this->as('ayse')->get(href('V-03'))->assertOk()->assertSee(t('api.guardian.request_workshop'));
        // Başka hesap bu talebe yanıt veremez
        $this->as('zeynep')->from(href('V-03'))->post(href('V-03').'/karar', ['requestId' => $req, 'decision' => 'approve'])
            ->assertSessionHas('qlm_error');
        $this->as('ayse')->post(href('V-03').'/karar', ['requestId' => $req, 'decision' => 'approve'])->assertRedirect(href('V-03'));
        $this->assertSame('approved', DB::table('guardian_requests')->where('id', $req)->value('status'));
        // Velinin çocuk adına veri sayfası; başka hesap çocuğun bağıyla açamaz
        $this->as('ayse')->get(href('H-14', [], ['cocuk' => $link]))->assertOk()->assertSee('defne');
        $this->as('zeynep')->get(href('H-14', [], ['cocuk' => $link]))->assertNotFound();
    }

    public function test_verilerim_ve_aski_sayfalari(): void
    {
        $this->as('zeynep')->get(href('H-14'))->assertOk()->assertSee(t('guardian.data.title'));
        $h14 = href('H-14');
        $this->as('zeynep')->from($h14)->post($h14, ['kind' => 'export', 'password' => 'yanlis-sifre'])
            ->assertRedirect($h14)->assertSessionHas('qlm_error', t('api.data.badPassword'));
        $this->as('zeynep')->get(href('H-15'))->assertRedirect(href('O-01'));
        $this->as('askida')->get(href('H-15'))->assertOk();
    }
}
