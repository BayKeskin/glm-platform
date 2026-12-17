<?php

namespace Tests\Feature\Phase2;

use App\Support\Clock;
use App\Support\DefaultLanguage;
use App\Support\Secrets;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Faz 2 ekranları (P7): görünüm, görev denetimi ve form akışları. */
class Phase2ScreensTest extends TestCase
{
    private function fresh(): static
    {
        $this->defaultCookies = [];

        return $this;
    }

    public function test_okur_ekranlari_misafire_acik_arsiv_atolye_kucuk_kalemler(): void
    {
        foreach (['O-16', 'O-17', 'O-18'] as $c) {
            $this->get(href($c))->assertOk();
        }
        $work = DB::table('reader_little_pens')->value('work_id');
        $this->get(href('O-18', [], ['eser' => $work]))->assertOk();
        $this->get('/kucuk-kalemler/onay/dev-kucuk-kalem-onayi')->assertOk()->assertHeader('Referrer-Policy', 'no-referrer');
        $this->get('/kucuk-kalemler/onay/olmayan-belirtec-olmayan-belirtec')->assertNotFound();
    }

    public function test_veli_ve_ogretmen_ekranlari_giris_ister_baskasinin_cocugu_404(): void
    {
        $this->get(href('V-04'))->assertRedirect();
        $link = DB::table('guardian_links')->where('guardian_account_id', $this->accountId('ayse'))->where('status', 'approved')->value('id');
        $this->as('ayse')->get(href('V-02', ['childId' => $link]))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->fresh()->as('can')->get(href('V-02', ['childId' => $link]))->assertNotFound();
        $this->fresh()->as('ogretmen1')->get(href('V-05'))->assertOk();
        $this->fresh()->as('zeynep')->get(href('V-04'))->assertOk();
    }

    public function test_terfi_basvurusu_formdan_gonderilir_ve_geri_cekilir(): void
    {
        $this->as('deniz')->get(href('S-12'))->assertOk();
        $before = DB::table('rank_applications')->count();
        $this->fresh()->as('zeynep')->get(href('S-12'))->assertOk();
        $r = $this->post(href('S-12'), ['craftTarget' => 'writer:producer', 'resume' => '', 'publications' => '', 'sample' => '']);
        $r->assertRedirect();
        $this->assertSame($before, DB::table('rank_applications')->count());
        $this->assertNotNull(session('qlm_fields')['truth'] ?? null);
    }

    public function test_antoloji_daveti_yalniz_yazara_acilir_yanit_formdan_kaydedilir(): void
    {
        $item = DB::table('anthology_items')->value('id');
        $author = DB::table('anthology_items as i')->join('works as w', 'w.id', '=', 'i.work_id')->join('profiles as p', 'p.account_id', '=', 'w.author_account_id')
            ->where('i.id', $item)->first(['p.pen_name', 'w.author_account_id']);
        DB::table('accounts')->where('id', $author->author_account_id)->update(['birth_date' => '1990-01-01']);
        $this->as($author->pen_name)->get(href('S-14', ['invitationId' => $item]))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->fresh()->as('zeynep')->get(href('S-14', ['invitationId' => $item]))->assertNotFound();
        $this->fresh()->as('zeynep')->post(href('S-14', ['invitationId' => $item]).'/geri-al')->assertRedirect();
        $this->assertSame('licensed', DB::table('anthology_items')->where('id', $item)->value('status'));
        // Basılmış kitapta izin geri alınamaz; baskı öncesinde alınır
        $this->fresh()->as($author->pen_name)->post(href('S-14', ['invitationId' => $item]).'/geri-al')->assertSessionHas('qlm_error', t('api.anthology.printed'));
        $this->assertSame('licensed', DB::table('anthology_items')->where('id', $item)->value('status'));
        DB::table('anthologies')->update(['status' => 'exported']);
        $this->fresh()->as($author->pen_name)->post(href('S-14', ['invitationId' => $item]).'/geri-al')->assertRedirect();
        $this->assertSame('declined', DB::table('anthology_items')->where('id', $item)->value('status'));
    }

    public function test_yayin_paneli_faz2_ekranlari_goreve_gore_acilir(): void
    {
        foreach ([['ahmet', 'Y-09', 200], ['serpil', 'Y-09', 200], ['zeynep', 'Y-09', 404], ['ahmet', 'Y-11', 200], ['zeynep', 'Y-11', 404],
            ['kurul2', 'Y-13', 200], ['serpil', 'Y-13', 200], ['ahmet', 'Y-13', 404]] as [$pen, $code, $status]) {
            $this->fresh()->as($pen)->get(href($code))->assertStatus($status);
        }
        $this->fresh()->as('ahmet')->get(href('Y-01'))->assertOk()->assertSee(href('Y-09'), false)->assertSee(href('Y-11'), false);
    }

    public function test_vardiya_formdan_atanir_editor_atayamaz(): void
    {
        $elif = $this->accountId('elif');
        $this->as('elif')->post(href('Y-11').'/ata', ['dateSlot' => '2030-06-04|morning', 'accountId' => $elif, 'language' => 'tr'])->assertRedirect();
        $this->assertSame(0, DB::table('editor_shifts')->where('shift_date', '2030-06-04')->count());
        $this->fresh()->as('serpil')->post(href('Y-11').'/ata', ['dateSlot' => '2030-06-04|morning', 'accountId' => $elif, 'language' => 'tr', 'hafta' => '2030-06-03'])
            ->assertRedirect(href('Y-11', [], ['hafta' => '2030-06-03']));
        $this->assertSame(1, DB::table('editor_shifts')->where('shift_date', '2030-06-04')->where('account_id', $elif)->count());
        $this->fresh()->as('serpil')->get(href('Y-11', [], ['hafta' => '2030-06-03']))->assertOk()->assertSee('elif');
    }

    public function test_ikinci_inceleme_formdan_kaydedilir(): void
    {
        $d = DB::table('review_decisions as d')->join('submissions as s', 's.id', '=', 'd.submission_id')->join('work_parts as p', 'p.id', '=', 's.part_id')
            ->where('d.outcome', 'publish')->where('p.status', 'published')->whereNotExists(fn ($q) => $q->from('second_reviews')->whereColumn('decision_id', 'd.id'))
            ->value('d.id');
        $rid = Secrets::uuid();
        DB::table('second_reviews')->insert(['id' => $rid, 'decision_id' => $d, 'origin' => 'removal']);
        $this->as('elif')->get(href('Y-09', [], ['id' => $rid]))->assertOk()->assertDontSee(t('faz2.second.agrees'));
        $this->post(href('Y-09'), ['id' => $rid, 'outcome' => 'publish'])->assertRedirect(href('Y-09', [], ['id' => $rid]));
        $this->assertTrue((bool) DB::table('second_reviews')->where('id', $rid)->value('agrees'));
        $this->fresh()->as('elif')->get(href('Y-09', [], ['id' => $rid]))->assertOk()->assertSee(t('faz2.second.agrees'));
    }

    public function test_yonetim_faz2_ekranlari_yalniz_koordinatore(): void
    {
        foreach (['K-07', 'K-16', 'K-18'] as $c) {
            $this->fresh()->as('serpil')->get(href($c))->assertOk();
            $this->fresh()->as('ahmet')->get(href($c))->assertNotFound();
        }
        $this->fresh()->as('serpil')->get(href('K-06'))->assertOk();
        $this->fresh()->as('serpil')->get(href('K-11', [], ['sezon' => '28e0c846-18a3-4ce0-8f6b-542fd85a6902']))->assertOk()->assertSee(t('faz2.anthologyAdmin.title'));
        $this->fresh()->as('serpil')->get(href('K-01'))->assertOk()->assertSee(href('K-07'), false)->assertSee(href('K-18'), false);
    }

    public function test_analiz_ve_antoloji_dosyasi_indirilir_denetim_kaydina_yazilir(): void
    {
        $r = $this->as('serpil')->get(href('K-16').'/disa-aktar?from=2020-01-01&to=2030-01-01');
        $r->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertStringContainsString('attachment;', (string) $r->headers->get('content-disposition'));
        $this->assertSame(1, DB::table('audit_log')->where('action', 'analytics.export')->count());
        $book = DB::table('anthologies')->value('id');
        $this->fresh()->as('ahmet')->get(href('K-11').'/antoloji/'.$book)->assertNotFound();
        $this->fresh()->as('serpil')->get(href('K-11').'/antoloji/'.$book)->assertOk();
    }

    public function test_atolye_formdan_olusturulur_https_disi_baglanti_reddedilir(): void
    {
        $mentor = $this->accountId('mentor1');
        $f = ['title' => 'Form atölyesi', 'hostId' => $mentor, 'startsAt' => '2030-07-01T18:00', 'durationMinutes' => '60', 'language' => 'tr',
            'genre' => '', 'minAge' => '18', 'joinUrl' => 'javascript:alert(1)'];
        $this->as('serpil')->post(href('K-18'), $f)->assertRedirect();
        $this->assertSame(0, DB::table('workshops')->where('title', 'Form atölyesi')->count());
        $this->fresh()->as('serpil')->post(href('K-18'), [...$f, 'joinUrl' => 'https://toplanti.ornek.qlm/form'])->assertRedirect(href('K-18'));
        $this->assertSame(1, DB::table('workshops')->where('title', 'Form atölyesi')->count());
        $this->assertNotNull(Clock::now());
    }

    public function test_dil_ve_bolge_formdan_kaydedilir(): void
    {
        $this->as('serpil')->post(href('K-07').'/bolge', ['code' => 'ZX', 'name' => 'Form Bölgesi', 'timezone' => 'Europe/Berlin', 'defaultLanguage' => 'tr',
            'minAccountAge' => '13', 'guardianUntilAge' => '16', 'penNameRequiredUntilAge' => '16', 'fullVoteMinAge' => '16', 'channels' => ['email'],
            'dataResidency' => 'eu'])->assertRedirect(href('K-07'));
        $this->assertFalse((bool) DB::table('regions')->where('code', 'ZX')->value('is_open'));
        DB::table('regions')->where('code', 'ZX')->update(['legal_reviewed_at' => Clock::db()]);
        $this->fresh()->as('ahmet')->post(href('K-07').'/bolge-ac', ['code' => 'ZX'])->assertRedirect();
        $this->assertFalse((bool) DB::table('regions')->where('code', 'ZX')->value('is_open'));
        $this->fresh()->as('serpil')->post(href('K-07').'/bolge-ac', ['code' => 'ZX'])->assertRedirect();
        $this->assertTrue((bool) DB::table('regions')->where('code', 'ZX')->value('is_open'));
    }

    public function test_kapali_bolge_duzenlenirken_kurallari_forma_dolar(): void
    {
        DB::table('regions')->insertOrIgnore(['code' => 'ZY', 'name_i18n' => '{"tr":"Dolu Bölge"}', 'default_timezone' => 'Europe/Istanbul',
            'default_language' => 'tr', 'min_account_age' => 10, 'guardian_until_age' => 18, 'pen_name_required_until_age' => 14,
            'full_vote_min_age' => 14, 'verification_channels' => '["email"]', 'data_residency' => 'tr', 'is_open' => false]);
        $this->as('serpil')->get(href('K-07'))->assertOk()->assertSee(href('K-07', [], ['bolge' => 'ZY']), false);
        $this->get(href('K-07', [], ['bolge' => 'ZY']))->assertOk()
            ->assertSee('value="Dolu Bölge"', false)->assertSee('name="minAccountAge" class="f-input" value="10"', false)
            ->assertSee('name="penNameRequiredUntilAge" class="f-input" value="14"', false);
    }

    public function test_dil_ve_bolge_tabloda_listelenir_formlar_pencerede_acilir(): void
    {
        $this->as('serpil')->get(href('K-07'))->assertOk()
            ->assertSee('<table', false)->assertSee(href('K-07', [], ['dil' => 'en']), false)->assertSee(href('K-07', [], ['sil-dil' => 'ar']), false)
            ->assertSee(t('faz2.languages.isDefault'))->assertDontSee('aria-modal', false);
        $this->get(href('K-07', [], ['dil' => 'yeni']))->assertOk()->assertSee('aria-modal="true"', false)->assertSee(t('faz2.languages.newLanguage'));
        $this->get(href('K-07', [], ['dil' => 'en']))->assertOk()->assertSee(t('faz2.languages.editLanguage', ['name' => 'English']))
            ->assertSee('name="code" value="en"', false);
        $this->get(href('K-07', [], ['bolge' => 'yeni']))->assertOk()->assertSee('<option value="Europe/Berlin"', false);
        $this->get(href('K-07', [], ['dil' => 'yok']))->assertNotFound();
    }

    public function test_varsayilan_dil_yalniz_arayuzu_acik_dilden_secilir(): void
    {
        $this->as('serpil')->post(href('K-07').'/varsayilan', ['code' => 'ar'])->assertRedirect();
        $this->assertSame('tr', DefaultLanguage::code());
        DB::table('languages')->where('code', 'en')->update(['ui_enabled' => true]);
        $this->fresh()->as('serpil')->post(href('K-07').'/varsayilan', ['code' => 'en'])->assertRedirect(href('K-07'));
        $this->assertSame(['en'], DB::table('languages')->where('is_default', true)->pluck('code')->all());
        DefaultLanguage::forget();
        $this->assertSame('en', DefaultLanguage::code());
        $this->assertSame(1, DB::table('audit_log')->where('action', 'language.default')->count());
    }

    public function test_kullanimdaki_dil_ve_bolge_silinmez_bos_olan_silinir(): void
    {
        $this->as('serpil')->get(href('K-07', [], ['sil-dil' => 'tr']))->assertOk()
            ->assertSee(t('faz2.languages.cannotDeleteTitle', ['name' => 'Türkçe']))->assertDontSee('/dil-sil', false);
        $this->post(href('K-07').'/dil-sil', ['code' => 'tr'])->assertRedirect();
        $this->assertTrue(DB::table('languages')->where('code', 'tr')->exists());

        DB::table('languages')->insert(['code' => 'xq', 'name_native' => 'Deneme Dili', 'direction' => 'ltr']);
        DB::table('regions')->insert(['code' => 'ZQ', 'name_i18n' => '{"tr":"Deneme Bölgesi"}', 'default_timezone' => 'Europe/Berlin',
            'default_language' => 'xq', 'min_account_age' => 13, 'guardian_until_age' => 16, 'pen_name_required_until_age' => 16,
            'full_vote_min_age' => 16, 'verification_channels' => '["email"]', 'data_residency' => 'eu', 'is_open' => false]);
        $this->fresh()->as('serpil')->get(href('K-07', [], ['sil-dil' => 'xq']))->assertOk()
            ->assertSee(t('faz2.languages.inUseLanguage', ['name' => 'Deneme Dili', 'uses' => t('faz2.languages.use_regions', ['n' => 1])]));
        $this->post(href('K-07').'/dil-sil', ['code' => 'xq'])->assertRedirect();
        $this->assertTrue(DB::table('languages')->where('code', 'xq')->exists());

        $this->fresh()->as('serpil')->get(href('K-07', [], ['sil-bolge' => 'ZQ']))->assertOk()->assertSee('/bolge-sil', false);
        $this->post(href('K-07').'/bolge-sil', ['code' => 'ZQ'])->assertRedirect(href('K-07'));
        $this->fresh()->as('serpil')->post(href('K-07').'/dil-sil', ['code' => 'xq'])->assertRedirect(href('K-07'));
        $this->assertFalse(DB::table('regions')->where('code', 'ZQ')->exists());
        $this->assertFalse(DB::table('languages')->where('code', 'xq')->exists());
        $this->assertSame(2, DB::table('audit_log')->whereIn('action', ['language.delete', 'region.delete'])->count());

        $open = DB::table('regions')->where('is_open', true)->value('code');
        $this->fresh()->as('serpil')->post(href('K-07').'/bolge-sil', ['code' => $open])->assertRedirect();
        $this->assertTrue(DB::table('regions')->where('code', $open)->exists());
        $this->fresh()->as('ahmet')->post(href('K-07').'/dil-sil', ['code' => 'ar'])->assertRedirect();
        $this->assertTrue(DB::table('languages')->where('code', 'ar')->exists());
    }

    public function test_atolye_taslaklari_yalniz_kayitliya_acilir_ve_formdan_geri_bildirim_verilir(): void
    {
        $w = Secrets::uuid();
        DB::table('workshops')->insert(['id' => $w, 'season_id' => DB::table('seasons')->value('id'), 'title' => 'Taslak atölyesi', 'language_code' => 'tr',
            'host_account_id' => $this->accountId('mentor1'), 'starts_at' => Clock::db(Clock::now()->modify('+30 days')), 'min_age' => 18]);
        foreach (['zeynep', 'ahmet'] as $p) {
            DB::table('workshop_registrations')->insert(['workshop_id' => $w, 'account_id' => $this->accountId($p)]);
        }
        $url = href('O-17').'/'.$w.'/taslaklar';
        $this->get($url)->assertRedirect();
        $this->as('hakem1')->get($url)->assertStatus(403);
        $this->as('zeynep')->post($url, ['kind' => 'draft', 'body' => str_repeat('Yolun başında bir kapı vardı. ', 3)])->assertRedirect($url);
        $this->as('ahmet')->get($url)->assertOk()->assertSee('Yolun başında');
        $d = DB::table('workshop_drafts')->value('id');
        $this->as('ahmet')->post($url.'/'.$d, ['liked' => 'Açılış sahnesi', 'improve' => 'Sonu kısa', 'suggestion' => 'Bir sahne ekle'])->assertRedirect($url);
        $this->as('zeynep')->get($url)->assertOk()->assertSee('Bir sahne ekle');
        $this->as('zeynep')->post($url.'/'.$d, ['liked' => 'a', 'improve' => 'b', 'suggestion' => 'c'])->assertSessionHas('qlm_error');
    }
}
