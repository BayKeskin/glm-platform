<?php

namespace Tests\Feature\Phase3;

use App\Modules\Works\MediaService;
use App\Support\Secrets;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Faz 3 ekranları (P8): görünüm, görev denetimi ve form akışları. */
class Phase3ScreensTest extends TestCase
{
    private function fresh(): static
    {
        $this->defaultCookies = [];

        return $this;
    }

    private function workOf(string $title): object
    {
        return DB::table('works')->where('title', $title)->first();
    }

    public function test_ceviri_ekrani_yazara_ve_cevirmene_acilir_izin_formdan_verilir(): void
    {
        $w = $this->workOf('Saatçinin Çırağı');
        $owner = DB::table('profiles')->where('account_id', $w->author_account_id)->value('pen_name');
        $this->get(href('S-16', ['workId' => $w->id]))->assertRedirect();
        $this->as($owner)->get(href('S-16', ['workId' => $w->id]))->assertOk()->assertSee(e(t('faz3.translation.permission')), false);
        // Onay kutusu işaretsiz: hata, izin değişmez
        $this->post(href('S-16', ['workId' => $w->id]).'/izin', ['languages' => ['en']])->assertRedirect();
        $this->assertNotNull(session('qlm_fields')['consent'] ?? null);
        $this->fresh()->as('ceviri1')->get(href('S-16', ['workId' => $w->id]))->assertOk()->assertSee(e(t('faz3.translation.translatorView')), false);
        $this->fresh()->as('ceviri1')->get(href('S-16', ['workId' => Secrets::uuid()]))->assertNotFound();
    }

    public function test_medya_elestiri_ve_ortak_eser_ekranlari(): void
    {
        $this->as('cizer1')->get(href('S-17'))->assertOk()->assertSee(e(t('faz3.media.uploadClosed')), false);
        $this->fresh()->as('elestirmen1')->get(href('S-18'))->assertOk();
        $this->fresh()->as('zeynep')->get(href('S-18'))->assertForbidden();
        $this->fresh()->as('zeynep')->get(href('S-20'))->assertOk();
        $w = DB::table('works')->where('author_account_id', $this->accountId('zeynep'))->whereNull('original_work_id')->value('id');
        $this->fresh()->as('zeynep')->get(href('S-19', ['workId' => $w]))->assertOk()->assertSee(e(t('coauthor.inviteTitle')), false);
        $this->fresh()->as('ahmet')->get(href('S-19', ['workId' => $w]))->assertNotFound();
        $this->fresh()->as('zeynep')->get(href('S-03', ['workId' => $w]))->assertOk()->assertSee(href('S-19', ['workId' => $w]), false);
        // Davet formu: bilinmeyen rumuz alan hatasıyla döner
        $this->fresh()->as('zeynep')->post(href('S-19', ['workId' => $w]).'/davet', ['penName' => 'olmayan-rumuz', 'role' => 'writer', 'share' => '20'])
            ->assertRedirect();
        $this->assertNotNull(session('qlm_fields')['penName'] ?? null);
        // Medya dosyası: taranmamış ya da olmayan dosya 404
        $this->fresh()->get('/medya/'.Secrets::uuid())->assertNotFound();
        // Taranmış ve yayımlanmış dosya: kendi sıkı politikasıyla sunulur
        $owner = $this->accountId('cizer1');
        $id = Secrets::uuid();
        DB::table('media_assets')->insert(['id' => $id, 'owner_account_id' => $owner, 'kind' => 'image', 'storage_key' => "sinama/{$id}.png",
            'mime_type' => 'image/png', 'byte_size' => 4, 'checksum' => 'x', 'status' => 'ready', 'scanned_at' => '2027-03-01 00:00:00',
            'alt_text' => 'Deneme', 'third_party_declared' => true, 'persons_declared' => true]);
        $path = MediaService::path("sinama/{$id}.png");
        @mkdir(dirname($path), 0775, true);
        file_put_contents($path, "\x89PNG");
        try {
            $this->fresh()->get('/medya/'.$id)->assertNotFound();
            $r = $this->fresh()->as('cizer1')->get('/medya/'.$id)->assertOk();
            $this->assertSame("default-src 'none'; sandbox", $r->headers->get('Content-Security-Policy'));
            $r->assertHeader('X-Content-Type-Options', 'nosniff');
        } finally {
            @unlink($path);
        }
    }

    public function test_elestiri_denetimi_editore_yonetim_uygulamalari_ustada(): void
    {
        $this->as('ahmet')->get(href('Y-14'))->assertOk();
        $this->fresh()->as('zeynep')->get(href('Y-14'))->assertNotFound();
        $this->fresh()->as('ahmet')->get(href('Y-01'))->assertOk()->assertSee(href('Y-14'), false);
        $this->fresh()->as('serpil')->get(href('K-20'))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->fresh()->as('ahmet')->get(href('K-20'))->assertNotFound();
        // İstemci kaydı: sır yalnızca bir kez görünür, şifreli saklanır
        $r = $this->fresh()->as('serpil')->post(href('K-20').'/yeni', ['name' => 'Okul uygulaması', 'type' => 'web',
            'redirectUris' => "https://okul.example/donus\nhttps://okul.example/ikinci", 'scopes' => ['nickname', 'email']]);
        $r->assertRedirect(href('K-20'));
        $created = session('qlm_k20');
        $this->assertSame('client', $created['kind']);
        $row = DB::table('oauth_clients')->where('id', $created['id'])->first();
        $this->assertStringNotContainsString($created['secret'], (string) $row->secret_enc);
        $this->assertSame(['openid', 'nickname', 'email'], json_decode($row->allowed_scopes, true));
        $this->fresh()->as('serpil')->withSession(['qlm_k20' => $created])->get(href('K-20'))->assertSee($created['secret']);
        $this->fresh()->as('serpil')->get(href('K-20'))->assertDontSee($created['secret']);
        $this->fresh()->as('ahmet')->post(href('K-20').'/yeni', ['name' => 'Kötü', 'type' => 'service'])->assertRedirect();
        $this->assertSame(1, DB::table('oauth_clients')->where('name', 'Okul uygulaması')->count());
    }

    public function test_hesap_baglantilari_ve_gecersiz_etkilesim(): void
    {
        $this->get(href('H-17'))->assertRedirect();
        $this->get(href('H-16', ['uid' => Secrets::newToken()]))->assertOk()->assertSee(e(t('identity.consent.expired')), false);
        $this->as('zeynep')->get(href('H-17'))->assertOk()->assertSee(e(t('identity.connections.none')), false);
        $this->fresh()->as('zeynep')->post(href('H-17').'/kaldir', ['clientId' => Secrets::uuid()])->assertRedirect();
    }

    public function test_okur_eser_sayfasi_elestiri_ve_ceviri_bolumleri(): void
    {
        $w = DB::table('reader_parts')->where('level_code', '<>', 'adult')->value('work_id');
        $this->get(href('O-05', ['workId' => $w]))->assertOk();
        $p = DB::table('reader_parts')->where('work_id', $w)->value('part_no');
        $this->get(href('O-06', ['workId' => $w, 'partNo' => $p]))->assertOk();
    }
}
