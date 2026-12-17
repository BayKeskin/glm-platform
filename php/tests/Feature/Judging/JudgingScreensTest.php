<?php

namespace Tests\Feature\Judging;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Hakemlik ve sonuç ekranları (J-01…J-05, K-09…K-11, S-13, O-14, O-15) geliştirme tohumuyla açılır. */
class JudgingScreensTest extends TestCase
{
    private function noRawKeys(string $html, string $code): void
    {
        preg_match_all('/(?<![\\w\/.-])(?:admin|api|panel|judging|results|studio|faz2)\.[a-zA-Z]+(?:\.[a-zA-Z_-]+)+/', strip_tags($html), $m);
        $this->assertSame([], array_values(array_unique($m[0])), $code);
    }

    private function ok(string $pen, string $url, string $label): string
    {
        $res = $this->as($pen)->get($url);
        $this->assertSame(200, $res->status(), $label.': '.substr(strip_tags((string) $res->getContent()), 0, 600));
        $this->noRawKeys($res->getContent(), $label);

        return $res->getContent();
    }

    public function test_hakem_ekranlari_hakeme_acilir(): void
    {
        $this->get(href('J-02'))->assertRedirect(href('H-10'));
        $this->ok('hakem1', href('J-01'), 'J-01');
        $this->ok('hakem1', href('J-02'), 'J-02');
        $code = DB::table('judge_assignments')->where('judge_account_id', $this->accountId('hakem1'))->value('blind_code');
        $this->ok('hakem1', href('J-03', ['blindCode' => $code]), 'J-03');
        $this->ok('hakem1', href('J-04', ['blindCode' => $code]), 'J-04');
        $this->ok('hakem1', href('J-05'), 'J-05');
        // İmzalamamış hakem beyana yönlenir; hakem olmayan giremez
        $this->as('hakem4')->get(href('J-02'))->assertRedirect(href('J-01'));
        $this->assertContains($this->as('zeynep')->get(href('J-02'))->status(), [403, 404]);
    }

    public function test_yonetim_hakemlik_ekranlari_gorevliye_acilir(): void
    {
        foreach (['K-09', 'K-10', 'K-11'] as $c) {
            $this->ok('serpil', href($c), $c);
            $this->as('zeynep')->get(href($c))->assertNotFound();
        }
        $this->ok('veri1', href('K-10'), 'K-10 veri');
    }

    public function test_sonuc_ekranlari(): void
    {
        $res = $this->get(href('O-15'))->assertOk();
        $this->noRawKeys($res->getContent(), 'O-15 misafir');
        $this->get(href('O-14'))->assertRedirect(href('H-10'));
        $this->ok('zeynep', href('O-15'), 'O-15');
        $this->ok('zeynep', href('O-14'), 'O-14');
        $w = DB::table('work_results as r')->join('works as w', 'w.id', '=', 'r.work_id')
            ->where('w.author_account_id', $this->accountId('poyraz'))->value('w.id');
        $this->assertNotNull($w);
        $this->ok('poyraz', href('S-13', ['workId' => $w]), 'S-13');
        $this->as('zeynep')->get(href('S-13', ['workId' => $w]))->assertNotFound();
    }

    public function test_j01_imza_onaysiz_reddedilir_onayla_j02ye_gider(): void
    {
        $j01 = href('J-01');
        $this->as('hakem4')->from($j01)->post($j01, ['_form' => 'sign'])->assertRedirect($j01)->assertSessionHas('qlm_error');
        $this->as('hakem4')->post($j01, ['noOtherConflict' => 'on', 'confidentiality' => 'on'])->assertRedirect(href('J-02'));
        $this->as('hakem4')->get(href('J-02'))->assertOk();
        // Hakem olmayanın imzası yazılmaz
        $this->as('zeynep')->post($j01, ['noOtherConflict' => 'on', 'confidentiality' => 'on'])->assertSessionHas('qlm_error');
        $this->assertFalse(DB::table('conflict_declarations')->where('declarer_account_id', $this->accountId('zeynep'))->exists());
    }

    public function test_j03_taslak_kaydedilir_gonderilen_puan_kilitlenir_baskasinin_kodu_bulunamaz(): void
    {
        $me = $this->accountId('hakem1');
        $url = href('J-03', ['blindCode' => 'DY-0103']);
        $a = DB::table('judge_assignments')->where('judge_account_id', $me)->where('blind_code', 'DY-0103')->value('id');
        $this->as('hakem1')->post($url, ['themeFit' => '3.5', 'intent' => 'draft'])->assertRedirect(href('J-03', ['blindCode' => 'DY-0103'], ['kaydedildi' => 1]));
        $this->assertTrue(DB::table('judge_score_drafts')->where('assignment_id', $a)->exists());
        $this->as('hakem1')->get(href('J-03', ['blindCode' => 'DY-0103'], ['kaydedildi' => 1]))->assertOk()->assertSee('value="3.5"', false);
        $body = ['themeFit' => '3.5', 'accuracy' => '3.5', 'literaryValue' => '3', 'originality' => '4', 'readerImpact' => '3.5', 'depth' => '3.5', 'plot' => '3',
            'rationale' => 'Deneme yolun yorgunluğunu sakin bir dille anlatıyor; örnekler tutarlı ve yerinde seçilmiş.', 'shareWithAuthor' => 'on'];
        $this->as('hakem1')->from($url)->post($url, [...$body, 'rationale' => 'Kısa.'])->assertRedirect($url)->assertSessionHas('qlm_error');
        $this->as('hakem1')->post($url, $body)->assertRedirect(href('J-02'));
        $this->assertNotNull(DB::table('judge_scores')->where('assignment_id', $a)->value('locked_at'));
        $this->as('hakem1')->from($url)->post($url, $body)->assertSessionHas('qlm_error');
        // Atanmamış kod: hakem2'nin ekranında açılmaz
        $this->assertContains($this->as('hakem2')->get(href('J-03', ['blindCode' => 'TL-0999']))->status(), [403, 404]);
        $this->as('hakem1')->get('/hakem/dy-0103')->assertNotFound();
    }

    public function test_yonetim_postlari_gorev_ister(): void
    {
        $cat = DB::table('categories as c')->join('seasons as s', 's.id', '=', 'c.season_id')->where('s.season_year', 2026)
            ->where('c.genre_code', 'essay')->value('c.id');
        foreach (['K-09' => '/kodlar', 'K-10' => '/hesapla'] as $c => $s) {
            $this->as('zeynep')->post(href($c).$s, ['categoryId' => $cat])->assertSessionHas('qlm_error');
            $this->as('hakem1')->post(href($c).$s, ['categoryId' => $cat])->assertSessionHas('qlm_error');
        }
        $this->assertFalse(DB::table('audit_log')->whereIn('action', ['judging.codes', 'results.compute'])->where('subject_id', $cat)->exists());
        // Turlar kilitlenmeden sonuç hesaplanmaz; hata K-10'a döner
        $k10 = href('K-10');
        $this->as('serpil')->from($k10)->post($k10.'/hesapla', ['categoryId' => $cat])->assertRedirect($k10)->assertSessionHas('qlm_error');
    }

    public function test_sonuc_ekranlari_icerik(): void
    {
        $this->get(href('O-15'))->assertOk()->assertSee('Eski Pusula')->assertSee(t('results.methodTitle'));
        $w = DB::table('works')->where('author_account_id', $this->accountId('poyraz'))->where('title', 'Tuzla Yolu')->value('id');
        $this->as('poyraz')->get(href('O-15'))->assertOk()->assertSee(href('S-13', ['workId' => $w]));
        $this->as('poyraz')->get(href('S-13', ['workId' => $w]))->assertOk()->assertSee(t('studio.result.award_second'))
            ->assertSee(t('studio.result.criteriaTitle'))->assertDontSee('hakem1');
    }

    public function test_j03_hakem_notu_otomatik_kaydedilir_guncellenir_silinir_baska_hakem_goremez(): void
    {
        $url = href('J-03', ['blindCode' => 'DY-0103']);
        $this->ok('hakem1', $url, 'J-03')
            && $this->as('hakem1')->get($url)->assertSee('data-anno-root', false)->assertSee($url.'/not', false);
        $res = $this->as('hakem1')->withCredentials()->postJson($url.'/not', ['start' => 3, 'end' => 12, 'excerpt' => 'bir yer', 'note' => 'Güzel geçiş.'])
            ->assertOk()->assertJsonStructure(['id', 'savedLabel']);
        $id = $res->json('id');
        $this->assertStringStartsWith(t('notes.savedAt', ['time' => '']), $res->json('savedLabel'));
        $this->as('hakem1')->postJson($url.'/not', ['id' => $id, 'note' => 'Güzel geçiş, ama uzun.'])->assertOk()->assertJson(['id' => $id]);
        $this->assertSame('Güzel geçiş, ama uzun.', DB::table('judge_passages')->where('id', $id)->value('note'));
        $this->as('hakem1')->get($url)->assertOk()->assertSee('Güzel geçiş, ama uzun.');
        // Geçersiz aralık ve başka hakemin notu
        $this->as('hakem1')->postJson($url.'/not', ['start' => 9, 'end' => 2, 'excerpt' => 'x', 'note' => 'n'])->assertStatus(422);
        $other = DB::table('judge_assignments')->where('blind_code', 'DY-0103')->where('judge_account_id', '!=', $this->accountId('hakem1'))
            ->join('accounts as c', 'c.id', '=', 'judge_assignments.judge_account_id')->value('c.id');
        if ($other) {
            $pen = DB::table('profiles')->where('account_id', $other)->value('pen_name');
            $this->as($pen)->postJson($url.'/not', ['id' => $id, 'note' => 'ele geçir'])->assertNotFound();
        }
        // Boş not siler
        $this->as('hakem1')->postJson($url.'/not', ['id' => $id, 'note' => ''])->assertOk()->assertJson(['id' => null]);
        $this->assertFalse(DB::table('judge_passages')->where('id', $id)->exists());
        $this->assertContains($this->as('zeynep')->postJson($url.'/not', ['start' => 0, 'end' => 3, 'excerpt' => 'x', 'note' => 'n'])->status(), [403, 404]);
    }
}
