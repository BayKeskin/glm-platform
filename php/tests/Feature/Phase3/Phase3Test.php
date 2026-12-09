<?php

namespace Tests\Feature\Phase3;

use App\Modules\Judging\AwardsService;
use App\Modules\Reader\Phase3ReaderService;
use App\Modules\Reader\ReaderBase;
use App\Modules\Review\CritiqueReviewService;
use App\Modules\Works\ContributorsService;
use App\Modules\Works\CritiqueService;
use App\Modules\Works\MediaService;
use App\Modules\Works\TranslationService;
use App\Modules\Works\WorksBase;
use App\Support\Clock;
use App\Support\Secrets;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Admin\AdminCase;

/** Faz 3 servisleri (phase3.test.ts, coauthor.test.ts): ortak eser, çeviri, eleştiri, medya. */
class Phase3Test extends AdminCase
{
    private function work(string $author, array $o = []): string
    {
        $id = Secrets::uuid();
        DB::table('works')->insert(['id' => $id, 'author_account_id' => $author, 'genre_code' => $o['genre'] ?? 'story',
            'level_code' => 'adult', 'section' => 'everyone', 'language_code' => 'tr', 'is_serial' => false,
            'title' => 'Sınama eseri '.substr($id, 0, 6), 'status' => $o['status'] ?? 'active', 'is_noncompeting' => ! isset($o['season']),
            'season_id' => $o['season'] ?? null, 'category_id' => $o['category'] ?? null,
            'completed_at' => ($o['status'] ?? '') === 'completed' ? Clock::db() : null]);

        return $id;
    }

    private function craft(string $a, string $craft, string $rank = 'producer'): void
    {
        DB::table('account_crafts')->insert(['account_id' => $a, 'craft_code' => $craft, 'rank' => $rank]);
    }

    private function adult(string $pen, string ...$crafts): string
    {
        $a = $this->account($pen);
        foreach ($crafts as $c) {
            $this->craft($a, $c);
        }

        return $a;
    }

    private function c(): ContributorsService
    {
        return app(ContributorsService::class);
    }

    private function invite(string $lead, string $w, string $who, int $bp, string $role = 'director'): string
    {
        return $this->code(fn () => $this->c()->invite($lead, $w, ['penName' => $this->pen($who), 'role' => $role, 'shareBp' => $bp, 'leadRole' => 'screenwriter']));
    }

    /** Yayın kararıyla yayımlanmış bir bölüm (değişmez kural 1: karar olmadan tetikleyici yayımlatmaz). */
    private function publishPart(string $w, string $author, int $no = 1): string
    {
        $part = Secrets::uuid();
        DB::table('work_parts')->insert(['id' => $part, 'work_id' => $w, 'part_no' => $no, 'status' => 'draft', 'is_final' => true]);
        $rev = Secrets::uuid();
        $text = 'Senaryonun metni, sahne sahne.';
        DB::table('part_revisions')->insert(['id' => $rev, 'part_id' => $part, 'revision_no' => 1, 'kind' => 'original',
            'body' => json_encode(['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]]]]),
            'body_text' => $text, 'word_count' => 400, 'content_hash' => "h-{$part}", 'created_by' => $author]);
        $sub = Secrets::uuid();
        $now = Clock::db();
        DB::table('submissions')->insert(['id' => $sub, 'part_id' => $part, 'revision_id' => $rev, 'kind' => 'new', 'status' => 'decided',
            'language_code' => 'tr', 'target_at' => $now, 'due_at' => $now, 'decided_at' => $now]);
        DB::table('review_decisions')->insert(['id' => Secrets::uuid(), 'submission_id' => $sub, 'decided_by' => $this->accountId('ahmet'),
            'decider_kind' => 'editor', 'outcome' => 'publish', 'read_seconds' => 100]);
        DB::table('work_parts')->where('id', $part)->update(['status' => 'published', 'published_revision_id' => $rev, 'published_at' => $now]);

        return $part;
    }

    // ------------------------------------------------------------------ ortak eser
    public function test_ortak_eser_davet_pay_ve_kabul_sorumlu_yazarin_payi_kalandir(): void
    {
        $lead = $this->adult('lead1', 'screenwriter');
        $dir = $this->adult('dir1', 'director');
        $w = $this->work($lead, ['genre' => 'short_film', 'status' => 'draft']);
        $this->assertSame('not_found', $this->code(fn () => $this->c()->invite($lead, $w, ['penName' => 'olmayan-rumuz', 'role' => 'director', 'shareBp' => 10, 'leadRole' => 'screenwriter'])));
        $this->assertSame('self', $this->code(fn () => $this->c()->invite($lead, $w, ['penName' => $this->pen($lead), 'role' => 'director', 'shareBp' => 10, 'leadRole' => 'screenwriter'])));
        $this->assertSame('lead_role', $this->code(fn () => $this->c()->invite($lead, $w, ['penName' => $this->pen($dir), 'role' => 'director', 'shareBp' => 10, 'leadRole' => null])));
        $this->assertSame('ok', $this->invite($lead, $w, $dir, 4000));
        $page = $this->c()->page($lead, $w);
        $this->assertSame(6000, collect($page['rows'])->firstWhere('isLead', true)['shareBp']);
        $this->assertFalse($page['ready']);
        // Başkasının eseri: 404; katkıcı görür ama sorumlu değildir
        $this->assertSame('not_found', $this->code(fn () => $this->c()->page($this->account('yabanci'), $w)));
        $this->assertFalse($this->c()->page($dir, $w)['isLead']);
        // Pay değişince kabul düşer; eski payla kabul reddedilir
        $this->assertSame('ok', $this->code(fn () => $this->c()->accept($dir, $w, 4000)));
        $this->c()->shares($lead, $w, [$lead => 7000, $dir => 3000]);
        $this->assertSame('invited', DB::table('work_contributors')->where('work_id', $w)->where('account_id', $dir)->value('status'));
        $this->assertSame('share_changed', $this->code(fn () => $this->c()->accept($dir, $w, 4000)));
        $this->assertSame('shares', $this->code(fn () => $this->c()->shares($lead, $w, [$lead => 5000, $dir => 4000])));
        $this->assertSame('shares', $this->code(fn () => $this->c()->shares($lead, $w, [$lead => 0, $dir => 10000])));
        $this->c()->accept($dir, $w, 3000);
        $this->assertTrue($this->c()->page($lead, $w)['ready']);
        $this->assertSame(['invitations' => [], 'works' => [['workId' => $w, 'workTitle' => DB::table('works')->where('id', $w)->value('title'),
            'role' => 'director', 'shareBp' => 3000, 'locked' => false]]], $this->c()->mine($dir));
        // Bildirimler: katkıcıya S-20, sorumlu yazara S-19
        $this->assertTrue(DB::table('notifications')->where('account_id', $dir)->where('kind', 'co_work')->exists());
        $this->assertTrue(DB::table('notifications')->where('account_id', $lead)->where('kind', 'co_work')->exists());
    }

    public function test_ortak_eser_yetiskin_dal_ve_uc_kisi_kurallari_veritabaninda(): void
    {
        $lead = $this->adult('lead2', 'screenwriter');
        $w = $this->work($lead, ['genre' => 'short_film', 'status' => 'draft']);
        $child = $this->account('cocuk2', '2012-01-01');
        $this->craft($child, 'director');
        $this->assertSame('not_adult', $this->invite($lead, $w, $child, 1000));
        $nocraft = $this->account('dalsiz2');
        $this->assertSame('no_craft', $this->invite($lead, $w, $nocraft, 1000));
        $this->assertSame('ok', $this->invite($lead, $w, $this->adult('d2a', 'director'), 1000));
        $this->assertSame('ok', $this->invite($lead, $w, $this->adult('d2b', 'director'), 1000));
        $this->assertSame('limit', $this->invite($lead, $w, $this->adult('d2c', 'director'), 1000));
        $this->assertFalse($this->c()->page($lead, $w)['canInvite']);
        // Çeviri eserinde ortak eser yok
        $orig = $this->work($lead);
        $tw = Secrets::uuid();
        DB::table('works')->insert(['id' => $tw, 'author_account_id' => $lead, 'translator_account_id' => $lead, 'original_work_id' => $orig,
            'genre_code' => 'story', 'level_code' => 'adult', 'section' => 'everyone', 'language_code' => 'en', 'is_serial' => false,
            'title' => 'Çeviri', 'is_noncompeting' => true, 'listed' => false]);
        $this->assertSame('work_kind', $this->code(fn () => $this->c()->invite($lead, $tw, ['penName' => $this->pen($this->adult('d2d', 'director')),
            'role' => 'director', 'shareBp' => 1000, 'leadRole' => 'writer'])));
    }

    public function test_ortak_eser_herkes_kabul_etmeden_gonderilemez_gonderimde_paylar_kilitlenir(): void
    {
        $lead = $this->adult('lead3', 'screenwriter');
        $dir = $this->adult('dir3', 'director');
        $w = $this->work($lead, ['genre' => 'short_film', 'status' => 'draft']);
        $this->invite($lead, $w, $dir, 5000);
        $gate = fn () => $this->code(fn () => DB::transaction(fn () => app(WorksBase::class)->assertContributorsReady($w, Clock::now())));
        $this->assertSame('contributors_pending', $gate());
        $this->c()->accept($dir, $w, 5000);
        $this->assertSame('ok', $gate());
        $this->assertTrue($this->c()->page($lead, $w)['locked']);
        $this->assertSame('ok', $gate());
        $extra = $this->adult('extra3', 'director');
        $this->assertSame('locked', $this->invite($lead, $w, $extra, 1000));
        $this->assertSame('locked', $this->code(fn () => $this->c()->leaveSelf($dir, $w)));
        $this->assertSame('locked', $this->code(fn () => $this->c()->shares($lead, $w, [$lead => 6000, $dir => 4000])));
        // Doğrudan SQL de aşamaz
        try {
            DB::transaction(fn () => DB::table('work_contributors')->where('work_id', $w)->where('account_id', $dir)->update(['share_bp' => 1]));
            $this->fail('kilit aşıldı');
        } catch (QueryException $e) {
            $this->assertStringContainsString('contributors_locked', $e->getMessage());
        }
        $view = DB::table('reader_work_contributors')->where('work_id', $w)->get(['pen_name', 'role_code', 'is_lead']);
        $this->assertCount(2, $view, 'kilitli ortak eserin katkıcıları rumuzla');
        $this->assertTrue($view->contains(fn ($v) => $v->is_lead && $v->role_code === 'screenwriter'));
        // Katkıcı eserin yazarı sayılır: kendi eserine oy veremez
        $this->assertTrue(app(ReaderBase::class)->isContributor($w, $dir));
        $this->assertFalse(app(ReaderBase::class)->isContributor($w, $extra));
    }

    public function test_ortak_eser_katilim_hakki_dolu_katkici_kabul_edemez_ayrilan_payi_geri_verir(): void
    {
        $season = DB::table('seasons')->orderByDesc('season_year')->value('id');
        $lead = $this->adult('lead4', 'screenwriter');
        $dir = $this->adult('dir4', 'director');
        $this->work($dir, ['genre' => 'short_film', 'season' => $season, 'status' => 'active']);
        $w = $this->work($lead, ['genre' => 'short_film', 'season' => $season, 'status' => 'draft']);
        $this->invite($lead, $w, $dir, 3000);
        $this->assertSame('participation', $this->code(fn () => $this->c()->accept($dir, $w, 3000)));
        $free = $this->adult('free4', 'director');
        $this->invite($lead, $w, $free, 2500);
        $this->c()->accept($free, $w, 2500);
        $this->c()->leaveSelf($free, $w);
        $this->c()->decline($dir, $w);
        $this->assertSame(10000, collect($this->c()->page($lead, $w)['rows'])->firstWhere('isLead', true)['shareBp']);
        $this->assertSame('not_found', $this->code(fn () => $this->c()->decline($dir, $w)));
        $this->assertTrue(DB::table('notifications')->where('account_id', $lead)->where('kind', 'co_work')->whereRaw("JSON_EXTRACT(payload, '$.event') = 'left'")->exists());
    }

    public function test_ortak_eser_odul_alicilari_paya_gore_acilir_koordinator_kilitli_payi_duzeltir(): void
    {
        $cat = DB::table('categories')->first(['id', 'season_id']);
        $lead = $this->adult('lead5', 'screenwriter');
        $dir = $this->adult('dir5', 'director');
        $w = $this->work($lead, ['genre' => 'short_film', 'status' => 'draft']);
        $this->invite($lead, $w, $dir, 3000);
        $this->c()->accept($dir, $w, 3000);
        DB::transaction(fn () => app(WorksBase::class)->assertContributorsReady($w, Clock::now()));
        $award = Secrets::uuid();
        DB::table('awards')->insert(['id' => $award, 'season_id' => $cat->season_id, 'category_id' => $cat->id, 'kind' => 'readers_choice', 'work_id' => $w]);
        $recs = DB::table('award_recipients')->where('award_id', $award)->pluck('share_bp', 'account_id')->all();
        $this->assertEquals([$dir => 3000, $lead => 7000], $recs);
        $solo = $this->work($lead);
        $a2 = Secrets::uuid();
        DB::table('awards')->insert(['id' => $a2, 'season_id' => $cat->season_id, 'category_id' => $cat->id, 'kind' => 'first', 'work_id' => $solo]);
        $this->assertEquals([$lead => 10000], DB::table('award_recipients')->where('award_id', $a2)->pluck('share_bp', 'account_id')->all());
        // Koordinatör gerekçeyle düzeltir; denetim kaydı ve alıcı payları
        $coord = $this->accountId('serpil');
        $aw = app(AwardsService::class);
        $this->assertSame('shares', $this->code(fn () => $aw->adjustShares($coord, $w, [$lead => 5000, $dir => 4000], 'Kurul kararıyla düzeltme')));
        $aw->adjustShares($coord, $w, [$lead => 6000, $dir => 4000], 'Kurul kararıyla düzeltme');
        $this->assertEquals([$dir => 4000, $lead => 6000], DB::table('award_recipients')->where('award_id', $award)->pluck('share_bp', 'account_id')->all());
        $this->assertTrue(DB::table('audit_log')->where('action', 'work.contributor_shares')->where('subject_id', $w)->exists());
        $this->assertSame('forbidden', $this->code(fn () => $aw->adjustShares($this->accountId('ahmet'), $w, [$lead => 6000, $dir => 4000], 'Kurul kararıyla düzeltme')));
        // İşlemden sonra kilit yeniden etkin
        try {
            DB::transaction(fn () => DB::table('work_contributors')->where('work_id', $w)->where('account_id', $dir)->update(['share_bp' => 1]));
            $this->fail('kilit açık kaldı');
        } catch (QueryException $e) {
            $this->assertStringContainsString('contributors_locked', $e->getMessage());
        }
    }

    // ------------------------------------------------------------------ çeviri
    private function t(): TranslationService
    {
        return app(TranslationService::class);
    }

    private function claim(string $who, string $w, array $o = []): string
    {
        $id = null;
        $code = $this->code(function () use ($who, $w, $o, &$id) {
            $id = $this->t()->claim($who, ['workId' => $w, 'language' => 'en', 'machine' => false, 'title' => 'The Apprentice', ...$o]);
        });

        return $code === 'ok' ? $id : $code;
    }

    public function test_ceviri_izin_dil_ilk_ustlenen_ve_makine_izni(): void
    {
        $author = $this->account('ceviri-yazar');
        $orig = $this->work($author);
        $t1 = $this->adult('cev1', 'translator');
        $t2 = $this->adult('cev2', 'translator');
        $this->assertSame('translation_not_allowed', $this->claim($t1, $orig));
        $g = fn (array $l, bool $m = false) => $this->code(fn () => $this->t()->grant($author, $orig, ['languages' => $l, 'allowMachine' => $m]));
        $this->assertSame('language_closed', $g(['ar']));
        $this->assertSame('language_closed', $g(['tr']));
        $this->assertSame('not_found', $this->code(fn () => $this->t()->grant($t1, $orig, ['languages' => ['en'], 'allowMachine' => false])));
        $this->assertSame('ok', $g(['en']));
        $this->assertSame('no_translator_rank', $this->claim($this->account('basamaksiz'), $orig));
        $this->craft($author, 'translator');
        $this->assertSame('own_work', $this->claim($author, $orig));
        $this->assertSame('machine_not_allowed', $this->claim($t1, $orig, ['machine' => true]));
        $this->assertSame('translation_not_allowed', $this->claim($t1, $orig, ['language' => 'ar']));
        $tw = $this->claim($t1, $orig);
        $row = DB::table('works')->where('id', $tw)->first();
        $this->assertSame($orig, $row->original_work_id);
        $this->assertTrue((bool) $row->is_noncompeting);
        $this->assertFalse((bool) $row->listed);
        $this->assertSame('en', $row->language_code);
        $this->assertSame('already_claimed', $this->claim($t2, $orig));
        $page = $this->t()->page($author, $orig);
        $en = collect($page['owner']['rows'])->firstWhere('language', 'en');
        $this->assertSame('active', $en['status']);
        $this->assertNull($page['translator']);
        $this->assertSame('ok', $this->code(fn () => app(WorksBase::class)->assertTranslationOpen($row)));
        // Makine izni
        $g(['en'], true);
        $this->t()->release($t1, $en['claimId']);
        $mw = $this->claim($t2, $orig, ['machine' => true]);
        $this->assertTrue((bool) DB::table('works')->where('id', $mw)->value('is_machine_translation'));
        $g(['en'], false);
        $this->assertSame('translation_closed', $this->code(fn () => app(WorksBase::class)->assertTranslationOpen(DB::table('works')->where('id', $mw)->first())));
        // Çevirmen görünümü: kendi üstlenmeleri
        $this->assertNotEmpty($this->t()->page($t2, $orig)['translator']['mine']);
    }

    public function test_ceviri_suresi_dolan_ustlenme_duser_izin_geri_alinir(): void
    {
        $author = $this->account('ceviri-yazar2');
        $orig = $this->work($author);
        $t1 = $this->adult('cev3', 'translator');
        $t2 = $this->adult('cev4', 'translator');
        $this->t()->grant($author, $orig, ['languages' => ['en'], 'allowMachine' => false]);
        $a = $this->claim($t1, $orig);
        DB::table('translation_claims')->where('translation_work_id', $a)->update(['claimed_at' => Clock::db(Clock::now()->modify('-40 days'))]);
        $this->assertGreaterThanOrEqual(1, $this->t()->lapseDue());
        $this->assertSame('lapsed', DB::table('translation_claims')->where('translation_work_id', $a)->value('status'));
        $this->assertSame('withdrawn', DB::table('works')->where('id', $a)->value('status'));
        $this->assertTrue(DB::table('notifications')->where('account_id', $t1)->where('kind', 'translation')->exists());
        $b = $this->claim($t2, $orig, ['title' => 'Yeni çeviri']);
        $this->t()->revoke($author, $orig, 'keep');
        $this->assertSame('revoked', DB::table('translation_claims')->where('translation_work_id', $b)->value('status'));
        $this->assertSame('translation_not_allowed', $this->claim($t1, $orig, ['title' => 'Geri alındı']));
        $this->assertSame('not_granted', $this->code(fn () => $this->t()->revoke($author, $orig, 'keep')));
    }

    public function test_ceviri_cocuk_yazar_izin_veremez(): void
    {
        $child = $this->account('cocuk-yazar', '2012-05-01');
        $w = $this->work($child);
        $this->assertSame('adult_only', $this->code(fn () => $this->t()->grant($child, $w, ['languages' => ['en'], 'allowMachine' => false])));
    }

    // ------------------------------------------------------------------ eleştiri
    public function test_elestiri_gorevli_yazar_editor_yayimlar_yazar_bir_kez_yanitlar(): void
    {
        $critic = $this->account('elestirmen-s');
        $this->give($critic, 'critic');
        $author = $this->account('elestiri-yazar');
        $w = $this->work($author, ['status' => 'completed']);
        $own = $this->work($critic, ['status' => 'completed']);
        $svc = app(CritiqueService::class);
        $this->assertSame('forbidden', $this->code(fn () => $svc->desk($author)));
        $desk = $svc->desk($critic);
        $this->assertTrue(collect($desk['eligible'])->contains('workId', $w));
        $this->assertFalse(collect($desk['eligible'])->contains('workId', $own));
        $body = str_repeat('Eser üzerine gerekçeli bir değerlendirme. ', 5);
        $this->assertSame('not_eligible', $this->code(fn () => $svc->create($critic, ['workId' => $own, 'title' => 'Kendi', 'body' => $body])));
        $id = $svc->create($critic, ['workId' => $w, 'title' => 'Bir okuma', 'body' => $body]);
        $this->assertSame('not_eligible', $this->code(fn () => $svc->create($critic, ['workId' => $w, 'title' => 'İkinci', 'body' => $body])));
        $svc->submit($critic, $id);
        $this->assertSame('not_editable', $this->code(fn () => $svc->edit($critic, $id, 'Yeni', $body)));
        $rev = app(CritiqueReviewService::class);
        $this->assertSame('forbidden', $this->code(fn () => $rev->queue($critic)));
        $editor = $this->accountId('ahmet');
        $this->assertTrue(collect($rev->queue($editor)['items'])->contains('id', $id));
        $this->assertSame('validation', $this->code(fn () => $rev->decide($editor, $id, 'reject', null)));
        $rev->decide($editor, $id, 'reject', 'Gerekçeyi güçlendirin.');
        $svc->edit($critic, $id, 'Bir okuma', $body.' Ek.');
        $svc->submit($critic, $id);
        $rev->decide($editor, $id, 'publish', null);
        $this->assertSame('not_found', $this->code(fn () => $rev->decide($editor, $id, 'publish', null)));
        // Okur görünümü ve yanıt
        $items = DB::table('reader_critiques')->where('work_id', $w)->get();
        $this->assertCount(1, $items);
        $this->assertSame('not_found', $this->code(fn () => $svc->reply($critic, $id, 'Yanıt denemesi')));
        $svc->reply($author, $id, 'Teşekkürler, okudum.');
        $this->assertSame('already_replied', $this->code(fn () => $svc->reply($author, $id, 'İkinci yanıt')));
        $this->assertTrue(DB::table('notifications')->where('account_id', $critic)->where('kind', 'critique')->exists());
        $this->assertTrue(DB::table('notifications')->where('account_id', $author)->where('kind', 'critique')->exists());
        // Çıkar çatışması beyanı olan yazarın eseri listeden düşer
        $w2 = $this->work($author, ['status' => 'completed']);
        DB::table('conflict_declarations')->insert(['id' => Secrets::uuid(), 'declarer_account_id' => $critic, 'subject_account_id' => $author, 'reason' => 'friendship']);
        $this->assertFalse(collect($svc->desk($critic)['eligible'])->contains('workId', $w2));
    }

    public function test_elestiri_cocuk_yazar_ve_ilan_edilmemis_kategori(): void
    {
        $critic = $this->account('elestirmen-c');
        $this->give($critic, 'critic');
        $child = $this->account('cocuk-e', '2012-01-01');
        $cw = $this->work($child, ['status' => 'completed']);
        $svc = app(CritiqueService::class);
        $body = str_repeat('Gerekçeli değerlendirme metni. ', 6);
        $this->assertSame('not_eligible', $this->code(fn () => $svc->create($critic, ['workId' => $cw, 'title' => 'Çocuk', 'body' => $body])));
        $cat = DB::table('categories as c')->leftJoin('category_results as r', 'r.category_id', '=', 'c.id')->whereNull('r.announced_at')->value('c.id');
        if ($cat) {
            $adult = $this->account('kat-yazar');
            $w = $this->work($adult, ['status' => 'completed', 'category' => $cat, 'season' => DB::table('categories')->where('id', $cat)->value('season_id')]);
            $this->assertSame('not_eligible', $this->code(fn () => $svc->create($critic, ['workId' => $w, 'title' => 'Erken', 'body' => $body])));
        }
    }

    // ------------------------------------------------------------------ medya
    public function test_medya_baglanti_https_senaryodan_sonra_sure_siniri_ekleme_ve_kaldirma(): void
    {
        $author = $this->adult('film-yazar', 'director');
        $w = $this->work($author, ['genre' => 'short_film', 'status' => 'draft']);
        $svc = app(MediaService::class);
        $link = fn (array $o = []) => $this->code(fn () => $svc->link($author, ['workId' => $w, 'url' => 'https://video.example/v/1',
            'altText' => 'Kısa filmin tamamı', 'durationSeconds' => 120, 'thirdParty' => true, 'persons' => true, ...$o]));
        $this->assertSame('script_first', $link());
        $this->publishPart($w, $author);
        $this->assertSame('video_too_long', $link(['durationSeconds' => 900]));
        $this->assertSame('declarations', $link(['persons' => false]));
        $this->assertSame('ok', $link());
        $story = $this->work($author);
        $this->assertSame('media_not_allowed', $this->code(fn () => $svc->link($author, ['workId' => $story, 'url' => 'https://video.example/v/2',
            'altText' => 'Açıklama', 'durationSeconds' => null, 'thirdParty' => true, 'persons' => true])));
        $page = $svc->page($author);
        $this->assertCount(1, $page['items']);
        $this->assertFalse($page['uploadsOpen']);
        $id = $page['items'][0]['id'];
        // Yayımlanmış bölüme eklenmez; taslak bölüme eklenir, çıkarılır, kaldırılır
        $this->assertSame('not_editable', $this->code(fn () => $svc->attach($author, $id, $w, 1, null)));
        DB::table('work_parts')->insert(['id' => Secrets::uuid(), 'work_id' => $w, 'part_no' => 2, 'status' => 'draft']);
        $svc->attach($author, $id, $w, 2, 'Alt yazı');
        $this->assertCount(1, $svc->page($author)['items'][0]['attachedTo']);
        $this->assertSame('not_found', $this->code(fn () => $svc->attach($this->account('baskasi'), $id, $w, 2, null)));
        $svc->detach($author, $id, $w, 2);
        $svc->remove($author, $id);
        $this->assertSame('deleted', DB::table('media_assets')->where('id', $id)->value('status'));
        // Bağlantı dosya değildir; taranmamış dosya kimseye sunulmaz
        $this->assertSame('not_found', $this->code(fn () => $svc->file($author, $id)));
        $this->assertNull(MediaService::parseRules('bozuk'));
        $this->assertSame(600, MediaService::parseRules('{"video": {"mime": ["video/mp4"]}}')['video']['maxSeconds']);
    }

    public function test_okur_tarafi_yalniz_gorunumlerden_ceviri_elestiri_medya(): void
    {
        $r = app(Phase3ReaderService::class);
        $w = DB::table('reader_parts')->where('level_code', '<>', 'adult')->value('work_id');
        $this->assertIsArray($r->translations($w, null));
        $this->assertIsArray($r->critiques($w, null));
        $adult = DB::table('reader_parts')->where('level_code', 'adult')->value('work_id');
        if ($adult) {
            $this->assertSame('not_found', $this->code(fn () => $r->translations($adult, null)));
        }
        $this->assertSame('not_found', $this->code(fn () => $r->critiques(Secrets::uuid(), null)));
    }
}
