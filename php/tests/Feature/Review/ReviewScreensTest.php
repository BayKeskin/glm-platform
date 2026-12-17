<?php

namespace Tests\Feature\Review;

use App\Modules\Ai\AiProvider;
use App\Modules\Ai\NoProvider;
use App\Modules\Review\ScreeningService;
use App\Support\Clock;
use App\Support\Secrets;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Yayın paneli ekranları (Y-01, Y-02, Y-03, Y-10, Y-12) ve yazarın denetim ekranları (S-06, S-07).
 * Tohumda editör `ahmet`, Üstad ve koordinatör `serpil`, kuyrukta yazar `zeynep`in iki gönderimi vardır.
 */
class ReviewScreensTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Clock::freeze(new DateTimeImmutable('2027-03-12T10:00:00+03:00'));
        $this->app->instance(AiProvider::class, new NoProvider);
        app(ScreeningService::class)->runDue(50);
        // Editör rehberin yürürlükteki sürümünü onaylamış olsun.
        $v = (int) DB::table('publishing_guide_entries')->where('effective_from', '<=', Clock::db())->max('version');
        DB::table('guide_acknowledgements')->insertOrIgnore(['account_id' => $this->accountId('ahmet'), 'language_code' => 'tr', 'version' => $v]);
    }

    private function queued(): object
    {
        return DB::table('submissions as s')->join('work_parts as p', 'p.id', '=', 's.part_id')
            ->where('s.status', 'queued_review')->orderBy('s.due_at')->first(['s.id', 'p.work_id', 'p.part_no']);
    }

    public function test_panel_giris_ve_gorev_ister(): void
    {
        $this->get(href('Y-01'))->assertRedirect(href('H-10'));
        $this->as('zeynep')->get(href('Y-01'))->assertNotFound();
        $this->as('zeynep')->get(href('Y-12'))->assertNotFound();
        $this->as('ahmet')->get(href('Y-12'))->assertNotFound();
        $this->as('zeynep')->post(href('Y-01').'/siradaki')->assertSessionHas('qlm_error');
    }

    public function test_kuyruk_inceleme_ve_karar_akisi(): void
    {
        $this->as('ahmet')->get(href('Y-01'))->assertOk()->assertSee(t('review.queue.title'))->assertSee(t('review.queue.next'));
        $s = $this->queued();
        $this->assertNotNull($s);
        $y02 = href('Y-02', ['submissionId' => $s->id]);
        $this->as('ahmet')->post($y02.'/al')->assertRedirect($y02);
        $this->as('ahmet')->get($y02)->assertOk()->assertSee(t('review.inspect.readMore'))->assertSee('data-review-text', false);
        // Okunmadan karar formu açılmaz, kayıt da reddedilir
        $y03 = href('Y-03', ['submissionId' => $s->id]);
        $this->as('ahmet')->get($y03)->assertOk()->assertSee(t('review.decide.readFirst'));
        $this->as('ahmet')->from($y03)->post($y03, ['outcome' => 'publish', '_form' => 'decide'])
            ->assertRedirect($y03)->assertSessionHas('qlm_error', t('api.review.readRequired'));
        // Betik "okundu"yu JSON ile bildirir
        $this->as('ahmet')->withCredentials()->postJson($y02.'/okundu')->assertOk()->assertJson(['ok' => true]);
        $this->as('ahmet')->get($y03)->assertOk()->assertSee(t('review.decide.submit'));
        // Pasaj ekle ve kaldır
        $this->as('ahmet')->post($y02.'/pasaj', ['start' => 0, 'end' => 5, 'note' => 'Not'])->assertRedirect($y02);
        $pid = DB::table('submission_passages')->where('submission_id', $s->id)->value('id');
        $this->assertNotNull($pid);
        $this->as('ahmet')->post($y02.'/pasaj', ['remove' => $pid])->assertRedirect($y02);
        $this->assertFalse(DB::table('submission_passages')->where('submission_id', $s->id)->exists());
        // Eksik alanla düzeltme isteği alan hatasıyla döner
        $this->as('ahmet')->from($y03)->post($y03, ['outcome' => 'request_changes', '_form' => 'decide'])
            ->assertRedirect($y03)->assertSessionHas('qlm_fields.reasonCode')->assertSessionHas('qlm_fields.noteToAuthor');
        $this->as('ahmet')->post($y03, ['outcome' => 'publish'])->assertRedirect(href('Y-01', [], ['karar' => 1]));
        $this->assertSame('decided', DB::table('submissions')->where('id', $s->id)->value('status'));

        // Yazar denetim durumunu görür; editörün kimliği görünmez
        $s06 = href('S-06', ['workId' => $s->work_id, 'partNo' => $s->part_no]);
        $this->as('zeynep')->get($s06)->assertOk()->assertSee(t('studio.review.stage_decided'))->assertDontSee('ahmet');
        $this->as('ahmet')->get($s06)->assertNotFound();
        // Yazım düzeltmesi ekranı: önizleme farkı gösterir, gönderim denetime düşer
        $s07 = href('S-07', ['workId' => $s->work_id, 'partNo' => $s->part_no]);
        $text = $this->as('zeynep')->get($s07)->assertOk()->assertSee(t('studio.typo.send'))->viewData('v')['publishedText'];
        $this->as('zeynep')->post($s07, ['text' => $text.' Son.', 'onizle' => '1'])->assertOk()->assertSee(t('studio.typo.diffTitle'));
    }

    public function test_y02_not_kagidi_kendiliginden_kaydedilir_ve_duzeltme_isteginde_yazim_ekraninda_gorunur(): void
    {
        $s = $this->queued();
        $y02 = href('Y-02', ['submissionId' => $s->id]);
        $this->as('ahmet')->post($y02.'/al');
        $this->as('ahmet')->get($y02)->assertOk()->assertSee('data-anno-url="'.$y02.'/pasaj"', false)->assertSee(t('review.inspect.markHint'));
        $res = $this->as('ahmet')->withCredentials()->postJson($y02.'/pasaj', ['start' => 0, 'end' => 12, 'note' => 'İlk taslak'])
            ->assertOk()->assertJsonStructure(['id', 'savedLabel']);
        $id = $res->json('id');
        $this->as('ahmet')->postJson($y02.'/pasaj', ['id' => $id, 'note' => 'Bu cümleyi kısaltın.'])->assertOk()->assertJson(['id' => $id]);
        $row = DB::table('submission_passages')->where('id', $id)->first(['note', 'start_pos', 'end_pos', 'excerpt']);
        $this->assertSame('Bu cümleyi kısaltın.', $row->note);
        $this->assertSame([0, 12], [(int) $row->start_pos, (int) $row->end_pos]);
        // İkinci not açılıp silinir; aralık dışı reddedilir
        $tmp = $this->as('ahmet')->postJson($y02.'/pasaj', ['start' => 20, 'end' => 30, 'note' => 'geçici'])->json('id');
        $this->as('ahmet')->postJson($y02.'/pasaj', ['id' => $tmp, 'remove' => true])->assertOk()->assertJson(['id' => null]);
        $this->assertFalse(DB::table('submission_passages')->where('id', $tmp)->exists());
        $this->as('ahmet')->postJson($y02.'/pasaj', ['start' => 5, 'end' => 999999, 'note' => 'x'])->assertStatus(422);
        $this->as('ahmet')->get($y02)->assertOk()->assertSee('Bu cümleyi kısaltın.')->assertSee('data-anno', false);

        // Düzeltme isteği: yazar yazım ekranında notu, alıntıyı ve bölüm listesini görür
        $this->as('ahmet')->withCredentials()->postJson($y02.'/okundu')->assertOk();
        $y03 = href('Y-03', ['submissionId' => $s->id]);
        $this->as('ahmet')->post($y03, ['outcome' => 'request_changes', 'reasonCode' => 'YR-1.1', 'noteToAuthor' => 'Girişi sıkılaştırın.']);
        $this->assertSame('decided', DB::table('submissions')->where('id', $s->id)->value('status'));
        $s04 = href('S-04', ['workId' => $s->work_id, 'partNo' => $s->part_no]);
        $html = $this->as('zeynep')->get($s04)->assertOk()
            ->assertSee('Bu cümleyi kısaltın.')->assertSee('Girişi sıkılaştırın.')->assertSee('data-excerpt="'.e($row->excerpt).'"', false)
            ->assertSee(t('studio.editor.partsTitle'))->assertSee('data-paper', false)->assertSee('form="e-form"', false)
            ->getContent();
        $this->assertStringNotContainsString('ahmet', $html);
    }

    public function test_y02_olcutlu_editor_puani_kaydedilir_ve_guncellenir(): void
    {
        $s = $this->queued();
        $y02 = href('Y-02', ['submissionId' => $s->id]);
        $part = DB::table('submissions')->where('id', $s->id)->value('part_id');
        $this->as('ahmet')->post($y02.'/al');
        $this->as('ahmet')->get($y02)->assertOk()->assertSee(t('review.inspect.score'));
        $form = ['language_style' => 4, 'voice' => 4, 'depth' => 5, 'accuracy' => 5, 'flow' => 3, 'plot' => 4, 'theme_fit' => 5,
            'note' => 'Dil temiz, kurgu sağlam; son bölüm biraz aceleci.'];
        $this->as('ahmet')->post($y02.'/puan', $form)->assertRedirect($y02.'#puan');
        $row = DB::table('part_editor_scores')->where('part_id', $part)->first();
        $this->assertSame(4, (int) $row->language_style);
        $this->assertEqualsWithDelta((4 * 15 + 4 * 15 + 5 * 20 + 5 * 15 + 3 * 10 + 4 * 15 + 5 * 10) / 500, (float) $row->total, 0.001);
        $this->as('ahmet')->post($y02.'/puan', [...$form, 'depth' => 2, 'theme_fit' => ''])->assertRedirect();
        $this->assertSame(1, DB::table('part_editor_scores')->where('part_id', $part)->count());
        $this->assertNull(DB::table('part_editor_scores')->where('part_id', $part)->value('theme_fit'));
        $this->as('ahmet')->post($y02.'/puan', [...$form, 'flow' => 9])->assertSessionHas('qlm_error');
    }

    public function test_ilk_eser_yayimlaninca_yazar_adayi_yazar_kademesine_gecer(): void
    {
        $s = $this->queued();
        $w = DB::table('works as w')->join('genres as g', 'g.code', '=', 'w.genre_code')->where('w.id', $s->work_id)->first(['w.author_account_id', 'g.craft_code']);
        DB::table('works')->where('id', $s->work_id)->update(['first_published_at' => null]);
        DB::table('account_crafts')->updateOrInsert(['account_id' => $w->author_account_id, 'craft_code' => $w->craft_code],
            ['rank' => 'candidate', 'valid_until' => null, 'granted_by' => null]);
        $y02 = href('Y-02', ['submissionId' => $s->id]);
        $this->as('ahmet')->post($y02.'/al');
        $this->as('ahmet')->withCredentials()->postJson($y02.'/okundu')->assertOk();
        $this->as('ahmet')->post(href('Y-03', ['submissionId' => $s->id]), ['outcome' => 'publish'])->assertRedirect();
        $row = DB::table('account_crafts')->where('account_id', $w->author_account_id)->where('craft_code', $w->craft_code)->first();
        $this->assertSame('producer', $row->rank);
        $this->assertNull($row->valid_until);
        $this->assertTrue(DB::table('audit_log')->where('action', 'rank.auto_promote')->where('subject_id', $w->author_account_id)->exists());
    }

    public function test_bir_baskasinin_kilitli_gonderimi_acilmaz(): void
    {
        $s = $this->queued();
        $this->as('ahmet')->post(href('Y-02', ['submissionId' => $s->id]).'/al');
        DB::table('staff_roles')->insert(['id' => Secrets::uuid(), 'account_id' => $this->accountId('kurul1'), 'role' => 'editor']);
        $this->as('kurul1')->get(href('Y-02', ['submissionId' => $s->id]))->assertStatus(409);
        $this->as('ahmet')->get(href('Y-02', ['submissionId' => 'gecersiz']))->assertNotFound();
    }

    public function test_rehber_ve_gostergeler(): void
    {
        $this->as('ahmet')->get(href('Y-10'))->assertOk()->assertSee(t('review.guide.title'))->assertDontSee(t('review.guide.editTitle'));
        $this->as('serpil')->get(href('Y-10'))->assertOk()->assertSee(t('review.guide.editTitle'));
        $this->as('serpil')->from(href('Y-10'))->post(href('Y-10'), ['_form' => 'guide', 'code' => 'yanlis', 'title' => 'x', 'body' => 'y'])
            ->assertRedirect(href('Y-10'))->assertSessionHas('qlm_fields.code');
        $this->as('serpil')->get(href('Y-12'))->assertOk()->assertSee(t('review.metrics.title'));
        $csv = $this->as('serpil')->get(href('Y-12').'/disa-aktar');
        $csv->assertOk()->assertHeader('content-type', 'text/csv; charset=utf-8');
        $this->assertStringStartsWith('gosterge,deger', $csv->getContent());
    }
}
