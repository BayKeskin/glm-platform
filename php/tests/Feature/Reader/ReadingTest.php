<?php

namespace Tests\Feature\Reader;

use App\Modules\Reader\DiscoveryService;
use App\Modules\Reader\HomeService;
use App\Modules\Reader\ReaderBase;
use App\Modules\Reader\WorkService;
use App\Support\Clock;
use App\Support\Secrets;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** O-02…O-06: okur görünümü dışına çıkılmaz, yaş kısıtı adresle aşılamaz. */
class ReadingTest extends TestCase
{
    private function aWork(): object
    {
        return DB::table('reader_parts')->where('level_code', 'high')->orderBy('work_id')->first(['work_id', 'part_no']);
    }

    public function test_ekranlar_acilir(): void
    {
        $w = $this->aWork();
        $this->get(href('O-02'))->assertOk()->assertSee('Emanet');
        $this->get(href('O-03', ['corner' => 'tefrika']))->assertOk();
        $this->get(href('O-03', ['corner' => 'tefrika'], ['sort' => 'today']))->assertOk();
        $this->get(href('O-03', ['corner' => 'yok']))->assertNotFound();
        $this->get(href('O-03', ['corner' => 'siir']))->assertOk()->assertSee('Henüz yayınlamaya uygun veya onaylanmış bir eser bulunmamaktadır.')->assertSee('İlk yazan sen ol')->assertSee('q-empty-icon', false);
        $this->get(href('O-04', ['date' => '2027-03-12']))->assertOk()->assertSee('Saatçinin Çırağı');
        $this->get(href('O-04', ['date' => '2027-02-30']))->assertNotFound();
        $this->get(href('O-05', ['workId' => $w->work_id]))->assertOk();
        $this->get(href('O-06', ['workId' => $w->work_id, 'partNo' => $w->part_no]))->assertOk()->assertSee('rd-shell', false)
            ->assertDontSee('hdr-pop', false);
        $this->get(href('O-05', ['workId' => 'bozuk']))->assertNotFound();
        $this->get(href('O-06', ['workId' => $w->work_id, 'partNo' => 9999]))->assertNotFound();
    }

    public function test_menu_akordiyon_tek_grup_acik_kosheler_ile_baslar(): void
    {
        $html = $this->get(href('O-01'))->assertOk()->getContent();
        $this->assertGreaterThanOrEqual(4, substr_count($html, 'name="hdr-menu"'));
        $this->assertSame(1, preg_match_all('/<details class="hdr-acc" name="hdr-menu"\s+open\s*>/', $html));
        $this->assertMatchesRegularExpression('/name="hdr-menu"\s+open\s*>\s*<summary class="hdr-acc-head">'.preg_quote(t('ui.groupCorners'), '/').'</', $html);
    }

    public function test_yayimlanmamis_bolum_okunamaz(): void
    {
        $draft = DB::table('work_parts')->where('status', '!=', 'published')->first(['work_id', 'part_no']);
        $this->assertNotNull($draft);
        $this->get(href('O-06', ['workId' => $draft->work_id, 'partNo' => $draft->part_no]))->assertNotFound();
    }

    public function test_yetiskin_duzeyi_cocuga_ve_misafire_adresle_acilmaz(): void
    {
        $adult = DB::table('reader_parts')->where('level_code', 'adult')->first(['work_id']);
        if ($adult) {
            $minor = DB::table('accounts')->join('profiles', 'profiles.account_id', '=', 'accounts.id')
                ->where('accounts.birth_date', '>', Clock::now()->modify('-18 years')->format('Y-m-d'))->where('accounts.status', 'active')->value('pen_name');
            if ($minor) {
                $this->as($minor)->get(href('O-05', ['workId' => $adult->work_id]))->assertNotFound();
            }
        }
        $kid = app(ReaderBase::class);
        $this->assertTrue($kid->canSeeLevel('high', null));
    }

    public function test_liste_istenen_gun_yoksa_onceki_gun(): void
    {
        $p = app(DiscoveryService::class)->list('2027-12-31', ['corner' => 'tefrika', 'level' => 'high', 'section' => 'everyone', 'kind' => 'top10'], null);
        $this->assertNotNull($p['date']);
        $this->assertLessThan('2027-12-31', $p['date']);
        $this->assertCount(10, $p['entries']);
        $this->assertSame(100, array_sum(array_intersect_key($p['formula'], array_flip(['verifiedReads', 'votes', 'continuation', 'consistency']))));
    }

    public function test_eser_sayfasi_devam_bolumu_okunan_bolumden_sonraki(): void
    {
        $w = DB::table('reader_parts')->select('work_id')->groupBy('work_id')->havingRaw('COUNT(*) >= 3')->value('work_id');
        $first = DB::table('reader_parts')->where('work_id', $w)->orderBy('part_no')->first(['part_id', 'part_no']);
        $serpil = $this->accountId('serpil');
        DB::table('reading_progress')->where('account_id', $serpil)->whereIn('part_id', DB::table('reader_parts')->where('work_id', $w)->select('part_id'))->delete();
        DB::table('reading_progress')->insert(['account_id' => $serpil, 'part_id' => $first->part_id, 'verified_read' => true]);
        $page = app(WorkService::class)->work($w, $serpil);
        $this->assertSame((int) $first->part_no + 1, $page['continuePartNo']);
        $this->assertTrue($page['parts'][0]['read']);
    }

    public function test_misafir_yetiskin_duzeyini_adresle_de_acamaz(): void
    {
        $this->get(href('O-01', [], ['level' => 'adult']))->assertNotFound();
        $this->get(href('O-03', ['corner' => 'tefrika'], ['level' => 'adult']))->assertNotFound();
        $this->get(href('O-04', ['date' => '2027-03-12'], ['level' => 'adult']))->assertNotFound();
    }

    public function test_duzeyi_yetiskine_cikan_eser_lise_sayisinda_koste_ve_listede_gorunmez(): void
    {
        $q = ['corner' => 'tefrika', 'level' => 'high', 'section' => 'everyone'];
        $before = app(HomeService::class)->issue($q, null);
        $target = $before['top10'][0]['workId'];
        $w = DB::table('works')->where('id', $target)->first(['level_code', 'category_id']);
        $src = (array) DB::table('categories')->where('id', $w->category_id)->first();
        $adultCat = Secrets::uuid();
        DB::table('categories')->insert([...$src, 'id' => $adultCat, 'level_code' => 'adult']);
        DB::table('works')->where('id', $target)->update(['level_code' => 'adult', 'category_id' => $adultCat]);

        $issue = app(HomeService::class)->issue($q, null);
        $shown = [...array_column($issue['top10'], 'workId'), $issue['cover']['workId'] ?? null,
            ...array_map(fn ($c) => $c['work']['workId'] ?? null, $issue['columns'])];
        $this->assertNotContains($target, $shown);
        $corner = app(DiscoveryService::class)->corner('tefrika', ['level' => 'high', 'section' => 'everyone', 'sort' => 'newest'], null);
        $this->assertNotContains($target, array_column($corner['cards'], 'workId'));
        $list = app(DiscoveryService::class)->list($before['masthead']['date'], [...$q, 'kind' => 'top10'], null);
        $this->assertNotContains($target, array_column($list['entries'], 'workId'));
    }

    public function test_bolum_okuma_komsu_bolumler_ve_ayet_blogu(): void
    {
        $work = DB::table('reader_parts')->where('work_title', 'Tuz Kokusu')->value('work_id');
        $p = app(WorkService::class)->part($work, 1, null);
        $this->assertNull($p['previousPartNo']);
        $this->assertSame(2, $p['nextPartNo']);
        $types = array_column($p['body']['content'], 'type');
        $this->assertContains('scripture', $types);
        $this->assertContains('verse', $types);
        $last = app(WorkService::class)->part($work, 12, null);
        $this->assertNull($last['nextPartNo']);
        $this->assertSame(11, $last['previousPartNo']);
        $this->get(href('O-06', ['workId' => $work, 'partNo' => 1]))->assertOk()->assertSee('q-scripture', false);
    }
}
