<?php

namespace Tests\Feature\Phase2;

use App\Modules\Identity\ChildService;
use App\Modules\Identity\TeacherService;
use App\Modules\Works\LittlePensService;
use App\Support\Secrets;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Admin\AdminCase;

/** Küçük Kalemler (B9), veli çocuk etkinliği (V-02) ve öğretmen doğrulaması (A6) kuralları. */
class Phase2FamilyTest extends AdminCase
{
    private function lp(): LittlePensService
    {
        return app(LittlePensService::class);
    }

    private function body(array $o = []): array
    {
        return ['as' => 'teacher', 'title' => 'Kedim ve ben', 'childPenName' => 'minik', 'childAge' => '9', 'genre' => 'story',
            'text' => 'Kedim sabahları pencerenin önünde oturur ve kuşları izler.', 'guardianContact' => 'veli-sinama@ornek.qlm', 'ownWork' => true, ...$o];
    }

    /** Öğretmen gönderir; onay bağlantısının belirteci sınamada bilinen değere çevrilir. */
    private function teacherEntry(string $token): object
    {
        $title = 'Kedim ve ben '.$token[0];
        $this->lp()->submit($this->accountId('ogretmen1'), $this->body(['title' => $title]));
        $e = DB::table('little_pen_entries as e')->join('works as w', 'w.id', '=', 'e.work_id')->where('w.title', $title)->first(['e.*']);
        DB::table('little_pen_entries')->where('id', $e->id)->update(['guardian_token_hash' => Secrets::sha256($token)]);

        return $e;
    }

    public function test_kucuk_kalemler_ogretmen_gonderir_veli_adresin_sahibi_yetiskin_hesapla_onaylar(): void
    {
        $lp = $this->lp();
        // Doğrulanmamış öğretmen ve 18 altı gönderemez; kendi adresine onay isteyemez
        $this->assertSame('teacher_unverified', $this->code(fn () => $lp->submit($this->accountId('ogretmen2'), $this->body())));
        $this->assertSame('forbidden', $this->code(fn () => $lp->submit($this->account('lp-cocuk', '2012-01-01'), $this->body())));
        $own = DB::table('accounts')->where('id', $this->accountId('ogretmen1'))->value('email');
        $this->assertSame('validation', $this->code(fn () => $lp->submit($this->accountId('ogretmen1'), $this->body(['guardianContact' => $own]))));
        $this->assertSame('validation', $this->code(fn () => $lp->submit($this->accountId('ogretmen1'), $this->body(['ownWork' => false]))));

        $token = str_repeat('a', 32);
        $e = $this->teacherEntry($token);
        $this->assertSame('pending', $e->guardian_status);
        $this->assertStringNotContainsString('veli-sinama', (string) $e->guardian_contact_enc);
        $page = $lp->consentPage($token, null);
        $this->assertSame('minik', $page['childPenName']);
        $this->assertFalse($page['canWithdraw']);
        // Gönderen onaylayamaz; adresin sahibi olmayan yetişkin de onaylayamaz
        $this->assertSame('forbidden', $this->code(fn () => $lp->decide($token, true, $this->accountId('ogretmen1'))));
        $this->assertSame('guardian_account_needed', $this->code(fn () => $lp->decide($token, true, $this->account('lp-yabanci'))));
        $this->assertSame('guardian_account_needed', $this->code(fn () => $lp->decide($token, true, null)));
        $veli = $this->account('lp-veli');
        DB::table('accounts')->where('id', $veli)->update(['email' => 'veli-sinama@ornek.qlm']);
        $lp->decide($token, true, $veli);
        $this->assertSame('approved', DB::table('little_pen_entries')->where('id', $e->id)->value('guardian_status'));
        $sub = DB::table('submissions as s')->join('work_parts as p', 'p.id', '=', 's.part_id')->where('p.work_id', $e->work_id)->first(['s.required_specialty', 's.status']);
        $this->assertSame('pedagogy', $sub->required_specialty);
        $this->assertSame('already_answered', $this->code(fn () => $lp->decide($token, false, null)));
        // Onayı veren veli sayfadan eseri kaldırabilir; başkası kaldıramaz
        $this->assertTrue($lp->consentPage($token, $veli)['canWithdraw']);
        $this->assertSame('not_found', $this->code(fn () => $lp->withdraw($this->account('lp-baska'), $e->work_id)));
        $lp->withdraw($veli, $e->work_id);
        $this->assertSame('withdrawn', DB::table('works')->where('id', $e->work_id)->value('status'));
        $this->assertSame('cancelled', DB::table('submissions as s')->join('work_parts as p', 'p.id', '=', 's.part_id')->where('p.work_id', $e->work_id)->value('s.status'));
        $this->assertSame('already_gone', $this->code(fn () => $lp->withdraw($veli, $e->work_id)));
    }

    public function test_kucuk_kalemler_veli_reddedince_eser_denetime_girmez_bilinmeyen_belirtec_404(): void
    {
        $lp = $this->lp();
        $token = str_repeat('b', 32);
        $e = $this->teacherEntry($token);
        $lp->decide($token, false, null);
        $this->assertSame('rejected', DB::table('little_pen_entries')->where('id', $e->id)->value('guardian_status'));
        $this->assertSame(0, DB::table('submissions as s')->join('work_parts as p', 'p.id', '=', 's.part_id')->where('p.work_id', $e->work_id)->count());
        // Retten sonra belirteç silinir: bağlantı artık açılmaz
        $this->assertSame('not_found', $this->code(fn () => $lp->consentPage($token, null)));
        $this->assertSame('not_found', $this->code(fn () => $lp->consentPage(str_repeat('c', 32), null)));
    }

    public function test_veli_kendi_cocugu_icin_gonderince_eser_hemen_denetime_girer_bag_yoksa_gonderemez(): void
    {
        $lp = $this->lp();
        $this->assertSame('guardian_unverified', $this->code(fn () => $lp->submit($this->account('lp-bagsiz'), $this->body(['as' => 'guardian']))));
        $lp->submit($this->accountId('ayse'), $this->body(['as' => 'guardian', 'guardianContact' => null, 'title' => 'Defne yazdı']));
        $w = DB::table('works')->where('title', 'Defne yazdı')->first(['id', 'section', 'is_noncompeting']);
        $this->assertSame('little_pens', $w->section);
        $this->assertSame(1, DB::table('submissions as s')->join('work_parts as p', 'p.id', '=', 's.part_id')->where('p.work_id', $w->id)->count());
        // 13 yaşındaki çocuk Küçük Kalemler'e girmez (hesap açabilir)
        $this->assertSame('validation', $this->code(fn () => $lp->submit($this->accountId('ayse'), $this->body(['as' => 'guardian', 'childAge' => '13']))));
    }

    public function test_veli_dondurmasi_bag_basinadir_baskasinin_cocugu_404(): void
    {
        $c = app(ChildService::class);
        $ayse = $this->accountId('ayse');
        $link = DB::table('guardian_links')->where('guardian_account_id', $ayse)->where('status', 'approved')->first(['id', 'child_account_id']);
        $this->assertSame('not_found', $this->code(fn () => $c->page($this->accountId('can'), $link->id)));
        $this->assertSame('not_found', $this->code(fn () => $c->freeze($this->accountId('can'), $link->id, true)));
        $page = $c->page($ayse, $link->id);
        $this->assertArrayNotHasKey('realName', $page);
        $c->freeze($ayse, $link->id, true);
        $this->assertSame('suspended', DB::table('accounts')->where('id', $link->child_account_id)->value('status'));
        $c->freeze($ayse, $link->id, false);
        $this->assertSame('active', DB::table('accounts')->where('id', $link->child_account_id)->value('status'));
    }

    public function test_ogretmen_basvurusu_yetiskin_ister_bekleyen_varken_ikincisi_olmaz(): void
    {
        $t = app(TeacherService::class);
        $b = ['institutionId' => 'new', 'newName' => 'Sınama Ortaokulu', 'newCity' => 'Konya', 'position' => 'Türkçe öğretmeni',
            'evidenceKind' => 'email', 'evidence' => 'ad@okul.k12.tr'];
        $this->assertSame('forbidden', $this->code(fn () => $t->apply($this->account('ogr-cocuk', '2011-01-01'), $b)));
        $adult = $this->account('ogr-aday');
        $this->assertSame('validation', $this->code(fn () => $t->apply($adult, [...$b, 'evidence' => 'adres-degil'])));
        $t->apply($adult, $b);
        $this->assertSame('pending', $t->page($adult)['membership']['status']);
        $this->assertSame('pending', $this->code(fn () => $t->apply($adult, $b)));
        $this->assertNull(DB::table('institutions')->where('name', 'Sınama Ortaokulu')->value('verified_at'));
    }
}
