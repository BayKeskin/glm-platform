<?php

namespace Tests\Feature\Studio;

use App\Support\Clock;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Stüdyo ekranları (S-01…S-05, S-08): oturum, sahiplik, form akışı ve otomatik kayıt ucu. */
class StudioScreensTest extends TestCase
{
    private function wizardForm(array $o = []): array
    {
        return [...['section' => 'everyone', 'genre' => 'story', 'level' => 'high', 'language' => 'tr', 'title' => 'Ekran Eseri',
            'synopsis' => 'Kısa bir tanıtım.', 'estimatedParts' => '8', 'priorAward' => 'no', 'originalConfirmed' => 'on',
            'licenseConsent' => 'on', 'rulesConsent' => 'on', 'noncompeting' => 'on'], ...$o];
    }

    private function newWork(string $pen = 'serpil'): string
    {
        $this->as($pen)->post(href('S-02'), $this->wizardForm())->assertRedirect();

        return (string) DB::table('works')->where('author_account_id', $this->accountId($pen))->where('title', 'Ekran Eseri')->value('id');
    }

    public function test_studyo_giris_ister(): void
    {
        $this->get(href('S-01'))->assertRedirect(href('H-10'));
        $this->get(href('S-02'))->assertRedirect(href('H-10'));
    }

    public function test_ana_sayfa_ve_sihirbaz_acilir(): void
    {
        $this->as('serpil')->get(href('S-01'))->assertOk()->assertSee(t('studio.home.worksTitle'));
        $this->as('serpil')->get(href('S-02'))->assertOk()->assertSee(t('studio.wizard.q_genre'));
    }

    public function test_sihirbaz_pencerede_adim_adim_acilir_ve_ornek_metin_tasir(): void
    {
        $this->as('serpil')->get(href('S-02'))->assertOk()
            ->assertSee('class="s-modal"', false)->assertSee('data-wizard', false)->assertSee('js/wizard.js', false)
            ->assertSee(t('studio.wizard.q_confirm'))->assertSee('placeholder="'.e(t('studio.wizard.ph_title')).'"', false);
    }

    public function test_editor_yetmezse_talep_bekleme_listesine_girer_ve_davetle_sihirbaz_dolar(): void
    {
        DB::table('staff_roles')->where('role', 'editor')->update(['revoked_at' => Clock::db()]);
        $msg = t('api.studio.languageWaitlisted', ['language' => 'Türkçe']);
        $this->as('serpil')->from(href('S-02'))->post(href('S-02'), $this->wizardForm(['title' => 'Bekleyen Ekran Eseri']))
            ->assertRedirect(href('S-01'))->assertSessionHas('qlm_notice', $msg);
        $this->assertSame('Eser oluşturma talebiniz alınmıştır. Yeterli editör bulunmadığı için Türkçe yeni eser başlatma geçici olarak durdu. Eser başlatma tekrar açıldığında size bilgi verilecektir.', $msg);
        $rid = DB::table('work_start_requests')->where('account_id', $this->accountId('serpil'))->value('id');
        $this->assertNotNull($rid);
        $this->as('serpil')->get(href('S-01'))->assertOk()->assertSee(t('studio.home.requestsTitle'))->assertSee('Bekleyen Ekran Eseri');
        // Davet bağlantısı: sihirbaz eski talebin seçimleriyle dolar, onay kutuları boş gelir.
        $page = $this->as('serpil')->get(href('S-02', [], ['talep' => $rid]))->assertOk()
            ->assertSee(t('studio.wizard.fromRequest'))->assertSee('value="Bekleyen Ekran Eseri"', false)
            ->assertSee('name="requestId" value="'.$rid.'"', false)->getContent();
        $this->assertDoesNotMatchRegularExpression('/name="licenseConsent"[^>]*checked/', $page);
        // Başkasının talebi doldurmaz.
        $this->as('ahmet')->get(href('S-02', [], ['talep' => $rid]))->assertOk()->assertDontSee('Bekleyen Ekran Eseri');
    }

    public function test_sihirbaz_eksik_onayda_ayni_sayfaya_alan_hatasiyla_doner(): void
    {
        $r = $this->as('serpil')->from(href('S-02'))->post(href('S-02'), $this->wizardForm(['licenseConsent' => null]));
        $r->assertRedirect(href('S-02'))->assertSessionHas('qlm_fields.licenseConsent');
    }

    public function test_sihirbazdan_editore_kayit_gonderim_ve_eser_sayfasi(): void
    {
        $id = $this->newWork();
        $this->assertNotSame('', $id);
        $editor = href('S-04', ['workId' => $id, 'partNo' => 1]);
        $this->as('serpil')->get($editor)->assertOk()->assertSee(t('studio.editor.formatHelp'));

        // Otomatik kayıt (editor.js) JSON ister; sürüm döner, eski sürümle çakışma 409.
        $j = $this->as('serpil')->withCredentials()->postJson($editor, ['title' => '', 'text' => 'Bir iki üç.', 'baseVersion' => 0]);
        $j->assertOk()->assertJson(['version' => 1, 'words' => 3]);
        $this->as('serpil')->withCredentials()->postJson($editor, ['text' => 'Eski', 'baseVersion' => 0])
            ->assertStatus(409)->assertJsonPath('error.code', 'draft_conflict');

        // Betiksiz form: kaydet ve gönderime geç.
        $this->as('serpil')->post($editor, ['title' => 'İlk', 'text' => 'Bir iki üç dört.', 'baseVersion' => 1, 'go' => 'send'])
            ->assertRedirect(href('S-05', ['workId' => $id, 'partNo' => 1]));
        $this->as('serpil')->get(href('S-05', ['workId' => $id, 'partNo' => 1]))->assertOk()->assertSee(t('studio.submit.authorConfirmed'));

        // Yazar onayı olmadan gönderilmez.
        $this->as('serpil')->from(href('S-05', ['workId' => $id, 'partNo' => 1]))
            ->post(href('S-05', ['workId' => $id, 'partNo' => 1]), ['mode' => 'now'])->assertSessionHas('qlm_fields.authorConfirmed');
        $this->as('serpil')->post(href('S-05', ['workId' => $id, 'partNo' => 1]), ['mode' => 'now', 'authorConfirmed' => 'on'])
            ->assertRedirect(href('S-03', ['workId' => $id], ['durum' => 'gonderildi']));
        $this->assertSame('submitted', DB::table('work_parts')->where('work_id', $id)->where('part_no', 1)->value('status'));

        $this->as('serpil')->get(href('S-03', ['workId' => $id], ['durum' => 'gonderildi']))->assertOk()->assertSee(t('studio.work.sent'));
        $this->as('serpil')->get(href('S-08', ['workId' => $id]))->assertOk();
        // Gönderilmiş bölüm editörde salt okunur.
        $this->as('serpil')->get($editor)->assertOk()->assertSee(t('studio.editor.readOnly'));
    }

    public function test_zamanlama_programin_saat_diliminde_yorumlanir(): void
    {
        $id = $this->newWork();
        $this->as('serpil')->post(href('S-04', ['workId' => $id, 'partNo' => 1]), ['text' => 'Bir iki üç.', 'baseVersion' => 0]);
        $this->as('serpil')->post(href('S-05', ['workId' => $id, 'partNo' => 1]),
            ['mode' => 'schedule', 'scheduledFor' => '2027-03-13T09:00', 'authorConfirmed' => 'on'])
            ->assertRedirect(href('S-03', ['workId' => $id], ['durum' => 'zamanlandi']));
        $this->assertSame('2027-03-13 06:00:00.000000', DB::table('work_parts')->where('work_id', $id)->value('scheduled_for'));
        $this->as('serpil')->get(href('S-08', ['workId' => $id]))->assertOk()->assertSee(t('studio.calendar.scheduledTitle'));
        $this->as('serpil')->from(href('S-05', ['workId' => $id, 'partNo' => 1]))->post(href('S-04', ['workId' => $id, 'partNo' => 1]).'/zamanla',
            ['scheduledFor' => 'yarın'])->assertSessionHas('qlm_fields.scheduledFor');
    }

    public function test_baskasinin_eseri_gorulmez(): void
    {
        $id = $this->newWork();
        $this->as('kırlangıç')->get(href('S-03', ['workId' => $id]))->assertNotFound();
        $this->as('kırlangıç')->get(href('S-04', ['workId' => $id, 'partNo' => 1]))->assertNotFound();
        // Form gönderiminde hata aynı sayfaya döner; taslak açılmaz.
        $this->as('kırlangıç')->post(href('S-04', ['workId' => $id, 'partNo' => 1]), ['text' => 'x', 'baseVersion' => 0])->assertSessionHas('qlm_error');
        $this->assertSame(0, DB::table('work_parts')->where('work_id', $id)->count());
        $this->as('kırlangıç')->get(href('S-08', ['workId' => $id]))->assertNotFound();
    }

    public function test_kaynak_aramasi_editorde_sonuc_gosterir(): void
    {
        $id = $this->newWork();
        $this->as('serpil')->get(href('S-04', ['workId' => $id, 'partNo' => 1], ['kaynak' => 'emanet']))
            ->assertOk()->assertSee(t('studio.editor.scriptureAdd'))->assertSee('data-insert="{{alıntı:', false);
    }

    public function test_yazim_ekrani_bolumleri_solda_listeler_ve_bolum_ekle_dugmesi_yeni_bolume_gider(): void
    {
        $id = $this->newWork();
        $this->as('serpil')->post(href('S-04', ['workId' => $id, 'partNo' => 1]), ['text' => 'Bir iki üç.', 'baseVersion' => 0]);
        $w = (object) ['id' => $id];
        $last = (int) DB::table('work_parts')->where('work_id', $id)->max('part_no');
        $this->assertSame(1, $last);
        $this->assertTrue((bool) DB::table('works')->where('id', $id)->value('is_serial'));
        $add = href('S-04', ['workId' => $w->id, 'partNo' => $last + 1]);
        $this->as('serpil')->get(href('S-04', ['workId' => $w->id, 'partNo' => 1]))->assertOk()
            ->assertSee(t('studio.editor.partsTitle'))->assertSee(t('studio.editor.addPart'))->assertSee('href="'.$add.'"', false)
            ->assertSee('aria-current="page"', false)->assertSee('class="ed-paper"', false);
        // Yeni bölüm sayfasında düğme yok; bölüm listede "yeni bölüm" olarak görünür
        $this->as('serpil')->get($add)->assertOk()->assertDontSee(t('studio.editor.addPart'))->assertSee(t('studio.editor.statusNew'));
    }
}
