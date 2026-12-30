<?php

namespace Tests\Feature\Admin;

use App\Modules\Admin\DashboardService;
use App\Modules\Admin\LegalService;
use App\Modules\Admin\RolesService;
use App\Modules\Admin\RulesService;
use App\Modules\Admin\ScriptureService;
use App\Modules\Admin\SeasonService;
use App\Modules\Admin\ThemeService;
use App\Modules\Ranking\ListAuditService;
use App\Modules\Ranking\ListService;
use App\Support\Clock;
use App\Support\Gap;
use App\Support\Secrets;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/** Yönetim (Dilim 8) sınamaları: admin.test.ts'nin karşılığı. Sezon 2099 sınamanın içinde açılır. */
class AdminTest extends AdminCase
{
    private SeasonService $seasons;

    private ThemeService $themes;

    private RulesService $rules;

    private LegalService $legal;

    private ScriptureService $scripture;

    private RolesService $roles;

    private ListService $lists;

    private ListAuditService $audit;

    private DashboardService $dash;

    private string $coord;

    private string $coord2;

    private string $ustad;

    private string $officer;

    private string $legalOfficer;

    private string $theo;

    private string $theo2;

    private string $board3;

    private const RULES = ['weeklyBreak' => 1, 'maxMissedDays' => 3, 'minPartWords' => 5, 'childWeeklyParts' => 2, 'childUntilAge' => 14,
        'typoFixHours' => 24, 'reviewTargetHours' => 6, 'reviewDueHours' => 24, 'participationSerial' => 1, 'participationSingle' => 1,
        'consistencyBonusPct' => 5, 'judgeDivergence' => 15];

    private const FORMULA = ['wVerifiedReads' => 0.35, 'wVotes' => 0.35, 'wContinuation' => 0.2, 'wConsistency' => 0.1, 'lookbackDays' => 7, 'likeWeight' => 0.5];

    private const CAT = ['isOpen' => true, 'judgeWeight' => 0.5, 'readerWeight' => 0.5, 'minVotes' => 1, 'maxVotesPerReader' => null, 'publicRanking' => true];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['seasons' => SeasonService::class, 'themes' => ThemeService::class, 'rules' => RulesService::class, 'legal' => LegalService::class,
            'scripture' => ScriptureService::class, 'roles' => RolesService::class, 'lists' => ListService::class, 'audit' => ListAuditService::class,
            'dash' => DashboardService::class] as $k => $c) {
            $this->{$k} = app($c);
        }
        $this->coord = $this->account('y-koord');
        $this->coord2 = $this->account('y-koord2');
        $this->ustad = $this->account('y-ustad');
        $this->officer = $this->account('y-veri');
        $this->legalOfficer = $this->account('y-hukuk');
        $this->theo = $this->account('y-ilmi');
        $this->theo2 = $this->account('y-ilmi2');
        $this->give($this->coord, 'coordinator');
        $this->give($this->coord2, 'coordinator');
        $this->give($this->ustad, 'ustad');
        $this->give($this->officer, 'data_officer');
        $this->give($this->legalOfficer, 'legal_officer');
        $this->give($this->theo, 'board_member', ['theology']);
        $this->give($this->theo2, 'board_member', ['theology']);
        $this->give($this->board3 = $this->account('y-kurul3'), 'board_member');
        // Sürmekte olan örnek sezonlar "önceki sezon etkin" eksiği doğurur; sınama süresince arşive alınır.
        DB::table('seasons')->whereIn('season_year', [2026, 2027])->update(['status' => 'archived']);
    }

    private function dates(array $o = []): array
    {
        return array_map(fn ($v) => $v ? self::at($v) : null, [...['announceAt' => null, 'writingStartsAt' => '2099-02-01T00:00:00+03:00',
            'writingEndsAt' => '2099-04-30T23:59:59+03:00', 'completionEndsAt' => '2099-05-15T23:59:59+03:00',
            'readingEndsAt' => '2099-06-30T23:59:59+03:00', 'judgingEndsAt' => '2099-07-31T23:59:59+03:00', 'resultsAt' => '2099-08-15T12:00:00+03:00'], ...$o]);
    }

    private function season(): string
    {
        return $this->seasons->create($this->coord, ['year' => 2099, 'name' => ['tr' => 'Sınama 2099'], 'appealDays' => 7, 'dates' => $this->dates()]);
    }

    /** Üç kurul üyesi onaylar (uzmanlık alanı aranmaz). */
    private function approveTheme(string $id): void
    {
        foreach ([$this->theo, $this->theo2, $this->board3] as $b) {
            $this->themes->approve($b, $id, 'tr');
        }
    }

    public function test_tema_uc_kurul_uyesiyle_ya_da_tek_basina_superadminle_onaylanir(): void
    {
        $id = $this->season();
        $approved = fn () => DB::table('themes')->where('season_id', $id)->value('approved_at') !== null;
        $th = fn (string $me) => collect($this->themes->page($me, $id)['themes'])->firstWhere('language', 'tr');
        $write = function (string $body) use ($id) {
            $this->themes->save($this->coord, $id, 'tr', ['title' => 'Sınama', 'body' => $body]);
            $this->themes->requestReview($this->coord, $id, 'tr');
        };
        $write('Bu bir sınama temasının uzun metnidir.');
        $this->themes->approve($this->theo, $id, 'tr');
        $this->assertSame('wrong_state', $this->code(fn () => $this->themes->approve($this->theo, $id, 'tr')), 'aynı üye iki kez sayılmaz');
        $this->themes->approve($this->theo2, $id, 'tr');
        $this->assertFalse($approved(), 'iki onay yetmez');
        $this->assertCount(2, $th($this->coord)['approvedBy']);
        $this->assertSame([false, false, true], [$th($this->coord)['canApprove'], $th($this->theo)['canApprove'], $th($this->board3)['canApprove']]);

        // Metin değişince onaylar sıfırlanır; eski hâli gören üyenin onayı kaydedilmez.
        $seen = $th($this->board3)['requestedAt'];
        $write('Bu bir sınama temasının değişmiş metnidir.');
        $this->assertSame([], $th($this->coord)['approvedBy']);
        DB::table('themes')->where('season_id', $id)->update(['review_requested_at' => '2098-01-01 00:00:00']);
        $this->assertSame('wrong_state', $this->code(fn () => $this->themes->approve($this->board3, $id, 'tr', $seen)));
        $this->approveTheme($id);
        $this->assertTrue($approved());

        // Süperadminin onayı tek başına yeter.
        $super = $this->account('y-super');
        $this->give($super, 'superadmin');
        $write('Bu bir sınama temasının üçüncü metnidir.');
        $this->assertFalse($approved());
        $this->as($this->pen($super))->get(href('K-03', [], ['sezon' => $id]))->assertOk()->assertSee(t('admin.theme.approve'))
            ->assertSee('en az 3 kurul üyesinin onayı ile mümkündür')->assertDontSee('ilahiyat uzmanı');
        $this->as($this->pen($super))->post(href('K-03').'/onay', ['seasonId' => $id, 'language' => 'tr', 'seen' => $th($super)['requestedAt']]);
        $this->assertTrue($approved());
        $this->assertSame('superadmin', DB::table('audit_log')->where('action', 'theme.approve')->where('actor_account_id', $super)->value('actor_role'));
    }

    /** Tema onaylı, kategori ve formül hazır, yazım dönemindeki 2099 sezonu. */
    private function writingSeason(): string
    {
        $id = $this->season();
        $this->themes->save($this->coord, $id, 'tr', ['title' => 'Sınama', 'body' => 'Bu bir sınama temasının uzun metnidir.']);
        $this->themes->requestReview($this->coord, $id, 'tr');
        $this->approveTheme($id);
        $this->seasons->announce($this->coord, $id, 'draft');
        $this->give($this->theo, 'editor', ['theology'], ['season_id' => $id, 'language_code' => 'tr']);
        $this->themes->createCategory($this->coord, $id, ['genreCode' => 'story', 'levelCode' => 'high', 'section' => 'everyone', 'languageCode' => 'tr']);
        $high = collect($this->themes->categories($this->coord, $id)['items'])->firstWhere('levelCode', 'high');
        $this->themes->saveCategory($this->coord, $high['id'], self::CAT);
        $this->rules->save($this->coord, $id, ['rules' => self::RULES, 'formula' => self::FORMULA]);
        $this->seasons->advance($this->coord, $id, 'announced');

        return $id;
    }

    // ------------------------------------------------------------------ K-02: eksiklerin giderme yolu
    public function test_k02_eksikler_nasil_giderilecegini_ve_ilgili_ekrana_baglantiyi_verir(): void
    {
        $c = $this->coord;
        $id = $this->season();
        $fix = fn (string $me, string $b) => collect($this->seasons->page($me, $id)['selected']['blockerFixes'])->firstWhere('key', $b)['fix'] ?? null;

        // Tema yok: koordinatöre "Temayı yaz", K-03'e bu sezonla
        $f = $fix($c, 'theme_unapproved');
        $this->assertSame('theme_missing', $f['key']);
        $this->assertSame(href('K-03', [], ['sezon' => $id]), $f['href']);
        $this->assertSame(t('gap.action.theme_missing'), $f['action']);
        $this->assertNotSame('', $f['how']);

        // Yazıldı ama onaya gönderilmedi
        $this->themes->save($c, $id, 'tr', ['title' => 'Sınama', 'body' => 'Bu bir sınama temasının uzun metnidir.']);
        $this->assertSame('theme_request', $fix($c, 'theme_unapproved')['key']);

        // Onay bekliyor: koordinatör onaylayamaz, kimin onaylayacağı yazar; kurul üyesine "Temayı onayla"
        $this->themes->requestReview($c, $id, 'tr');
        $f = $fix($c, 'theme_unapproved');
        $this->assertSame('theme_approve', $f['key']);
        $this->assertNull($f['href']);
        $this->assertNull($f['who']);
        $this->assertStringContainsString('en az 3 kurul üyesinin onayı ile mümkündür. Kurul üyelerine haber verin.', $f['how']);
        // Kurul üyesi K-02'yi görmez; aynı eksik ona kendi bağlantısıyla çıkar
        $f = $this->seasons->blockerFixes($this->theo, DB::table('seasons')->where('id', $id)->first(), ['theme_unapproved'])[0]['fix'];
        $this->assertSame(href('K-03', [], ['sezon' => $id]), $f['href']);
        $this->assertSame(t('gap.action.theme_approve'), $f['action']);

        // Tarih eksik: aynı ekranda çizelgeye
        DB::table('seasons')->where('id', $id)->update(['writing_starts_at' => null]);
        $f = $fix($c, 'dates_missing');
        $this->assertSame(href('K-02', [], ['sezon' => $id]).'#donem', $f['href']);
        $this->assertSame(t('gap.action.dates_missing'), $f['action']);

        // Görevi olmayan için bağlantı yok, kimin yapabileceği var
        $this->assertSame(t('gap.who', ['roles' => mb_strtolower(t('api.roles.coordinator'))]), Gap::fix('no_formula', [], [], null, $this->ustad)['who']);
        $this->assertNull(Gap::fix('no_formula', [], [], null, $this->ustad)['href']);
    }

    // ------------------------------------------------------------------ K-02, K-03, K-05: yaşam döngüsü
    public function test_sezon_tarih_sirasi_tema_onayi_eksikler_ve_kilit(): void
    {
        $c = $this->coord;
        $this->assertSame('validation', $this->code(fn () => $this->seasons->create($c, ['year' => 2099, 'name' => ['tr' => 'Sınama 2099'],
            'appealDays' => 7, 'dates' => $this->dates(['writingEndsAt' => '2099-01-01T00:00:00+03:00'])])));
        $this->assertSame('forbidden', $this->code(fn () => $this->seasons->create($this->ustad, ['year' => 2099, 'name' => ['tr' => 'x'],
            'appealDays' => 7, 'dates' => $this->dates()])));
        $id = $this->season();

        // Onaysız tema ilan edilemez
        $this->assertSame('blocked', $this->code(fn () => $this->seasons->announce($c, $id, 'draft')));
        $this->themes->save($c, $id, 'tr', ['title' => 'Sınama', 'body' => 'Bu bir sınama temasının uzun metnidir.']);
        $this->assertSame('wrong_state', $this->code(fn () => $this->themes->approve($this->theo, $id, 'tr')), 'önce onaya gönderilmeli');
        $this->themes->requestReview($c, $id, 'tr');
        $this->assertSame('forbidden', $this->code(fn () => $this->themes->approve($c, $id, 'tr')), 'kurul üyesi olmayan onaylayamaz');
        $this->approveTheme($id);
        // Onaylı metin değişirse onay düşer
        $this->themes->save($c, $id, 'tr', ['title' => 'Sınama', 'body' => 'Bu bir sınama temasının değişmiş metnidir.']);
        $this->assertSame('blocked', $this->code(fn () => $this->seasons->announce($c, $id, 'draft')));
        $this->themes->requestReview($c, $id, 'tr');
        $this->approveTheme($id);
        $this->seasons->announce($c, $id, 'draft');
        $this->assertSame('announced', $this->seasons->page($c, $id)['selected']['status']);

        // Yazıma geçiş: kategori, formül eksik
        $blockers = $this->seasons->page($c, $id)['selected']['blockers'];
        $this->assertContains('no_open_category', $blockers);
        $this->assertContains('no_formula', $blockers);
        $this->assertSame('blocked', $this->code(fn () => $this->seasons->advance($c, $id, 'announced')));

        // Kategori ağırlıkları, uzman denetimi (editörler sezon başınadır)
        $this->give($this->theo, 'editor', ['theology'], ['season_id' => $id, 'language_code' => 'tr']);
        $this->themes->createCategory($c, $id, ['genreCode' => 'story', 'levelCode' => 'high', 'section' => 'everyone', 'languageCode' => 'tr']);
        $this->themes->createCategory($c, $id, ['genreCode' => 'essay', 'levelCode' => 'primary', 'section' => 'little_pens', 'languageCode' => 'tr']);
        $cats = collect($this->themes->categories($c, $id)['items']);
        $high = $cats->firstWhere('levelCode', 'high');
        $primary = $cats->firstWhere('levelCode', 'primary');
        $this->assertSame('validation', $this->code(fn () => $this->themes->saveCategory($c, $high['id'], [...self::CAT, 'judgeWeight' => 0.6])));
        $this->assertSame('missing_expert', $this->code(fn () => $this->themes->saveCategory($c, $primary['id'], self::CAT)), 'ilkokulda pedagoji editörü gerekir');
        $this->assertSame(['pedagogy'], $primary['missing']);
        $this->themes->saveCategory($c, $high['id'], self::CAT);

        // Kurallar
        $this->assertSame('forbidden', $this->code(fn () => $this->rules->save($this->ustad, $id, ['rules' => self::RULES, 'formula' => self::FORMULA])));
        $this->assertSame('validation', $this->code(fn () => $this->rules->save($c, $id, ['rules' => self::RULES, 'formula' => [...self::FORMULA, 'wVotes' => 0.4]])));
        $this->rules->save($c, $id, ['rules' => self::RULES, 'formula' => self::FORMULA]);
        $this->assertTrue(collect($this->rules->preview($c, $id))->contains(fn ($l) => str_contains($l, '%35')));

        $this->assertSame([], $this->seasons->page($c, $id)['selected']['blockers']);
        $this->seasons->advance($c, $id, 'announced');
        $sel = $this->seasons->page($c, $id)['selected'];
        $this->assertSame('writing', $sel['status']);
        $this->assertTrue($sel['rulesLocked']);

        // Kilitli: kural, formül, kategori ağırlığı ve kapatma
        $this->assertSame('rules_locked', $this->code(fn () => $this->rules->save($c, $id, ['rules' => [...self::RULES, 'weeklyBreak' => 2], 'formula' => self::FORMULA])));
        try {
            DB::table('seasons')->where('id', $id)->update(['rules' => '{}']);
            $this->fail('kilitli kural değişti');
        } catch (QueryException $e) {
            $this->assertStringContainsString('Kilitli sezonun kuralları', $e->getMessage());
        }
        try {
            DB::table('ranking_formulas')->where('season_id', $id)->update(['w_votes' => 0.3]);
            $this->fail('kilitli formül değişti');
        } catch (QueryException $e) {
            $this->assertStringContainsString('Kilitli formül', $e->getMessage());
        }
        $this->assertSame('locked', $this->code(fn () => $this->themes->saveCategory($c, $high['id'], [...self::CAT, 'isOpen' => false])));
        $this->assertSame('use_extension', $this->code(fn () => $this->seasons->save($c, $id, ['year' => 2099, 'name' => ['tr' => 'Sınama 2099'],
            'appealDays' => 9, 'dates' => $this->dates(['writingEndsAt' => '2099-05-10T23:59:59+03:00'])])));
        $this->assertSame('wrong_state', $this->code(fn () => $this->seasons->cancel($c, $id, 'Vazgeçildi.')));
        $this->assertTrue(DB::table('audit_log')->where('subject_id', $id)->where('action', 'season.advance')->exists());
    }

    public function test_sure_uzatma_oneren_onaylayamaz_sonraki_donemler_kayar(): void
    {
        $id = $this->writingSeason();
        $old = $this->seasons->page($this->coord, $id)['selected']['dates'];
        $this->assertSame('validation', $this->code(fn () => $this->seasons->extend($this->coord, $id, ['field' => 'writing_ends_at',
            'newValue' => self::at('2099-04-01T00:00:00+03:00'), 'reason' => 'Kısaltma denemesi'])));
        $this->seasons->extend($this->coord, $id, ['field' => 'writing_ends_at', 'newValue' => self::at('2099-05-07T23:59:59+03:00'),
            'reason' => 'Kesinti nedeniyle bir hafta.']);
        $ext = $this->seasons->page($this->coord, $id)['selected']['extensions'][0];
        $this->assertFalse($ext['canApprove']);
        $this->assertSame('forbidden', $this->code(fn () => $this->seasons->approveExtension($this->coord, $ext['id'])));
        $this->seasons->approveExtension($this->ustad, $ext['id']);
        $now = $this->seasons->page($this->coord, $id)['selected']['dates'];
        $this->assertSame(self::at('2099-05-07T23:59:59+03:00')->getTimestamp(), $now['writingEndsAt']->getTimestamp());
        $this->assertSame(7 * 86400, $now['completionEndsAt']->getTimestamp() - $old['completionEndsAt']->getTimestamp(), 'sonraki dönemler uzatma kadar kayar');
    }

    // ------------------------------------------------------------------ K-06
    public function test_roller_ustad_atamasi_editor_hakem_catismasi_yarisan_eser_son_koordinator(): void
    {
        $id = $this->writingSeason();
        $x = $this->account('y-aday');
        $xn = $this->pen($x);
        $grant = fn (array $o) => $this->roles->grant($this->coord, ['penName' => $xn, 'role' => 'editor', 'languageCode' => 'tr', 'craftCode' => null,
            'specialties' => [], 'seasonScoped' => false, 'validUntil' => null, 'moveWorksOutOfContest' => false, ...$o]);
        $this->assertSame('forbidden', $this->code(fn () => $this->roles->grant($this->ustad, ['penName' => $xn, 'role' => 'ustad', 'languageCode' => null,
            'craftCode' => 'writer', 'specialties' => [], 'seasonScoped' => false, 'validUntil' => null, 'moveWorksOutOfContest' => false])));
        $this->assertSame('forbidden', $this->code(fn () => $this->roles->page($x)));

        $grant(['role' => 'judge']);
        $this->assertSame('role_conflict', $this->code(fn () => $grant(['role' => 'editor'])));
        $this->assertTrue((bool) DB::table('accounts')->where('id', $x)->value('is_noncompeting'), 'görevli yarışma dışı işaretlenir');

        // Yarışan eseri olan kişi
        $y = $this->account('y-yazar');
        $w = Secrets::uuid();
        DB::table('works')->insert(['id' => $w, 'author_account_id' => $y, 'season_id' => $id, 'genre_code' => 'story', 'level_code' => 'high',
            'section' => 'everyone', 'language_code' => 'tr', 'is_serial' => true, 'title' => 'Yarışan Eser', 'status' => 'active']);
        $body = ['penName' => $this->pen($y), 'role' => 'editor', 'languageCode' => 'tr', 'craftCode' => null, 'specialties' => [],
            'seasonScoped' => true, 'validUntil' => null, 'moveWorksOutOfContest' => false];
        $this->assertSame('has_competing_work', $this->code(fn () => $this->roles->grant($this->coord, $body)));
        $this->roles->grant($this->coord, [...$body, 'moveWorksOutOfContest' => true]);
        $this->assertTrue((bool) DB::table('works')->where('id', $w)->value('is_noncompeting'));

        // Görevden alma: gerekçe şart
        $role = DB::table('staff_roles')->where('account_id', $y)->where('role', 'editor')->value('id');
        $this->roles->revoke($this->coord, $role, 'Süre doldu, görev sona erdi.');
        $this->assertSame('not_found', $this->code(fn () => $this->roles->revoke($this->coord, $role, 'Süre doldu, görev sona erdi.')));

        // Son koordinatör kaldırılamaz
        DB::table('staff_roles')->where('role', 'coordinator')->whereNull('revoked_at')->whereNotIn('account_id', [$this->coord, $this->coord2])
            ->update(['revoked_at' => Clock::db()]);
        $mine = DB::table('staff_roles')->where('role', 'coordinator')->whereIn('account_id', [$this->coord, $this->coord2])->get(['id', 'account_id']);
        $this->roles->revoke($this->coord, $mine->firstWhere('account_id', $this->coord2)->id, 'Görev devri tamamlandı.');
        $this->assertSame('last_coordinator', $this->code(fn () => $this->roles->revoke($this->coord, $mine->firstWhere('account_id', $this->coord)->id,
            'Kendimi çıkarıyorum.')));
    }

    // ------------------------------------------------------------------ K-17
    public function test_hukuki_metin_yayimlanan_surum_degismez_sezon_icinde_sartname_onay_ister(): void
    {
        $this->writingSeason();
        $d = ['id' => null, 'kind' => 'terms', 'version' => 'sinama-1', 'languageCode' => 'tr', 'regionCode' => null, 'title' => 'Sınama şartları',
            'body' => 'Bu sınama metni yeterince uzundur ve bir şey ifade etmez.', 'effectiveFrom' => self::at('2099-01-01T00:00:00+03:00'),
            'changeSummary' => 'Sınama için eklendi.'];
        $lo = $this->legalOfficer;
        $this->assertSame('forbidden', $this->code(fn () => $this->legal->saveDraft($this->coord, $d)), 'yalnızca hukuk sorumlusu yazar');
        // Kurulum betiğinin taslağı: [TASLAK] ya da [[...]] yer tutucusu kaldıkça yayımlanmaz (Dilim 14)
        $unfinished = $this->legal->saveDraft($lo, [...$d, 'version' => 'sinama-0', 'title' => 'Sınama şartları [TASLAK]']);
        $this->assertSame('legal_draft_unfinished', $this->code(fn () => $this->legal->publish($lo, $unfinished, true)));
        $placeholder = $this->legal->saveDraft($lo, [...$d, 'id' => $unfinished, 'version' => 'sinama-0', 'body' => $d['body'].' Başvuru: [[BAŞVURU E-POSTASI]].']);
        $this->assertSame('legal_draft_unfinished', $this->code(fn () => $this->legal->publish($lo, $placeholder, true)));
        $this->legal->deleteDraft($lo, $unfinished);
        $saved = $this->legal->saveDraft($lo, $d);
        $this->legal->publish($lo, $saved, false);
        try {
            DB::table('legal_documents')->where('version', 'sinama-1')->update(['body' => 'x']);
            $this->fail('yayımlanan metin değişti');
        } catch (QueryException $e) {
            $this->assertStringContainsString('değiştirilemez', $e->getMessage());
        }
        $this->assertSame('conflict', $this->code(fn () => $this->legal->saveDraft($lo, $d)), 'aynı sürüm numarası yeniden kullanılamaz');

        // Şartname: 2099 sezonu yazım döneminde → onay şart
        $cr = $this->legal->saveDraft($lo, [...$d, 'kind' => 'contest_rules', 'version' => 'sinama-2']);
        $this->assertSame('season_rules_change', $this->code(fn () => $this->legal->publish($lo, $cr, false)));
        $this->legal->publish($lo, $cr, true);
        $page = $this->legal->page($lo);
        $this->assertTrue(collect($page['documents'])->contains('version', 'sinama-2'));
        $this->assertFalse(collect($page['drafts'])->contains('version', 'sinama-2'));
    }

    // ------------------------------------------------------------------ K-19
    public function test_kaynak_ilmi_ekip_ekler_ikinci_kisi_dogrular_duzeltme_yeni_surum_olur(): void
    {
        $b = ['kind' => 'hadith', 'refLabel' => 'Sınama, Hadis 1', 'languageCode' => 'tr', 'content' => 'Sınama hadisinin meali.',
            'translationSource' => 'meâlen', 'authenticity' => 'Sahih', 'unusableReason' => null];
        $this->assertSame('forbidden', $this->code(fn () => $this->scripture->add($this->coord, $b)), 'ilmî ekip dışı ekleyemez');
        $this->scripture->add($this->theo, $b);
        $this->assertSame('conflict', $this->code(fn () => $this->scripture->add($this->theo, $b)));
        $item = collect($this->scripture->page($this->theo, null, null)['items'])->firstWhere('refLabel', $b['refLabel']);
        $this->assertFalse($item['verified']);
        $this->assertSame('forbidden', $this->code(fn () => $this->scripture->verify($this->theo, $item['id'])), 'kendi kaynağını doğrulayamaz');
        $this->scripture->verify($this->theo2, $item['id']);

        $this->scripture->edit($this->theo, $item['id'], [...$b, 'content' => 'Düzeltilmiş meal.']);
        $cur = collect($this->scripture->page($this->theo, null, null)['items'])->where('refLabel', $b['refLabel'])->values();
        $this->assertCount(1, $cur, 'yalnızca güncel sürüm listelenir');
        $this->assertSame(2, $cur[0]['version']);
        $this->assertFalse($cur[0]['verified'], 'yeni sürüm yeniden doğrulama bekler');
        $this->assertSame($cur[0]['id'], DB::table('scripture_sources')->where('id', $item['id'])->value('replaced_by'));

        // Öneri kabulü kaynak etiketi ister
        $sg = Secrets::uuid();
        DB::table('scripture_suggestions')->insert(['id' => $sg, 'kind' => 'quran', 'cited_ref' => 'Sınama sûresi, 1', 'quoted_text' => 'Sınama âyeti.',
            'language_code' => 'tr', 'suggested_by' => $this->theo]);
        $this->assertSame('validation', $this->code(fn () => $this->scripture->decide($this->theo, $sg, ['decision' => 'accept', 'translationSource' => null])));
        $this->scripture->decide($this->theo, $sg, ['decision' => 'accept', 'translationSource' => 'meâlen']);
        $this->assertSame('not_found', $this->code(fn () => $this->scripture->decide($this->theo, $sg, ['decision' => 'reject', 'translationSource' => null])));
    }

    // ------------------------------------------------------------------ B7
    public function test_b7_tamamlama_donemi_bitince_son_bolumu_olmayan_eser_tamamlanmadi_olur(): void
    {
        $id = $this->writingSeason();
        $mk = function (string $title, ?string $finalStatus) use ($id) {
            $w = Secrets::uuid();
            DB::table('works')->insert(['id' => $w, 'author_account_id' => $this->account('y-b7'), 'season_id' => $id, 'genre_code' => 'story',
                'level_code' => 'high', 'section' => 'everyone', 'language_code' => 'tr', 'is_serial' => true, 'title' => $title, 'status' => 'active',
                'is_noncompeting' => false]);
            if ($finalStatus) {
                DB::table('work_parts')->insert(['id' => Secrets::uuid(), 'work_id' => $w, 'part_no' => 1, 'is_final' => true, 'status' => $finalStatus,
                    'first_submitted_at' => Clock::db(self::at('2099-05-01T10:00:00+03:00'))]);
            }

            return $w;
        };
        $none = $mk('Son bölümsüz', null);
        $pending = $mk('Denetimde son bölüm', 'in_review');
        $rejected = $mk('Reddedilen son bölüm', 'rejected');
        $this->assertGreaterThanOrEqual(2, $this->seasons->sweepIncomplete($id));
        $st = fn ($w) => DB::table('works')->where('id', $w)->value('status');
        $this->assertSame('incomplete', $st($none));
        $this->assertSame('active', $st($pending), 'denetimdeki son bölüm sonuçlanana dek korunur');
        $this->assertSame('incomplete', $st($rejected));
        $this->assertSame('work_ended', DB::table('notifications')->where('dedupe_key', "incomplete:{$none}")->value('kind'));
        $this->assertSame(0, $this->seasons->sweepIncomplete($id), 'ikinci tarama değişiklik yapmaz');
    }

    // ------------------------------------------------------------------ K-01, K-08, E1
    public function test_ana_sayfa_koruma_gorevlisi_yalnizca_sayiyi_gorur(): void
    {
        $guard = $this->account('y-koruma');
        $this->give($guard, 'safeguarding_officer');
        $d = $this->dash->get($guard);
        $this->assertTrue($d['limited']);
        $this->assertNull($d['today']);
        $this->assertNull($d['queue']);
        $wide = $this->dash->get($this->coord);
        $this->assertFalse($wide['limited']);
        $this->assertNotNull($wide['today']);
        $this->assertSame('forbidden', $this->code(fn () => $this->dash->get($this->account('y-okur'))));
    }

    public function test_gunluk_liste_uc_gun_kurali_girdilerle_yeniden_hesap_duzeltilmis_liste(): void
    {
        $seed = (string) DB::table('seasons')->where('season_year', 2027)->value('id');
        DB::table('seasons')->where('id', $seed)->update(['status' => 'writing']);
        $day = '2027-03-20';
        $list = '2027-03-21';
        // Bir bölümlü eser 10 Mart'ta bölüm göndermiş, sonra hiç göndermemiş: 20 Mart'ta listeden çıkmalı.
        $target = DB::table('works as w')->join('work_parts as p', 'p.work_id', '=', 'w.id')->where('w.season_id', $seed)->where('w.is_serial', true)
            ->where('w.status', 'active')->where('p.part_no', 1)->first(['w.id as work_id']);
        DB::table('work_parts')->where('work_id', $target->work_id)->update(['first_submitted_at' => Clock::db(self::at('2027-03-10T10:00:00+03:00'))]);
        $this->assertGreaterThan(0, $this->lists->runDay($seed, $day), 'listeler üretildi');
        $delisted = DB::table('works')->where('season_id', $seed)->where('delist_reason', 'three_day')->pluck('id');
        $this->assertContains($target->work_id, $delisted, 'bölümü gelmeyen eser listeden çıktı');
        $this->assertSame(0, $this->lists->runDay($seed, $day), 'var olan listeye dokunulmaz');

        $page = $this->audit->page($this->officer, $list);
        $this->assertNotEmpty($page['lists']);
        $this->assertSame('forbidden', $this->code(fn () => $this->audit->page($this->account('y-okur2'), $list)));
        $top = collect($page['lists'])->first(fn ($l) => $l['kind'] === 'top10' && $l['entries']);
        if ($top) {
            foreach ($top['entries'] as $e) {
                $this->assertNotNull($e['score']);
                $this->assertNotContains($e['workId'], $delisted, 'listeden çıkan eser listede yok');
            }
            $rec = $this->audit->recompute($this->officer, $top['id']);
            $this->assertFalse($rec['differs'], 'aynı girdiyle aynı sonuç');
            $this->assertSame('no_difference', $this->code(fn () => $this->audit->publishRecompute($this->officer, $rec['recomputeId'], 'Fark yok ama deniyorum.')));
            // Girdi bozulursa (ör. sonradan geçersiz sayılan oy) fark çıkar ve gerekçeyle yayımlanır
            $first = $top['entries'][0];
            if (count($top['entries']) > 1) {
                DB::table('work_daily_scores')->where('work_id', $first['workId'])->where('stat_date', $day)
                    ->update(['inputs' => DB::raw("JSON_SET(inputs, '$.reads', 0)")]);
                $rec2 = $this->audit->recompute($this->officer, $top['id']);
                if ($rec2['differs']) {
                    $this->assertSame('forbidden', $this->code(fn () => $this->audit->publishRecompute($this->coord, $rec2['recomputeId'], 'Gerekçeli düzeltme.')));
                    $this->audit->publishRecompute($this->officer, $rec2['recomputeId'], 'Okur girdisi düzeltildi.');
                    $l = DB::table('daily_lists')->where('id', $top['id'])->first(['revision', 'correction_reason']);
                    $this->assertSame(2, (int) $l->revision);
                    $this->assertSame('Okur girdisi düzeltildi.', $l->correction_reason);
                }
            }
        }
        // Hile işareti: doğrulanınca ikinci karar verilemez
        $flag = DB::table('fraud_flags')->where('status', 'open')->first(['id']);
        if ($flag) {
            $this->audit->result($this->officer, $flag->id, ['result' => 'confirmed', 'authorInvolved' => false, 'note' => 'Doğrulandı, kanıt yeterli.']);
            $this->assertSame('wrong_state', $this->code(fn () => $this->audit->result($this->officer, $flag->id,
                ['result' => 'cleared', 'authorInvolved' => false, 'note' => 'İkinci karar denemesi.'])));
        }
    }
}
