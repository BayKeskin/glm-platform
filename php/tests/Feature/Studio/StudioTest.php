<?php

namespace Tests\Feature\Studio;

use App\Modules\Notify\NotifyService;
use App\Modules\Works\CalendarService;
use App\Modules\Works\DraftService;
use App\Modules\Works\StudioService;
use App\Modules\Works\SubmitService;
use App\Support\ApiError;
use App\Support\Clock;
use App\Support\Secrets;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Stüdyo yazımı (works.test.ts ve security.test.ts): eser başlatma, taslak, gönderim, zamanlama, takvim, beyan.
 * TS sınamaları sıralı ve ortak durumluydu; burada her sınama kendi durumunu kurar (işlem sonunda geri alınır).
 */
class StudioTest extends TestCase
{
    private const WED = '2027-03-10T10:00:00+03:00';

    private string $adult;

    private string $child;

    private StudioService $studio;

    private DraftService $drafts;

    private SubmitService $submits;

    private CalendarService $calendars;

    protected function setUp(): void
    {
        parent::setUp();
        $this->at(self::WED);
        $this->adult = $this->account('s4-yetiskin', '1990-04-01');
        $this->child = $this->account('s4-cocuk', '2015-06-01');
        $this->studio = app(StudioService::class);
        $this->drafts = app(DraftService::class);
        $this->submits = app(SubmitService::class);
        $this->calendars = app(CalendarService::class);
    }

    private function at(string $t): void
    {
        Clock::freeze(new DateTimeImmutable($t));
    }

    private function account(string $pen, string $birth): string
    {
        $id = Secrets::uuid();
        DB::table('accounts')->insert(['id' => $id, 'email' => $pen.'@ornek.qlm', 'status' => 'active', 'birth_date' => $birth,
            'region_code' => 'TR', 'ui_language' => 'tr', 'timezone' => 'Europe/Istanbul']);
        DB::table('profiles')->insert(['account_id' => $id, 'pen_name' => $pen, 'content_languages' => '["tr"]']);

        return $id;
    }

    private function body(array $o = []): array
    {
        return [...['section' => 'everyone', 'genre' => 'story', 'level' => 'high', 'language' => 'tr', 'title' => 'Deneme Eseri',
            'synopsis' => 'Kısa bir tanıtım.', 'estimatedParts' => 10, 'originalConfirmed' => true, 'licenseConsent' => true,
            'rulesConsent' => true], ...$o];
    }

    /** Hata kodu ya da 'ok' (TS sınamasındaki code()). */
    private function code(callable $fn): string
    {
        try {
            $fn();
        } catch (ApiError $e) {
            return $e->errorCode;
        }

        return 'ok';
    }

    private function work(string $owner, array $o = []): string
    {
        return $this->studio->create($owner, $this->body($o));
    }

    private function part(string $workId, int $no): object
    {
        return DB::table('work_parts')->where('work_id', $workId)->where('part_no', $no)->first();
    }

    private function save(string $owner, string $workId, int $no, string $text, ?string $title = null): array
    {
        $v = (int) (DB::table('work_parts')->where('work_id', $workId)->where('part_no', $no)->value('draft_version') ?? 0);

        return $this->drafts->save($owner, $workId, $no, ['title' => $title, 'text' => $text, 'baseVersion' => $v]);
    }

    private const OK = ['isFinal' => false, 'confirmFinal' => false];

    private function sched(string $t): array
    {
        return self::OK + ['scheduledFor' => (new DateTimeImmutable($t))->setTimezone(new \DateTimeZone('UTC'))];
    }

    /** İlk iki bölümü gönderilmiş (1: Çarşamba, 2: Perşembe 09.00) bölümlü eser. */
    private function sentWork(): string
    {
        $w = $this->work($this->adult);
        $this->save($this->adult, $w, 1, 'Kısa bir bölüm metni.');
        $this->submits->submit($this->adult, $w, 1, self::OK);
        $this->save($this->adult, $w, 2, 'İkinci bölüm.');
        $this->submits->submit($this->adult, $w, 2, $this->sched('2027-03-11T09:00:00+03:00'));
        $this->at('2027-03-11T09:30:00+03:00');
        $this->submits->runDue();
        $this->at(self::WED);

        return $w;
    }

    public function test_senaryo_turu_en_az_yazar_kademesi_ister(): void
    {
        $owner = $this->account('senarist', '1990-02-02');
        DB::table('account_crafts')->updateOrInsert(['account_id' => $owner, 'craft_code' => 'writer'], ['rank' => 'candidate']);
        $b = ['genre' => 'script', 'estimatedParts' => null, 'title' => 'Kısa Film'];
        $this->assertSame('genre_rank', $this->code(fn () => $this->work($owner, $b)));
        DB::table('account_crafts')->where('account_id', $owner)->where('craft_code', 'writer')->update(['rank' => 'producer']);
        $this->assertNotSame('genre_rank', $this->code(fn () => $this->work($owner, $b))); // kategori açılana dek 'category_closed'
    }

    public function test_eser_yolu_secilir_varsayilan_tema_yoludur(): void
    {
        $owner = $this->adult;
        $theme = $this->work($owner);
        $free = $this->work($owner, ['path' => 'free', 'genre' => 'essay', 'estimatedParts' => null, 'title' => 'Serbest Eser']);
        $this->assertSame('theme', DB::table('works')->where('id', $theme)->value('path'));
        $this->assertSame('free', DB::table('works')->where('id', $free)->value('path'));
    }

    public function test_ilk_giriste_aday_olunur_ikinci_giriste_karsilama_yoktur(): void
    {
        $a = $this->studio->home($this->adult);
        $this->assertTrue($a['firstVisit']);
        $this->assertSame('Yazar Adayı', $a['ranks'][0]['title']);
        $this->assertSame('writing', $a['season']['phase']);
        $this->assertFalse($this->studio->home($this->adult)['firstVisit']);
    }

    public function test_sihirbaz_yasa_gore_duzey_kabulsuz_yazarlar_bolumu_cocukta_haftalik_sinir(): void
    {
        $o = $this->studio->options($this->child);
        $lv = collect($o['levels'])->keyBy('code');
        $this->assertFalse($lv['adult']['allowed']);
        $this->assertTrue($lv['middle']['allowed']);
        $this->assertSame(2, $o['weeklyLimit']);
        $this->assertFalse($o['paceChoice']);
        $au = $this->studio->options($this->adult);
        $this->assertSame('no_acceptance', collect($au['sections'])->firstWhere('code', 'authors')['reason']);
        $this->assertNull($au['weeklyLimit']);
    }

    public function test_eser_baslatma_kurallari(): void
    {
        $this->assertSame('ai_generated', $this->code(fn () => $this->work($this->adult, ['aiGenerated' => true])));
        $this->assertSame('no_acceptance', $this->code(fn () => $this->work($this->adult, ['section' => 'authors'])));
        $this->assertSame('validation', $this->code(fn () => $this->work($this->child, ['level' => 'adult'])));
        $this->assertSame('category_closed', $this->code(fn () => $this->work($this->adult, ['level' => 'primary'])));
        $this->assertSame('validation', $this->code(fn () => $this->work($this->adult, ['estimatedParts' => null])));

        $id = $this->work($this->adult, ['aiSpellcheck' => true]);
        $w = $this->studio->work($this->adult, $id);
        $this->assertFalse($w['noncompeting']);
        $this->assertTrue($w['ai']['spellcheck']);
        $this->assertSame('platform', $w['licenses'][0]['kind']);
        $this->assertSame(1, $w['nextPartNo']);

        // ikinci bölümlü eser: hak dolu; yarışma dışı olarak açılabilir
        $this->assertSame('limit_full', $this->code(fn () => $this->work($this->adult, ['title' => 'İkinci'])));
        $nc = $this->work($this->adult, ['title' => 'İkinci', 'noncompeting' => true]);
        $this->assertSame('chosen', $this->studio->work($this->adult, $nc)['noncompetingReason']);
        // ödül beyanı "aldı" ise kendiliğinden yarışma dışı
        $prior = $this->work($this->adult, ['genre' => 'essay', 'priorAward' => true, 'estimatedParts' => null]);
        $this->assertTrue($this->studio->work($this->adult, $prior)['noncompeting']);
    }

    public function test_taslak_kaydi_surum_cakismasi_geri_donusum_ve_silme(): void
    {
        $w = $this->work($this->adult);
        $this->assertSame('not_found', $this->code(fn () => $this->drafts->state($this->adult, $w, 3))); // sıradaki numara 1
        $e0 = $this->drafts->state($this->adult, $w, 1);
        $this->assertSame(0, $e0['version']);
        $this->assertSame('', $e0['text']);
        $s1 = $this->drafts->save($this->adult, $w, 1, ['title' => 'Başlangıç', 'text' => "Bir *iki* üç.\n\n***\n\nDört.", 'baseVersion' => 0]);
        $this->assertSame(1, $s1['version']);
        $this->assertSame(4, $s1['words']);
        // başka cihaz eski sürümle yazarsa çakışır
        $this->assertSame('draft_conflict', $this->code(fn () => $this->drafts->save($this->adult, $w, 1, ['title' => null, 'text' => 'Eski', 'baseVersion' => 0])));
        $s2 = $this->drafts->save($this->adult, $w, 1, ['title' => null, 'text' => 'Bir iki üç dört beş.', 'baseVersion' => 1]);
        $this->assertSame(2, $s2['version']);
        $this->assertTrue($this->drafts->state($this->adult, $w, 1)['canDelete']);
        $this->drafts->remove($this->adult, $w, 1);
        $this->assertNull($this->drafts->state($this->adult, $w, 1)['status']);
        // başkası göremez
        $this->assertSame('not_found', $this->code(fn () => $this->drafts->state($this->child, $w, 1)));
    }

    public function test_kaynaktan_secilen_ayet_kunyesi_sunucuda_kaynak_kaydindan_alinir(): void
    {
        $src = DB::table('scripture_sources')->where('kind', 'quran')->whereNotNull('verified_at')->whereNull('unusable_reason')
            ->whereNull('replaced_by')->first(['id', 'ref_label']);
        $this->assertGreaterThanOrEqual(2, count(DraftService::scripture('emanet', 'tr')));
        $doc = DraftService::toDoc("{{alıntı:{$src->id}|uydurma künye|sahte metin}}\n\n{{alıntı:|Elle|Kendi metnim}}", 'prose', 'tr');
        [$a, $b] = $doc['content'];
        $this->assertSame($src->ref_label, $a['ref']);
        $this->assertNull($b['sourceId']);
    }

    public function test_gonderim_degistirilemez_surum_gunluk_hak_zamanlama_ve_calisan(): void
    {
        $w = $this->work($this->adult);
        $this->assertSame('not_found', $this->code(fn () => $this->submits->submit($this->adult, $w, 1, self::OK))); // bölüm yok
        $this->save($this->adult, $w, 1, '');
        $this->assertSame('empty', $this->submits->check($this->adult, $w, 1)['blocker']);
        $this->assertSame('empty', $this->code(fn () => $this->submits->submit($this->adult, $w, 1, self::OK)));
        $this->save($this->adult, $w, 1, 'Kısa bir bölüm metni.', 'Bir');
        $c = $this->submits->check($this->adult, $w, 1);
        $this->assertNull($c['blocker']);
        $this->assertFalse($c['countsToList']); // 300 kelimenin altı

        $this->assertSame('submitted', $this->submits->submit($this->adult, $w, 1, self::OK)['status']);
        $part = $this->part($w, 1);
        $this->assertSame('submitted', $part->status);
        $this->assertEquals(new DateTimeImmutable(self::WED), Clock::parse($part->first_submitted_at));
        $this->assertSame(1, DB::table('part_revisions')->where('part_id', $part->id)->count());
        $sub = DB::table('submissions')->where('part_id', $part->id)->first();
        $this->assertSame('queued_screening', $sub->status);
        $this->assertSame(24 * 3600, Clock::parse($sub->due_at)->getTimestamp() - Clock::parse($sub->submitted_at)->getTimestamp());
        // gönderilmiş bölüm salt okunur, çift gönderim engelli
        $this->assertSame('not_editable', $this->code(fn () => $this->drafts->save($this->adult, $w, 1, ['title' => null, 'text' => 'x', 'baseVersion' => 2])));
        $this->assertSame('not_editable', $this->code(fn () => $this->submits->submit($this->adult, $w, 1, self::OK)));

        // aynı gün ikinci bölüm: yalnızca zamanlama
        $this->save($this->adult, $w, 2, 'İkinci bölüm.');
        $this->assertTrue($this->submits->check($this->adult, $w, 2)['scheduleOnly']);
        $this->assertSame('today_sent', $this->code(fn () => $this->submits->submit($this->adult, $w, 2, self::OK)));
        $this->assertSame('day_taken', $this->code(fn () => $this->submits->submit($this->adult, $w, 2, $this->sched('2027-03-10T20:00:00+03:00'))));
        $this->assertSame('scheduled', $this->submits->submit($this->adult, $w, 2, $this->sched('2027-03-11T09:00:00+03:00'))['status']);
        // zamanlama saatini değiştir ve iptal et
        $this->submits->reschedule($this->adult, $w, 2, $this->sched('2027-03-11T12:00:00+03:00')['scheduledFor']);
        $this->submits->cancelSchedule($this->adult, $w, 2);
        $this->assertSame('draft', $this->part($w, 2)->status);
        $this->submits->submit($this->adult, $w, 2, $this->sched('2027-03-11T09:00:00+03:00'));

        // saat gelince çalışan gönderir; gönderim saati zamanlanan saattir
        $this->at('2027-03-11T09:30:00+03:00');
        $this->assertGreaterThanOrEqual(1, $this->submits->runDue());
        $p2 = $this->part($w, 2);
        $this->assertSame('submitted', $p2->status);
        $this->assertEquals(new DateTimeImmutable('2027-03-11T09:00:00+03:00'), Clock::parse($p2->first_submitted_at));
    }

    public function test_zamanli_gonderim_aninda_engel_varsa_bolum_taslaga_doner_ve_yazara_bildirilir(): void
    {
        $w = $this->work($this->adult);
        $this->save($this->adult, $w, 1, 'Bir iki üç.');
        $this->submits->submit($this->adult, $w, 1, $this->sched('2027-03-11T09:00:00+03:00'));
        DB::table('accounts')->where('id', $this->adult)->update(['status' => 'suspended']);
        $this->at('2027-03-11T09:30:00+03:00');
        $this->assertSame(0, $this->submits->runDue());
        $p = $this->part($w, 1);
        $this->assertSame('draft', $p->status);
        $this->assertSame('suspended', $p->schedule_failed_reason);
        $this->assertSame('suspended', $this->drafts->state($this->adult, $w, 1)['scheduleFailed']);
        $n = DB::table('notifications')->where('account_id', $this->adult)->where('kind', 'schedule_failed')->first();
        $this->assertNotNull($n);
        $this->assertSame(href('S-04', ['workId' => $w, 'partNo' => 1]), NotifyService::target('schedule_failed', json_decode($n->payload, true)));
    }

    public function test_gonderimi_geri_alma_ilk_gonderimde_saat_sifirlanir_inceleme_baslayinca_alinamaz(): void
    {
        $w = $this->sentWork();
        $this->submits->withdraw($this->adult, $w, 1);
        $p = $this->part($w, 1);
        $this->assertSame('draft', $p->status);
        $this->assertNull($p->first_submitted_at);
        $this->submits->submit($this->adult, $w, 1, self::OK); // yeniden gönder: sürüm 2
        $this->assertSame(2, DB::table('part_revisions')->where('part_id', $p->id)->count());
        DB::table('submissions')->where('part_id', $p->id)->where('status', 'queued_screening')->update(['status' => 'in_review']);
        $this->assertSame('not_withdrawable', $this->code(fn () => $this->submits->withdraw($this->adult, $w, 1)));
    }

    public function test_donem_kapaliysa_gonderim_yok_tamamlama_doneminde_yalnizca_son_bolum(): void
    {
        $w = $this->sentWork();
        $this->save($this->adult, $w, 3, 'Üçüncü.');
        $this->at('2027-05-03T10:00:00+03:00'); // yazım bitti
        $this->assertSame('phase_closed', $this->submits->check($this->adult, $w, 3)['blocker']);
        $this->at('2027-02-03T10:00:00+03:00');
        $this->assertNotSame('phase_closed', $this->submits->check($this->adult, $w, 3)['blocker']);
        DB::table('seasons')->where('season_year', 2027)->update(['status' => 'completion', 'completion_ends_at' => '2027-05-31 21:00:00']);
        $this->at('2027-05-03T10:00:00+03:00');
        $this->assertSame('final_required', $this->submits->check($this->adult, $w, 3)['blocker']);
        $this->assertSame('final_required', $this->code(fn () => $this->submits->submit($this->adult, $w, 3, self::OK)));
        $this->assertSame('confirm_final', $this->code(fn () => $this->submits->submit($this->adult, $w, 3, ['isFinal' => true] + self::OK)));
        $this->assertSame('submitted', $this->submits->submit($this->adult, $w, 3, ['isFinal' => true, 'confirmFinal' => true])['status']);
    }

    public function test_10_13_yasta_haftalik_iki_bolum_siniri(): void
    {
        $w = $this->work($this->child, ['level' => 'middle', 'title' => 'Çocuk Hikâyesi', 'noncompeting' => true]);
        foreach ([1 => '2027-03-08', 2 => '2027-03-09'] as $no => $day) {
            $this->at($day.'T10:00:00+03:00');
            $this->save($this->child, $w, $no, "Bölüm {$no}.");
            $this->submits->submit($this->child, $w, $no, self::OK);
        }
        $this->at(self::WED);
        $this->save($this->child, $w, 3, 'Üçüncü.');
        $c = $this->submits->check($this->child, $w, 3);
        $this->assertSame('weekly_limit', $c['blocker']);
        $this->assertSame(2, $c['week']['limit']);
        $this->assertSame('2027-03-14T21:00:00+00:00', $c['nextAvailableAt']->format(DATE_ATOM)); // pazartesi 00:00 (+03)
        $this->assertSame('weekly_limit', $this->code(fn () => $this->submits->submit($this->child, $w, 3, self::OK)));
    }

    public function test_takvim_ve_uc_gun_kurali(): void
    {
        $w = $this->sentWork();
        $this->at('2027-03-13T10:00:00+03:00'); // cumartesi; son gönderim 11'i
        $cal = $this->calendars->calendar($this->adult, $w);
        $days = collect($cal['days'])->keyBy('date');
        $this->assertSame('2027-03-13', $cal['today']);
        $this->assertFalse($cal['cadence']['delisted']);
        $this->assertSame('review', $days['2027-03-10']['kind']);
        $this->assertTrue($days['2027-03-12']['missed']);
        $this->at('2027-03-16T10:00:00+03:00'); // 12, 13, 14, 15 boş
        $this->assertTrue($this->calendars->calendar($this->adult, $w)['cadence']['delisted']);
    }

    public function test_yapay_zeka_beyani_guncellenir_ve_denetim_kaydina_yazilir(): void
    {
        $w = $this->work($this->adult);
        $this->studio->patch($this->adult, $w, ['aiIdeation' => true, 'synopsis' => 'Yeni tanıtım.']);
        $s = $this->studio->work($this->adult, $w);
        $this->assertTrue($s['ai']['ideation']);
        $this->assertFalse($s['ai']['none']);
        $this->assertSame('Yeni tanıtım.', $s['synopsis']);
        $this->assertSame('ai_generated', $this->code(fn () => $this->studio->patch($this->adult, $w, ['aiGenerated' => true])));
        $this->assertSame(1, DB::table('audit_log')->where('subject_id', $w)->count());
        // Beyan değişmeden kaydedilirse tarih ve denetim kaydı yazılmaz.
        $this->studio->patch($this->adult, $w, ['aiIdeation' => true]);
        $this->assertSame(1, DB::table('audit_log')->where('subject_id', $w)->count());
    }

    // ------------------------------------------------------------------ security.test.ts
    // TS'de iki istek aynı anda koşuyordu; burada tek bağlantı olduğundan art arda koşar. Eşzamanlılığı hesap satırı
    // kilidi (lockForUpdate) korur; sınama kilidin altında yeniden sayımı doğrular.

    public function test_katilim_hakki_eszamanli_iki_sihirbaz_ayni_hakki_iki_kez_kullanamaz(): void
    {
        $a = $this->account('g4-yetiskin', '1990-04-01');
        $res = [$this->code(fn () => $this->work($a, ['title' => 'Bir'])), $this->code(fn () => $this->work($a, ['title' => 'İki']))];
        sort($res);
        $this->assertSame(['limit_full', 'ok'], $res);
        $this->assertSame(1, DB::table('works')->where('author_account_id', $a)->where('is_noncompeting', false)->count());
    }

    public function test_cocukta_haftalik_sinir_ayri_eserlerden_eszamanli_gonderimle_asilamaz(): void
    {
        $c = $this->account('g4-cocuk', '2015-06-01');
        $ids = [];
        foreach (['A', 'B', 'C'] as $t) {
            $id = $this->work($c, ['title' => "Çocuk {$t}", 'level' => 'middle', 'noncompeting' => true]);
            $this->save($c, $id, 1, 'Bir iki üç dört beş.');
            $ids[] = $id;
        }
        $this->submits->submit($c, $ids[0], 1, self::OK);
        $res = [$this->code(fn () => $this->submits->submit($c, $ids[1], 1, self::OK)),
            $this->code(fn () => $this->submits->submit($c, $ids[2], 1, self::OK))];
        sort($res);
        $this->assertSame(['ok', 'weekly_limit'], $res, 'haftalık iki bölüm sınırı korunur');
    }
}
