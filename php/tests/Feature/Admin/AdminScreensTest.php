<?php

namespace Tests\Feature\Admin;

use App\Modules\Admin\SeasonService;
use App\Modules\Identity\IdentityService;
use App\Support\Clock;
use App\Support\Secrets;
use Illuminate\Support\Facades\DB;

/** Yönetim ekranları (K-01…K-06, K-08, K-12…K-15, K-17, K-19, K-21): görev ister, görevliye açılır. */
class AdminScreensTest extends AdminCase
{
    private const CODES = ['K-01', 'K-02', 'K-03', 'K-04', 'K-05', 'K-06', 'K-08', 'K-12', 'K-13', 'K-14', 'K-15', 'K-17', 'K-19', 'K-21'];

    public function test_yonetim_ekranlari_gorevliye_acilir(): void
    {
        foreach (self::CODES as $c) {
            $this->get(href($c))->assertRedirect(href('H-10'));
        }
        foreach (self::CODES as $c) {
            $this->as('zeynep')->get(href($c))->assertNotFound();
        }
        foreach (array_diff(self::CODES, ['K-12']) as $c) {
            $res = $this->as('serpil')->get(href($c));
            $this->assertSame(200, $res->status(), $c);
            $this->noRawKeys($res->getContent(), $c);
        }
        $res = $this->as('koruma1')->get(href('K-12'))->assertOk()->assertHeader('Cache-Control');
        $this->noRawKeys($res->getContent(), 'K-12');
    }

    public function test_k02_yil_alani_bu_yildan_baslar_kilavuz_gosterir_harf_ve_gecmis_yil_reddedilir(): void
    {
        Clock::freeze(new \DateTimeImmutable('2027-03-12T10:00:00+03:00'));
        $k02 = href('K-02');
        $html = $this->as('serpil')->get($k02)->assertOk()
            ->assertSee(t('admin.season.yearHelp', ['min' => 2027]))
            ->assertSee(t('admin.season.appealDaysHelp'))->getContent();
        // Yeni sezon formu: yıl 2027'den geriye inmez, ilk boş yıl (2029; 2027 ve 2028 dolu) önerilir; oluşturma asıl düğmeyle yapılır
        $this->assertMatchesRegularExpression('/name="year"[^>]*value="2029"[^>]*min="2027"[^>]*max="2100"/', $html);
        $this->assertMatchesRegularExpression('/<button[^>]*type="submit"[^>]*>\s*'.preg_quote(t('admin.season.newSubmit'), '/').'/', $html);

        $body = ['_form' => 'new', 'name_tr' => 'Sınama', 'appealDays' => '7'];
        foreach (['abc' => t('api.season.yearFormat', ['min' => 2027]), '20a8' => t('api.season.yearFormat', ['min' => 2027]),
            '2026' => t('api.season.yearRange', ['min' => 2027, 'max' => 2100])] as $year => $msg) {
            $this->as('serpil')->from($k02)->post($k02.'/yeni', [...$body, 'year' => $year])
                ->assertRedirect($k02)->assertSessionHas('qlm_fields', fn ($f) => ($f['year'] ?? null) === $msg);
        }
        $this->assertFalse(DB::table('seasons')->where('season_year', 2026)->where('name_i18n', 'like', '%Sınama%')->exists());
    }

    public function test_k02_eksik_satirinda_giderme_baglantisi_gorunur_hata_da_baglanti_tasir(): void
    {
        $me = $this->accountId('serpil');
        $id = app(SeasonService::class)->create($me, ['year' => 2099, 'name' => ['tr' => 'Sınama 2099'], 'appealDays' => 7,
            'dates' => array_map(fn ($v) => $v ? new \DateTimeImmutable($v) : null, ['announceAt' => null, 'writingStartsAt' => '2099-02-01T00:00:00+03:00',
                'writingEndsAt' => '2099-04-30T23:59:59+03:00', 'completionEndsAt' => '2099-05-15T23:59:59+03:00', 'readingEndsAt' => '2099-06-30T23:59:59+03:00',
                'judgingEndsAt' => '2099-07-31T23:59:59+03:00', 'resultsAt' => '2099-08-15T12:00:00+03:00'])]);
        DB::table('seasons')->where('id', $id)->update(['writing_starts_at' => null]);
        $html = $this->as('serpil')->get(href('K-02', [], ['sezon' => $id]))->assertOk()->getContent();
        foreach (['theme_missing' => href('K-03', [], ['sezon' => $id]), 'dates_missing' => href('K-02', [], ['sezon' => $id]).'#donem'] as $k => $to) {
            $this->assertStringContainsString('href="'.e($to).'"', $html, $k);
            $this->assertStringContainsString(e(t('gap.action.'.$k)), $html, $k);
            $this->assertStringContainsString(e(t('gap.how.'.$k)), $html, $k);
        }
        $this->assertStringContainsString('id="donem"', $html);
        $this->assertStringContainsString(e(t('admin.season.blocker_dates_missing_list', ['fields' => t('admin.season.date_writingStartsAt')])), $html);
        $this->noRawKeys($html, 'K-02');

        // Form hatası: bölge hukuk tarihi olmadan açılamaz; hatanın yanında bölgeyi düzenleme bağlantısı
        $k07 = href('K-07');
        DB::table('regions')->where('code', 'TR')->update(['legal_reviewed_at' => null, 'is_open' => false]);
        $this->as('serpil')->from($k07)->post($k07.'/bolge-ac', ['code' => 'TR'])->assertRedirect($k07)
            ->assertSessionHas('qlm_fix', fn ($f) => $f['key'] === 'region_legal' && $f['href'] === href('K-07', [], ['bolge' => 'TR']));
    }

    /** Çevrilmemiş ileti anahtarı ekranda görünmez. */
    private function noRawKeys(string $html, string $code): void
    {
        preg_match_all('/(?<![\\w\/.-])(?:admin|api|panel|account)\.[a-zA-Z]+(?:\.[a-zA-Z_-]+)+/', strip_tags($html), $m);
        $this->assertSame([], array_values(array_unique($m[0])), $code);
    }

    public function test_k06_gorev_verilir_hata_ayni_ekrana_doner_gorevsiz_post_bulunamaz(): void
    {
        $u = $this->account('ky-editor');
        $k06 = href('K-06');
        // Görevsiz POST: bulunamadı hatasıyla geri döner, görev oluşmaz
        $this->as('zeynep')->from($k06)->post($k06.'/ver', ['penName' => $this->pen($u), 'role' => 'editor'])->assertSessionHas('qlm_error');
        $this->assertFalse(DB::table('staff_roles')->where('account_id', $u)->exists());
        $this->as('serpil')->from($k06)->post($k06.'/ver', ['penName' => 'yok-boyle-biri', 'role' => 'editor', '_form' => 'grant'])
            ->assertRedirect($k06)->assertSessionHas('qlm_error');
        $this->as('serpil')->post($k06.'/ver', ['penName' => $this->pen($u), 'role' => 'editor', '_form' => 'grant'])
            ->assertRedirect(href('K-06', [], ['kayit' => 'gorev']));
        $this->assertTrue(DB::table('staff_roles')->where('account_id', $u)->where('role', 'editor')->whereNull('revoked_at')->exists());
        $this->as('serpil')->get(href('K-06', [], ['kayit' => 'gorev']))->assertOk()->assertSee($this->pen($u))->assertSee(t('admin.saved'));
    }

    public function test_k06_gorevliler_listesi_eposta_rumuz_ve_rolleri_gosterir_yalniz_ustad_gorur(): void
    {
        $k06 = href('K-06');
        $u = $this->account('ky-liste');
        $this->give($u, 'editor');
        $this->give($u, 'mentor');
        $email = DB::table('accounts')->where('id', $u)->value('email');
        // Görevli tablosu: rumuz, e-posta, roller; rol tanımlarında da rumuz görünür
        $html = $this->as('serpil')->get($k06)->assertOk()->assertSee(t('admin.roles.staffTitle'))
            ->assertSee($email)->assertSee('mailto:'.$email, false)->getContent();
        $row = substr($html, strpos($html, '<td>'.$this->pen($u).'</td>'));
        $row = substr($row, 0, strpos($row, '</tr>'));
        $this->assertStringContainsString($email, $row);
        $this->assertStringContainsString('Editör', $row);
        $this->assertStringContainsString('Yol Gösterici', $row);
        $this->assertSame(1, substr_count($html, '<td>'.$this->pen($u).'</td>'));
        $this->assertMatchesRegularExpression('/kişi: [^<]*'.preg_quote($this->pen($u), '/').'/u', $html);
        // Görevi kaldırılan kişi listeden düşer
        DB::table('staff_roles')->where('account_id', $u)->update(['revoked_at' => now()]);
        $this->as('serpil')->get($k06)->assertOk()->assertDontSee($email);
        // Görevsiz kişi ekranı açamaz, e-posta sızmaz
        $this->give($u, 'editor');
        $this->as('zeynep')->get($k06)->assertDontSee($email);
    }

    public function test_k06_roller_tanimlidir_ustad_yeni_rol_ekler_uzmanlik_alanlari_etiket_olur(): void
    {
        $k06 = href('K-06');
        // Başlangıç rolleri göçle gelir; ekranda Roller bölümünde görünür, eski ikili alan (uzmanlık alanı + uzmanlıklar) yok
        $html = $this->as('serpil')->get($k06)->assertOk()->assertSee(t('admin.roles.definitionsTitle'))
            ->assertSee('Yorum Denetçisi')->assertSee('Çeviri Editörü')->assertSee('Tercüman')->assertSee('Çizer')
            ->assertDontSee('name="craftCode"', false)->assertSee('data-tags=', false)->getContent();
        $this->assertSame(1, substr_count($html, 'name="specialties"'));
        foreach (['Üstad', 'Koordinatör', 'Editör', 'Hakem', 'Eleştirmen', 'Yorum Denetçisi', 'Veri Görevlisi', 'Koruma Görevlisi',
            'Hukuk Görevlisi', 'Yol Gösterici', 'Çeviri Editörü', 'Tercüman', 'Yazar', 'Şair', 'Çizer'] as $n) {
            $this->assertTrue(DB::table('role_definitions')->where('name', $n)->exists(), $n);
        }

        // Görevsiz kişi rol ekleyemez; Üstad ekler, aynı ad (büyük/küçük harf farkıyla) ikinci kez eklenmez
        $this->as('zeynep')->from($k06)->post($k06.'/rol-ekle', ['roleName' => 'Kitap Tasarımcısı'])->assertSessionHas('qlm_error');
        $this->as('serpil')->post($k06.'/rol-ekle', ['roleName' => 'Kitap Tasarımcısı', '_form' => 'define'])
            ->assertRedirect(href('K-06', [], ['kayit' => 'rol']));
        $code = DB::table('role_definitions')->where('name', 'Kitap Tasarımcısı')->value('code');
        $this->assertSame('kitap_tasarimcisi', $code);
        $this->assertTrue(DB::table('audit_log')->where('action', 'role.define')->exists());
        $this->as('serpil')->from($k06)->post($k06.'/rol-ekle', ['roleName' => 'KİTAP TASARIMCISI', '_form' => 'define'])
            ->assertRedirect($k06)->assertSessionHas('qlm_fields', fn ($f) => ($f['roleName'] ?? null) === t('api.roles.roleExistsField'));
        $this->assertSame(1, DB::table('role_definitions')->where('code', 'like', 'kitap%')->count());

        // Yeni rol görevde seçilir; uzmanlık alanları mevcut etiketle eşleşir, yenisi etiket olur
        $u = $this->account('ky-tasarim');
        $this->as('serpil')->post($k06.'/ver', ['penName' => $this->pen($u), 'role' => $code, 'specialties' => 'pedagoji, Çocuk Edebiyatı',
            'seasonScoped' => 'on', '_form' => 'grant'])->assertRedirect(href('K-06', [], ['kayit' => 'gorev']));
        $row = DB::table('staff_roles')->where('account_id', $u)->where('role', $code)->first();
        $this->assertSame(['pedagogy', 'cocuk_edebiyati'], json_decode($row->specialties, true));
        $this->assertSame('Çocuk Edebiyatı', DB::table('specialty_tags')->where('code', 'cocuk_edebiyati')->value('name'));
        $v = $this->account('ky-tasarim2');
        $this->as('serpil')->post($k06.'/ver', ['penName' => $this->pen($v), 'role' => 'critic', 'specialties' => 'çocuk edebiyatı, ilahiyat',
            '_form' => 'grant'])->assertRedirect();
        $this->assertSame(['cocuk_edebiyati', 'theology'], json_decode(DB::table('staff_roles')->where('account_id', $v)->value('specialties'), true));
        $this->assertSame(1, DB::table('specialty_tags')->where('name', 'like', '%edebiyat%')->count());
        $this->as('serpil')->from($k06)->post($k06.'/ver', ['penName' => $this->pen($v), 'role' => 'mentor', 'specialties' => 'a, b', '_form' => 'grant'])
            ->assertSessionHas('qlm_fields', fn ($f) => isset($f['specialties']));
        // Tanımlı olmayan rol verilmez; ekran yeni rolü ve etiketi adıyla gösterir; üst çubuk unvanı rolün adıdır
        $this->as('serpil')->from($k06)->post($k06.'/ver', ['penName' => $this->pen($v), 'role' => 'yok_boyle', '_form' => 'grant'])->assertSessionHas('qlm_error');
        $this->as('serpil')->get($k06)->assertOk()->assertSee($this->pen($u).': Kitap Tasarımcısı')->assertSee('Pedagoji, Çocuk Edebiyatı');
        $this->assertSame('Kitap Tasarımcısı', app(IdentityService::class)->viewer($u)->title);

        // Ekibe davet ayrı sayfadır (K-21); yönetim ana sayfasında iki ayrı bağlantı, rol orada da tanımlı listeden gelir
        $k21 = href('K-21');
        $this->as('serpil')->get(href('K-01'))->assertOk()->assertSee('href="'.$k06.'"', false)->assertSee('href="'.$k21.'"', false)
            ->assertSee(t('admin.screen_K-21'));
        $this->as('serpil')->get($k06)->assertOk()->assertDontSee('name="email"', false);
        $this->as('serpil')->get($k21)->assertOk()->assertSee('name="email"', false)->assertSee('Kitap Tasarımcısı')->assertDontSee('name="penName"', false);
        $this->as('serpil')->post($k21.'/gonder', ['email' => 'tasarim@example.org', 'role' => $code, 'seasonScoped' => 'on', '_form' => 'invite'])->assertRedirect();
        $this->assertSame($code, DB::table('registration_invites')->where('email', 'tasarim@example.org')->value('role'));
        $this->as('serpil')->from($k21)->post($k21.'/gonder', ['email' => 'yok@example.org', 'role' => 'yok_boyle', '_form' => 'invite'])->assertSessionHas('qlm_error');
    }

    public function test_k12_koruma_vakasi_ustlenilir_gerekcesiz_kapanmaz_ve_onbellege_alinmaz(): void
    {
        $child = $this->account('ky-cocuk', '2012-03-03');
        $id = Secrets::uuid();
        DB::table('safeguarding_cases')->insert(['id' => $id, 'subject_account_id' => $child, 'opened_at' => Clock::db(),
            'source' => 'report', 'concern' => 'bullying', 'severity' => 'high']);
        $k12 = href('K-12');
        $this->as('serpil')->post($k12.'/'.$id.'/ustlen')->assertSessionHas('qlm_error');
        $this->assertNull(DB::table('safeguarding_cases')->where('id', $id)->value('assigned_to'));
        $this->as('koruma1')->post($k12.'/not-a-uuid/ustlen')->assertNotFound();
        $this->as('koruma1')->post($k12.'/'.$id.'/ustlen')->assertRedirect(href('K-12', [], ['vaka' => $id, 'kayit' => 1]));
        $this->assertNotNull(DB::table('safeguarding_cases')->where('id', $id)->value('assigned_to'));
        $page = href('K-12', [], ['vaka' => $id]);
        $this->as('koruma1')->get($page)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->as('koruma1')->from($page)->post($k12.'/'.$id.'/kapat', ['kind' => 'resolved', 'reason' => '', '_form' => 'close'])
            ->assertRedirect($page)->assertSessionHas('qlm_error');

        // Gerekçe vakada kalır; denetim kaydı ekranında ve dosyada gizlenir (koruma ayrıntısı geniş görevlilere açılmaz)
        $secret = 'Okul servisinde yaşanan olay velisiyle konuşuldu.';
        $this->as('koruma1')->post($k12.'/'.$id.'/kapat', ['kind' => 'resolved', 'reason' => $secret, '_form' => 'close'])->assertRedirect();
        $this->assertSame('closed', DB::table('safeguarding_cases')->where('id', $id)->value('status'));
        $this->assertSame($secret, DB::table('audit_log')->where('action', 'safeguarding.close')->where('subject_id', $id)->value('reason'));
        $this->as('serpil')->get(href('K-15', [], ['konu' => 'safeguarding_case']))->assertOk()->assertDontSee($secret)->assertSee(t('api.protection.hiddenReason'));
        $this->assertStringNotContainsString($secret, $this->as('serpil')->get(href('K-15').'/disa-aktar')->getContent());
    }

    public function test_k13_veri_dosyasi_ek_olarak_iner_onbellege_alinmaz(): void
    {
        $u = $this->account('ky-veri');
        $id = Secrets::uuid();
        DB::table('data_requests')->insert(['id' => $id, 'account_id' => $u, 'kind' => 'export', 'requested_at' => Clock::db(),
            'due_at' => Clock::db(Clock::now()->modify('+30 days'))]);
        $k13 = href('K-13');
        $this->as('serpil')->post($k13.'/hazirla', ['id' => $id])->assertRedirect(href('K-13', [], ['kayit' => 1]));
        $res = $this->as('serpil')->get($k13.'/'.$id.'/dosya')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertStringContainsString('attachment', (string) $res->headers->get('Content-Disposition'));
        $this->assertSame($this->pen($u), json_decode($res->getContent(), true)['profil']['rumuz']);
        $this->as('zeynep')->get($k13.'/'.$id.'/dosya')->assertNotFound();
    }

    public function test_k14_yaptirim_uygulanir_k15_disa_aktarma_csv(): void
    {
        $u = $this->account('ky-uyari');
        $k14 = href('K-14');
        $this->as('serpil')->post($k14.'/uygula', ['penName' => $this->pen($u), 'kind' => 'suspension', 'reasonCode' => 'fraud',
            'reason' => 'Oy kampanyasına katıldınız.', 'days' => 3, '_form' => 'apply'])
            ->assertRedirect(href('K-14', [], ['hesap' => $this->pen($u), 'kayit' => 1]));
        $this->assertSame('suspended', DB::table('accounts')->where('id', $u)->value('status'));
        $this->as('serpil')->get(href('K-14', [], ['hesap' => $this->pen($u)]))->assertOk()->assertSee('Oy kampanyasına katıldınız.');

        $res = $this->as('serpil')->get(href('K-15').'/disa-aktar?islem=sanction')->assertOk();
        $this->assertStringStartsWith('text/csv', (string) $res->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment', (string) $res->headers->get('Content-Disposition'));
        $this->assertStringStartsWith("\u{FEFF}", $res->getContent());
        $this->assertStringContainsString('sanction.suspension', $res->getContent());
    }
}
