<?php

namespace Tests\Feature\Phase2;

use App\Mail\LogMailer;
use App\Modules\Admin\AnalyticsService;
use App\Modules\Admin\LanguagesService;
use App\Modules\Admin\TeachersAdminService;
use App\Modules\Community\WorkshopFeedbackService;
use App\Modules\Community\WorkshopService;
use App\Modules\Judging\AnthologyAdminService;
use App\Modules\Notify\NotifyService;
use App\Modules\Review\ApplicationsBoardService;
use App\Modules\Review\SecondReviewService;
use App\Modules\Review\ShiftsService;
use App\Modules\Works\AnthologyService;
use App\Modules\Works\ApplicationsService;
use App\Modules\Works\StudioService;
use App\Modules\Works\WorkStartWaitlist;
use App\Support\ApiError;
use App\Support\Clock;
use App\Support\Secrets;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Admin\AdminCase;

/** Faz 2 kural sınamaları (phase2.test.ts) ve P7'de eklenen ikinci inceleme, antoloji, öğretmen sınamaları. */
class Phase2Test extends AdminCase
{
    private const SEASON_2026 = '28e0c846-18a3-4ce0-8f6b-542fd85a6902';

    private function svc(string $c): object
    {
        return app($c);
    }

    private function workshopBody(array $o = []): array
    {
        return ['title' => 'Sınama atölyesi', 'description' => null, 'language' => 'tr', 'genre' => null, 'minAge' => 18, 'maxAge' => null,
            'startsAt' => self::at('2030-05-01T17:00:00Z'), 'durationMinutes' => 60, 'capacity' => 1, 'joinUrl' => 'https://toplanti.ornek.qlm/sinama', ...$o];
    }

    // ------------------------------------------------------------------ D8, F9
    public function test_atolye_yurutucu_mentor_olur_dolunca_bekleme_listesi_cikanin_yerine_siradaki_gecer(): void
    {
        $w = $this->svc(WorkshopService::class);
        $serpil = $this->accountId('serpil');
        $mentor = $this->accountId('mentor1');
        $plain = $this->account('atolye-yurutucu');
        $this->assertSame('validation', $this->code(fn () => $w->create($serpil, $this->workshopBody(['hostId' => $plain]))));
        $this->assertSame('forbidden', $this->code(fn () => $w->create($mentor, $this->workshopBody(['hostId' => $mentor]))));
        $w->create($serpil, $this->workshopBody(['hostId' => $mentor]));
        $id = DB::table('workshops')->where('title', 'Sınama atölyesi')->value('id');
        $a = $this->account('atolye-a');
        $b = $this->account('atolye-b');
        $child = $this->account('atolye-cocuk', '2012-06-01');
        $this->assertSame('registered', $w->register($a, $id));
        $this->assertSame('waitlisted', $w->register($b, $id));
        // Yaş aralığı dışındaki hesap kaydolamaz
        $this->assertNotSame('ok', $this->code(fn () => $w->register($child, $id)));
        // Katılım bağlantısı yalnızca kayıtlıya görünür
        $forB = collect($w->list($b)['upcoming'])->firstWhere('id', $id);
        $this->assertNull($forB['joinUrl']);
        $w->unregister($a, $id);
        $this->assertSame('registered', DB::table('workshop_registrations')->where('workshop_id', $id)->where('account_id', $b)->value('status'));
    }

    public function test_cocuklarin_katildigi_atolye_kayit_yuklenmeden_tamamlanmaz(): void
    {
        $w = $this->svc(WorkshopService::class);
        $serpil = $this->accountId('serpil');
        $w->create($serpil, $this->workshopBody(['title' => 'Çocuk atölyesi sınaması', 'minAge' => 12, 'maxAge' => 17, 'capacity' => null,
            'hostId' => $this->accountId('mentor1'), 'startsAt' => self::at('2030-05-02T17:00:00Z')]));
        $id = DB::table('workshops')->where('title', 'Çocuk atölyesi sınaması')->value('id');
        DB::table('workshops')->where('id', $id)->update(['starts_at' => Clock::db(Clock::now()->modify('-2 hours'))]);
        try {
            DB::transaction(fn () => DB::table('workshops')->where('id', $id)->update(['status' => 'completed']));
            $this->fail('denetim kısıtı tamamlamaya izin verdi');
        } catch (QueryException $e) {
            $this->assertStringContainsString('workshops_child_recording', $e->getMessage());
        }
        $this->assertSame('recording_required', $this->code(fn () => $w->complete($serpil, $id)));
        $w->recording($serpil, $id, 'https://kayit.ornek.qlm/x');
        $w->complete($serpil, $id);
        $this->assertSame('completed', DB::table('workshops')->where('id', $id)->value('status'));
    }

    // ------------------------------------------------------------------ F4
    public function test_iki_editor_olmadan_icerik_acilmaz_hukuk_incelemesiz_bolge_acilmaz(): void
    {
        $l = $this->svc(LanguagesService::class);
        $serpil = $this->accountId('serpil');
        $this->assertGreaterThanOrEqual(2, StudioService::languageEditorCount('tr'));
        $this->assertSame(0, StudioService::languageEditorCount('ar'));
        $this->assertSame('ui_first', $this->code(fn () => $l->open($serpil, 'ar', 'content')));
        $l->saveRegion($serpil, ['code' => 'ZZ', 'name' => 'Sınama Bölgesi', 'timezone' => 'Europe/Berlin', 'defaultLanguage' => 'tr',
            'minAccountAge' => 13, 'guardianUntilAge' => 16, 'penNameRequiredUntilAge' => 16, 'fullVoteMinAge' => 16, 'channels' => ['email'],
            'dataResidency' => 'eu', 'legalReviewedAt' => null]);
        $this->assertSame('legal_review_missing', $this->code(fn () => $l->openRegion($serpil, 'ZZ')));
        $ar = collect($l->page($serpil)['languages'])->firstWhere('code', 'ar');
        $this->assertFalse(collect($ar['contentChecks'])->firstWhere('key', 'editors')['met']);
        $this->assertSame('region.save', DB::table('audit_log')->where('actor_account_id', $serpil)->orderByDesc('created_at')->value('action'));
        // Koordinatör olmayan görevli giremez
        $this->assertSame('forbidden', $this->code(fn () => $l->page($this->accountId('ahmet'))));
        // Veli yaşı en küçük hesap yaşından küçük olamaz; saat dilimi denetlenir
        $this->assertSame('validation', $this->code(fn () => $l->saveRegion($serpil, ['code' => 'ZY', 'name' => 'Bölge', 'timezone' => 'Mars/Olympus',
            'defaultLanguage' => 'tr', 'minAccountAge' => 16, 'guardianUntilAge' => 13, 'penNameRequiredUntilAge' => 16, 'fullVoteMinAge' => 16,
            'channels' => ['email'], 'dataResidency' => 'eu'])));
    }

    public function test_dil_editoru_ikinin_altina_dusunce_yeni_eser_durur(): void
    {
        DB::table('staff_roles')->where('account_id', $this->accountId('elif'))->where('role', 'editor')->update(['revoked_at' => Clock::db()]);
        $this->assertSame(1, StudioService::languageEditorCount('tr'));
        $body = ['section' => 'everyone', 'genre' => 'story', 'level' => 'high', 'language' => 'tr', 'title' => 'Durgun dil',
            'synopsis' => 'Kısa bir tanıtım.', 'estimatedParts' => 10, 'originalConfirmed' => true, 'licenseConsent' => true, 'rulesConsent' => true];
        $author = $this->account('dil-yazar');
        // Karar (Hocam, 2026-12-10): talep reddedilmez, bekleme listesine yazılır; aynı dilde ikinci deneme yeni satır açmaz.
        $this->assertSame('language_waitlisted', $this->code(fn () => app(StudioService::class)->create($author, $body)));
        $this->assertSame('language_waitlisted', $this->code(fn () => app(StudioService::class)->create($author, [...$body, 'title' => 'Durgun dil 2'])));
        $rows = DB::table('work_start_requests')->where('account_id', $author)->get();
        $this->assertCount(1, $rows);
        $this->assertSame('waiting', $rows[0]->status);
        $payload = json_decode($rows[0]->payload, true);
        $this->assertSame('Durgun dil 2', $payload['title']);
        // Onaylar saklanmaz; yazar davetle döndüğünde yeniden verir.
        $this->assertArrayNotHasKey('licenseConsent', $payload);
        $this->assertSame(0, DB::table('works')->where('author_account_id', $author)->count());
        try {
            app(StudioService::class)->create($author, $body);
        } catch (ApiError $e) {
            $this->assertStringContainsString('Türkçe yeni eser başlatma geçici olarak durdu', $e->getMessage());
        }
    }

    public function test_editor_sayisi_yetince_bekleyen_talep_bir_kez_davet_edilir_ve_talepten_eser_baslar(): void
    {
        $elif = $this->accountId('elif');
        DB::table('staff_roles')->where('account_id', $elif)->where('role', 'editor')->update(['revoked_at' => Clock::db()]);
        $author = $this->account('bekleyen-yazar');
        $body = ['section' => 'everyone', 'genre' => 'story', 'level' => 'high', 'language' => 'tr', 'title' => 'Bekleyen eser',
            'synopsis' => 'Kısa bir tanıtım.', 'estimatedParts' => 10, 'originalConfirmed' => true, 'licenseConsent' => true, 'rulesConsent' => true];
        $this->code(fn () => app(StudioService::class)->create($author, $body));
        $rid = DB::table('work_start_requests')->where('account_id', $author)->value('id');
        $w = app(WorkStartWaitlist::class);
        // Editör yetmezken davet gitmez.
        $this->assertSame(0, $w->inviteOpen());
        $this->assertSame('waiting', DB::table('work_start_requests')->where('id', $rid)->value('status'));

        DB::table('staff_roles')->where('account_id', $elif)->where('role', 'editor')->update(['revoked_at' => null]);
        $this->assertSame(1, $w->inviteOpen());
        // Tekrar çalıştırılabilir: ikinci çağrı yeni davet üretmez.
        $this->assertSame(0, $w->inviteOpen());
        $this->assertSame('invited', DB::table('work_start_requests')->where('id', $rid)->value('status'));
        $notes = DB::table('notifications')->where('account_id', $author)->where('kind', WorkStartWaitlist::KIND)->get();
        $this->assertEqualsCanonicalizing(['in_app', 'email'], $notes->pluck('channel')->all());

        // E-posta kuyruktan Mailer ile gider; bağlantı sihirbazı eski taleple açar.
        LogMailer::$sent = [];
        app(NotifyService::class)->dispatchDue();
        $mail = collect(LogMailer::$sent)->firstWhere('to', DB::table('accounts')->where('id', $author)->value('email'));
        $this->assertNotNull($mail);
        $this->assertStringContainsString('Türkçe', $mail['subject']);
        $this->assertStringContainsString('talep='.$rid, $mail['body']);
        $this->assertStringContainsString('Bekleyen eser', $mail['body']);
        $this->assertSame(['title' => 'Bekleyen eser'], array_intersect_key($w->prefill($author, $rid), ['title' => 1]));
        $this->assertNull($w->prefill($this->accountId('serpil'), $rid));

        $workId = app(StudioService::class)->create($author, [...$body, 'requestId' => $rid]);
        $row = DB::table('work_start_requests')->where('id', $rid)->first();
        $this->assertSame('used', $row->status);
        $this->assertSame($workId, $row->work_id);
        $this->assertNull($w->prefill($author, $rid));
    }

    // ------------------------------------------------------------------ F10
    public function test_analizde_kucuk_gruplar_gizlenir_kisi_bazinda_veri_donmez(): void
    {
        $a = $this->svc(AnalyticsService::class);
        $p = $a->page($this->accountId('serpil'), ['from' => '2020-01-01', 'to' => '2030-01-01', 'by' => 'level']);
        $this->assertSame(5, $p['minGroup']);
        foreach ($p['breakdown'] as $b) {
            foreach ([$b['writers'], $b['works'], $b['parts']] as $v) {
                $this->assertTrue($v === null || $v >= 5);
            }
        }
        $this->assertSame('forbidden', $this->code(fn () => $a->page($this->accountId('ahmet'), [])));
        // Kırılım yalnızca sabit listeden; bilinmeyen değer varsayılana düşer
        $this->assertSame('level', $a->compute(['by' => 'w.id; DROP TABLE works'])['by']);
        $csv = $a->export($this->accountId('serpil'), ['from' => '2020-01-01', 'to' => '2030-01-01'])['content'];
        $this->assertStringStartsWith('gosterge,kirilim,deger', $csv);
    }

    // ------------------------------------------------------------------ B10, B11, Y-13
    private function applyBody(array $o = []): array
    {
        return ['craft' => 'writer', 'target' => 'producer', 'renewal' => false,
            'resume' => implode(' ', array_map(fn ($i) => "kelime$i", range(1, 25))), 'publications' => [['name' => 'Öykü', 'place' => 'Dergi', 'year' => 2024]],
            'sample' => implode(' ', array_map(fn ($i) => "söz$i", range(1, 110))), 'truth' => true, ...$o];
    }

    public function test_basvuruda_yayin_satiri_yer_yayinevi_ya_da_yildan_biriyle_kabul_edilir(): void
    {
        $apps = $this->svc(ApplicationsService::class);
        $me = $this->account('basvuru-yayin');
        $error = function (string $raw) use ($apps, $me): ?string {
            try {
                // Doğruluk beyanı eksik: satır geçerli olsa da başvuru kaydedilmez
                $apps->apply($me, $this->applyBody(['publications' => ApplicationsService::publications($raw), 'truth' => false]));
            } catch (ApiError $e) {
                return $e->fields['publications'] ?? null;
            }
        };
        $line = 'Ramazan İlmihali; Ufka yolculuk yetişkin kitabının bir bölümü; İstanbul; Server Yayınları; 2021; İstanbul';
        foreach ([$line, "$line\n\n$line", 'Öykü; Dergi; 2024', 'Öykü, Dergi, 2024', 'Öykü, 2024', 'Öykü; Server Yayınları', 'Öykü, İstanbul',
            'Sevgi, Barış; 2020', '1984; Can Yayınları', 'Öykü, 1950', 'Öykü, 2100', 'Öykü, Dergi, 2018-2022'] as $ok) {
            $this->assertNull($error($ok), $ok);
        }
        foreach (['' => 'Min', 'Yalnızca ad' => 'Format', 'Ad 2024' => 'Format', 'Öykü;' => 'Format', '; Dergi; 2024' => 'Format', 'Öykü; 45' => 'Format',
            'Öykü; Dergi; 1949' => 'Year', 'Öykü; 2101' => 'Year', 'Öykü; '.str_repeat('a', 501) => 'Long',
            implode("\n", array_fill(0, 11, $line)) => 'Max'] as $raw => $key) {
            $this->assertSame(t('api.apply.publications'.$key), $error((string) $raw), (string) $raw);
        }
        $this->assertSame([['name' => 'Ramazan İlmihali', 'place' => 'Ufka yolculuk yetişkin kitabının bir bölümü, İstanbul, Server Yayınları, İstanbul', 'year' => 2021]],
            ApplicationsService::publications($line));
        // Yılsız satır kaydedilir, kurul ekranında boş virgül kalmaz
        $apps->apply($me, $this->applyBody(['publications' => ApplicationsService::publications('Yılsız Eser; Server Yayınları')]));
        $this->as('kurul2')->get(href('Y-13'))->assertOk()->assertSee('<li class="s-small">Yılsız Eser, Server Yayınları</li>', false);
    }

    public function test_basvuruda_18_alti_basvuramaz_acikken_ikincisi_olmaz_kurul_kabul_edince_basamak_verilir(): void
    {
        $apps = $this->svc(ApplicationsService::class);
        $board = $this->svc(ApplicationsBoardService::class);
        $minor = $this->account('basvuru-cocuk', '2011-01-01');
        $adult = $this->account('basvuru-yetiskin');
        $this->assertSame('minor', $this->code(fn () => $apps->apply($minor, $this->applyBody())));
        $this->assertSame('validation', $this->code(fn () => $apps->apply($adult, $this->applyBody(['truth' => false]))));
        $id = $apps->apply($adult, $this->applyBody());
        $this->assertSame('open_application', $this->code(fn () => $apps->apply($adult, $this->applyBody())));
        $k2 = $this->accountId('kurul2');
        $k3 = $this->accountId('kurul3');
        $board->verdict($k2, $id, ['verdict' => 'approve', 'note' => null]);
        // Kendi görüşünü yazmadan diğer görüşler görünmez
        $seen = collect($board->list($k3)['items'])->firstWhere('id', $id);
        $this->assertFalse($seen['mineDone']);
        $this->assertSame([], $seen['opinions']);
        $this->assertSame('already_voted', $this->code(fn () => $board->verdict($k2, $id, ['verdict' => 'approve', 'note' => null])));
        // Ret gerekçesiz olmaz
        $this->assertSame('validation', $this->code(fn () => $board->verdict($k3, $id, ['verdict' => 'reject', 'note' => 'kısa'])));
        $board->verdict($k3, $id, ['verdict' => 'approve', 'note' => null]);
        $this->assertSame('approved', DB::table('rank_applications')->where('id', $id)->value('status'));
        $craft = DB::table('account_crafts')->where('account_id', $adult)->where('craft_code', 'writer')->first();
        $this->assertSame('producer', $craft->rank);
        $this->assertNotNull($craft->valid_until);
        $this->assertSame('rank_application.approved', DB::table('audit_log')->where('subject_id', $id)->value('action'));
        // Başvuru kurulunda olmayan editör listeyi göremez; başvuran kendi başvurusunu değerlendiremez
        $this->assertSame('forbidden', $this->code(fn () => $board->list($this->accountId('ahmet'))));
    }

    public function test_superadmin_kurul_basvurusunu_gorur_ama_gorus_yazamaz_kurul_eksikse_ekran_soyler(): void
    {
        $board = $this->svc(ApplicationsBoardService::class);
        $super = $this->accountId('can');
        DB::table('staff_roles')->insert(['id' => Secrets::uuid(), 'account_id' => $super, 'role' => 'superadmin', 'granted_by' => $super,
            'program_id' => DB::table('programs')->value('id'), 'valid_from' => Clock::db(Clock::now()->modify('-1 day'))]);
        $id = $this->svc(ApplicationsService::class)->apply($this->account('basvuru-izlenen'), $this->applyBody());
        $board->verdict($this->accountId('kurul2'), $id, ['verdict' => 'approve', 'note' => null]);
        $seen = collect($board->list($super)['items'])->firstWhere('id', $id);
        $this->assertFalse($seen['votable']);
        $this->assertCount(1, $seen['opinions']);
        $this->assertFalse($board->list($super)['boardShort']);
        $this->assertSame('forbidden', $this->code(fn () => $board->verdict($super, $id, ['verdict' => 'approve', 'note' => null])));
        $this->assertSame('forbidden', $this->code(fn () => $board->recuse($super, $id)));
        // Üstad kurul başvurusunu görmez (yalnızca Usta terfisi)
        $this->assertNull(collect($board->list($this->accountId('serpil'))['items'])->firstWhere('id', $id));
        $page = $this->as('can')->get(href('Y-13'))->assertOk()->assertSee('basvuru-izlenen')->assertSee(t('faz2.board.watchOnly'))
            ->assertDontSee(t('faz2.board.boardShort'));
        $this->assertStringNotContainsString('value="'.$id.'"', $page->getContent());
        DB::table('staff_roles')->where('role', 'applications_board')->update(['revoked_at' => Clock::db()]);
        $this->get(href('Y-13'))->assertOk()->assertSee(t('faz2.board.boardShort'))->assertSee(href('K-06'));
    }

    public function test_cikar_catismasi_beyan_eden_kurul_uyesi_basvuruyu_gormez_gorusten_sonra_geri_cekilen_sinira_sayilir(): void
    {
        $apps = $this->svc(ApplicationsService::class);
        $board = $this->svc(ApplicationsBoardService::class);
        $adult = $this->account('basvuru-catisma');
        $k2 = $this->accountId('kurul2');
        $id = $apps->apply($adult, $this->applyBody());
        DB::table('conflict_declarations')->insert(['id' => Secrets::uuid(), 'declarer_account_id' => $k2, 'subject_account_id' => $adult,
            'reason' => 'kinship']);
        $this->assertNull(collect($board->list($k2)['items'])->firstWhere('id', $id));
        $this->assertSame('not_found', $this->code(fn () => $board->verdict($k2, $id, ['verdict' => 'approve', 'note' => null])));
        $board->verdict($this->accountId('kurul3'), $id, ['verdict' => 'reject', 'note' => 'Örnek metin henüz yeterli değil.']);
        $apps->withdraw($adult, $id);
        $this->assertSame('withdrawn', DB::table('rank_applications')->where('id', $id)->value('status'));
        // Görüş yazıldıktan sonra geri çekilen başvuru sezon sınırına sayılır (sezonda iki başvuru); görüşsüz geri çekilen sayılmaz
        $this->assertFalse($apps->page($adult)['seasonLimitReached']);
        $quiet = $apps->apply($adult, $this->applyBody());
        $apps->withdraw($adult, $quiet);
        $this->assertFalse($apps->page($adult)['seasonLimitReached']);
        $second = $apps->apply($adult, $this->applyBody());
        $board->verdict($this->accountId('kurul3'), $second, ['verdict' => 'reject', 'note' => 'Örnek metin henüz yeterli değil.']);
        $apps->withdraw($adult, $second);
        $this->assertTrue($apps->page($adult)['seasonLimitReached']);
        $this->assertSame('season_limit', $this->code(fn () => $apps->apply($adult, $this->applyBody())));
        // Başkasının başvurusu geri çekilemez
        $other = $this->account('basvuru-baska');
        $this->assertSame('not_found', $this->code(fn () => $apps->withdraw($other, $id)));
    }

    // ------------------------------------------------------------------ F3
    public function test_vardiyayi_koordinator_atar_editor_atayamaz_ayni_vardiyaya_iki_kez_yazilmaz(): void
    {
        $s = $this->svc(ShiftsService::class);
        $serpil = $this->accountId('serpil');
        $elif = $this->accountId('elif');
        $b = ['date' => '2030-06-03', 'slot' => 'evening', 'accountId' => $elif, 'language' => 'tr'];
        $this->assertSame('forbidden', $this->code(fn () => $s->assign($elif, $b)));
        $s->assign($serpil, $b);
        $this->assertSame('already_assigned', $this->code(fn () => $s->assign($serpil, $b)));
        $day = collect($s->page($serpil, '2030-06-03')['days'])->firstWhere('date', '2030-06-03');
        $this->assertCount(1, collect($day['slots'])->firstWhere('slot', 'evening')['shifts']);
        $this->assertSame('validation', $this->code(fn () => $s->assign($serpil, [...$b, 'accountId' => $this->accountId('zeynep')])));
        // Devir gerekçesi kişiseldir: başka editör göremez
        $shift = DB::table('editor_shifts')->where('shift_date', '2030-06-03')->value('id');
        $s->handover($elif, $shift, 'Hastayım, yerime biri bakabilir mi');
        $ahmet = collect(collect($s->page($this->accountId('ahmet'), '2030-06-03')['days'])->firstWhere('date', '2030-06-03')['slots'])->firstWhere('slot', 'evening');
        $this->assertNull($ahmet['shifts'][0]['handoverReason']);
        $this->assertSame('not_found', $this->code(fn () => $s->handover($this->accountId('ahmet'), $shift, 'Benim değil ama')));
        $this->assertSame(1, DB::table('audit_log')->where('subject_id', $shift)->where('action', 'shift.assign')->count());
    }

    // ------------------------------------------------------------------ C8
    private function publishedDecision(): object
    {
        return DB::table('review_decisions as d')->join('submissions as s', 's.id', '=', 'd.submission_id')->join('work_parts as p', 'p.id', '=', 's.part_id')
            ->leftJoin('second_reviews as r', 'r.decision_id', '=', 'd.id')->whereNull('r.id')
            ->where('d.outcome', 'publish')->where('d.decider_kind', 'editor')->where('p.status', 'published')
            ->orderBy('d.created_at')->first(['d.id', 'd.decided_by', 'd.created_at', 'p.id as part_id']);
    }

    public function test_ikinci_incelemede_ilk_karar_once_gizli_ilk_editor_alamaz_uyusmazlik_kurula_gider(): void
    {
        $sr = $this->svc(SecondReviewService::class);
        $d = $this->publishedDecision();
        $rid = Secrets::uuid();
        DB::table('second_reviews')->insert(['id' => $rid, 'decision_id' => $d->id, 'origin' => 'weekly']);
        $elif = $this->accountId('elif');
        $this->assertSame($this->accountId('ahmet'), $d->decided_by);
        // İlk kararı veren editör üstlenemez; koordinatör olarak listeyi görür ama inceleyemez
        $this->assertSame('not_found', $this->code(fn () => $sr->page($d->decided_by, $rid)));
        $page = $sr->page($elif, $rid);
        $this->assertNull($page['current']['result']);
        $this->assertSame($elif, DB::table('second_reviews')->where('id', $rid)->value('reviewer_account_id'));
        $sr->save($elif, $rid, ['outcome' => 'reject', 'note' => 'Rehbere aykırı bir pasaj var.']);
        $after = $sr->page($elif, $rid)['current']['result'];
        $this->assertFalse($after['agrees']);
        $this->assertSame('publish', $after['first']);
        $this->assertTrue($after['boardCaseOpened']);
        $case = DB::table('board_cases')->where('id', DB::table('second_reviews')->where('id', $rid)->value('board_case_id'))->first();
        $this->assertSame('part', $case->subject_type);
        $this->assertSame($d->part_id, $case->subject_id);
        $this->assertSame('second_review_mismatch', $case->reason);
        $this->assertSame('already_reviewed', $this->code(fn () => $sr->save($elif, $rid, ['outcome' => 'publish', 'note' => null])));
        // Yazar ikinci inceleme ekranına giremez
        $this->assertSame('forbidden', $this->code(fn () => $sr->page($this->accountId('zeynep'))));
    }

    public function test_haftalik_orneklem_son_yedi_gunden_alinir_ayni_karar_iki_kez_orneklenmez(): void
    {
        $sr = $this->svc(SecondReviewService::class);
        $d = $this->publishedDecision();
        $now = Clock::parse($d->created_at)->modify('+1 day');
        $n = $sr->sampleWeek($now, fn () => 0.5);
        $this->assertGreaterThanOrEqual(1, $n);
        $this->assertSame(0, $sr->sampleIfDue($now));
        $this->assertSame(['b', 'a'], SecondReviewService::weightedSample([['item' => 'a', 'weight' => 1], ['item' => 'b', 'weight' => 5]], 2, fn () => 0.5));
    }

    // ------------------------------------------------------------------ E7
    private function awardedAdultWork(string $birth = '1990-01-01'): object
    {
        $w = DB::table('awards as a')->join('works as w', 'w.id', '=', 'a.work_id')->where('a.season_id', self::SEASON_2026)
            ->whereNotNull('a.announced_at')->whereNull('a.revoked_at')->orderBy('w.title')->first(['w.id', 'w.author_account_id', 'w.title']);
        DB::table('accounts')->where('id', $w->author_account_id)->update(['birth_date' => $birth]);

        return $w;
    }

    public function test_antoloji_izni_yazara_sorulur_baskidan_once_geri_alinir_basilinca_kilitlenir(): void
    {
        $admin = $this->svc(AnthologyAdminService::class);
        $an = $this->svc(AnthologyService::class);
        $serpil = $this->accountId('serpil');
        $w = $this->awardedAdultWork();
        $this->assertSame('validation', $this->code(fn () => $admin->create($serpil, self::SEASON_2026, ['title' => 'Sınama kitabı',
            'respondBy' => Clock::now()->modify('-1 day'), 'workIds' => [$w->id]])));
        $this->assertSame('validation', $this->code(fn () => $admin->create($serpil, self::SEASON_2026, ['title' => 'Sınama kitabı',
            'respondBy' => Clock::now()->modify('+10 days'), 'workIds' => [Secrets::uuid()]])));
        $admin->create($serpil, self::SEASON_2026, ['title' => 'Sınama kitabı', 'scope' => 'Basılı, 500 adet.', 'respondBy' => Clock::now()->modify('+10 days'),
            'workIds' => [$w->id]]);
        $item = DB::table('anthology_items as i')->join('anthologies as a', 'a.id', '=', 'i.anthology_id')->where('a.title', 'Sınama kitabı')->first(['i.id', 'a.id as book']);
        // Başkası daveti göremez
        $this->assertSame('not_found', $this->code(fn () => $an->invitation($this->accountId('zeynep'), $item->id)));
        $this->assertSame('invited', $an->invitation($w->author_account_id, $item->id)['status']);
        $this->assertSame('validation', $this->code(fn () => $an->respond($w->author_account_id, $item->id, ['consent' => true, 'displayName' => 'real_name'])));
        $an->respond($w->author_account_id, $item->id, ['consent' => true, 'displayName' => 'pen_name', 'contact' => 'telif@ornek.qlm']);
        $row = DB::table('anthology_items')->where('id', $item->id)->first();
        $this->assertSame('licensed', $row->status);
        $this->assertNotNull($row->contact_enc);
        $this->assertStringNotContainsString('telif@', (string) $row->contact_enc);
        $this->assertSame('already_answered', $this->code(fn () => $an->respond($w->author_account_id, $item->id, ['consent' => false])));
        $an->withdraw($w->author_account_id, $item->id);
        $this->assertSame('declined', DB::table('anthology_items')->where('id', $item->id)->value('status'));
        $this->assertNotNull(DB::table('content_licenses')->where('id', $row->license_id)->value('revoked_at'));
        // Dosya izinli eserleri içerir; basıldıktan sonra izin değişmez
        $this->assertStringStartsWith('# Sınama kitabı', $admin->export($serpil, $item->book)['content']);
        $admin->printed($serpil, $item->book);
        $this->assertSame('printed', DB::table('anthologies')->where('id', $item->book)->value('status'));
        $this->assertSame('not_licensed', $this->code(fn () => $an->withdraw($w->author_account_id, $item->id)));
        $this->assertSame('forbidden', $this->code(fn () => $admin->page($this->accountId('ahmet'), self::SEASON_2026)));
    }

    public function test_antolojide_18_alti_yazar_yanit_veremez_veli_onayi_istenir(): void
    {
        $admin = $this->svc(AnthologyAdminService::class);
        $w = $this->awardedAdultWork('2014-01-01');
        $admin->create($this->accountId('serpil'), self::SEASON_2026, ['title' => 'Çocuk kitabı', 'respondBy' => Clock::now()->modify('+10 days'), 'workIds' => [$w->id]]);
        $item = DB::table('anthology_items as i')->join('anthologies as a', 'a.id', '=', 'i.anthology_id')->where('a.title', 'Çocuk kitabı')->value('i.id');
        $inv = app(AnthologyService::class)->invitation($w->author_account_id, $item);
        $this->assertTrue($inv['minor']);
        $this->assertNull($inv['realName']);
        $this->assertSame('guardian_responds', $this->code(fn () => app(AnthologyService::class)->respond($w->author_account_id, $item, ['consent' => true])));
    }

    // ------------------------------------------------------------------ A6
    public function test_ogretmen_onayi_kurumu_dogrular_gorevli_kendi_kaydina_karar_veremez(): void
    {
        $t = $this->svc(TeachersAdminService::class);
        $serpil = $this->accountId('serpil');
        $inst = Secrets::uuid();
        DB::table('institutions')->insert(['id' => $inst, 'kind' => 'school', 'name' => 'Sınama Lisesi', 'region_code' => 'TR', 'city' => 'Bursa']);
        $teacher = $this->account('ogretmen-aday');
        foreach ([$teacher, $serpil] as $acc) {
            DB::table('institution_members')->insert(['institution_id' => $inst, 'account_id' => $acc, 'member_role' => 'teacher', 'position' => 'Edebiyat öğretmeni',
                'evidence_kind' => 'email', 'evidence' => 'ad@okul.k12.tr', 'requested_at' => Clock::db()]);
        }
        $this->assertSame('own_record', $this->code(fn () => $t->decide($serpil, $inst, $serpil, ['action' => 'approve'])));
        $this->assertSame('validation', $this->code(fn () => $t->decide($serpil, $inst, $teacher, ['action' => 'reject', 'reason' => 'yok'])));
        $this->assertSame('conflict', $this->code(fn () => $t->decide($serpil, $inst, $teacher, ['action' => 'end', 'reason' => 'Görev bitti.'])));
        $t->decide($serpil, $inst, $teacher, ['action' => 'approve']);
        $this->assertNotNull(DB::table('institutions')->where('id', $inst)->value('verified_at'));
        $this->assertSame(1, DB::table('audit_log')->where('subject_id', $teacher)->where('action', 'teacher.approve')->count());
        $this->assertSame('forbidden', $this->code(fn () => $t->page($this->accountId('ahmet'))));
    }

    public function test_atolyede_taslak_paylasimi_ve_yapilandirilmis_geri_bildirim(): void
    {
        $w = $this->svc(WorkshopService::class);
        $f = $this->svc(WorkshopFeedbackService::class);
        $w->create($this->accountId('serpil'), $this->workshopBody(['hostId' => $this->accountId('mentor1'), 'capacity' => 5]));
        $id = DB::table('workshops')->where('title', 'Sınama atölyesi')->value('id');
        $a = $this->account('taslak-a');
        $b = $this->account('taslak-b');
        $out = $this->account('taslak-disarida');
        $w->register($a, $id);
        $w->register($b, $id);
        $this->assertSame('workshop_not_member', $this->code(fn () => $f->share($out, $id, 'draft', str_repeat('Bir taslak. ', 5))));
        $draft = $f->share($a, $id, 'draft', str_repeat('Bir taslak. ', 5));
        $this->assertCount(1, $f->drafts($b, $id));
        $this->assertSame('workshop_not_member', $this->code(fn () => $f->drafts($out, $id)));
        $this->assertSame('workshop_own_draft', $this->code(fn () => $f->give($a, $draft, 'İyi', 'Kısa', 'Uzat')));
        $f->give($b, $draft, 'Dil akıcı', 'Sonu aceleci', 'Son sahneyi genişlet');
        $this->assertSame('workshop_feedback_once', $this->code(fn () => $f->give($b, $draft, 'İyi', 'Kısa', 'Uzat')));
        $this->assertSame('validation', $this->code(fn () => $f->give($b, $draft, '', 'x', 'y')));
        $this->assertCount(1, $f->received($a, $draft));
        $this->assertSame('not_found', $this->code(fn () => $f->received($b, $draft)));
    }
}
