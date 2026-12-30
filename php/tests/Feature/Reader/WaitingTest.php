<?php

namespace Tests\Feature\Reader;

use App\Modules\Identity\IdentityService;
use App\Modules\Waiting\WaitingService;
use App\Support\Clock;
use App\Support\Msg;
use App\Support\Secrets;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Tests\Feature\Board\BoardCase;

/** O-01 "Seni bekleyenler": her görev yalnızca kendi yapabileceği işi görür, her satır açılan bir ekrana gider. */
class WaitingTest extends BoardCase
{
    /** @return array<string, array> satırlar, türe göre */
    private function rows(string $account): array
    {
        return collect(app(WaitingService::class)->of(app(IdentityService::class)->viewer($account)))->keyBy('kind')->all();
    }

    private function pen(string $account): string
    {
        return (string) DB::table('profiles')->where('account_id', $account)->value('pen_name');
    }

    public function test_misafire_ve_isi_olmayan_okura_panel_gorunmez(): void
    {
        $this->get('/')->assertOk()->assertDontSee('Seni bekleyenler');
        $this->as($this->pen($this->account('bk-okur')))->get('/')->assertOk()->assertDontSee('Seni bekleyenler');
    }

    public function test_her_satirin_metni_vardir_ve_baglantisi_o_kisiye_acilir(): void
    {
        Exceptions::fake();
        // Süperadmin ve tohumdaki bütün görevliler; örnek veride her birine iş düşer.
        $super = $this->account('bk-super');
        $this->role($super, 'superadmin');
        $kinds = [];
        $staff = DB::table('staff_roles')->whereNull('revoked_at')->distinct()->pluck('account_id')->all();
        foreach ($staff as $a) {
            foreach ($this->rows($a) as $r) {
                $kinds[$r['kind']] = true;
                $this->as($this->pen($a))->get($r['href'])->assertOk();
            }
        }
        Exceptions::assertNothingReported();
        $this->assertGreaterThan(8, count($kinds));

        preg_match_all("/(?:add|bySeason)\\('(\\w+)'/", (string) file_get_contents(app_path('Modules/Waiting/WaitingService.php')), $m);
        $actions = (new \ReflectionClassConstant(WaitingService::class, 'ACTIONS'))->getValue();
        $this->assertSame([], array_diff(array_keys($actions), $m[1]));
        foreach (array_unique($m[1]) as $kind) {
            $this->assertTrue(Msg::has('home.waiting.'.$kind), $kind);
            $this->assertTrue(Msg::has('home.waiting.do_'.($actions[$kind] ?? 'review')), $kind);
        }
    }

    public function test_kurul_dosyasi_oy_verene_kadar_uyeye_gorunur_superadmine_ve_yazara_gorunmez(): void
    {
        $author = $this->account('bk-yazar');
        $opener = $this->account('bk-acan');
        [$a, $b, $super] = [$this->account('bk-kurul'), $this->account('bk-kurul'), $this->account('bk-super')];
        $this->role($a, 'board_member');
        $this->role($b, 'board_member');
        $this->role($super, 'superadmin');
        DB::table('board_cases')->where('status', 'open')->update(['status' => 'decided', 'outcome' => 'keep', 'decided_at' => Clock::db()]);
        $case = $this->openCase($this->submission($author)['id'], $opener, 'borderline', true);

        $row = $this->rows($a)['board_vote'];
        $this->assertSame([1, href('Y-05', ['caseId' => $case]), true], [$row['count'], $row['href'], $row['urgent']]);
        $this->assertArrayNotHasKey('board_vote', $this->rows($super));
        $this->assertArrayNotHasKey('board_vote', $this->rows($author));

        $this->vote($a, $case, 'publish', 'Yayımlanabilir, sınırda değil.');
        $this->assertArrayNotHasKey('board_vote', $this->rows($a));
        $this->assertArrayNotHasKey('board_finalize', $this->rows($a));
        $this->vote($b, $case, 'publish', 'Aynı görüşteyim, yayımlanabilir.');
        $this->assertSame(1, $this->rows($a)['board_finalize']['count']);
    }

    public function test_superadmin_kapsamindaki_isleri_gorur_editorluk_ve_hakemlik_isini_gormez(): void
    {
        $super = $this->account('bk-super');
        $this->role($super, 'superadmin');
        $rows = $this->rows($super);
        $this->assertSame('superadmin', $rows['data_request']['role']);
        $this->assertArrayHasKey('safeguarding_new', $rows);
        foreach (['review_queue', 'review_mine', 'guide', 'second_review', 'comments_queue', 'judge_sign', 'judge_score', 'board_vote'] as $k) {
            $this->assertArrayNotHasKey($k, $rows);
        }
    }

    public function test_askidaki_ya_da_gorevi_biten_hesap_gorev_satiri_gormez(): void
    {
        $a = $this->account('bk-koruma');
        $this->role($a, 'safeguarding_officer');
        $this->assertArrayHasKey('safeguarding_new', $this->rows($a));
        DB::table('staff_roles')->where('account_id', $a)->update(['valid_until' => Clock::db(Clock::now()->modify('-1 day'))]);
        $this->assertSame([], $this->rows($a));
        DB::table('staff_roles')->where('account_id', $a)->update(['valid_until' => null]);
        DB::table('accounts')->where('id', $a)->update(['status' => 'suspended']);
        $this->assertSame([], $this->rows($a));
    }

    public function test_baska_sorumlunun_koruma_vakasi_sayilmaz_ayrinti_yazilmaz(): void
    {
        [$a, $b, $child] = [$this->account('bk-koruma'), $this->account('bk-koruma'), $this->account('bk-cocuk', '2012-01-01')];
        $this->role($a, 'safeguarding_officer');
        $this->role($b, 'safeguarding_officer');
        DB::table('safeguarding_cases')->where('status', '!=', 'closed')->update(['assigned_to' => $b, 'status' => 'in_progress']);
        DB::table('safeguarding_cases')->insert(['id' => Secrets::uuid(), 'subject_account_id' => $child, 'source' => 'moderator', 'concern' => 'bullying',
            'severity' => 'urgent', 'opened_at' => Clock::db()]);
        $rows = $this->rows($a);
        $this->assertSame([1, true], [$rows['safeguarding_new']['count'], $rows['safeguarding_new']['urgent']]);
        $this->assertArrayNotHasKey('safeguarding_mine', $rows);
        $this->as($this->pen($a))->get('/')->assertOk()->assertSee('1 koruma vakası üstlenilmeyi bekliyor')->assertDontSee($this->pen($child));
    }

    public function test_yazar_duzeltme_istegini_ve_yanitsiz_yorumu_gorur_yanitlayinca_satir_kalkar(): void
    {
        [$author, $reader] = [$this->account('bk-yazar'), $this->account('bk-okur')];
        $fix = $this->submission($author, ['title' => 'Düzeltilecek Eser', 'status' => 'decided', 'partStatus' => 'changes_requested']);
        $pub = $this->publishedPart($author, ['title' => 'Yorumlu Eser']);
        $c = $this->commentOn($pub['partId'], $reader, 'pending');
        $this->assertArrayNotHasKey('comments_reply', $this->rows($author));
        DB::table('comments')->where('id', $c)->update(['status' => 'published']);

        $rows = $this->rows($author);
        $this->assertSame(href('S-06', ['workId' => $fix['workId'], 'partNo' => 1]), $rows['changes_requested']['href']);
        $this->assertSame(1, $rows['comments_reply']['count']);
        $this->as($this->pen($author))->get('/')->assertOk()->assertSee('“Düzeltilecek Eser” 1. bölüm için editör düzeltme istedi')
            ->assertSee(href('S-10', [], ['workId' => $pub['workId']]), false);
        $this->as($this->pen($author))->get($rows['comments_reply']['href'])->assertOk();
        $this->assertArrayNotHasKey('changes_requested', $this->rows($reader));

        $this->commentOn($pub['partId'], $author, 'pending', ['parent' => $c, 'body' => 'Teşekkür ederim.']);
        $this->assertArrayNotHasKey('comments_reply', $this->rows($author));
    }

    public function test_sonuc_onayi_iki_ayri_kisiden_beklenir(): void
    {
        [$coord, $data] = [$this->account('bk-koord'), $this->account('bk-veri')];
        $this->role($coord, 'coordinator');
        $this->role($data, 'data_officer');
        DB::table('category_results')->delete();
        DB::table('category_results')->insert(['category_id' => $this->categoryId, 'season_id' => $this->seasonId]);
        $this->assertArrayHasKey('results_coordinator', $this->rows($coord));
        $this->assertArrayHasKey('results_data', $this->rows($data));
        $this->assertArrayNotHasKey('results_data', $this->rows($coord));

        // Koordinatör aynı zamanda veri sorumlusuysa kendi onayından sonra ikinci onay ondan istenmez.
        $this->role($coord, 'data_officer');
        DB::table('category_results')->update(['coordinator_approved_by' => $coord, 'coordinator_approved_at' => Clock::db()]);
        $rows = $this->rows($coord);
        $this->assertArrayNotHasKey('results_coordinator', $rows);
        $this->assertArrayNotHasKey('results_data', $rows);
        $this->assertArrayHasKey('results_data', $this->rows($data));
        DB::table('category_results')->update(['data_approved_by' => $data, 'data_approved_at' => Clock::db()]);
        $this->assertArrayHasKey('results_announce', $this->rows($coord));
        $this->as($this->pen($coord))->get($this->rows($coord)['results_announce']['href'])->assertOk();
    }

    public function test_editor_yetersizken_bekleyen_eser_talebi_koordinatore_davet_gelince_yazara_gorunur(): void
    {
        [$coord, $author] = [$this->account('bk-koord'), $this->account('bk-yazar')];
        $this->role($coord, 'coordinator');
        DB::table('work_start_requests')->delete();
        $id = Secrets::uuid();
        DB::table('work_start_requests')->insert(['id' => $id, 'account_id' => $author, 'language_code' => 'tr', 'payload' => json_encode(['title' => 'Bekleyen Eser'])]);
        $this->assertArrayNotHasKey('low_editors', $this->rows($coord));
        DB::table('staff_roles')->where('role', 'editor')->update(['revoked_at' => Clock::db()]);
        $this->assertSame([1, href('K-21')], [$this->rows($coord)['low_editors']['count'], $this->rows($coord)['low_editors']['href']]);
        $this->assertArrayNotHasKey('work_start', $this->rows($author));
        DB::table('work_start_requests')->update(['status' => 'invited', 'invited_at' => Clock::db()]);
        $this->assertSame(href('S-02', [], ['talep' => $id]), $this->rows($author)['work_start']['href']);
    }
}
