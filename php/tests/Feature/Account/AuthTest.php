<?php

namespace Tests\Feature\Account;

use App\Mail\LogMailer;
use App\Modules\Identity\AuthService;
use App\Modules\Identity\IdentityService;
use App\Modules\Identity\ProfileService;
use App\Support\ApiError;
use App\Support\Clock;
use App\Support\Secrets;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Hesap ve giriş (auth.test.ts karşılığı). Eşzamanlılık sınamaları tek süreçte yazılamaz; koşullu tek deyimlere dayanır. */
class AuthTest extends TestCase
{
    private AuthService $auth;

    private ProfileService $profile;

    protected function setUp(): void
    {
        parent::setUp();
        LogMailer::$sent = [];
        $this->auth = app(AuthService::class);
        $this->profile = app(ProfileService::class);
    }

    private static function yearsAgo(int $n): string
    {
        return Clock::now()->modify("-{$n} years -3 days")->format('Y-m-d');
    }

    private function base(array $over = []): array
    {
        return ['birthDate' => self::yearsAgo(30), 'channel' => 'email', 'address' => 't-'.substr(Secrets::uuid(), 0, 8).'@sinama.qlm',
            'password' => 'uzun-bir-sifre-123', 'regionCode' => 'TR', 'uiLanguage' => 'tr', ...$over];
    }

    private function code(): string
    {
        $this->assertNotEmpty(LogMailer::$sent, 'ileti yok');
        $this->assertMatchesRegularExpression('/\b(\d{6})\b/', end(LogMailer::$sent)['body']);
        preg_match('/\b(\d{6})\b/', end(LogMailer::$sent)['body'], $m);

        return $m[1];
    }

    private function verifyOk(array $r, string $dk): array
    {
        return $this->auth->verify($r['challengeId'], $this->code(), null, $dk);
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

    private function idOf(string $email): string
    {
        return (string) DB::table('accounts')->where('email', $email)->value('id');
    }

    private function activeAccount(): array
    {
        $b = $this->base();
        $dk = 'cihaz-'.Secrets::uuid();
        $this->verifyOk($this->auth->register($b), $dk);
        $id = $this->idOf($b['address']);
        $this->profile->saveProfile($id, ['penName' => 'giris'.substr(Secrets::uuid(), 0, 6), 'contentLanguages' => ['tr'],
            'interestGenres' => [], 'showRealName' => false, 'realName' => null]);
        $this->profile->consent($id, array_column($this->profile->pendingConsents($id)['documents'], 'id'), false);

        return [$b, $id, $dk];
    }

    public function test_13_yas_ve_alti_hesap_acamaz_dogum_tarihi_saklanmaz(): void
    {
        $b = $this->base(['birthDate' => self::yearsAgo(12)]);
        $this->assertSame('age_block', $this->auth->register($b)['next']);
        $this->assertFalse(DB::table('accounts')->where('email', $b['address'])->exists());
    }

    public function test_kapali_ulkede_kayit_alinmaz_bekleme_listesi_tutulur(): void
    {
        $this->assertSame('region_closed', $this->auth->register($this->base(['regionCode' => 'ZZ']))['next']);
        $mail = 'bekle-'.substr(Secrets::uuid(), 0, 6).'@sinama.qlm';
        $this->auth->waitlist('de', $mail);
        $this->auth->waitlist('DE', $mail);
        $this->assertSame(1, DB::table('region_waitlist')->where('email', $mail)->count());
    }

    public function test_yetiskin_kaydi_dogrulama_profil_sozlesme_etkinlesme(): void
    {
        $b = $this->base();
        $r = $this->auth->register($b);
        $this->assertSame('verify', $r['next']);
        $this->assertStringContainsString('•', $r['maskedTarget']);
        $this->assertStringNotContainsString($b['address'], $r['maskedTarget']);
        $v = $this->verifyOk($r, 'cihaz-1');
        $this->assertSame('profile', $v['next']);
        $this->assertNotNull($v['accountId']);
        $id = $this->idOf($b['address']);
        $this->assertSame('pending_verification', DB::table('accounts')->where('id', $id)->value('status'));

        // Sözleşme rumuzdan önce onaylanamaz.
        $docs = $this->profile->pendingConsents($id)['documents'];
        $this->assertCount(2, $docs);
        $this->fails(fn () => $this->profile->consent($id, array_column($docs, 'id'), true), '/Önce profil/');
        $pen = 'sin'.substr(Secrets::uuid(), 0, 6);
        $this->profile->saveProfile($id, ['penName' => $pen, 'contentLanguages' => ['tr'], 'interestGenres' => ['poem'],
            'showRealName' => true, 'realName' => 'Deniz Kaya']);
        $this->assertSame('terms', $this->auth->nextStep($id));
        $this->fails(fn () => $this->profile->consent($id, [$docs[0]['id']], false), '/İki kutuyu/');
        $this->assertSame('home', $this->profile->consent($id, array_column($docs, 'id'), true));

        $s = $this->profile->settings($id, null);
        $this->assertSame('active', $s['status']);
        $this->assertSame($pen, $s['penName']);
        $this->assertSame('Deniz Kaya', $s['realName']);
        $this->assertStringContainsString('•', $s['email']);
        // Gerçek ad veritabanında şifreli durur.
        $this->assertStringStartsWith('enc:', DB::table('profiles')->where('account_id', $id)->value('real_name'));
        $n = $this->profile->notificationSettings($id);
        $this->assertTrue(collect($n['kinds'])->firstWhere('kind', 'announcement')['email']);
        // Üst çubukta ad SOYAD biçiminde görünür.
        $this->assertSame('Deniz KAYA', app(IdentityService::class)->viewer($id)->displayName);
    }

    public function test_14_17_yas_dogrulamadan_sonra_veli_adimi_gercek_ad_saklanmaz(): void
    {
        $b = $this->base(['birthDate' => self::yearsAgo(15)]);
        $v = $this->verifyOk($this->auth->register($b), 'cihaz-2');
        $this->assertSame('profile', $v['next']);
        $id = $this->idOf($b['address']);
        $this->assertSame('pending_guardian', DB::table('accounts')->where('id', $id)->value('status'));
        $this->profile->saveProfile($id, ['penName' => 'genc'.substr(Secrets::uuid(), 0, 6), 'contentLanguages' => ['tr'],
            'interestGenres' => [], 'showRealName' => true, 'realName' => 'Ada Yıldız']);
        $this->assertNull(DB::table('profiles')->where('account_id', $id)->value('real_name'));
        $this->assertSame('guardian', $this->auth->nextStep($id));
        $this->fails(fn () => $this->profile->consent($id, [Secrets::uuid()], false), '/hazır değil/');
    }

    public function test_yanlis_kod_kalan_hak_besinci_hatada_iptal_yeniden_gonderme_beklemeli(): void
    {
        $r = $this->auth->register($this->base());
        $good = $this->code();
        $bad = $good === '000000' ? '111111' : '000000';
        $this->fails(fn () => $this->auth->verify($r['challengeId'], $bad, null, 'c'), '/4 deneme hakkınız/');
        for ($i = 0; $i < 3; $i++) {
            $this->fails(fn () => $this->auth->verify($r['challengeId'], $bad, null, 'c'), '/deneme hakkınız/');
        }
        $this->fails(fn () => $this->auth->verify($r['challengeId'], $bad, null, 'c'), '/iptal edildi/');
        $this->fails(fn () => $this->auth->verify($r['challengeId'], $good, null, 'c'), '/iptal edildi/');
        $this->fails(fn () => $this->auth->resend($r['challengeId']), '/saniye beklemeniz/');
    }

    public function test_kayitli_adres_ayni_yanit_bilgi_iletisi_hesap_aciga_cikmaz(): void
    {
        $b = $this->base();
        $this->verifyOk($this->auth->register($b), 'cihaz-3');
        $before = count(LogMailer::$sent);
        $again = $this->auth->register([...$b, 'password' => 'baska-bir-sifre-987']);
        $this->assertSame('verify', $again['next']);
        $this->assertSame(array_keys($again), ['next', 'challengeId', 'maskedTarget', 'expiresAt', 'resendAt']);
        $this->assertStringContainsString('zaten bir hesap', LogMailer::$sent[$before]['body']);
        $this->assertCount($before + 1, LogMailer::$sent); // kod iletisi gitmez
        $this->fails(fn () => $this->auth->verify($again['challengeId'], '123456', null, 'c'), '/4 deneme hakkınız/');
        // Kayıtlı adreste yeniden gönderme de gerçek kod göndermez.
        DB::table('account_verifications')->where('id', $again['challengeId'])
            ->update(['created_at' => Clock::db(Clock::now()->modify('-120 seconds'))]);
        $this->auth->resend($again['challengeId']);
        $this->assertCount($before + 1, LogMailer::$sent);
    }

    public function test_adrese_saatlik_kod_siniri(): void
    {
        $n = $this->base();
        for ($i = 0; $i < 5; $i++) {
            $this->assertSame('verify', $this->auth->register($n)['next']);
        }
        $this->fails(fn () => $this->auth->register($n), '/bir saat sonra/i');
    }

    public function test_giris_yeni_cihazda_kod_taninan_cihazda_dogrudan_hatada_bekleme(): void
    {
        [$b, $id, $dk] = $this->activeAccount();
        $ok = $this->auth->login(strtoupper($b['address']), $b['password'], $dk);
        $this->assertSame('ok', $ok['result']);
        $this->assertSame('home', $ok['next']);

        $c = $this->auth->login($b['address'], $b['password'], 'baska-cihaz');
        $this->assertSame(['code', 'new_device'], [$c['result'], $c['reason']]);
        $this->assertSame('home', $this->auth->verify($c['challengeId'], $this->code(), null, 'baska-cihaz')['next']);
        $this->assertSame('ok', $this->auth->login($b['address'], $b['password'], 'baska-cihaz')['result']);

        for ($i = 0; $i < 5; $i++) {
            $this->fails(fn () => $this->auth->login($b['address'], 'yanlis-sifre-000', 'baska-cihaz'), '/hatalı/');
        }
        $this->fails(fn () => $this->auth->login($b['address'], 'yanlis-sifre-000', 'baska-cihaz'), '/sonra yeniden deneyin/');
        // Bekleme sürerken doğru şifre de kabul edilmez.
        $this->fails(fn () => $this->auth->login($b['address'], $b['password'], 'baska-cihaz'), '/sonra yeniden deneyin/');
    }

    public function test_gorevli_hesapta_her_giriste_ikinci_adim_kimlik_hatasinda_genel_ileti(): void
    {
        $r = $this->auth->login('serpil@ornek.qlm', 'qlm-deneme-2027', 'cihaz-g');
        $this->assertSame(['code', 'second_step'], [$r['result'], $r['reason']]);
        $e = $this->fails(fn () => $this->auth->login('yok-'.substr(Secrets::uuid(), 0, 6).'@sinama.qlm', 'herhangi-bir-sey', 'c'),
            '/E-posta, telefon ya da şifre hatalı/');
        $this->assertSame('bad_credentials', $e->errorCode);
    }

    public function test_giris_beklemesi_telefon_yazimiyla_atlatilamaz(): void
    {
        $n = '5'.str_pad((string) random_int(0, 999999999), 9, '0', STR_PAD_LEFT);
        foreach (["0{$n}", "+90{$n}", $n, '0 '.substr($n, 0, 3).' '.substr($n, 3), '('.substr($n, 0, 3).')'.substr($n, 3)] as $f) {
            $this->fails(fn () => $this->auth->login($f, 'yanlis-sifre-000', 'c'), '/hatalı/');
        }
        $this->fails(fn () => $this->auth->login(substr($n, 0, 3).'-'.substr($n, 3), 'x', 'c'), '/sonra yeniden deneyin/');
    }

    public function test_sifre_sifirlama_sessiz_tek_kullanimlik_oturumlar_kapanir(): void
    {
        [$b, $id, $dk] = $this->activeAccount();
        $session = DB::table('sessions')->insertGetId(['id' => $sid = Secrets::uuid(), 'account_id' => $id, 'token_hash' => 'x',
            'expires_at' => Clock::db(Clock::now()->modify('+1 day'))]);
        $before = count(LogMailer::$sent);
        $this->auth->requestPasswordReset('yok-'.substr(Secrets::uuid(), 0, 6).'@sinama.qlm');
        $this->assertCount($before, LogMailer::$sent);
        $this->auth->requestPasswordReset($b['address']);
        preg_match('/bag=([\w-]+)/', end(LogMailer::$sent)['body'], $m);
        $this->assertNotEmpty($m[1] ?? null);
        $this->auth->confirmPasswordReset($m[1], 'yepyeni-sifre-2027');
        $this->fails(fn () => $this->auth->confirmPasswordReset($m[1], 'yepyeni-sifre-2028'), '/süresi doldu/');
        $this->assertNotNull(DB::table('sessions')->where('id', $sid)->value('revoked_at'));
        $this->assertSame('ok', $this->auth->login($b['address'], 'yepyeni-sifre-2027', $dk)['result']);
    }

    public function test_rumuz_oneri_ret_ve_sezon_kilidi(): void
    {
        $taken = $this->profile->checkPenName('Serpil', null);
        $this->assertSame('taken', $taken['reason']); // büyük-küçük harf duyarsız
        $this->assertNotEmpty($taken['suggestions']);
        foreach ($taken['suggestions'] as $s) {
            $this->assertLessThanOrEqual(24, mb_strlen($s));
        }
        $this->assertSame('length', $this->profile->checkPenName('ab', null)['reason']);
        $this->assertSame('chars', $this->profile->checkPenName('merhaba dünya', null)['reason']);
        $this->assertSame('blocked', $this->profile->checkPenName('benimqlmadim', null)['reason']);
        $this->assertTrue($this->profile->checkPenName('Çınar_27', null)['available']);

        $w = DB::table('works')->whereNotNull('season_id')->where('is_noncompeting', false)
            ->whereIn('status', ['active', 'draft', 'completed'])->value('author_account_id');
        $this->assertSame('season', $this->profile->settings($w, null)['penNameLock']['reason']);
        $this->fails(fn () => $this->profile->saveProfile($w, ['penName' => 'yeni'.substr(Secrets::uuid(), 0, 6),
            'contentLanguages' => ['tr'], 'interestGenres' => [], 'showRealName' => false, 'realName' => null]), '/Sezon içinde yarışan/');
    }

    public function test_bildirim_kapatilamayan_tur_ve_cocukta_sessiz_saatler(): void
    {
        $ahmet = $this->idOf('ahmet@ornek.qlm');
        $kinds = [];
        foreach ($this->profile->notificationSettings($ahmet)['kinds'] as $k) {
            $kinds[$k['kind']] = $k['kind'] === 'decision' ? ['inApp' => false, 'push' => true, 'email' => false] : $k;
        }
        $this->profile->saveNotificationSettings($ahmet, $kinds, '23:00', '07:30', 3);
        $after = $this->profile->notificationSettings($ahmet);
        $d = collect($after['kinds'])->firstWhere('kind', 'decision');
        $this->assertTrue($d['inApp']);
        $this->assertTrue($d['locked']);
        $this->assertFalse($d['email']);
        $this->assertSame(['23:00', 3], [$after['quietFrom'], $after['dailyPushLimit']]);
        $this->fails(fn () => $this->profile->saveNotificationSettings($ahmet, [], '25:00', null, null), '/SS:DD/');

        $kid = DB::table('accounts')->where('birth_date', '>', Clock::now()->modify('-18 years')->format('Y-m-d'))
            ->where('status', 'active')->whereNotIn('id', DB::table('notification_settings')->select('account_id'))->value('id');
        if ($kid) {
            $this->assertNotNull($this->profile->notificationSettings($kid)['quietFrom']);
        }
    }

    public function test_sifre_degistirme_ve_adres_degisikligi_gecerli_sifre_ister(): void
    {
        [$b, $id] = $this->activeAccount();
        for ($i = 0; $i < 5; $i++) {
            $this->fails(fn () => $this->profile->changePassword($id, null, 'yanlis-sifre-000', 'yeni-bir-sifre-456'), '/yanlış/');
        }
        $this->fails(fn () => $this->profile->changePassword($id, null, $b['password'], 'yeni-bir-sifre-456'), '/sonra yeniden deneyin/');

        [$b2, $id2] = $this->activeAccount();
        $target = 't-'.substr(Secrets::uuid(), 0, 8).'@sinama.qlm';
        $before = count(LogMailer::$sent);
        $this->fails(fn () => $this->profile->changeContact($id2, 'email', $target, 'yanlis-000'), '/şifre yanlış/i');
        $this->assertCount($before, LogMailer::$sent);
        $c = $this->profile->changeContact($id2, 'email', $target, $b2['password']);
        $this->assertSame($target, end(LogMailer::$sent)['to']);
        // Kod yalnızca oturumdaki hesapça kullanılabilir.
        $this->fails(fn () => $this->auth->verify($c['challengeId'], $this->code(), $id, 'c'), '/giriş yapmanız/');
        $this->auth->verify($c['challengeId'], $this->code(), $id2, 'c');
        $this->assertSame($target, DB::table('accounts')->where('id', $id2)->value('email'));
        $this->assertSame($b2['address'], end(LogMailer::$sent)['to']); // eski adrese haber
    }
}
