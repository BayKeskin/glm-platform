<?php

namespace Tests\Feature\Admin;

use App\Mail\LogMailer;
use App\Modules\Admin\InviteService;
use App\Modules\Admin\RolesService;
use App\Modules\Admin\UsersService;
use App\Modules\Identity\AuthService;
use App\Modules\Identity\DataService;
use App\Modules\Identity\IdentityService;
use App\Modules\Judging\JudgingBase;
use App\Modules\Protection\SanctionsService;
use App\Modules\Setup\SuperadminSetup;
use App\Support\Clock;
use App\Support\Secrets;
use Illuminate\Support\Facades\DB;

/** Süperadmin rolü (göç 0020), Kullanıcılar paneli (K-22) ve kurulum adımı. */
class SuperadminTest extends AdminCase
{
    private string $super;

    protected function setUp(): void
    {
        parent::setUp();
        LogMailer::$sent = [];
        $this->super = $this->account('super');
        $this->give($this->super, 'superadmin');
    }

    private function users(): UsersService
    {
        return app(UsersService::class);
    }

    private function statusOf(string $id): string
    {
        return DB::table('accounts')->where('id', $id)->value('status');
    }

    private function audited(string $action, string $id): ?object
    {
        return DB::table('audit_log')->where('action', $action)->where('subject_id', $id)->where('actor_account_id', $this->super)
            ->where('actor_role', 'superadmin')->orderByDesc('id')->first();
    }

    private function token(string $link): string
    {
        parse_str((string) parse_url($link, PHP_URL_QUERY), $q);

        return $q['bag'];
    }

    public function test_superadmin_butun_yonetim_ekranlarini_acar_yayin_ve_hakem_gorevlerini_almaz(): void
    {
        $pen = $this->pen($this->super);
        foreach (['K-01', 'K-02', 'K-03', 'K-04', 'K-05', 'K-06', 'K-07', 'K-08', 'K-09', 'K-10', 'K-11', 'K-12', 'K-13', 'K-14', 'K-15',
            'K-16', 'K-17', 'K-18', 'K-19', 'K-20', 'K-21', 'K-22', 'Y-04', 'Y-08', 'Y-11', 'Y-12', 'Y-13'] as $c) {
            $res = $this->as($pen)->get(href($c));
            $this->assertSame(200, $res->status(), $c);
            $this->assertDoesNotMatchRegularExpression('/>\s*(admin|api|ui)\.[a-z]+\.[A-Za-z_.]+\s*</', $res->getContent(), $c);
        }
        $this->as($pen)->get(href('K-01'))->assertSee(href('K-22'))->assertSee(href('K-12'));
        $v = app(IdentityService::class)->viewer($this->super);
        $this->assertFalse($v->has('editor', 'judge', 'board_member'));
        $this->assertSame('forbidden', $this->code(fn () => app(JudgingBase::class)->judge($this->super)));
        $this->as('serpil')->get(href('K-22'))->assertNotFound();
        // Yetkisiz gönderim hiçbir şey yazmaz.
        $okur = $this->account('okur');
        $this->as('serpil')->post(href('K-22').'/sil', ['accountId' => $okur, 'works' => 'remove', 'reason' => 'Deneme gerekçe', 'confirmText' => $this->pen($okur)]);
        $this->assertSame('active', $this->statusOf($okur));
        $this->assertSame('forbidden', $this->code(fn () => $this->users()->page($this->accountId('serpil'), [])));
    }

    public function test_askidaki_superadmin_yetki_kullanamaz(): void
    {
        DB::table('accounts')->where('id', $this->super)->update(['status' => 'suspended']);
        $this->assertSame('forbidden', $this->code(fn () => $this->users()->page($this->super, [])));
    }

    public function test_arama_joker_karakteri_kacirir_ve_ayrintida_gercek_ad_donmez(): void
    {
        $id = $this->account('aranan');
        DB::table('profiles')->where('account_id', $id)->update(['real_name' => 'gizli-ad']);
        $email = DB::table('accounts')->where('id', $id)->value('email');
        $this->assertSame([$id], array_column($this->users()->page($this->super, ['ara' => $email])['items'], 'id'));
        $this->assertSame(0, $this->users()->page($this->super, ['ara' => '%%%'])['total']);
        $this->assertSame([$this->super], array_column($this->users()->page($this->super, ['rol' => 'superadmin'])['items'], 'id'));
        $this->assertStringNotContainsString('gizli-ad', json_encode($this->users()->detail($this->super, $id)));
        $this->assertNotNull($this->audited('user.view', $id));
    }

    public function test_hesap_acar_baglanti_tek_kullanimliktir_kucuk_ve_kayitli_adres_reddedilir(): void
    {
        $email = 'yeni-'.substr(Secrets::uuid(), 0, 8).'@sinama.qlm';
        $b = ['email' => $email, 'penName' => 'yeni'.substr(Secrets::uuid(), 0, 6), 'birthDate' => '1980-01-02'];
        $pen = $this->pen($this->super);
        $this->as($pen)->post(href('K-22').'/ekle', $b)->assertRedirect();
        $flash = session('qlm_handover');
        $id = $this->accountId($b['penName']);
        $this->assertSame('active', $this->statusOf($id));
        $this->as($pen)->withSession(['qlm_handover' => $flash])->get(href('K-22', [], ['kisi' => $id]))->assertOk()->assertSee('/sifre?bag=', false);
        $this->assertStringNotContainsString($email, (string) $this->audited('user.create', $id)->new_data);
        $auth = app(AuthService::class);
        $auth->confirmPasswordReset($this->token($flash['link']), self::PASSWORD);
        $this->assertSame('link_expired', $this->code(fn () => $auth->confirmPasswordReset($this->token($flash['link']), self::PASSWORD)));
        $this->assertSame('email_taken', $this->code(fn () => $this->users()->create($this->super, [...$b, 'penName' => $b['penName'].'x'])));
        $this->assertSame('minor_account', $this->code(fn () => $this->users()->create($this->super, [...$b, 'email' => 'k'.$email, 'birthDate' => '2015-01-01'])));
    }

    public function test_bilgi_duzenler_eski_baglantiyi_kapatir_kayitta_adres_maskelidir(): void
    {
        $id = $this->account('duzelt');
        $old = DB::table('accounts')->where('id', $id)->value('email');
        $link = $this->users()->passwordLink($this->super, $id)['link'];
        $b = ['penName' => 'duzeldi'.substr(Secrets::uuid(), 0, 5), 'email' => 'duzeldi-'.substr(Secrets::uuid(), 0, 6).'@sinama.qlm', 'birthDate' => '1984-02-03',
            'reason' => 'Kişi düzeltme istedi'];
        $this->users()->update($this->super, $id, $b);
        $this->assertSame($b['penName'], $this->pen($id));
        $a = DB::table('accounts')->where('id', $id)->first();
        $this->assertSame([$b['email'], '1984-02-03', 'active'], [$a->email, substr($a->birth_date, 0, 10), $a->status]);
        $this->assertSame($old, end(LogMailer::$sent)['to'] ?? null);
        $log = $this->audited('user.update', $id);
        $this->assertStringNotContainsString($old, $log->old_data);
        $this->assertStringNotContainsString('1984-02', $log->new_data);
        $this->assertSame('link_expired', $this->code(fn () => app(AuthService::class)->confirmPasswordReset($this->token($link), self::PASSWORD)));
        $this->assertSame('no_change', $this->code(fn () => $this->users()->update($this->super, $id, $b)));
        $this->assertSame('email_taken', $this->code(fn () => $this->users()->update($this->super, $id,
            [...$b, 'email' => DB::table('accounts')->where('id', $this->super)->value('email')])));
    }

    public function test_dogum_tarihi_yas_kurallarini_uygular(): void
    {
        $id = $this->account('yas');
        $b = fn (string $d) => ['penName' => $this->pen($id), 'email' => DB::table('accounts')->where('id', $id)->value('email'), 'birthDate' => $d, 'reason' => 'Yanlış girilmiş'];
        $role = $this->give($id, 'critic');
        $this->assertSame('minor_account', $this->code(fn () => $this->users()->update($this->super, $id, $b('2012-01-01'))));
        DB::table('staff_roles')->where('id', $role)->delete();
        $this->assertSame('too_young', $this->code(fn () => $this->users()->update($this->super, $id, $b('2024-01-01'))));
        $this->users()->update($this->super, $id, $b('2012-01-01'));
        $this->assertSame('pending_guardian', $this->statusOf($id));
        $this->users()->update($this->super, $id, $b('1990-01-01'));
        $this->assertSame('pending_verification', $this->statusOf($id));
    }

    public function test_askiya_alir_ve_kaldirir_koruma_dondurmasina_dokunmaz(): void
    {
        $id = $this->account('aski');
        $this->users()->suspend($this->super, $id, ['reason' => 'Kural ihlali', 'days' => '5']);
        $this->assertSame('suspended', $this->statusOf($id));
        $this->as($this->pen($this->super))->get(href('K-22', [], ['kisi' => $id]))->assertOk()->assertSee(t('admin.users.unsuspend'));
        DB::table('sanctions')->where('account_id', $id)->update(['reason_code' => 'safeguarding']);
        $this->assertSame('safeguarding_freeze', $this->code(fn () => $this->users()->unsuspend($this->super, $id, 'Yanlışlıkla')));
        DB::table('sanctions')->where('account_id', $id)->update(['reason_code' => 'yonetim']);
        $this->users()->unsuspend($this->super, $id, 'Süre yeterli');
        $this->assertSame('active', $this->statusOf($id));
    }

    public function test_silme_rumuz_onayi_ister_kisisel_veriyi_kaldirir(): void
    {
        $id = $this->account('silinecek');
        $email = DB::table('accounts')->where('id', $id)->value('email');
        $pen = $this->pen($id);
        DB::table('data_requests')->insert(['id' => Secrets::uuid(), 'account_id' => $id, 'kind' => 'erase', 'due_at' => '2027-04-01 00:00:00']);
        $b = ['reason' => 'Kişi istedi', 'works' => 'remove', 'confirmText' => 'yanlis'];
        $this->as($this->pen($this->super))->from(href('K-22', [], ['kisi' => $id]))->post(href('K-22').'/sil', ['_form' => 'page', 'accountId' => $id, ...$b])
            ->assertSessionHas('qlm_fields', fn ($f) => isset($f['confirmText']));
        $this->assertSame('active', $this->statusOf($id));
        $this->as($this->pen($this->super))->post(href('K-22').'/sil', ['accountId' => $id, ...$b, 'confirmText' => $pen])->assertRedirect(href('K-22', [], ['kayit' => 1]));
        $this->assertSame('closed', $this->statusOf($id));
        $this->assertFalse(DB::table('accounts')->where('email', $email)->exists());
        $this->assertSame('completed', DB::table('data_requests')->where('account_id', $id)->value('status'));
        $this->assertStringNotContainsString($pen, json_encode($this->audited('user.delete', $id)));
        $this->assertSame('account_closed', $this->code(fn () => $this->users()->passwordLink($this->super, $id)));
        $this->as($this->pen($this->super))->get(href('K-22', [], ['kisi' => $id]))->assertOk()->assertSee(t('admin.users.closedNote'));
    }

    public function test_kilitlenme_korumasi(): void
    {
        $me = $this->super;
        $myRole = DB::table('staff_roles')->where('account_id', $me)->value('id');
        foreach ([fn () => $this->users()->delete($me, $me, []), fn () => $this->users()->suspend($me, $me, []), fn () => $this->users()->passwordLink($me, $me),
            fn () => $this->users()->grant($me, $me, ['role' => 'editor']), fn () => $this->users()->revoke($me, $me, $myRole, 'Deneme gerekçe')] as $f) {
            $this->assertSame('self', $this->code($f));
        }
        $this->assertSame('self_revoke', $this->code(fn () => app(RolesService::class)->revoke($me, $myRole, 'Deneme gerekçe')));
        $this->assertSame('superadmin_protected', $this->code(fn () => app(DataService::class)->request($me, ['kind' => 'erase', 'password' => self::PASSWORD])));

        // İkinci süperadmin: rolü kalkana dek askıya alınamaz ve silinemez.
        $two = $this->account('super2');
        $this->users()->grant($me, $two, ['role' => 'superadmin', 'seasonScoped' => 'on']);
        $row = DB::table('staff_roles')->where('account_id', $two)->where('role', 'superadmin')->first();
        $this->assertNull($row->season_id);
        $this->assertSame('superadmin_protected', $this->code(fn () => $this->users()->suspend($me, $two, ['reason' => 'Deneme gerekçe'])));
        $this->assertSame('superadmin_protected', $this->code(fn () => $this->users()->delete($me, $two,
            ['reason' => 'Deneme gerekçe', 'works' => 'remove', 'confirmText' => $this->pen($two)])));
        $this->users()->revoke($me, $two, $row->id, 'Artık gerekmiyor');
        $this->assertNotNull(DB::table('staff_roles')->where('id', $row->id)->value('revoked_at'));
    }

    public function test_koordinator_superadmin_rolune_ve_hesabina_dokunamaz(): void
    {
        $coord = $this->account('koord');
        $this->give($coord, 'coordinator');
        $other = $this->account('aday');
        $roles = app(RolesService::class);
        $this->assertSame('forbidden', $this->code(fn () => $roles->grant($coord, ['penName' => $this->pen($other), 'role' => 'superadmin'])));
        $this->assertSame('forbidden', $this->code(fn () => $roles->revoke($coord, DB::table('staff_roles')->where('account_id', $this->super)->value('id'), 'Deneme gerekçe')));
        $this->assertSame('superadmin_protected', $this->code(fn () => app(SanctionsService::class)->apply($coord,
            ['penName' => $this->pen($this->super), 'kind' => 'suspension', 'reasonCode' => 'deneme', 'reason' => 'Deneme gerekçe'])));
        $inv = app(InviteService::class);
        $this->assertSame('forbidden', $this->code(fn () => $inv->create($coord, 'x@sinama.qlm', '', 'superadmin')));
        // Davetle açılmış, henüz şifresiz süperadmin hesabının bağlantısını koordinatör üretemez.
        DB::table('accounts')->where('id', $this->super)->update(['password_hash' => null]);
        $id = Secrets::uuid();
        DB::table('registration_invites')->insert(['id' => $id, 'email' => 's@sinama.qlm', 'invited_by' => $coord, 'expires_at' => '2028-01-01 00:00:00',
            'used_at' => '2027-01-01 00:00:00', 'used_by' => $this->super]);
        $this->assertSame('forbidden', $this->code(fn () => $inv->passwordLink($coord, $id)));
        $this->as($this->pen($coord))->get(href('K-06'))->assertOk()->assertDontSee('value="superadmin"', false);
        $this->as($this->pen($coord))->get(href('K-21'))->assertOk()->assertDontSee('value="superadmin"', false);
    }

    public function test_kurulumdan_ilk_superadmin_env_adresiyle_acilir(): void
    {
        $key = ['key' => config('qlm.setup_key'), 'action' => 'superadmin'];
        DB::table('staff_roles')->where('role', 'superadmin')->delete();
        config(['qlm.superadmin_email' => '']);
        $this->post('/kurulum', $key)->assertOk()->assertSee(t('api.users.superUnset'));

        $email = 'ilk-'.substr(Secrets::uuid(), 0, 8).'@sinama.qlm';
        config(['qlm.superadmin_email' => $email]);
        $pen = 'ilk'.substr(Secrets::uuid(), 0, 6);
        $this->post('/kurulum', ['key' => 'yanlis'] + $key)->assertForbidden();
        $this->post('/kurulum', [...$key, 'superPen' => $pen, 'superBirth' => '2015-01-01'])->assertOk()->assertDontSee('/sifre?bag=', false);
        $this->post('/kurulum', [...$key, 'superPen' => $pen, 'superBirth' => '1980-01-01'])->assertOk()->assertSee('/sifre?bag=', false);
        $id = $this->accountId($pen);
        $this->assertTrue(DB::table('staff_roles')->where('account_id', $id)->where('role', 'superadmin')->exists());
        $this->assertNull(DB::table('accounts')->where('id', $id)->value('password_hash'));
        $this->as($pen)->get(href('K-22'))->assertOk();

        // Yeniden çalıştırma rolü çoğaltmaz, yeni bağlantı üretir; adres değişirse yol kapalıdır.
        app(SuperadminSetup::class)->run(null, null);
        $this->assertSame(1, DB::table('staff_roles')->where('role', 'superadmin')->count());
        config(['qlm.superadmin_email' => 'baska@sinama.qlm']);
        $this->assertSame('superadmin_exists', $this->code(fn () => app(SuperadminSetup::class)->run('baska', '1980-01-01')));
    }

    public function test_kurulum_var_olan_hesaba_rol_ekler_oturumlari_kapatir(): void
    {
        DB::table('staff_roles')->where('role', 'superadmin')->delete();
        $id = $this->account('varolan');
        config(['qlm.superadmin_email' => DB::table('accounts')->where('id', $id)->value('email')]);
        DB::table('accounts')->where('id', $id)->update(['status' => 'suspended']);
        $this->assertSame('not_active', $this->code(fn () => app(SuperadminSetup::class)->run(null, null)));
        DB::table('accounts')->where('id', $id)->update(['status' => 'active']);
        DB::table('sessions')->insert(['id' => Secrets::uuid(), 'account_id' => $id, 'token_hash' => Secrets::sha256(Secrets::newToken()), 'expires_at' => '2028-01-01 00:00:00']);
        app(SuperadminSetup::class)->run(null, null);
        $this->assertFalse(DB::table('sessions')->where('account_id', $id)->whereNull('revoked_at')->exists());
        $this->assertNotNull(DB::table('accounts')->where('id', $id)->value('password_hash'));
    }

    public function test_kisi_karti_uzmanligi_gosterir_verir_ve_rolu_kaldirmadan_degistirir(): void
    {
        $id = $this->account('uzman');
        $pen = $this->pen($this->super);
        $card = href('K-22', [], ['kisi' => $id]);
        $this->as($pen)->post(href('K-22').'/rol-ver', ['accountId' => $id, 'role' => 'board_member', 'specialties' => 'Pedagoji', '_form' => 'grant'])->assertRedirect();
        $row = fn () => DB::table('staff_roles')->where('account_id', $id)->whereNull('revoked_at')->sole();
        $role = $row()->id;
        $this->assertSame(['pedagogy'], json_decode($row()->specialties, true));
        $this->as($pen)->get($card)->assertOk()->assertSee('Uzmanlık: Pedagoji')->assertSee('name="specialties"', false)->assertSee('spec['.$role.']', false);
        $post = fn (string $v) => $this->as($pen)->from($card)->post(href('K-22').'/rol-uzmanlik',
            ['accountId' => $id, 'roleId' => $role, 'spec' => [$role => $v], '_form' => 'spec-'.$role]);
        $post('ilahiyat, Tefsir, ')->assertRedirect()->assertSessionMissing('qlm_error');
        $this->assertSame($role, $row()->id);
        $specs = json_decode($row()->specialties, true);
        $this->assertSame('theology', $specs[0]);
        $this->assertCount(2, $specs);
        $this->as($pen)->get($card)->assertSee('Uzmanlık: İlahiyat, Tefsir');
        $this->assertStringContainsString('theology', $this->audited('role.specialties', $id)->new_data);
        $post('Tefsir, İlahiyat')->assertSessionHas('qlm_error', t('api.roles.specialtiesSame'));
        $post('x')->assertSessionHas('qlm_fields', ['spec.'.$role => t('api.roles.specialtiesInvalidField')]);
        $post('')->assertSessionMissing('qlm_error');
        $this->assertSame([], json_decode($row()->specialties, true));
    }

    public function test_uzmanlik_degistirme_yetki_sinirlarina_uyar(): void
    {
        $roles = app(RolesService::class);
        $ustad = $this->account('ustadb');
        $own = $this->give($ustad, 'ustad');
        $board = $this->give($ustad, 'board_member');
        $superRole = DB::table('staff_roles')->where('account_id', $this->super)->value('id');
        $coordRole = $this->give($this->account('koord'), 'coordinator');
        $critic = $this->account('elestiri');
        $criticRole = $this->give($critic, 'critic');
        // Kimse kendi uzmanlığını veremez: ilmî onay yetkisi uzmanlığa bağlıdır.
        $this->assertSame('self_grant', $this->code(fn () => $roles->setSpecialties($ustad, $board, 'İlahiyat')));
        $this->assertSame('forbidden', $this->code(fn () => $roles->setSpecialties($ustad, $coordRole, 'İlahiyat')));
        $this->assertSame('forbidden', $this->code(fn () => $roles->setSpecialties($ustad, $superRole, 'İlahiyat')));
        $this->assertSame('forbidden', $this->code(fn () => $roles->setSpecialties($critic, $own, 'İlahiyat')));
        // Rol başka hesabın kartından değiştirilemez.
        $this->assertSame('not_found', $this->code(fn () => $this->users()->setSpecialties($this->super, $ustad, $criticRole, 'İlahiyat')));
        DB::table('staff_roles')->where('id', $criticRole)->update(['revoked_at' => Clock::db()]);
        $this->assertSame('not_found', $this->code(fn () => $roles->setSpecialties($ustad, $criticRole, 'İlahiyat')));
    }

    public function test_davetteki_uzmanlik_iki_yolda_da_role_gecer(): void
    {
        config(['qlm.registration' => 'invite']);
        $k21 = href('K-21');
        $pen = $this->pen($this->super);
        $mail = fn () => 'uz-'.substr(Secrets::uuid(), 0, 8).'@sinama.qlm';
        $send = fn (string $e, string $role, string $spec) => $this->as($pen)->from($k21)->post($k21.'/gonder',
            ['email' => $e, 'role' => $role, 'specialties' => $spec, 'seasonScoped' => 'on', '_form' => 'invite']);
        $send($none = $mail(), '', 'İlahiyat')->assertSessionHas('qlm_error', t('api.invite.specialtiesNeedRole'));
        $this->assertFalse(DB::table('registration_invites')->where('email', $none)->exists());
        $specs = fn (string $p) => json_decode(DB::table('staff_roles')->where('account_id', $this->accountId($p))->value('specialties'), true);
        // E-postasız hesap açma.
        $send($a = $mail(), 'board_member', 'İlahiyat')->assertSessionMissing('qlm_error');
        $this->as($pen)->get($k21)->assertOk()->assertSee('· İlahiyat');
        $p1 = 'uza'.substr(Secrets::uuid(), 0, 6);
        app(InviteService::class)->openDirect($this->super, DB::table('registration_invites')->where('email', $a)->value('id'), $p1, '1980-01-01');
        $this->assertSame(['theology'], $specs($p1));
        // Panelden açılan hesap bekleyen davetteki görevi alır (kayıtla aynı yol: grantPendingRole).
        $send($b = $mail(), 'board_member', 'Pedagoji, İlahiyat')->assertSessionMissing('qlm_error');
        $p2 = 'uzb'.substr(Secrets::uuid(), 0, 6);
        $this->users()->create($this->super, ['email' => $b, 'penName' => $p2, 'birthDate' => '1980-01-01']);
        $this->assertSame(['pedagogy', 'theology'], $specs($p2));
    }
}
