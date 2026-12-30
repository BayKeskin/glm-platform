<?php

namespace Tests\Feature\Admin;

use App\Modules\Admin\RolesService;
use App\Modules\Admin\SeasonService;
use App\Modules\Admin\ThemeService;
use App\Modules\Ranking\ListAuditService;
use App\Support\Clock;
use App\Support\Secrets;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Dilim 8 güvenlik gözden geçirmesi sınamaları (program/security.test.ts). Eşzamanlı iki istek PHP'de tek süreçte
 * art arda denenir: ikinci istek ilkinin bıraktığı durumu görür ve aynı hatayı almalıdır.
 */
class AdminSecurityTest extends AdminCase
{
    private SeasonService $seasons;

    private ThemeService $themes;

    private RolesService $roles;

    private ListAuditService $audit;

    private string $seasonId;

    private string $coord;

    private string $coord2;

    private string $ustad;

    private string $officer;

    private string $theo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seasons = app(SeasonService::class);
        $this->themes = app(ThemeService::class);
        $this->roles = app(RolesService::class);
        $this->audit = app(ListAuditService::class);
        foreach (['coord' => 'coordinator', 'coord2' => 'coordinator', 'ustad' => 'ustad', 'officer' => 'data_officer'] as $k => $r) {
            $this->{$k} = $this->account("g8-{$k}");
            $this->give($this->{$k}, $r);
        }
        $this->theo = $this->account('g8-ilmi');
        $this->give($this->theo, 'board_member', ['theology']);
        $this->seasonId = $this->create(2098);
    }

    private function create(int $y): string
    {
        $d = fn ($s) => self::at("{$y}-{$s}");

        return $this->seasons->create($this->coord, ['year' => $y, 'name' => ['tr' => "Güvenlik {$y}"], 'appealDays' => 7, 'dates' => ['announceAt' => null,
            'writingStartsAt' => $d('02-01T00:00:00+03:00'), 'writingEndsAt' => $d('04-30T23:59:59+03:00'), 'completionEndsAt' => $d('05-15T23:59:59+03:00'),
            'readingEndsAt' => $d('06-30T23:59:59+03:00'), 'judgingEndsAt' => $d('07-31T23:59:59+03:00'), 'resultsAt' => $d('08-15T12:00:00+03:00')]]);
    }

    private function setStatus(string $s): void
    {
        DB::table('seasons')->where('id', $this->seasonId)->update(['status' => $s]);
    }

    private function body(string $penName, string $role = 'editor'): array
    {
        return ['penName' => $penName, 'role' => $role, 'languageCode' => null, 'craftCode' => null, 'specialties' => [], 'seasonScoped' => false,
            'validUntil' => null, 'moveWorksOutOfContest' => false];
    }

    public function test_donem_gecisi_cift_tiklama_sezonu_iki_donem_ilerletemez(): void
    {
        $this->setStatus('completion');
        $this->assertSame('ok', $this->code(fn () => $this->seasons->advance($this->coord, $this->seasonId, 'completion')));
        $this->assertSame('stale_state', $this->code(fn () => $this->seasons->advance($this->coord, $this->seasonId, 'completion')), 'ekranda eski dönemi gören istek geçirmez');
        $this->assertSame('reading', DB::table('seasons')->where('id', $this->seasonId)->value('status'), 'yalnızca bir dönem ilerledi');
    }

    public function test_sure_uzatma_iki_onay_tarihleri_iki_kez_kaydirmaz_gecmis_donem_uzatilmaz(): void
    {
        $this->setStatus('writing');
        $before = DB::table('seasons')->where('id', $this->seasonId)->value('completion_ends_at');
        $this->seasons->extend($this->coord, $this->seasonId, ['field' => 'writing_ends_at', 'newValue' => self::at('2098-05-07T23:59:59+03:00'),
            'reason' => 'Kesinti nedeniyle bir hafta.']);
        // Bekleyen varken ikinci öneri olmaz (veritabanı da engeller)
        $this->assertSame('conflict', $this->code(fn () => $this->seasons->extend($this->coord2, $this->seasonId, ['field' => 'writing_ends_at',
            'newValue' => self::at('2098-05-10T23:59:59+03:00'), 'reason' => 'İkinci öneri.'])));
        try {
            DB::table('season_extensions')->insert(['id' => Secrets::uuid(), 'season_id' => $this->seasonId, 'field' => 'writing_ends_at',
                'old_value' => '2098-04-30 20:59:59', 'new_value' => '2098-05-20 20:59:59', 'reason' => 'Doğrudan ikinci bekleyen.', 'proposed_by' => $this->coord2]);
            $this->fail('ikinci bekleyen uzatma eklendi');
        } catch (UniqueConstraintViolationException) {
            $this->addToAssertionCount(1);
        }
        $ext = DB::table('season_extensions')->where('season_id', $this->seasonId)->where('status', 'pending')->value('id');
        $this->assertSame('ok', $this->code(fn () => $this->seasons->approveExtension($this->coord2, $ext)));
        $this->assertSame('not_found', $this->code(fn () => $this->seasons->approveExtension($this->ustad, $ext)));
        $after = DB::table('seasons')->where('id', $this->seasonId)->value('completion_ends_at');
        $this->assertSame(7 * 86400, Clock::parse($after)->getTimestamp() - Clock::parse($before)->getTimestamp(), 'sonraki dönem bir kez kaydı');

        // Okur dönemindeyken yazım bitişi uzatılamaz
        $this->setStatus('reading');
        $this->assertSame('wrong_state', $this->code(fn () => $this->seasons->extend($this->coord, $this->seasonId, ['field' => 'writing_ends_at',
            'newValue' => self::at('2098-06-01T23:59:59+03:00'), 'reason' => 'Geç kalmış uzatma.'])));
    }

    public function test_roller_ustad_koordinator_atayamaz_ve_kaldiramaz(): void
    {
        $body = $this->body($this->pen($this->account('g8-aday')), 'coordinator');
        $this->assertSame('forbidden', $this->code(fn () => $this->roles->grant($this->ustad, $body)));
        $this->assertSame('forbidden', $this->code(fn () => $this->roles->grant($this->ustad, [...$body, 'penName' => $this->pen($this->ustad)])),
            'Üstad kendine koordinatörlük veremez');
        $r2 = DB::table('staff_roles')->where('account_id', $this->coord2)->where('role', 'coordinator')->value('id');
        $this->assertSame('forbidden', $this->code(fn () => $this->roles->revoke($this->ustad, $r2, 'Üstad denemesi.')));
        $this->assertSame('ok', $this->code(fn () => $this->roles->grant($this->coord, $body)), 'koordinatör yine atayabilir');
    }

    public function test_roller_ilk_gorev_acik_oturumlari_kapatir(): void
    {
        $x = $this->account('g8-oturum');
        $s = Secrets::uuid();
        DB::table('sessions')->insert(['id' => $s, 'account_id' => $x, 'token_hash' => 'g8-'.mt_rand(), 'expires_at' => Clock::db(Clock::now()->modify('+1 day'))]);
        $this->roles->grant($this->coord, [...$this->body($this->pen($x)), 'languageCode' => 'tr']);
        $this->assertNotNull(DB::table('sessions')->where('id', $s)->value('revoked_at'), 'görev öncesi oturum kapandı');
    }

    public function test_askidaki_gorevli_yonetim_yetkisi_kullanamaz(): void
    {
        $x = $this->account('g8-askida');
        $this->give($x, 'coordinator');
        $this->assertSame('ok', $this->code(fn () => $this->seasons->page($x, null)));
        DB::table('accounts')->where('id', $x)->update(['status' => 'suspended']);
        $this->assertSame('forbidden', $this->code(fn () => $this->seasons->page($x, null)));
        $this->assertSame('forbidden', $this->code(fn () => $this->audit->page($x, null)));
    }

    public function test_son_koordinator_iki_kaldirma_ikisini_birden_dusuremez(): void
    {
        $a = $this->account('g8-k-a');
        $b = $this->account('g8-k-b');
        $ra = $this->give($a, 'coordinator');
        $rb = $this->give($b, 'coordinator');
        DB::table('staff_roles')->where('role', 'coordinator')->whereNull('revoked_at')->whereNotIn('account_id', [$a, $b])->update(['revoked_at' => Clock::db()]);
        $this->assertSame('ok', $this->code(fn () => $this->roles->revoke($a, $rb, 'Görev devri tamamlandı.')));
        // B artık koordinatör değil: kendi isteği yetkisiz düşer; A kendini de kaldıramaz.
        $this->assertSame('forbidden', $this->code(fn () => $this->roles->revoke($b, $ra, 'Görev devri tamamlandı.')));
        $this->assertSame('last_coordinator', $this->code(fn () => $this->roles->revoke($a, $ra, 'Görev devri tamamlandı.')));
        $this->assertSame(1, DB::table('staff_roles')->where('role', 'coordinator')->whereNull('revoked_at')->count());
    }

    public function test_tema_kaynagi_yazim_baslayinca_eklenemez_eklenen_kaynak_onayi_dusurur(): void
    {
        $this->setStatus('announced');
        $this->themes->save($this->coord, $this->seasonId, 'tr', ['title' => 'Güvenlik', 'body' => 'Bu bir güvenlik sınaması temasının metnidir.']);
        $this->themes->requestReview($this->coord, $this->seasonId, 'tr');
        DB::table('seasons')->where('id', $this->seasonId)->update(['rules' => DB::raw("JSON_SET(rules, '$.theme_approvals', 1)")]);
        $this->themes->approve($this->theo, $this->seasonId, 'tr');
        $this->assertNotNull(DB::table('themes')->where('season_id', $this->seasonId)->value('approved_at'), 'gereken onay sayısı sezon kuralından okunur');
        $res = ['language' => 'tr', 'kind' => 'verse', 'title' => 'Sınama ayeti', 'body' => 'Onaysız eklenen kaynak.', 'genreCode' => null,
            'levelCode' => null, 'sortOrder' => 1];
        $this->themes->createResource($this->coord, $this->seasonId, $res);
        $this->assertNull(DB::table('themes')->where('season_id', $this->seasonId)->value('approved_at'), 'yeni kaynak ilmî onayı düşürdü');
        $this->setStatus('writing');
        $this->assertSame('locked', $this->code(fn () => $this->themes->createResource($this->coord, $this->seasonId, $res)));
    }

    public function test_hile_isareti_temiz_cikanin_oylari_gecersiz_sayilamaz_ikinci_karar_ezmez(): void
    {
        $voter = $this->account('g8-oycu');
        $f = Secrets::uuid();
        DB::table('fraud_flags')->insert(['id' => $f, 'subject_type' => 'account', 'subject_id' => $voter, 'signal' => 'burst', 'status' => 'cleared']);
        $this->assertSame('wrong_state', $this->code(fn () => $this->audit->invalidateVotes($this->officer, $f)));
        $g = Secrets::uuid();
        DB::table('fraud_flags')->insert(['id' => $g, 'subject_type' => 'account', 'subject_id' => $voter, 'signal' => 'burst']);
        $this->assertSame('ok', $this->code(fn () => $this->audit->result($this->officer, $g, ['result' => 'confirmed', 'authorInvolved' => false,
            'note' => 'Aynı cihazdan çok hesap.'])));
        $this->assertSame('wrong_state', $this->code(fn () => $this->audit->result($this->officer, $g, ['result' => 'cleared', 'authorInvolved' => false,
            'note' => 'Okul ağı, başka sinyal yok.'])));
    }

    public function test_duzeltilmis_liste_eski_yeniden_hesap_yeni_duzeltmeyi_geri_alamaz(): void
    {
        $cat = DB::table('categories as c')->join('seasons as s', 's.id', '=', 'c.season_id')->where('s.season_year', 2027)->value('c.id');
        $l = Secrets::uuid();
        DB::table('daily_lists')->insert(['id' => $l, 'category_id' => $cat, 'list_date' => '2027-01-02', 'kind' => 'top10',
            'published_at' => Clock::db(Clock::now()->modify('-3 hours'))]);
        $rec = function (string $ago) use ($l) {
            $id = Secrets::uuid();
            DB::table('daily_list_recomputes')->insert(['id' => $id, 'list_id' => $l, 'entries' => '[]', 'differs' => true, 'created_by' => $this->officer,
                'created_at' => Clock::db(Clock::now()->modify($ago))]);

            return $id;
        };
        $older = $rec('-2 hours');
        $newer = $rec('-1 hour');
        $this->audit->publishRecompute($this->officer, $newer, 'Yeni girdiyle düzeltme.');
        $this->assertSame('stale_recompute', $this->code(fn () => $this->audit->publishRecompute($this->officer, $older, 'Eski hesabı yayımlama.')));
        $this->assertSame(2, (int) DB::table('daily_lists')->where('id', $l)->value('revision'));
    }

    public function test_roller_gorevli_kendine_gorev_veremez_on_sekiz_alti_gorev_alamaz(): void
    {
        $this->assertSame('self_grant', $this->code(fn () => $this->roles->grant($this->coord, $this->body($this->pen($this->coord)))));
        $genc = $this->account('g8-genc', (Clock::now()->format('Y') - 16).'-01-01');
        $this->assertSame('minor_account', $this->code(fn () => $this->roles->grant($this->coord, $this->body($this->pen($genc)))));
        $this->assertSame(0, DB::table('staff_roles')->whereIn('account_id', [$this->coord, $genc])->where('role', 'editor')->count());
    }

    public function test_sezon_iptali_eseri_olan_sezon_iptal_edilemez(): void
    {
        $s = $this->create(2097);
        $w = Secrets::uuid();
        DB::table('works')->insert(['id' => $w, 'author_account_id' => $this->account('g8-yazar'), 'season_id' => $s, 'title' => 'İptal sınaması',
            'genre_code' => 'story', 'is_serial' => false, 'language_code' => 'tr', 'level_code' => 'high', 'section' => 'everyone']);
        $this->assertSame('season_has_works', $this->code(fn () => $this->seasons->cancel($this->coord, $s, 'Vazgeçildi.')));
        // Eser sezondan çıkarılınca iptal yapılabilir
        DB::table('works')->where('id', $w)->delete();
        $this->assertSame('ok', $this->code(fn () => $this->seasons->cancel($this->coord, $s, 'Vazgeçildi.')));
    }
}
