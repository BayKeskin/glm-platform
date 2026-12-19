<?php

namespace Tests\Feature\Launch;

use App\Mail\LogMailer;
use App\Mail\Mailer;
use App\Mail\MailLog;
use App\Mail\SmtpMailer;
use App\Modules\Admin\InviteService;
use App\Modules\Identity\AuthService;
use App\Modules\Identity\ProfileService;
use App\Modules\Ops\Backup;
use App\Modules\Ops\BackupDrill;
use App\Modules\Ops\FieldRekey;
use App\Modules\Setup\Bootstrapper;
use App\Support\Clock;
use App\Support\FieldCrypto;
use App\Support\Secrets;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\Feature\Admin\AdminCase;

/** P9: ekip davetleri, başlangıç verisi ve ilk Üstad, şifreli yedek ve geri yükleme, kurulum ekranı, posta göndericisi. */
class LaunchTest extends AdminCase
{
    private array $before = [];

    protected function setUp(): void
    {
        parent::setUp();
        LogMailer::$sent = [];
        config(['qlm.backup_key' => base64_encode(str_repeat('k', 32))]);
        $this->before = array_column(Backup::files(), 'name');
    }

    protected function tearDown(): void
    {
        foreach (Backup::files() as $f) {
            if (! in_array($f['name'], $this->before, true)) {
                @unlink(Backup::dir().'/'.$f['name']);
            }
        }
        parent::tearDown();
    }

    private function register(string $email): array
    {
        return app(AuthService::class)->register(['regionCode' => 'TR', 'birthDate' => '1990-05-05', 'channel' => 'email',
            'address' => $email, 'password' => 'uzun-bir-sifre-123', 'uiLanguage' => 'tr']);
    }

    private function lastCode(): string
    {
        preg_match('/\b(\d{6})\b/', end(LogMailer::$sent)['body'], $m);

        return $m[1];
    }

    // ------------------------------------------------------------------ davet
    public function test_davet_kipinde_kayit_yalnizca_davetli_adresle(): void
    {
        config(['qlm.registration' => 'invite']);
        $ustad = $this->account('ustad');
        $this->give($ustad, 'ustad');
        $email = 'ekip-'.substr(Secrets::uuid(), 0, 6).'@sinama.qlm';

        $this->assertSame('invite_only', $this->code(fn () => $this->register($email)));
        $this->assertSame('invite_only', $this->code(fn () => app(AuthService::class)->register(['regionCode' => 'TR',
            'birthDate' => '1990-05-05', 'channel' => 'phone', 'address' => '05551112233', 'password' => 'uzun-bir-sifre-123', 'uiLanguage' => 'tr'])));

        app(InviteService::class)->create($ustad, strtoupper($email), 'editör adayı');
        $this->assertStringContainsString(href('H-02'), end(LogMailer::$sent)['body']);
        $this->assertSame(1, DB::table('audit_log')->where('action', 'invite.create')->where('actor_account_id', $ustad)->count());

        $r = $this->register($email);
        $this->assertSame('verify', $r['next']);
        $v = app(AuthService::class)->verify($r['challengeId'], $this->lastCode(), null, Secrets::newToken());
        $this->assertNotNull($v['accountId']);
        $inv = DB::table('registration_invites')->where('email', $email)->first();
        $this->assertSame($v['accountId'], $inv->used_by);
        // Davet tek kullanımlık.
        $this->assertFalse(InviteService::allows($email));
    }

    public function test_gorevli_davette_hesap_acilinca_gorev_kendiliginden_verilir(): void
    {
        config(['qlm.registration' => 'invite']);
        $coord = $this->account('koord-gorev');
        $this->give($coord, 'coordinator');
        $ustad = $this->account('ustad-gorev');
        $this->give($ustad, 'ustad');
        // Görev kuralları davette de geçerli: koordinatörlüğü yalnız koordinatör, rol adı listeden.
        $this->assertSame('forbidden', $this->code(fn () => app(InviteService::class)->create($ustad, 'x-'.substr(Secrets::uuid(), 0, 6).'@sinama.qlm', '', 'coordinator')));
        $this->assertSame('validation', $this->code(fn () => app(InviteService::class)->create($ustad, 'y-'.substr(Secrets::uuid(), 0, 6).'@sinama.qlm', '', 'kral')));

        $email = 'editor-'.substr(Secrets::uuid(), 0, 6).'@sinama.qlm';
        app(InviteService::class)->create($ustad, $email, 'editör', 'editor', 'tr', 'on');
        $this->assertStringContainsString(t('admin.roles.role_editor'), end(LogMailer::$sent)['body']);
        $r = $this->register($email);
        $id = app(AuthService::class)->verify($r['challengeId'], $this->lastCode(), null, Secrets::newToken())['accountId'];
        // Hesap etkin olmadan görev verilmez.
        $this->assertFalse(DB::table('staff_roles')->where('account_id', $id)->exists());
        $profile = app(ProfileService::class);
        $profile->saveProfile($id, ['penName' => 'gorevli'.substr(Secrets::uuid(), 0, 6), 'contentLanguages' => ['tr'],
            'interestGenres' => [], 'showRealName' => false, 'realName' => null]);
        $profile->consent($id, array_column($profile->pendingConsents($id)['documents'], 'id'), false);
        $role = DB::table('staff_roles')->where('account_id', $id)->whereNull('revoked_at')->first();
        $this->assertSame('editor', $role->role);
        $this->assertSame('tr', $role->language_code);
        $this->assertSame($ustad, $role->granted_by);
        $this->assertNotNull(DB::table('registration_invites')->where('email', $email)->value('role_granted_at'));
        $this->assertTrue((bool) DB::table('accounts')->where('id', $id)->value('is_noncompeting'));
        $this->assertSame(1, DB::table('audit_log')->where('action', 'role.grant')->where('subject_id', $id)->count());
        // Tekrar çağrı ikinci görev açmaz.
        InviteService::grantPendingRole($id);
        $this->assertSame(1, DB::table('staff_roles')->where('account_id', $id)->count());
    }

    public function test_e_postasiz_hesap_acma_gorev_verir_ve_elden_sifre_baglantisi_uretir(): void
    {
        config(['qlm.registration' => 'invite']);
        $ustad = $this->account('ustad-eposuz');
        $this->give($ustad, 'ustad');
        $reader = $this->account('okur-eposuz');
        $email = 'eposuz-'.substr(Secrets::uuid(), 0, 6).'@sinama.qlm';
        app(InviteService::class)->create($ustad, $email, '', 'editor', 'tr', 'on');
        $inv = DB::table('registration_invites')->where('email', $email)->value('id');
        $sent = count(LogMailer::$sent);
        $pen = 'eposuz'.substr(Secrets::uuid(), 0, 6);

        // Yetki, yaş ve rumuz kuralları.
        $svc = app(InviteService::class);
        $this->assertSame('forbidden', $this->code(fn () => $svc->openDirect($reader, $inv, $pen, '1980-01-01')));
        $this->assertSame('minor_account', $this->code(fn () => $svc->openDirect($ustad, $inv, $pen, Clock::now()->modify('-16 years')->format('Y-m-d'))));
        $this->assertSame('validation', $this->code(fn () => $svc->openDirect($ustad, $inv, $pen, '1980-02-31')));
        $this->assertSame('validation', $this->code(fn () => $svc->openDirect($ustad, $inv, 'a b!', '1980-01-01')));
        $this->assertFalse(DB::table('accounts')->where('email', $email)->exists());

        $out = $svc->openDirect($ustad, $inv, $pen, '1980-01-01');
        $acc = DB::table('accounts')->where('email', $email)->first();
        $this->assertSame('active', $acc->status);
        $this->assertNull($acc->password_hash);
        $this->assertTrue((bool) $acc->is_noncompeting);
        $role = DB::table('staff_roles')->where('account_id', $acc->id)->whereNull('revoked_at')->first();
        $this->assertSame('editor', $role->role);
        $this->assertSame('tr', $role->language_code);
        $this->assertSame($ustad, $role->granted_by);
        $row = DB::table('registration_invites')->where('id', $inv)->first();
        $this->assertSame($acc->id, $row->used_by);
        $this->assertNotNull($row->role_granted_at);
        $this->assertSame(1, DB::table('audit_log')->where('action', 'invite.open_direct')->where('subject_id', $acc->id)->count());
        // Hiç e-posta gitmez; bağlantı yalnız görevliye döner.
        $this->assertCount($sent, LogMailer::$sent);
        $this->assertSame('invite_closed', $this->code(fn () => $svc->openDirect($ustad, $inv, $pen.'x', '1980-01-01')));

        // Yeni bağlantı eskisini kapatır; şifre belirlenince bağlantı üretilemez, kişi giriş yapar.
        $again = $svc->passwordLink($ustad, $inv);
        parse_str((string) parse_url($out['link'], PHP_URL_QUERY), $q1);
        parse_str((string) parse_url($again['link'], PHP_URL_QUERY), $q2);
        $this->assertSame('link_expired', $this->code(fn () => app(AuthService::class)->confirmPasswordReset($q1['bag'], 'uzun-bir-sifre-123')));
        app(AuthService::class)->confirmPasswordReset($q2['bag'], 'uzun-bir-sifre-123');
        $this->assertSame('password_set', $this->code(fn () => $svc->passwordLink($ustad, $inv)));
        $login = app(AuthService::class)->login($email, 'uzun-bir-sifre-123', Secrets::newToken());
        $this->assertContains($login['result'], ['ok', 'code']);
    }

    public function test_e_postasiz_hesap_acmada_gorev_engeli_hesabi_da_acmaz(): void
    {
        config(['qlm.registration' => 'invite']);
        $coord = $this->account('koord-eposuz');
        $this->give($coord, 'coordinator');
        $email = 'eposuz-u-'.substr(Secrets::uuid(), 0, 6).'@sinama.qlm';
        // Üstad koordinatörlük davet edemez; koordinatörün daveti Üstad'ın elinde kural engeline takılır.
        app(InviteService::class)->create($coord, $email, '', 'coordinator', null, 'on');
        $inv = DB::table('registration_invites')->where('email', $email)->value('id');
        $ustad = $this->account('ustad-eposuz2');
        $this->give($ustad, 'ustad');
        $this->assertSame('forbidden', $this->code(fn () => app(InviteService::class)->openDirect($ustad, $inv, 'eposuzk'.substr(Secrets::uuid(), 0, 4), '1980-01-01')));
        $this->assertFalse(DB::table('accounts')->where('email', $email)->exists());
        $this->assertNull(DB::table('registration_invites')->where('id', $inv)->value('used_at'));
    }

    public function test_e_postasiz_hesap_acma_ekrandan_baglantiyi_bir_kez_gosterir(): void
    {
        config(['qlm.registration' => 'invite']);
        $email = 'eposuz-e-'.substr(Secrets::uuid(), 0, 6).'@sinama.qlm';
        $this->as('serpil')->post(href('K-21').'/gonder', ['email' => $email, 'role' => 'editor', 'languageCode' => 'tr', 'seasonScoped' => 'on'])->assertRedirect();
        $id = DB::table('registration_invites')->where('email', $email)->value('id');
        $this->as('serpil')->get(href('K-21'))->assertOk()->assertSee(t('admin.invites.directSubmit'));
        $pen = 'eposuze'.substr(Secrets::uuid(), 0, 4);
        $res = $this->as('serpil')->post(href('K-21').'/hesap-ac', ['inviteId' => $id, 'penName' => $pen, 'birthDate' => '1979-03-04']);
        $res->assertRedirect(href('K-21'));
        $flash = session('qlm_handover');
        // Oturum JSON olarak saklanır: yalnız düz değerler.
        $this->assertSame($flash, json_decode(json_encode($flash), true));
        $page = $this->as('serpil')->withSession(['qlm_handover' => $flash])->get(href('K-21'))->assertOk();
        $page->assertSee(t('admin.invites.handoverTitle', ['pen' => $pen]))->assertSee('/sifre?bag=', false);
        $this->as('serpil')->get(href('K-21'))->assertSee(t('admin.invites.newLink'));
    }

    public function test_gorevli_davette_kural_engelinde_neden_yazilir(): void
    {
        config(['qlm.registration' => 'invite']);
        $coord = $this->account('koord-engel');
        $this->give($coord, 'coordinator');
        $email = 'engel-'.substr(Secrets::uuid(), 0, 6).'@sinama.qlm';
        app(InviteService::class)->create($coord, $email, '', 'judge', null, 'on');
        $r = $this->register($email);
        $id = app(AuthService::class)->verify($r['challengeId'], $this->lastCode(), null, Secrets::newToken())['accountId'];
        // Hesap açılmadan aynı kişiye aynı sezonda editörlük verilmiş olsun: hakemlik verilemez.
        DB::table('accounts')->where('id', $id)->update(['status' => 'active']);
        $this->give($id, 'editor');
        DB::table('accounts')->where('id', $id)->update(['status' => 'pending_verification']);
        $profile = app(ProfileService::class);
        $profile->saveProfile($id, ['penName' => 'engel'.substr(Secrets::uuid(), 0, 6), 'contentLanguages' => ['tr'],
            'interestGenres' => [], 'showRealName' => false, 'realName' => null]);
        $profile->consent($id, array_column($profile->pendingConsents($id)['documents'], 'id'), false);
        $inv = DB::table('registration_invites')->where('email', $email)->first();
        $this->assertNull($inv->role_granted_at);
        $this->assertNotNull($inv->role_error);
        $this->as('serpil')->get(href('K-21'))->assertOk()->assertSee(t('admin.invites.roleLine', ['role' => t('admin.roles.role_judge')]));
    }

    public function test_davet_geri_alinir_suresi_dolar_ve_yetki_ister(): void
    {
        config(['qlm.registration' => 'invite']);
        $coord = $this->account('koord');
        $this->give($coord, 'coordinator');
        $reader = $this->account('okur');
        $email = 'davet-'.substr(Secrets::uuid(), 0, 6).'@sinama.qlm';

        $this->assertSame('forbidden', $this->code(fn () => app(InviteService::class)->create($reader, $email, '')));
        $this->assertSame('validation', $this->code(fn () => app(InviteService::class)->create($coord, 'adres-degil', '')));
        $this->assertSame('invite_has_account', $this->code(fn () => app(InviteService::class)->create($coord,
            DB::table('accounts')->where('id', $reader)->value('email'), '')));

        app(InviteService::class)->create($coord, $email, '');
        $id = DB::table('registration_invites')->where('email', $email)->value('id');
        $this->assertTrue(InviteService::allows($email));
        app(InviteService::class)->revoke($coord, $id);
        $this->assertFalse(InviteService::allows($email));
        $this->assertSame('invite_closed', $this->code(fn () => app(InviteService::class)->revoke($coord, $id)));

        app(InviteService::class)->create($coord, $email, '');
        Clock::freeze(Clock::now()->modify('+15 days'));
        $this->assertFalse(InviteService::allows($email));
        config(['qlm.registration' => 'open']);
        $this->assertTrue(InviteService::allows($email));
    }

    public function test_davet_ekrani_ve_dizine_alinmama(): void
    {
        config(['qlm.registration' => 'invite']);
        $this->get(href('O-01'))->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->as('serpil')->get(href('K-21'))->assertOk()->assertSee(t('admin.invites.title'));
        $email = 'ekran-'.substr(Secrets::uuid(), 0, 6).'@sinama.qlm';
        $this->as('serpil')->post(href('K-21').'/gonder', ['email' => $email, 'note' => 'hakem'])->assertRedirect();
        $this->as('serpil')->get(href('K-21'))->assertSee($email);
        $id = DB::table('registration_invites')->where('email', $email)->value('id');
        $this->as('serpil')->post(href('K-21').'/geri-al', ['inviteId' => $id])->assertRedirect();
        $this->assertNotNull(DB::table('registration_invites')->where('id', $id)->value('revoked_at'));
        config(['qlm.registration' => 'open']);
        $this->get(href('O-01'))->assertHeaderMissing('X-Robots-Tag');
    }

    // ------------------------------------------------------------------ başlangıç verisi
    public function test_baslangic_verisi_gelistirme_verisi_varken_reddedilir(): void
    {
        $in = ['email' => 'ilk@sinama.qlm', 'penName' => 'kurucu_kalem', 'birthDate' => '1980-01-01'];
        $this->assertSame('boot_dev_data', $this->code(fn () => app(Bootstrapper::class)->run($in)));
        $this->assertSame('validation', $this->code(fn () => app(Bootstrapper::class)->run([...$in, 'birthDate' => Clock::now()->modify('-17 years')->format('Y-m-d')], true)));
        $this->assertSame('validation', $this->code(fn () => app(Bootstrapper::class)->run([...$in, 'penName' => 'admin_bey'], true)));
        $this->assertSame('validation', $this->code(fn () => app(Bootstrapper::class)->run([...$in, 'extraRoles' => ['judge']], true)));
        $this->assertFalse(DB::table('accounts')->where('email', 'ilk@sinama.qlm')->exists());
    }

    public function test_baslangic_verisi_ilk_ustadi_sifresiz_acar_ve_tekrar_calisir(): void
    {
        $in = ['email' => 'Ilk@Sinama.qlm', 'penName' => 'kurucu_kalem', 'birthDate' => '1980-01-01', 'extraRoles' => ['legal_officer']];
        $log = app(Bootstrapper::class)->run($in, true);
        $this->assertNotEmpty($log);
        $acc = DB::table('accounts')->where('email', 'ilk@sinama.qlm')->first();
        $this->assertNull($acc->password_hash);
        $this->assertSame('active', $acc->status);
        $this->assertEqualsCanonicalizing(['ustad', 'coordinator', 'legal_officer'],
            DB::table('staff_roles')->where('account_id', $acc->id)->pluck('role')->all());
        $this->assertSame(3, DB::table('audit_log')->where('action', 'role.grant')->where('actor_role', 'system')
            ->whereIn('subject_id', DB::table('staff_roles')->where('account_id', $acc->id)->pluck('id'))->count());
        // Geliştirme verisinde metinler yayımlanmış: taslak yazılmaz, yayımlanmış metne dokunulmaz.
        $this->assertContains(t('boot.legalKept', ['kind' => 'contest_rules']), $log);
        $this->assertSame(0, DB::table('legal_drafts')->where('kind', 'contest_rules')->count());

        // Tekrar: hiçbir şey çoğalmaz.
        app(Bootstrapper::class)->run($in, true);
        $this->assertSame(3, DB::table('staff_roles')->where('account_id', $acc->id)->count());

        // Şifre bağlantısı H-11'e.
        $this->assertTrue(Bootstrapper::sendPasswordLink('ilk@sinama.qlm', fn () => null));
        $this->assertStringContainsString(href('H-11'), end(LogMailer::$sent)['body']);
    }

    public function test_yasal_taslaklar_okunur(): void
    {
        $drafts = Bootstrapper::legalDrafts();
        foreach ($drafts as $d) {
            $this->assertStringContainsString('[TASLAK]', $d['title']);
        }
        $kinds = array_column($drafts, 'kind');
        $this->assertEqualsCanonicalizing(['terms', 'privacy_notice', 'contest_rules', 'content_license', 'guardian_consent'], $kinds);
    }

    // ------------------------------------------------------------------ yedek
    public function test_yedek_sifreli_ve_geri_yuklenince_ayni(): void
    {
        $b = app(Backup::class)->dump();
        $path = Backup::path($b['file']);
        $raw = (string) file_get_contents($path);
        $this->assertStringStartsWith("QLMYEDEK1\n", $raw);
        $this->assertStringNotContainsString('serpil', $raw);
        $this->assertStringNotContainsString('CREATE TABLE', $raw);
        $this->assertSame('0600', substr(sprintf('%o', fileperms($path)), -4));

        $target = DB::connection('yedek_deneme');
        try {
            $r = app(Backup::class)->restore($path, $target);
            $this->assertSame($b['rows'], $r['rows']);
            $this->assertSame((int) DB::table('accounts')->count(), (int) $target->table('accounts')->count());
            $db = $target->getDatabaseName();
            $src = DB::connection()->getDatabaseName();
            $count = fn ($c, $s, $sql) => (int) $c->selectOne($sql, [$s])->n;
            $this->assertSame($count(DB::connection(), $src, 'SELECT COUNT(*) n FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = ?'),
                $count($target, $db, 'SELECT COUNT(*) n FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = ?'));
            $this->assertSame($count(DB::connection(), $src, "SELECT COUNT(*) n FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'VIEW'"),
                $count($target, $db, "SELECT COUNT(*) n FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'VIEW'"));
            // Görünümler hedefin kendi tablolarını okur; değişmez kurallar geri yüklenen veritabanında da geçerli.
            $this->assertSame((int) DB::table('reader_ai_declarations')->count(), (int) $target->table('reader_ai_declarations')->count());
            try {
                $target->table('audit_log')->insert(['actor_role' => 'system', 'action' => 'sinama', 'subject_type' => 'x']);
                $target->table('audit_log')->update(['reason' => 'değişti']);
                $this->fail('audit_log güncellenebildi');
            } catch (QueryException $e) {
                $this->assertStringContainsString('45000', $e->getMessage());
            }
        } finally {
            Backup::wipe($target);
        }
    }

    public function test_yanlis_anahtar_ve_kesik_dosya_acilmaz(): void
    {
        $b = app(Backup::class)->dump();
        $path = Backup::path($b['file']);
        config(['qlm.backup_key' => base64_encode(str_repeat('x', 32))]);
        $this->assertThrows(fn () => iterator_to_array(app(Backup::class)->read($path)), \RuntimeException::class, 'anahtar yanlış');
        config(['qlm.backup_key' => base64_encode(str_repeat('k', 32))]);
        $cut = Backup::dir().'/qlm-20000101-000000.yedek';
        file_put_contents($cut, substr((string) file_get_contents($path), 0, (int) (filesize($path) / 2)));
        try {
            $this->assertThrows(fn () => iterator_to_array(app(Backup::class)->read($cut)), \RuntimeException::class);
        } finally {
            @unlink($cut);
        }
        config(['qlm.backup_key' => '']);
        $this->assertThrows(fn () => app(Backup::class)->dump(), \RuntimeException::class, 'YEDEK_ANAHTARI');
        $this->assertThrows(fn () => Backup::path('../.env'), \RuntimeException::class);
    }

    public function test_geri_yukleme_denemesi_ve_eski_yedeklerin_silinmesi(): void
    {
        $this->assertTrue(BackupDrill::configured());
        app(Backup::class)->dump();
        $r = BackupDrill::run();
        $this->assertGreaterThan(0, $r['rows']);
        $this->assertSame(0, (int) DB::connection('yedek_deneme')->selectOne('SELECT COUNT(*) n FROM information_schema.TABLES WHERE TABLE_SCHEMA = ?',
            [DB::connection('yedek_deneme')->getDatabaseName()])->n);

        $old = Backup::dir().'/qlm-20200102-000000.yedek';
        $monthly = Backup::dir().'/qlm-'.Clock::now()->modify('-100 days')->format('Ym').'01-000000.yedek';
        foreach ([$old, $monthly] as $f) {
            file_put_contents($f, 'x');
        }
        touch($old, Clock::now()->modify('-40 days')->getTimestamp());
        touch($monthly, Clock::now()->modify('-100 days')->getTimestamp());
        try {
            app(Backup::class)->prune();
            $this->assertFileDoesNotExist($old);
            $this->assertFileExists($monthly);
        } finally {
            @unlink($old);
            @unlink($monthly);
        }
    }

    // ------------------------------------------------------------------ kurulum ekranı
    public function test_kurulum_ekrani_yedek_baslangic_ve_geri_yukleme_onayi(): void
    {
        $k = ['key' => 'sinama-anahtari'];
        $page = $this->post('/kurulum', $k)->assertOk();
        $page->assertSee(t('setup.checkBackupKey'))->assertSee(t('setup.checkOidc'))->assertSee(t('setup.bootAlready'));

        $this->post('/kurulum', [...$k, 'action' => 'backup'])->assertOk()->assertSee(t('setup.backupNow'));
        $files = Backup::files();
        $this->assertNotEmpty($files);
        $this->post('/kurulum', [...$k, 'action' => 'restore', 'file' => $files[0]['name'], 'confirm' => 'evet'])
            ->assertOk()->assertSee(t('setup.restoreConfirmWrong', ['phrase' => t('setup.restorePhrase')]));
        $this->post('/kurulum', [...$k, 'action' => 'bootstrap', 'email' => 'x@sinama.qlm', 'penName' => 'yeniustad', 'birthDate' => '1980-01-01'])
            ->assertOk()->assertSee(t('api.boot.devData'));
        $this->post('/kurulum', ['key' => 'yanlis', 'action' => 'backup'])->assertForbidden();

        // Üstad yokken başlangıç formu görünür.
        DB::table('staff_roles')->where('role', 'ustad')->update(['revoked_at' => Clock::db()]);
        $this->post('/kurulum', $k)->assertOk()->assertSee(t('setup.bootRun'))->assertSee(t('admin.roles.role_legal_officer'));
    }

    public function test_smtp_gondericisi_duz_metin_gonderir_sms_reddeder(): void
    {
        config(['mail.default' => 'array']);
        (new SmtpMailer)->send('email', 'alici@sinama.qlm', 'Konu', 'Gövde metni');
        $sent = app('mailer')->getSymfonyTransport()->messages();
        $this->assertCount(1, $sent);
        $this->assertStringContainsString('Gövde metni', $sent->first()->getOriginalMessage()->getTextBody());
        $this->assertThrows(fn () => (new SmtpMailer)->send('phone', '05551112233', 'K', 'G'), \RuntimeException::class);
    }

    public function test_gmail_465_ssl_smtps_sayilir_ve_kurulumdan_test_postasi_gider(): void
    {
        $scheme = function (array $env) {
            foreach (['MAIL_SCHEME', 'MAIL_ENCRYPTION', 'MAIL_PORT'] as $k) {
                unset($_ENV[$k], $_SERVER[$k]);
                putenv($k);
            }
            foreach ($env as $k => $v) {
                $_ENV[$k] = $_SERVER[$k] = $v;
                putenv("$k=$v");
            }

            return (require base_path('config/mail.php'))['mailers']['smtp']['scheme'];
        };
        $this->assertSame('smtps', $scheme(['MAIL_PORT' => '465', 'MAIL_ENCRYPTION' => 'ssl']));
        $this->assertSame('smtps', $scheme(['MAIL_PORT' => '465']));
        $this->assertNull($scheme(['MAIL_PORT' => '587']));
        $scheme([]);

        config(['qlm.setup_key' => 'sinama-anahtari', 'mail.default' => 'array']);
        $k = ['key' => 'sinama-anahtari', 'action' => 'testmail'];
        $this->post('/kurulum', $k + ['to' => 'gecersiz'])->assertSee(t('setup.testMailBad'));
        $this->post('/kurulum', $k + ['to' => 'ben@sinama.qlm'])
            ->assertSee(t('setup.testMailSent', ['to' => 'ben@sinama.qlm', 'from' => (string) config('mail.from.address'), 'reply' => '-']));
        $this->assertCount(1, app('mailer')->getSymfonyTransport()->messages());
        config(['mail.default' => 'log']);
        $this->post('/kurulum', $k + ['to' => 'ben@sinama.qlm'])->assertSee(t('setup.testMailLog'));
    }

    public function test_sifre_sifirlama_gonderilemezse_kayit_silinir_neden_gunluge_yazilir(): void
    {
        $this->register('unutan@sinama.qlm');
        $id = DB::table('accounts')->where('email', 'unutan@sinama.qlm')->value('id');
        $count = fn () => DB::table('password_resets')->where('account_id', $id)->count();
        $before = $count();
        Log::spy();
        app()->instance(Mailer::class, new class implements Mailer
        {
            public function send(string $channel, string $to, string $subject, string $body): void
            {
                throw new \RuntimeException('Expected response code "250" but got code "550"');
            }
        });
        $auth = fn () => app(AuthService::class);
        $this->assertThrows(fn () => $auth()->requestPasswordReset('unutan@sinama.qlm'), \RuntimeException::class);
        // Gönderilemeyen bağlantı bekleme süresini doldurmaz: hemen yeniden denenebilir.
        $this->assertSame($before, $count());

        app()->instance(Mailer::class, new LogMailer);
        $auth()->requestPasswordReset('Unutan@Sinama.qlm');
        $this->assertSame($before + 1, $count());
        $this->assertSame('unutan@sinama.qlm', end(LogMailer::$sent)['to']);
        $auth()->requestPasswordReset('unutan@sinama.qlm');
        $auth()->requestPasswordReset('yok@sinama.qlm');
        $this->assertSame($before + 1, $count());
        $said = fn (string $part) => Log::shouldHaveReceived('info')->withArgs(fn ($m) => str_contains($m, $part));
        $said('un***@sinama.qlm için 60 saniye içinde ikinci istek');
        $said('yo***@sinama.qlm adresiyle hesap yok');
    }

    public function test_posta_gunlugu_maskeler_sunucu_yanitini_ayiklar_ve_kurulumda_gosterir(): void
    {
        $this->assertSame('fe***@yahoo.com', MailLog::mask('feyzalp@yahoo.com'));
        $debug = "> MAIL FROM:<bilgi@ufkayolculuk.com>\r\n< 250 2.1.0 OK\r\n> DATA\r\n< 354 Go ahead\r\n> .\r\n< 250 2.0.0 OK  1734 x1-20 - gsmtp\r\n";
        $this->assertSame('250 2.0.0 OK  1734 x1-20 - gsmtp', MailLog::serverReply($debug));
        $this->assertNull(MailLog::serverReply(''));

        $file = tempnam(sys_get_temp_dir(), 'qlmlog');
        file_put_contents($file, "[2026-12-19 20:00:00] testing.INFO: Posta gönderildi → fe***@yahoo.com · Konu · sunucu: 250 OK\n"
            ."[2026-12-19 20:00:01] testing.INFO: Başka bir şey\n#0 yığın satırı olay \n"
            ."[2026-12-19 20:00:02] testing.ERROR: olay ab12cd34 {\"exception\":\"x\"}\n");
        $lines = MailLog::recent(10, $file);
        unlink($file);
        $this->assertCount(2, $lines);
        $this->assertStringContainsString('olay ab12cd34', $lines[0]);

        config(['qlm.setup_key' => 'sinama-anahtari', 'mail.default' => 'smtp', 'mail.from.address' => 'hello@example.com',
            'mail.mailers.smtp.host' => 'smtp.gmail.com', 'mail.mailers.smtp.port' => 465, 'mail.mailers.smtp.username' => 'bilgi@ufkayolculuk.com']);
        $this->post('/kurulum', ['key' => 'sinama-anahtari'])->assertOk()
            ->assertSee(t('setup.checkMailFrom', ['from' => 'hello@example.com', 'host' => 'smtp.gmail.com', 'port' => '465']))
            ->assertSee(t('setup.checkMailFromDefault'))->assertSee(t('setup.mailLogTitle'));
        config(['mail.from.address' => 'bilgi@baska.org']);
        $this->post('/kurulum', ['key' => 'sinama-anahtari'])
            ->assertSee(t('setup.checkMailFromMismatch', ['user' => 'ufkayolculuk.com', 'from' => 'baska.org']));
    }

    public function test_alan_anahtari_dondurulur(): void
    {
        $k1 = '1:'.base64_encode(str_repeat('a', 32));
        $k2 = '2:'.base64_encode(str_repeat('b', 32));
        // Geliştirme verisindeki alanlar sabit geliştirme anahtarıyla (sürüm 0) yazılmış: döndürmede o da listede olmalı.
        $k0 = '0:'.base64_encode(hash('sha256', 'qlm-gelistirme-alan-anahtari', true));
        config(['qlm.field_keys' => $k1.','.$k0]);
        FieldCrypto::reset();
        $a = $this->account('yazar');
        $b = $this->account('yazar');
        DB::table('profiles')->where('account_id', $a)->update(['real_name' => FieldCrypto::encrypt('Ada Yazar', $a)]);
        DB::table('profiles')->where('account_id', $b)->update(['real_name' => 'Eski Düz Metin']);
        config(['qlm.field_keys' => $k2.','.$k1.','.$k0]);
        FieldCrypto::reset();
        try {
            $res = FieldRekey::run();
            $this->assertGreaterThanOrEqual(2, $res['profiles.real_name']);
            foreach ([$a => 'Ada Yazar', $b => 'Eski Düz Metin'] as $id => $name) {
                $v = (string) DB::table('profiles')->where('account_id', $id)->value('real_name');
                $this->assertSame('2', FieldCrypto::keyVersion($v));
                $this->assertSame($name, FieldCrypto::decrypt($v, $id));
            }
            config(['qlm.field_keys' => $k2]);
            FieldCrypto::reset();
            $this->assertSame('Ada Yazar', FieldCrypto::decrypt((string) DB::table('profiles')->where('account_id', $a)->value('real_name'), $a));
        } finally {
            config(['qlm.field_keys' => '']);
            FieldCrypto::reset();
        }
    }
}
