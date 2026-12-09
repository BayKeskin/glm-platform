<?php

namespace Tests\Feature\Board;

use App\Support\Clock;
use Illuminate\Support\Facades\DB;

/**
 * Kurul, itiraz, yorum denetimi ve şikâyet ekranları (Y-04…Y-08), yazarın S-09, S-10, S-11, S-15 ekranları.
 * Görev yoksa ekran "bulunamadı" olur; formlar hata durumunda aynı ekrana iki cümlelik uyarıyla döner.
 */
class BoardScreensTest extends BoardCase
{
    private function pen(string $id): string
    {
        return (string) DB::table('profiles')->where('account_id', $id)->value('pen_name');
    }

    public function test_kurul_ekranlari_gorev_ister_oy_ve_kesinlestirme(): void
    {
        $this->get(href('Y-04'))->assertRedirect(href('H-10'));
        $this->as('zeynep')->get(href('Y-04'))->assertNotFound();
        [$m1, $m2] = [$this->account('ek-uye1'), $this->account('ek-uye2')];
        foreach ([$m1, $m2] as $m) {
            $this->role($m, 'board_member');
        }
        $s = $this->submission($this->account('ek-yazar'), ['title' => 'Ekran Kurul Eseri']);
        $caseId = $this->openCase($s['id'], $this->account('ek-editor'), 'borderline', true);

        // Editör olmayan kurul üyesi Y-01'den kurula yönlenir
        $this->as($this->pen($m1))->get(href('Y-01'))->assertRedirect(href('Y-04'));
        $this->as($this->pen($m1))->get(href('Y-04'))->assertOk()->assertSee('Ekran Kurul Eseri')->assertSee(t('panel.board.urgent'))
            ->assertSee(t('panel.board.mineWaiting'));
        $y05 = href('Y-05', ['caseId' => $caseId]);
        $this->as($this->pen($m1))->get($y05)->assertOk()->assertSee(t('panel.case.voteSubmit'))->assertSee(t('panel.case.opinionsHidden'));
        // Görüş yazmadan oy kaydedilmez
        $this->as($this->pen($m1))->from($y05)->post($y05.'/oy', ['vote' => 'publish', '_form' => 'vote'])
            ->assertRedirect($y05)->assertSessionHas('qlm_error');
        $this->as($this->pen($m1))->post($y05.'/oy', ['vote' => 'publish', 'opinion' => 'Yayımlanabilir.', '_form' => 'vote'])
            ->assertRedirect(href('Y-05', ['caseId' => $caseId], ['kayit' => 'oy']));
        $this->as($this->pen($m2))->post($y05.'/oy', ['vote' => 'publish', 'opinion' => 'Katılıyorum.', '_form' => 'vote']);
        $this->as($this->pen($m2))->get($y05)->assertOk()->assertSee('Yayımlanabilir.')->assertSee(t('panel.case.finalizeSubmit'));
        $this->as($this->pen($m2))->post($y05.'/kesinlestir', ['_form' => 'finalize'])->assertRedirect(href('Y-04', [], ['karar' => 1]));
        $this->assertSame('published', DB::table('work_parts')->where('id', $s['partId'])->value('status'));
        // Görevi olmayan dosyayı da göremez
        $this->as('zeynep')->get($y05)->assertNotFound();
    }

    public function test_itiraz_yazardan_editore_s11_y01_y06(): void
    {
        $writer = $this->account('ei-yazar');
        $first = $this->account('ei-editor1');
        $second = $this->account('ei-editor2');
        foreach ([$first, $second] as $e) {
            $this->role($e, 'editor');
            $this->ackGuide($e);
        }
        $r = $this->rejected($writer, $first);
        $s11 = href('S-11', ['decisionId' => $r['decisionId']]);
        $this->as($this->pen($writer))->get($s11)->assertOk()->assertSee(t('studio.appeal.submit'));
        $this->as('zeynep')->get($s11)->assertNotFound();
        // Kısa gerekçe reddedilir
        $this->as($this->pen($writer))->from($s11)->post($s11, ['grounds' => 'Kısa.', '_form' => 'file'])
            ->assertRedirect($s11)->assertSessionHas('qlm_error');
        $this->as($this->pen($writer))->post($s11, ['grounds' => $this->grounds(), '_form' => 'file'])->assertRedirect($s11);
        $this->as($this->pen($writer))->get($s11)->assertOk()->assertSee(t('studio.appeal.inReview'));

        $appealId = $this->appealOf($r['decisionId']);
        $y06 = href('Y-06', ['appealId' => $appealId]);
        // İlk kararı veren editör listede görmez ve açamaz
        $this->as($this->pen($first))->get(href('Y-01'))->assertOk()->assertDontSee($y06, false);
        $this->as($this->pen($first))->get($y06)->assertStatus(403);
        $this->as($this->pen($second))->get(href('Y-01'))->assertOk()->assertSee($y06, false);
        $this->as($this->pen($second))->get($y06)->assertOk()->assertSee(t('panel.appeal.save'))->assertSee($this->grounds());
        $this->as($this->pen($second))->post($y06.'/sonuc', ['result' => 'upheld', 'reason' => 'Karar rehbere uygun.', '_form' => 'result'])
            ->assertRedirect(href('Y-01', [], ['itiraz' => 'sonuc']));
        $this->as($this->pen($second))->get(href('Y-01', [], ['itiraz' => 'sonuc']))->assertSee(t('review.queue.appealSaved'));
        $this->as($this->pen($writer))->get($s11)->assertOk()->assertSee(t('studio.appeal.result_upheld'));
    }

    public function test_yorum_ve_sikayet_kuyrugu_ekranlari(): void
    {
        $writer = $this->account('ey-yazar');
        $reader = $this->account('ey-okur');
        $mod = $this->account('ey-moderator');
        $this->role($mod, 'comment_moderator');
        $p = $this->publishedPart($writer, ['title' => 'Yorumlu Eser']);
        $c = $this->commentOn($p['partId'], $reader);

        $this->as($this->pen($writer))->get(href('Y-07'))->assertNotFound();
        $this->as($this->pen($mod))->get(href('Y-01'))->assertRedirect(href('Y-07'));
        $this->as($this->pen($mod))->get(href('Y-07'))->assertOk()->assertSee('Yorumlu Eser')->assertSee('Anlatım akıcı.');
        // Ret nedeni sorulmadan kaydedilmez; yayımla tek seferlik
        $this->as($this->pen($mod))->from(href('Y-07'))->post(href('Y-07')."/{$c}/karar", ['decision' => 'reject', 'version' => 1, '_form' => "reject-{$c}"])
            ->assertSessionHas('qlm_error');
        $this->as($this->pen($mod))->post(href('Y-07')."/{$c}/karar", ['decision' => 'publish', 'version' => 1])->assertRedirect(href('Y-07'));
        $this->assertSame('published', DB::table('comments')->where('id', $c)->value('status'));
        $this->as($this->pen($mod))->from(href('Y-07'))->post(href('Y-07')."/{$c}/hak", ['days' => 'yedi'])->assertSessionHas('qlm_error');
        $this->as($this->pen($mod))->post(href('Y-07')."/{$c}/hak", ['days' => '7'])->assertRedirect(href('Y-07', [], ['kayit' => 'banned']));
        $this->assertSame('comment_ban', DB::table('sanctions')->where('account_id', $reader)->value('kind'));

        // Y-08: şikâyet edenin kimliği görünmez; sonuç yazılınca kuyruktan düşer
        $editor = $this->account('ey-editor');
        $this->role($editor, 'editor');
        $this->report($reader, 'part', $p['partId'], 'harmful_content', 'Uygunsuz bir sahne var.');
        $this->as($this->pen($writer))->get(href('Y-08'))->assertNotFound();
        $this->as($this->pen($editor))->get(href('Y-08'))->assertOk()->assertSee('Uygunsuz bir sahne var.')->assertDontSee($this->pen($reader));
        $this->as($this->pen($editor))->from(href('Y-08'))->post(href('Y-08').'/sonuc', ['subjectType' => 'part', 'subjectId' => $p['partId'],
            'outcome' => 'dismissed', 'reason' => ''])->assertSessionHas('qlm_error');
        $this->as($this->pen($editor))->post(href('Y-08').'/sonuc', ['subjectType' => 'part', 'subjectId' => $p['partId'],
            'outcome' => 'dismissed', 'reason' => 'Rehbere aykırı değil.'])->assertRedirect(href('Y-08', [], ['kayit' => 1]));
        $this->as($this->pen($editor))->get(href('Y-08'))->assertOk()->assertDontSee('Uygunsuz bir sahne var.');
    }

    public function test_yazar_istatistik_yorumlar_ve_geri_cekme(): void
    {
        $writer = $this->account('es-yazar');
        $reader = $this->account('es-okur');
        $p = $this->publishedPart($writer);
        $c = $this->commentOn($p['partId'], $reader, 'published');
        $wid = ['workId' => $p['workId']];

        // Eser yönetiminden bağlantılar (tohumdaki eser; sınama eserinde yapay zekâ beyanı yok)
        $seed = (string) DB::table('works')->where('author_account_id', $this->accountId('zeynep'))->orderBy('title')->value('id');
        $this->as('zeynep')->get(href('S-03', ['workId' => $seed]))->assertOk()->assertSee(href('S-09', ['workId' => $seed]), false)
            ->assertSee(href('S-15', ['workId' => $seed]), false);
        $this->as($this->pen($writer))->get(href('S-09', $wid))->assertOk()->assertSee(t('studio.stats.summary'));
        $this->as($this->pen($reader))->get(href('S-09', $wid))->assertNotFound();
        $this->as($this->pen($writer))->get(href('S-09', $wid, ['from' => '2027-13-01']))->assertStatus(422)->assertSee(t('api.stats.badDate'));

        $s10 = href('S-10', [], $wid);
        $this->as($this->pen($writer))->get($s10)->assertOk()->assertSee('Anlatım akıcı.')->assertSee(t('studio.comments.reply'));
        $this->as($this->pen($writer))->post(href('S-10')."/{$c}/yanit", ['body' => 'Teşekkür ederim.', 'workId' => $p['workId']])->assertRedirect($s10);
        $this->as($this->pen($writer))->get($s10)->assertOk()->assertSee('Teşekkür ederim.')->assertSee(t('studio.comments.pending'));
        $this->as($this->pen($reader))->post(href('S-10')."/{$c}/yanit", ['body' => 'Başkası.'])->assertSessionHas('qlm_error');

        $s15 = href('S-15', $wid);
        $this->as($this->pen($writer))->get($s15)->assertOk()->assertSee(t('studio.retire.c_irreversible'));
        $this->as($this->pen($writer))->from($s15)->post($s15, ['titleConfirm' => 'Kurul Sınaması', 'password' => 'yanlis-parola-1', '_form' => 'retire'])
            ->assertRedirect($s15)->assertSessionHas('qlm_error');
        $this->as($this->pen($writer))->post($s15, ['titleConfirm' => 'Kurul Sınaması', 'password' => self::PASSWORD, '_form' => 'retire'])
            ->assertRedirect(href('S-01', [], ['durum' => 'cekildi']));
        $this->assertSame('withdrawn', DB::table('works')->where('id', $p['workId'])->value('status'));
        $this->as($this->pen($writer))->get(href('S-01', [], ['durum' => 'cekildi']))->assertOk()->assertSee(t('studio.home.durum_cekildi'));
        $this->assertNotNull(Clock::now());
    }
}
