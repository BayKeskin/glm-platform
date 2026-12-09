<?php

namespace Tests\Feature\Guardian;

use App\Mail\LogMailer;
use App\Modules\Identity\AuthService;
use App\Modules\Identity\DataService;
use App\Modules\Identity\GuardianService;
use App\Modules\Reader\ReaderBase;
use App\Support\ApiError;
use App\Support\Clock;
use App\Support\Secrets;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Veli onayı, verilerim, askı bilgisi ve mola (guardian.test.ts karşılığı). Eşzamanlılık sınamaları art arda koşar. */
class GuardianTest extends TestCase
{
    private const PASSWORD = 'uzun-bir-sifre-123';

    private GuardianService $guardian;

    private DataService $data;

    private AuthService $auth;

    private ReaderBase $base;

    private static ?string $hash = null;

    protected function setUp(): void
    {
        parent::setUp();
        LogMailer::$sent = [];
        $this->guardian = app(GuardianService::class);
        $this->data = app(DataService::class);
        $this->auth = app(AuthService::class);
        $this->base = app(ReaderBase::class);
        self::$hash ??= Secrets::hashPassword(self::PASSWORD);
    }

    /** Doğrudan veritabanına hesap açar; kayıt akışı AuthTest'te sınanır. @return array{id:string,email:string} */
    private function account(int $age, string $status, bool $withProfile = true): array
    {
        $id = Secrets::uuid();
        $email = 'v-'.substr($id, 0, 8).'@sinama.qlm';
        DB::table('accounts')->insert(['id' => $id, 'email' => $email, 'status' => $status,
            'birth_date' => Clock::now()->modify("-{$age} years -3 days")->format('Y-m-d'), 'region_code' => 'TR',
            'ui_language' => 'tr', 'timezone' => 'Europe/Istanbul', 'password_hash' => self::$hash]);
        if ($withProfile) {
            DB::table('profiles')->insert(['account_id' => $id, 'pen_name' => 's'.substr(Secrets::uuid(), 0, 8), 'content_languages' => '["tr"]']);
        }

        return ['id' => $id, 'email' => $email];
    }

    private static function contact(string $prefix = 'veli'): string
    {
        return $prefix.'-'.substr(Secrets::uuid(), 0, 6).'@sinama.qlm';
    }

    /** Son iletideki onay bağlantısının jetonu. */
    private function token(): string
    {
        $this->assertNotEmpty(LogMailer::$sent, 'ileti yok');
        $this->assertMatchesRegularExpression('#veli-onayi/([\w-]+)#', end(LogMailer::$sent)['body']);
        preg_match('#veli-onayi/([\w-]+)#', end(LogMailer::$sent)['body'], $m);

        return $m[1];
    }

    private function fails(callable $fn, string $pattern): ApiError
    {
        try {
            $fn();
        } catch (ApiError $e) {
            $this->assertMatchesRegularExpression($pattern, $e->getMessage());

            return $e;
        }
        $this->fail("Hata bekleniyordu: {$pattern}");
    }

    private function approve(string $token, ?string $viewer): string
    {
        return $this->guardian->decide($token, 'approve', 'Ayşe Demir', $viewer);
    }

    private function accStatus(string $id): string
    {
        return (string) DB::table('accounts')->where('id', $id)->value('status');
    }

    private function pendingLinks(string $childId)
    {
        return DB::table('guardian_links')->where('child_account_id', $childId)->where('status', 'pending');
    }

    /** Onaylanmış veli–çocuk çifti. @return array{0:array,1:array,2:string} çocuk, veli, bağ kimliği */
    private function approvedPair(): array
    {
        $child = $this->account(15, 'pending_guardian');
        $parent = $this->account(40, 'active');
        $this->guardian->invite($child['id'], $parent['email'], 'mother');
        $this->approve($this->token(), $parent['id']);

        return [$child, $parent, $this->guardian->panel($parent['id'])['children'][0]['linkId']];
    }

    private static function today(): string
    {
        return Clock::now()->setTimezone(new \DateTimeZone('Europe/Istanbul'))->format('Y-m-d');
    }

    public function test_rumuzu_olmayan_cocuk_once_profile_sonra_veli_adimina_yonlenir(): void
    {
        $child = $this->account(15, 'pending_guardian', false);
        $this->assertSame('profile', $this->auth->nextStep($child['id']));
        DB::table('profiles')->insert(['account_id' => $child['id'], 'pen_name' => 's'.substr(Secrets::uuid(), 0, 8)]);
        $this->assertSame('guardian', $this->auth->nextStep($child['id']));
    }

    public function test_davet_kendi_adresi_reddedilir_yeni_davet_eskisini_iptal_eder_hatirlatma_ve_sure(): void
    {
        $child = $this->account(15, 'pending_guardian');
        $this->fails(fn () => $this->guardian->invite($child['id'], $child['email'], 'mother'), '/aynı olamaz/');
        $this->fails(fn () => $this->guardian->invite($child['id'], 'bu-bir-adres-degil', 'mother'), '/geçerli görünmüyor/');
        $this->fails(fn () => $this->guardian->invite($child['id'], self::contact(), 'komsu'), '/yakınlığınızı/');
        $s1 = $this->guardian->invite($child['id'], self::contact(), 'mother');
        $this->assertSame('pending', $s1['status']);
        $this->assertStringContainsString('•', (string) $s1['maskedContact']);
        $this->assertSame('guardian_waiting', $this->auth->nextStep($child['id']));
        $old = $this->token();
        // adres değişince eski bağlantı geçersiz olur
        $this->guardian->invite($child['id'], self::contact('baska'), 'father');
        $this->assertSame('expired', $this->guardian->consentPage($old, null)['state']);
        // yeniden gönderme beklemeye bağlı
        $this->fails(fn () => $this->guardian->resend($child['id']), '/saniye sonra/');
        $this->pendingLinks($child['id'])->update(['last_sent_at' => Clock::db(Clock::now()->modify('-120 seconds'))]);
        $sent = count(LogMailer::$sent);
        $this->guardian->resend($child['id']);
        $this->assertCount($sent + 1, LogMailer::$sent);

        // 3. gün hatırlatması bir kez gider
        $this->pendingLinks($child['id'])->update(['requested_at' => Clock::db(Clock::now()->modify('-4 days'))]);
        $this->guardian->tick();
        $this->assertStringContainsString('Hatırlatma', end(LogMailer::$sent)['body']);
        $n = count(LogMailer::$sent);
        $this->guardian->tick();
        $this->assertCount($n, LogMailer::$sent);
        // süre dolunca "yeni davet" gerekir
        $this->pendingLinks($child['id'])->update(['expires_at' => Clock::db(Clock::now()->modify('-1 second'))]);
        $this->assertSame('expired', $this->guardian->inviteState($child['id'])['status']);
    }

    public function test_veli_onayi_cocuk_etkinlesir_onay_bir_kez_kullanilir_cocuk_kendi_onayini_veremez(): void
    {
        $child = $this->account(15, 'pending_guardian');
        $parent = $this->account(40, 'active');
        $this->guardian->invite($child['id'], $parent['email'], 'legal_guardian');
        $token = $this->token();
        $page = $this->guardian->consentPage($token, null);
        $this->assertSame('open', $page['state']);
        $this->assertSame('14-17', $page['ageGroup']);
        $kinds = array_column($page['documents'], 'kind');
        sort($kinds);
        $this->assertSame(['contest_rules', 'guardian_consent', 'privacy_notice', 'terms'], $kinds);
        $this->assertSame('used', $this->guardian->consentPage('yok-boyle-bir-jeton', null)['state']);
        $this->fails(fn () => $this->approve($token, $child['id']), '/kendi hesabı/');
        // veli hesabı şartı (adult_account): hesapsız ya da başka hesapla onay verilmez
        $this->assertSame('adult_account', $page['method']);
        $this->assertSame('anonymous', $page['viewerAccount']);
        $this->assertStringContainsString('•', (string) $page['maskedContact']);
        $this->fails(fn () => $this->approve($token, null), '/hesabıyla giriş/');
        $this->fails(fn () => $this->guardian->decide($token, 'approve', '  ', $parent['id']), '/adınızı/');
        $stranger = $this->account(40, 'active');
        $this->assertSame('other', $this->guardian->consentPage($token, $stranger['id'])['viewerAccount']);
        $this->fails(fn () => $this->approve($token, $stranger['id']), '/hesabıyla giriş/');
        $this->assertSame('matches', $this->guardian->consentPage($token, $parent['id'])['viewerAccount']);
        $this->assertSame('approved', $this->approve($token, $parent['id']));
        $this->assertSame('active', $this->accStatus($child['id']));
        $this->assertSame('home', $this->auth->nextStep($child['id']));
        $link = DB::table('guardian_links')->where('child_account_id', $child['id'])->first();
        $this->assertSame('approved', $link->status);
        $this->assertSame($parent['id'], $link->guardian_account_id);
        $this->assertSame('adult_account', $link->verification_method);
        $this->assertStringStartsWith('enc:', (string) $link->guardian_name, 'veli adı şifreli saklanır');
        $this->fails(fn () => $this->approve($token, $parent['id']), '/geçerli değil/');
        $this->assertSame('used', $this->guardian->consentPage($token, null)['state']);
    }

    public function test_veli_reddederse_cocuk_bilgilendirilir_ve_hesabi_kapatabilir(): void
    {
        $child = $this->account(15, 'pending_guardian');
        $this->fails(fn () => $this->guardian->closeAfterRejection($child['id']), '/reddetmesi gerekir/');
        $this->guardian->invite($child['id'], self::contact(), 'father');
        $this->assertSame('rejected', $this->guardian->decide($this->token(), 'reject', null, null));
        $this->assertSame('rejected', $this->guardian->inviteState($child['id'])['status']);
        $this->guardian->closeAfterRejection($child['id']);
        $this->assertSame('closed', $this->accStatus($child['id']));
    }

    public function test_reddedilen_davetten_sonra_hesap_suresi_dolunca_kendiliginden_kapanir(): void
    {
        $child = $this->account(15, 'pending_guardian');
        $this->guardian->invite($child['id'], self::contact(), 'father');
        $this->guardian->decide($this->token(), 'reject', null, null);
        $this->guardian->tick();
        $this->assertSame('pending_guardian', $this->accStatus($child['id']));
        DB::table('guardian_links')->where('child_account_id', $child['id'])->update(['decided_at' => Clock::db(Clock::now()->modify('-4 days'))]);
        $this->guardian->tick();
        $this->assertSame('closed', $this->accStatus($child['id']));
    }

    public function test_veli_paneli_onaylar_ve_onayi_geri_alma(): void
    {
        [$child, $parent, $linkId] = $this->approvedPair();
        $panel = $this->guardian->panel($parent['id']);
        $this->assertCount(1, $panel['children']);
        $this->assertSame('14-17', $panel['children'][0]['ageGroup']);
        $this->assertSame('active', $panel['children'][0]['status']);
        // başka veli bu çocuğu göremez
        $stranger = $this->account(40, 'active');
        $this->assertCount(0, $this->guardian->panel($stranger['id'])['children']);
        $this->fails(fn () => $this->data->overview($stranger['id'], $linkId), '/bulunamadı/');

        // bekleyen talep: ödülde ad ilanı; ad yazılmadan onaylanamaz
        $req = Secrets::uuid();
        DB::table('guardian_requests')->insert(['id' => $req, 'link_id' => $linkId, 'kind' => 'public_name',
            'due_at' => Clock::db(Clock::now()->modify('+5 days'))]);
        $ap = $this->guardian->approvals($parent['id']);
        $this->assertCount(1, $ap['requests']);
        $this->assertCount(1, $ap['given']);
        $this->fails(fn () => $this->guardian->decideRequest($parent['id'], $req, 'approve'), '/yazımını/');
        $this->guardian->decideRequest($parent['id'], $req, 'approve', 'Defne Kaya');
        $this->assertCount(0, $this->guardian->approvals($parent['id'])['requests']);
        // yanıt süresi geçen talep yanıtsız sayılır (izin yok)
        $late = Secrets::uuid();
        DB::table('guardian_requests')->insert(['id' => $late, 'link_id' => $linkId, 'kind' => 'anthology',
            'due_at' => Clock::db(Clock::now()->modify('-1 second'))]);
        $this->assertCount(0, $this->guardian->approvals($parent['id'])['requests']);
        $this->fails(fn () => $this->guardian->decideRequest($parent['id'], $late, 'approve'), '/yanıt süresi/');

        // onayı geri al: çocuk veli adımına döner; eserlerin kaldırılması seçilirse talep düşer
        $this->guardian->revoke($parent['id'], 'link', $linkId, 'remove');
        $this->assertSame('pending_guardian', $this->accStatus($child['id']));
        $this->assertSame('guardian', $this->auth->nextStep($child['id']));
        $this->assertSame(['work_removal'], DB::table('data_requests')->where('account_id', $child['id'])->pluck('kind')->all());
        $this->assertCount(0, $this->guardian->panel($parent['id'])['children']);
    }

    public function test_verilerim_sifreyle_talep_tekrar_engeli_vazgecme_cocuk_silme_isteyemez(): void
    {
        $adult = $this->account(30, 'active');
        $this->fails(fn () => $this->data->request($adult['id'], ['kind' => 'export', 'password' => 'yanlis-sifre-0']), '/Şifre yanlış/');
        $this->data->request($adult['id'], ['kind' => 'export', 'password' => self::PASSWORD]);
        $this->fails(fn () => $this->data->request($adult['id'], ['kind' => 'export', 'password' => self::PASSWORD]), '/zaten var/');
        $this->data->request($adult['id'], ['kind' => 'erase', 'worksChoice' => 'keep_pen_name', 'password' => self::PASSWORD]);
        $ov = $this->data->overview($adult['id']);
        $erase = collect($ov['requests'])->firstWhere('kind', 'erase');
        $this->assertTrue($erase['canWithdraw']);
        $this->assertSame('keep_pen_name', $erase['worksChoice']);
        $this->assertContains('contact', $ov['holdings']);
        $this->data->withdraw($adult['id'], $erase['id']);
        $this->assertSame('withdrawn', collect($this->data->overview($adult['id'])['requests'])->firstWhere('kind', 'erase')['status']);
        $this->fails(fn () => $this->data->withdraw($adult['id'], $erase['id']), '/vazgeçilemiyor/');

        $child = $this->account(15, 'active');
        $ovChild = $this->data->overview($child['id']);
        $this->assertTrue($ovChild['erasureByGuardianOnly']);
        $this->assertNotContains('real_name', $ovChild['holdings']);
        $this->fails(fn () => $this->data->request($child['id'], ['kind' => 'erase', 'worksChoice' => 'remove', 'password' => self::PASSWORD]), '/velisi gönderir/');
        $this->fails(fn () => $this->data->revokeConsent($child['id'], Secrets::uuid()), '/yalnızca veli/');
    }

    public function test_aski_bilgisi_gerekce_sure_ve_itiraz_suresi(): void
    {
        $acc = $this->account(30, 'suspended');
        $staff = (string) DB::table('accounts')->where('email', 'serpil@ornek.qlm')->value('id');
        $this->assertSame('unknown', $this->data->suspension($acc['id'])['cause']);
        $sid = Secrets::uuid();
        DB::table('sanctions')->insert(['id' => $sid, 'account_id' => $acc['id'], 'kind' => 'suspension', 'reason_code' => 'fraud',
            'note_to_account' => 'Oy kampanyası nedeniyle hesabınız iki hafta askıya alındı.', 'imposed_by' => $staff,
            'starts_at' => Clock::db(Clock::now()->modify('-2 days')), 'ends_at' => Clock::db(Clock::now()->modify('+12 days'))]);
        $info = $this->data->suspension($acc['id']);
        $this->assertStringContainsString('iki hafta', (string) $info['reason']);
        $this->assertTrue($info['canAppeal']);
        DB::table('sanctions')->where('id', $sid)->update(['starts_at' => Clock::db(Clock::now()->modify('-30 days'))]);
        $this->assertFalse($this->data->suspension($acc['id'])['canAppeal']);
        $this->fails(fn () => $this->data->suspension($this->account(30, 'active')['id']), '/askıda değil/');
    }

    public function test_mola_cocukta_gunluk_sinir_dolunca_okuma_kapanir_yetiskinde_sinir_yoktur(): void
    {
        $child = $this->account(15, 'active');
        $adult = $this->account(30, 'active');
        $b = $this->base->readingBreak($child['id']);
        $this->assertSame([false, 90], [$b['limited'], $b['limitMinutes']]);
        DB::table('reader_daily_activity')->insert(['account_id' => $child['id'], 'activity_date' => self::today(), 'active_seconds' => 90 * 60]);
        $this->assertTrue($this->base->readingBreak($child['id'])['limited']);
        // veli daha kısa süre seçse de yetişkinde sınır yoktur
        DB::table('notification_settings')->insert(['account_id' => $adult['id'], 'daily_read_minutes' => 1]);
        DB::table('reader_daily_activity')->insert(['account_id' => $adult['id'], 'activity_date' => self::today(), 'active_seconds' => 5000]);
        $this->assertFalse($this->base->readingBreak($adult['id'])['limited']);
        $this->assertFalse($this->base->readingBreak(null)['limited']);
    }

    // ---------------------------------------------------------------- Dilim 6 güvenlik gözden geçirmesi
    public function test_davet_siniri_yeniden_gonderme_de_saatlik_sinira_sayilir(): void
    {
        $child = $this->account(15, 'pending_guardian');
        $this->guardian->invite($child['id'], self::contact(), 'mother');
        $back = fn () => DB::table('guardian_links')->where('child_account_id', $child['id'])
            ->update(['last_sent_at' => Clock::db(Clock::now()->modify('-120 seconds'))]);
        for ($i = 1; $i < 5; $i++) {
            $back();
            $this->guardian->resend($child['id']);
        }
        $back();
        $this->fails(fn () => $this->guardian->resend($child['id']), '/çok fazla davet/');
        $this->fails(fn () => $this->guardian->invite($child['id'], self::contact('baska'), 'mother'), '/çok fazla davet/');
    }

    public function test_davet_art_arda_davetlerde_tek_bekleyen_baglanti_kalir(): void
    {
        $child = $this->account(15, 'pending_guardian');
        foreach ([1, 2, 3] as $i) {
            $this->guardian->invite($child['id'], self::contact("es-{$i}"), 'father');
        }
        $this->assertSame(1, $this->pendingLinks($child['id'])->count());
    }

    public function test_davet_cocuk_hesabina_ait_adres_veli_olamaz(): void
    {
        $child = $this->account(15, 'pending_guardian');
        $other = $this->account(16, 'active');
        $this->fails(fn () => $this->guardian->invite($child['id'], $other['email'], 'mother'), '/çocuk hesabına ait/');
    }

    public function test_onay_kapanmis_cocuk_hesabi_onayla_acilmaz_kararla_saklanan_jeton_silinir(): void
    {
        $child = $this->account(15, 'pending_guardian');
        $parent = $this->account(40, 'active');
        $this->guardian->invite($child['id'], $parent['email'], 'mother');
        $token = $this->token();
        DB::table('accounts')->where('id', $child['id'])->update(['status' => 'closed']);
        $this->fails(fn () => $this->approve($token, $parent['id']), '/geçerli değil/');
        $this->assertSame('pending', DB::table('guardian_links')->where('child_account_id', $child['id'])->value('status'));

        $child2 = $this->account(15, 'pending_guardian');
        $this->guardian->invite($child2['id'], $parent['email'], 'mother');
        $this->approve($this->token(), $parent['id']);
        $this->assertNull(DB::table('guardian_links')->where('child_account_id', $child2['id'])->value('token_enc'));
    }

    public function test_veli_hesap_acilis_onaylari_tek_tek_geri_alinamaz_bozuk_talep_kimligi_404(): void
    {
        [$child, $parent, $linkId] = $this->approvedPair();
        $c = (string) DB::table('consents')->where('account_id', $child['id'])->where('granted_by_account_id', $parent['id'])->value('id');
        $this->fails(fn () => $this->guardian->revoke($parent['id'], 'consent', $c, 'keep'), '/bulunamadı/');
        $this->fails(fn () => $this->guardian->decideRequest($parent['id'], 'yok', 'approve'), '/bulunamadı/');
        $this->fails(fn () => $this->guardian->decideRequest($parent['id'], 'terms.x.y', 'approve'), '/bulunamadı/');
        // aynı talebe ikinci yanıt işlenmez
        $req = Secrets::uuid();
        DB::table('guardian_requests')->insert(['id' => $req, 'link_id' => $linkId, 'kind' => 'workshop',
            'due_at' => Clock::db(Clock::now()->modify('+1 day'))]);
        $this->guardian->decideRequest($parent['id'], $req, 'approve');
        $this->fails(fn () => $this->guardian->decideRequest($parent['id'], $req, 'approve'), '/yanıt/');
    }

    public function test_silme_talebi_velinin_istedigi_silmeden_cocuk_vazgecemez_veli_vazgecebilir(): void
    {
        [$child, $parent, $linkId] = $this->approvedPair();
        $this->data->request($parent['id'], ['kind' => 'erase', 'worksChoice' => 'remove', 'password' => self::PASSWORD, 'childLinkId' => $linkId]);
        $erase = collect($this->data->overview($child['id'])['requests'])->firstWhere('kind', 'erase');
        $this->assertNotNull($erase);
        $this->assertFalse($erase['canWithdraw']);
        $this->fails(fn () => $this->data->withdraw($child['id'], $erase['id']), '/bulunamadı/');
        $this->assertTrue(collect($this->data->overview($parent['id'], $linkId)['requests'])->firstWhere('kind', 'erase')['canWithdraw']);
        $this->data->withdraw($parent['id'], $erase['id']);
    }

    public function test_mola_hesabin_saat_dilimini_degistirmek_siniri_sifirlamaz(): void
    {
        $child = $this->account(15, 'active');
        DB::table('reader_daily_activity')->insert(['account_id' => $child['id'], 'activity_date' => self::today(), 'active_seconds' => 90 * 60]);
        $this->assertTrue($this->base->readingBreak($child['id'])['limited']);
        foreach (['Pacific/Kiritimati', 'Pacific/Pago_Pago'] as $tz) {
            DB::table('accounts')->where('id', $child['id'])->update(['timezone' => $tz]);
            $this->assertTrue($this->base->readingBreak($child['id'])['limited'], $tz);
        }
    }

    public function test_baglanti_yontemi_contact_link_olan_bolgede_hesapsiz_onay_surer(): void
    {
        DB::table('regions')->where('code', 'TR')->update(['guardian_verification' => 'contact_link']);
        $child = $this->account(15, 'pending_guardian');
        $this->guardian->invite($child['id'], self::contact(), 'mother');
        $token = $this->token();
        $this->assertSame('contact_link', $this->guardian->consentPage($token, null)['method']);
        $this->assertSame('approved', $this->approve($token, null));
    }
}
