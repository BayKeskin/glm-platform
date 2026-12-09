<?php

namespace Tests\Feature\Reader;

use App\Support\Clock;
use App\Support\Secrets;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** O-07…O-13 ekranları uçtan uca: form gönderimi, yönlendirme, yetki. */
class EngagementScreensTest extends TestCase
{
    private object $p;

    protected function setUp(): void
    {
        parent::setUp();
        $this->p = DB::table('reader_parts')->where('work_title', 'Saatçinin Çırağı')->where('part_no', 7)->first(['part_id', 'work_id', 'part_no']);
    }

    private function partHref(): string
    {
        return href('O-06', ['workId' => $this->p->work_id, 'partNo' => $this->p->part_no]);
    }

    private function verify(string $pen): void
    {
        DB::table('reading_progress')->where('account_id', $this->accountId($pen))->where('part_id', $this->p->part_id)->delete();
        DB::table('reading_progress')->insert(['account_id' => $this->accountId($pen), 'part_id' => $this->p->part_id, 'max_scroll_pct' => 100,
            'active_seconds' => 600, 'verified_read' => true, 'updated_at' => Clock::db()]);
    }

    public function test_ekranlar_acilir_ve_girissiz_kitaplik_ile_bildirim_girise_gider(): void
    {
        $this->get($this->partHref())->assertOk()->assertSee('id="oy"', false)->assertSee('id="yorumlar"', false)
            ->assertDontSee('data-progress', false);
        $this->get(href('O-10', [], ['q' => 'saatçi']))->assertOk()->assertSee('Saatçinin Çırağı');
        $this->get(href('O-10', [], ['q' => 'a', 'tur' => 'yok', 'sezon' => 'x']))->assertOk();
        $this->get(href('O-12', ['penName' => 'kırlangıç']))->assertOk()->assertSee('Saatçinin Çırağı');
        $this->get(href('O-12', ['penName' => 'olmayan']))->assertNotFound();
        $this->get(href('O-11'))->assertRedirect(href('H-10'));
        $this->get(href('O-13'))->assertRedirect(href('H-10'));
        $this->get(href('O-09', [], ['tur' => 'part', 'id' => $this->p->part_id]))->assertRedirect(href('H-10'));
        $this->post('bolum/'.$this->p->part_id.'/oy', ['theme' => 3])->assertRedirect();
        $this->assertFalse(DB::table('votes')->where('part_id', $this->p->part_id)->where('created_at', '>', Clock::db(Clock::now()->modify('-1 minute')))->exists());
    }

    public function test_oturumlu_okur_ilerleme_bildirir_oy_ve_yorum_gonderir(): void
    {
        $me = $this->accountId('serpil');
        DB::table('reading_progress')->where('account_id', $me)->where('part_id', $this->p->part_id)->delete();
        $this->postJson('bolum/'.$this->p->part_id.'/ilerleme', ['scrollPct' => 50, 'activeSeconds' => 10])
            ->assertJson(['counted' => false]); // misafir sayılmaz
        $this->as('serpil')->get($this->partHref())->assertOk()->assertSee('data-progress', false)
            ->assertSee(t('vote.gate_needs_read'));
        $this->as('serpil')->withCredentials()->postJson('bolum/'.$this->p->part_id.'/ilerleme', ['scrollPct' => 50, 'activeSeconds' => 10])
            ->assertOk()->assertJson(['verified' => false, 'counted' => true]);

        $this->verify('serpil');
        DB::table('votes')->where('account_id', $me)->delete();
        DB::table('comments')->where('author_account_id', $me)->delete();
        $this->as('serpil')->get($this->partHref())->assertOk()->assertSee(t('vote.send'));
        $this->as('serpil')->post('bolum/'.$this->p->part_id.'/oy', ['theme' => '4', 'thought' => '5', 'recommend' => '3'])
            ->assertRedirect($this->partHref().'#oy');
        $this->assertSame(5, (int) DB::table('votes')->where('account_id', $me)->value('q_thought'));
        $this->as('serpil')->post('bolum/'.$this->p->part_id.'/yorum', ['liked' => 'Güzel bir bölüm.', 'improvable' => ''])
            ->assertRedirect($this->partHref().'#yorumlar');
        $this->assertSame('pending', DB::table('comments')->where('author_account_id', $me)->value('status'));
        $this->as('serpil')->post('bolum/'.$this->p->part_id.'/oy/geri-al', ['back' => 'https://kotu.example/'])
            ->assertRedirect(href('O-11', [], ['sekme' => 'oylar'])); // dış adrese dönülmez
        $this->assertTrue(DB::table('vote_withdrawals')->where('account_id', $me)->exists());
    }

    public function test_yazar_kendi_bolumunde_ilerleme_bildirmez_ve_oy_veremez(): void
    {
        $this->as('kırlangıç')->get($this->partHref())->assertOk()->assertDontSee('data-progress', false)
            ->assertSee(t('vote.gate_own_work'));
        $this->as('kırlangıç')->post('bolum/'.$this->p->part_id.'/oy', ['theme' => '5', 'thought' => '5', 'recommend' => '5'])
            ->assertSessionHas('qlm_error');
    }

    public function test_takip_liste_kitaplik_ve_sikayet(): void
    {
        $me = $this->accountId('serpil');
        $this->as('serpil')->post(href('O-05', ['workId' => $this->p->work_id]).'/takip', ['on' => '1'])
            ->assertRedirect(href('O-05', ['workId' => $this->p->work_id]));
        $this->assertTrue(DB::table('follows')->where('account_id', $me)->where('work_id', $this->p->work_id)->exists());
        $this->as('serpil')->post(href('O-05', ['workId' => $this->p->work_id]).'/liste', ['on' => '1']);
        $this->as('serpil')->get(href('O-11', [], ['sekme' => 'liste']))->assertOk()->assertSee('Saatçinin Çırağı');
        $this->as('serpil')->get(href('O-05', ['workId' => $this->p->work_id]))->assertOk()->assertSee(t('workPage.unfollow'));

        DB::table('reports')->where('reporter_account_id', $me)->delete();
        $this->as('serpil')->get(href('O-09', [], ['tur' => 'part', 'id' => $this->p->part_id]))->assertOk()->assertSee('Saatçinin Çırağı');
        $this->as('serpil')->get(href('O-09', [], ['tur' => 'yok', 'id' => $this->p->part_id]))->assertNotFound();
        $this->as('serpil')->post(href('O-09'), ['subjectType' => 'part', 'subjectId' => $this->p->part_id, 'reason' => 'plagiarism'])
            ->assertSessionHas('qlm_fields', ['source' => t('report.sourceRequired')]);
        $this->as('serpil')->post(href('O-09'), ['subjectType' => 'part', 'subjectId' => $this->p->part_id, 'reason' => 'plagiarism',
            'source' => 'Eski bir dergi'])->assertRedirect($this->partHref());
        $this->assertStringStartsWith(t('report.sourcePrefix').' Eski bir dergi',
            DB::table('reports')->where('reporter_account_id', $me)->value('detail'));
    }

    public function test_bildirim_merkezi_acilir_bildirim_okundu_sayilir_baskasinin_bildirimi_acilmaz(): void
    {
        $me = $this->accountId('serpil');
        $id = Secrets::uuid();
        DB::table('notifications')->insert(['id' => $id, 'account_id' => $me, 'kind' => 'new_part', 'channel' => 'in_app',
            'payload' => json_encode(['workId' => $this->p->work_id, 'partNo' => $this->p->part_no, 'workTitle' => 'Saatçinin Çırağı']),
            'scheduled_for' => Clock::db(Clock::now()->modify('-1 minute')), 'sent_at' => Clock::db()]);
        $this->as('serpil')->get(href('O-13'))->assertOk()->assertSee('Saatçinin Çırağı');
        $this->as('okur1')->get(href('O-13').'/'.$id)->assertRedirect(href('O-13'));
        $this->assertNull(DB::table('notifications')->where('id', $id)->value('read_at'));
        $this->as('serpil')->get(href('O-13').'/'.$id)->assertRedirect($this->partHref());
        $this->assertNotNull(DB::table('notifications')->where('id', $id)->value('read_at'));
    }
}
