<?php

namespace Tests\Feature\Db;

use App\Modules\Works\WorkStatus;
use App\Support\Secrets;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Veritabanı kurallarının sınaması (packages/db/scripts/rules.test.mjs karşılığı). */
class RulesTest extends TestCase
{
    private function rejects(callable $fn, string $pattern): void
    {
        try {
            $fn();
        } catch (QueryException $e) {
            $this->assertMatchesRegularExpression($pattern, $e->getMessage());

            return;
        }
        $this->fail("Reddedilmesi beklenen deyim geçti: {$pattern}");
    }

    private function anyAccount(): string
    {
        return (string) DB::table('accounts')->orderBy('id')->value('id');
    }

    public function test_yayin_karari_olmayan_surum_yayimlanamaz(): void
    {
        $workId = DB::table('work_parts')->value('work_id');
        $id = Secrets::uuid();
        DB::table('work_parts')->insert(['id' => $id, 'work_id' => $workId, 'part_no' => 999, 'status' => 'draft']);
        $this->rejects(fn () => DB::table('work_parts')->where('id', $id)->update(['status' => 'published', 'published_revision_id' => null]), '/Yayın kararı olmayan/');
        $this->rejects(fn () => DB::table('work_parts')->insert(['id' => Secrets::uuid(), 'work_id' => $workId, 'part_no' => 998, 'status' => 'published']), '/Yayın kararı olmayan/');
    }

    public function test_surumler_degistirilemez(): void
    {
        $this->rejects(fn () => DB::update('UPDATE part_revisions SET word_count = 1'), '/değiştirilemez/');
    }

    public function test_kararlar_silinemez(): void
    {
        $this->rejects(fn () => DB::delete('DELETE FROM review_decisions'), '/değiştirilemez/');
        DB::table('audit_log')->insert(['action' => 'sinama', 'subject_type' => 'account']);
        $this->rejects(fn () => DB::delete('DELETE FROM audit_log'), '/değiştirilemez/');
        $this->rejects(fn () => DB::update("UPDATE audit_log SET reason = 'x'"), '/değiştirilemez/');
    }

    public function test_okur_gorunumunde_yalnizca_yayimlanmis_bolumler_var(): void
    {
        $n = DB::selectOne("SELECT COUNT(*) n FROM reader_parts rp JOIN work_parts p ON p.id = rp.part_id WHERE p.status <> 'published'")->n;
        $this->assertSame(0, (int) $n);
        $this->assertGreaterThan(0, DB::table('reader_parts')->count());
    }

    public function test_18_yas_altinda_gercek_ad_saklanmaz(): void
    {
        $id = Secrets::uuid();
        DB::table('accounts')->insert(['id' => $id, 'email' => 'kural-cocuk@sinama.qlm', 'birth_date' => gmdate('Y-m-d', strtotime('-15 years')),
            'region_code' => 'TR', 'ui_language' => 'tr', 'timezone' => 'Europe/Istanbul']);
        DB::table('profiles')->insert(['account_id' => $id, 'pen_name' => 'kural_cocuk', 'real_name' => 'Gerçek Ad', 'show_real_name' => true]);
        $p = DB::table('profiles')->where('account_id', $id)->first(['real_name', 'show_real_name']);
        $this->assertNull($p->real_name);
        $this->assertSame(0, (int) $p->show_real_name);
        DB::table('profiles')->where('account_id', $id)->update(['real_name' => 'Yine Ad']);
        $this->assertNull(DB::table('profiles')->where('account_id', $id)->value('real_name'));
        // Görünümde biyografi dönmez
        $this->assertSame(0, (int) DB::table('reader_profiles')->where('account_id', $id)->value('is_adult'));
    }

    public function test_kilitli_sezonun_kurallari_degistirilemez(): void
    {
        $s = DB::table('seasons')->orderBy('id')->first(['id', 'rules_locked_at']);
        if (! $s->rules_locked_at) {
            DB::table('seasons')->where('id', $s->id)->update(['rules_locked_at' => gmdate('Y-m-d H:i:s')]);
        }
        $this->rejects(fn () => DB::table('seasons')->where('id', $s->id)->update(['rules' => '{"weeklyBreak": 9}']), '/Kilitli sezonun kuralları/');
        $this->rejects(fn () => DB::table('seasons')->where('id', $s->id)->update(['rules_locked_at' => null]), '/Kilitli sezonun kuralları/');
    }

    public function test_kilitli_liste_formulu_degistirilemez_ve_silinemez(): void
    {
        $f = DB::table('ranking_formulas')->orderBy('id')->first(['id', 'locked_at']);
        if (! $f->locked_at) {
            DB::table('ranking_formulas')->where('id', $f->id)->update(['locked_at' => gmdate('Y-m-d H:i:s')]);
        }
        $this->rejects(fn () => DB::update('UPDATE ranking_formulas SET lookback_days = lookback_days + 1 WHERE id = ?', [$f->id]), '/Kilitli formül/');
        $this->rejects(fn () => DB::table('ranking_formulas')->where('id', $f->id)->delete(), '/Kilitli formül/');
    }

    public function test_yayimlanmis_hukuki_metin_degistirilemez(): void
    {
        if (! DB::table('legal_documents')->exists()) {
            $this->markTestSkipped('hukuki metin yok');
        }
        $this->rejects(fn () => DB::update("UPDATE legal_documents SET title = 'Başka'"), '/değiştirilemez/');
    }

    public function test_agir_yaptirim_kurul_karari_olmadan_yazilamaz(): void
    {
        $a = $this->anyAccount();
        $row = fn ($kind, $case = null) => ['id' => Secrets::uuid(), 'account_id' => $a, 'kind' => $kind, 'reason_code' => 'x',
            'note_to_account' => 'x', 'imposed_by' => $a, 'board_case_id' => $case];
        foreach (['disqualification', 'next_season_ban', 'award_revoked'] as $kind) {
            $this->rejects(fn () => DB::table('sanctions')->insert($row($kind)), '/kurul kararıyla/');
        }
        $case = Secrets::uuid();
        DB::table('board_cases')->insert(['id' => $case, 'subject_type' => 'account', 'subject_id' => $a, 'reason' => 'other', 'opened_by' => $a]);
        $this->rejects(fn () => DB::table('sanctions')->insert($row('disqualification', $case)), '/kurul kararıyla/');
        DB::table('board_cases')->where('id', $case)->update(['status' => 'decided']);
        DB::table('sanctions')->insert($row('disqualification', $case));
        $this->assertTrue(DB::table('sanctions')->where('board_case_id', $case)->exists());
    }

    public function test_koruma_vakasi_gerekce_ve_tur_olmadan_kapanamaz(): void
    {
        $id = Secrets::uuid();
        DB::table('safeguarding_cases')->insert(['id' => $id, 'subject_account_id' => $this->anyAccount(), 'source' => 'editor', 'concern' => 'other', 'severity' => 'low']);
        $this->rejects(fn () => DB::table('safeguarding_cases')->where('id', $id)->update(['status' => 'closed']), '/safeguarding_closed_has_reason/');
    }

    public function test_kilitli_hakem_puani_degistirilemez_kilit_acilinca_degisir(): void
    {
        $w = DB::selectOne("SELECT id, season_id, category_id FROM works w WHERE category_id IS NOT NULL AND NOT EXISTS
            (SELECT 1 FROM judging_rounds r WHERE r.category_id = w.category_id AND r.stage = 'preliminary') LIMIT 1");
        $j = $this->anyAccount();
        $round = Secrets::uuid();
        DB::table('judging_rounds')->insert(['id' => $round, 'season_id' => $w->season_id, 'category_id' => $w->category_id, 'stage' => 'preliminary', 'divergence_threshold' => 15]);
        DB::table('blind_codes')->insert(['work_id' => $w->id, 'blind_code' => 'ZZ-9999']);
        $id = Secrets::uuid();
        DB::table('judge_assignments')->insert(['id' => $id, 'round_id' => $round, 'judge_account_id' => $j, 'blind_code' => 'ZZ-9999']);
        DB::table('judge_scores')->insert(['assignment_id' => $id, 'theme_fit' => 80, 'accuracy' => 80, 'literary_value' => 80, 'originality' => 80,
            'reader_impact' => 80, 'weighted_total' => 80, 'rationale' => 'gerekçe', 'locked_at' => gmdate('Y-m-d H:i:s')]);
        $this->rejects(fn () => DB::table('judge_scores')->where('assignment_id', $id)->update(['theme_fit' => 90]), '/değiştirilemez/');
        $this->rejects(fn () => DB::table('judge_scores')->where('assignment_id', $id)->delete(), '/silinemez/');
        DB::table('judge_scores')->where('assignment_id', $id)->update(['accuracy_verdict' => 'dismissed']);
        DB::table('judge_scores')->where('assignment_id', $id)->update(['locked_at' => null]);
        DB::table('judge_scores')->where('assignment_id', $id)->update(['theme_fit' => 90, 'locked_at' => gmdate('Y-m-d H:i:s')]);
        $this->assertSame(90.0, (float) DB::table('judge_scores')->where('assignment_id', $id)->value('theme_fit'));
    }

    public function test_sonuc_onayini_ayni_kisi_iki_kez_veremez(): void
    {
        $c = DB::table('categories')->first(['id', 'season_id']);
        $a = $this->anyAccount();
        $this->rejects(fn () => DB::table('category_results')->insert(['category_id' => $c->id, 'season_id' => $c->season_id,
            'coordinator_approved_by' => $a, 'data_approved_by' => $a]), '/category_results_check/');
    }

    public function test_cocuk_atolyesi_kayitsiz_tamamlanamaz_kucuk_kalemler_okur_gorunumunde_yok(): void
    {
        $w = DB::table('workshops')->where('min_age', '<', 18)->where('status', 'scheduled')->value('id');
        $this->rejects(fn () => DB::table('workshops')->where('id', $w)->update(['status' => 'completed']), '/workshops_child_recording/');
        $this->assertSame(0, DB::table('reader_parts')->where('section', 'little_pens')->count());
        $this->assertGreaterThanOrEqual(1, DB::table('reader_little_pens')->count());
    }

    public function test_asil_eser_kaldirilinca_ceviri_kaldirilir_ustlenme_kapanir(): void
    {
        $o = DB::table('works')->whereNull('original_work_id')->where('status', 'active')->first();
        $t = DB::table('profiles')->where('pen_name', 'ceviri1')->value('account_id');
        $tw = Secrets::uuid();
        DB::table('works')->insert(['id' => $tw, 'author_account_id' => $t, 'translator_account_id' => $t, 'original_work_id' => $o->id,
            'genre_code' => $o->genre_code, 'level_code' => $o->level_code, 'section' => $o->section, 'language_code' => 'en',
            'is_serial' => false, 'title' => 'Sınama çevirisi', 'status' => 'active', 'is_noncompeting' => true, 'listed' => false]);
        DB::table('translation_claims')->insert(['id' => Secrets::uuid(), 'original_work_id' => $o->id, 'language_code' => 'en',
            'translator_account_id' => $t, 'translation_work_id' => $tw]);
        WorkStatus::set($o->id, 'removed');
        $this->assertSame('removed', DB::table('works')->where('id', $tw)->value('status'));
        $this->assertSame('revoked', DB::table('translation_claims')->where('translation_work_id', $tw)->value('status'));
    }

    public function test_ayni_eser_ve_dil_icin_tek_etkin_ustlenme(): void
    {
        $o = DB::table('works')->whereNull('original_work_id')->first();
        $t = DB::table('profiles')->where('pen_name', 'ceviri1')->value('account_id');
        $mk = function ($title) use ($o, $t) {
            $id = Secrets::uuid();
            DB::table('works')->insert(['id' => $id, 'author_account_id' => $t, 'translator_account_id' => $t, 'original_work_id' => $o->id,
                'genre_code' => $o->genre_code, 'level_code' => $o->level_code, 'section' => $o->section, 'language_code' => 'en',
                'is_serial' => false, 'title' => $title, 'is_noncompeting' => true, 'listed' => false]);

            return $id;
        };
        $claim = fn ($wid) => DB::table('translation_claims')->insert(['id' => Secrets::uuid(), 'original_work_id' => $o->id,
            'language_code' => 'en', 'translator_account_id' => $t, 'translation_work_id' => $wid]);
        $claim($mk('Birinci'));
        $this->rejects(fn () => $claim($mk('İkinci')), '/translation_claims_active_idx/');
    }

    public function test_editor_ile_hakem_ayni_sezonda_ayni_kisi_olamaz(): void
    {
        $editor = DB::table('staff_roles')->where('role', 'editor')->whereNull('revoked_at')->whereNotNull('season_id')->first();
        $this->rejects(fn () => DB::table('staff_roles')->insert(['id' => Secrets::uuid(), 'account_id' => $editor->account_id, 'role' => 'judge',
            'program_id' => $editor->program_id, 'season_id' => $editor->season_id]), '/editörü ile hakem/');
    }

    public function test_hesap_kendini_engelleyemez(): void
    {
        $a = $this->anyAccount();
        $this->rejects(fn () => DB::table('account_blocks')->insert(['blocker_account_id' => $a, 'blocked_account_id' => $a]), '/kendini engelleyemez/');
    }

    public function test_sezon_basina_katilim_hakki_benzersiz_dizinle_korunur(): void
    {
        $w = (array) DB::table('works')->whereNotNull('season_id')->whereNull('original_work_id')
            ->where('is_noncompeting', false)->where('status', 'active')->first();
        $this->assertSame(1, (int) DB::table('works')->where('id', $w['id'])->value('uq_works_participation_limit'));
        $copy = ['id' => Secrets::uuid(), 'status' => 'draft'] + $w;
        DB::table('works')->insert($copy);
        // Taslak hak saymaz; etkinleşince aynı türde ikinci eser reddedilir.
        $this->rejects(fn () => DB::table('works')->where('id', $copy['id'])->update(['status' => 'active']), '/Duplicate entry|works_participation_limit_idx/');
        // Yarışma dışı eser hak saymaz.
        DB::table('works')->where('id', $copy['id'])->update(['is_noncompeting' => true, 'status' => 'active']);
        $this->assertNull(DB::table('works')->where('id', $copy['id'])->value('uq_works_participation_limit'));
    }
}
