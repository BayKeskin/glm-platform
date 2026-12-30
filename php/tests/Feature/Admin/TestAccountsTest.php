<?php

namespace Tests\Feature\Admin;

use App\Modules\Admin\RoleCatalog;
use App\Modules\Identity\AuthService;
use App\Modules\Setup\TestAccounts;
use App\Support\Secrets;
use Illuminate\Support\Facades\DB;

/** Geçici test hesapları (/kurulum, qlm:test-hesaplari). */
class TestAccountsTest extends AdminCase
{
    private function file(string $suffix = ''): string
    {
        $rows = ['Tefrika test hesapları', 'e-posta | rumuz | görev | parola'];
        foreach (TestAccounts::ACCOUNTS as $email => [$pen, $role]) {
            $rows[] = "{$email} | {$pen} | {$role} | ".md5($email).$suffix;
        }
        $rows[] = 'baskasi@ornek.qlm | Baskasi | superadmin | '.md5('x');

        return "\u{FEFF}".implode("\r\n", $rows);
    }

    private function post_(array $b)
    {
        return $this->post('/kurulum', ['key' => 'sinama-anahtari', ...$b]);
    }

    public function test_hesaplari_acar_parola_ve_gorev_calisir_tekrari_cogaltmaz(): void
    {
        $res = $this->post_(['action' => 'testaccounts', 'testList' => $this->file()])->assertOk();
        $this->assertSame(17, TestAccounts::count());
        // Parola yanıtta geri dönmez; listede olmayan adres açılmaz.
        $res->assertDontSee(md5('testhakem@ufkayolculuk.com'));
        $this->assertFalse(DB::table('accounts')->where('email', 'baskasi@ornek.qlm')->exists());
        $codes = RoleCatalog::codes();
        foreach (TestAccounts::ACCOUNTS as $email => [$pen, $role]) {
            $this->assertContains($role, $codes);
            $a = DB::table('accounts')->where('email', $email)->first();
            $this->assertSame('active', $a->status, $email);
            $this->assertSame($pen, $this->pen($a->id));
            $this->assertSame([$role], DB::table('staff_roles')->where('account_id', $a->id)->whereNull('revoked_at')->pluck('role')->all());
            $this->assertTrue(Secrets::verifyPassword(md5($email), $a->password_hash));
            $this->assertSame('home', app(AuthService::class)->nextStep($a->id), $email);
        }
        $this->assertSame(1, (int) DB::table('accounts')->where('email', 'testhakem@ufkayolculuk.com')->value('is_noncompeting'));

        $log = app(TestAccounts::class)->run($this->file('-yeni'));
        $this->assertStringContainsString('zaten vardı', $log[0]);
        $this->assertSame(17, DB::table('staff_roles as s')->join('accounts as a', 'a.id', '=', 's.account_id')
            ->whereIn('a.email', array_keys(TestAccounts::ACCOUNTS))->count());
        $hash = DB::table('accounts')->where('email', 'testveri@ufkayolculuk.com')->value('password_hash');
        $this->assertTrue(Secrets::verifyPassword(md5('testveri@ufkayolculuk.com').'-yeni', $hash));
    }

    public function test_ikinci_adim_acikken_atlanmaz(): void
    {
        config(['qlm.login_code' => true]);
        app(TestAccounts::class)->run($this->file());
        $in = app(AuthService::class)->login('testyazar@ufkayolculuk.com', md5('testyazar@ufkayolculuk.com'), 'c');
        $this->assertSame('code', $in['result']);
    }

    public function test_silme_onay_ister_hepsini_kapatir_ve_yeniden_acilabilir(): void
    {
        app(TestAccounts::class)->run($this->file());
        $id = DB::table('accounts')->where('email', 'testkoruma@ufkayolculuk.com')->value('id');
        $before = DB::table('accounts')->where('status', 'closed')->count();
        $this->post_(['action' => 'testdelete', 'testConfirm' => 'sil'])->assertOk();
        $this->assertSame(17, TestAccounts::count());
        $this->post_(['action' => 'testdelete', 'testConfirm' => 'TEST HESAPLARINI SİL'])->assertOk();
        $this->assertSame(0, TestAccounts::count());
        $this->assertSame($before + 17, DB::table('accounts')->where('status', 'closed')->count());
        $this->assertFalse(DB::table('staff_roles')->where('account_id', $id)->whereNull('revoked_at')->exists());
        $this->assertTrue(DB::table('audit_log')->where('subject_id', $id)->where('action', 'user.delete')->where('actor_role', 'system')->exists());
        app(TestAccounts::class)->run($this->file());
        $this->assertSame(17, TestAccounts::count());
    }

    public function test_dosya_bos_ya_da_parola_kisaysa_hesap_acilmaz(): void
    {
        $this->assertSame('validation', $this->code(fn () => app(TestAccounts::class)->run('boş')));
        app(TestAccounts::class)->run('testyazar@ufkayolculuk.com | TestYazar | Yazar | kisa');
        $this->assertSame(0, TestAccounts::count());
    }
}
