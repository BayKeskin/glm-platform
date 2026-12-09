<?php

namespace Tests\Feature\Review;

use App\Modules\Ai\AiError;
use App\Modules\Ai\AiProvider;
use App\Modules\Ai\AiRefused;
use App\Modules\Review\GuideService;
use App\Modules\Review\MetricsService;
use App\Modules\Review\ReviewBase;
use App\Modules\Review\ReviewService;
use App\Modules\Review\ScreeningService;
use App\Modules\Works\ReviewStatusService;
use App\Modules\Works\StudioService;
use App\Support\ApiError;
use App\Support\Clock;
use App\Support\Secrets;
use DateTimeImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Sınama sağlayıcısı: yanıtı ya da hatayı dışarıdan verilir. */
class FakeProvider extends AiProvider
{
    public int $calls = 0;

    public string $lastUser = '';

    /** @var \Closure():string */
    public \Closure $next;

    public function __construct()
    {
        parent::__construct('fake', 'fake-1');
        $this->next = fn () => '{"flag":"green","note":"Sorun yok.","findings":[]}';
    }

    public function complete(string $system, string $user, int $maxTokens, int $timeout = 60): array
    {
        $this->calls++;
        $this->lastUser = $user;

        return ['text' => ($this->next)(), 'tokensIn' => 10, 'tokensOut' => 5];
    }
}

/**
 * Yayın denetimi (review.test.ts): ön tarama, kuyruk, kilit, karar, düzeltme, düzey, kurul, yazım düzeltmesi,
 * rehber, göstergeler ve tanıtım. Her sınama kendi durumunu kurar; işlem sonunda geri alınır.
 */
class ReviewTest extends TestCase
{
    private const NOW = '2027-03-12T10:00:00+03:00';

    private const TEXT = "Posta kutusuna her gece bir mektup bırakılıyordu ve kimse göndereni görmemişti. Yalnızca kâğıdın kokusu hep aynıydı, sabaha kadar odanın içinde kalıyordu.\n\nHasan bir gece nöbet tuttu. Sabaha doğru kapı çalındı ama kapıda kimse yoktu, yalnızca yerde sıcak bir zarf duruyordu.";

    private FakeProvider $fake;

    private ScreeningService $screening;

    private ReviewService $review;

    private ReviewStatusService $author;

    private string $editor;

    private string $editor2;

    private string $coordinator;

    private string $writer;

    private string $seasonId;

    private string $categoryId;

    private static int $counter = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Clock::freeze(new DateTimeImmutable(self::NOW));
        $this->fake = new FakeProvider;
        $this->app->instance(AiProvider::class, $this->fake);
        $this->screening = app(ScreeningService::class);
        $this->review = app(ReviewService::class);
        $this->author = app(ReviewStatusService::class);
        // Tohumdaki bekleyen gönderimler önce taranır: sınamanın sağlayıcı sayımı yalnız kendi gönderimlerini görsün.
        $this->screening->runDue(50);
        $this->seasonId = (string) DB::table('seasons')->where('season_year', 2027)->value('id');
        $this->categoryId = (string) DB::table('categories')->where('season_id', $this->seasonId)->where('genre_code', 'story')
            ->where('level_code', 'high')->value('id');
        $this->editor = $this->account('s5-editor');
        $this->editor2 = $this->account('s5-editor2');
        $this->coordinator = $this->account('s5-koordinator');
        $this->writer = $this->account('s5-yazar');
        foreach ([[$this->editor, 'editor'], [$this->editor2, 'editor'], [$this->coordinator, 'coordinator']] as [$a, $role]) {
            DB::table('staff_roles')->insert(['id' => Secrets::uuid(), 'account_id' => $a, 'role' => $role]);
        }
        foreach ([$this->editor, $this->editor2] as $e) {
            DB::table('guide_acknowledgements')->insert(['account_id' => $e, 'language_code' => 'tr', 'version' => 1]);
        }
    }

    private function account(string $pen, string $birth = '1990-04-01'): string
    {
        $id = Secrets::uuid();
        DB::table('accounts')->insert(['id' => $id, 'email' => $pen.'@ornek.qlm', 'status' => 'active', 'birth_date' => $birth,
            'region_code' => 'TR', 'ui_language' => 'tr', 'timezone' => 'Europe/Istanbul']);
        DB::table('profiles')->insert(['account_id' => $id, 'pen_name' => $pen, 'content_languages' => '["tr"]']);

        return $id;
    }

    private static function doc(string $text): array
    {
        return ['type' => 'doc', 'content' => array_map(fn ($t) => ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $t]]],
            explode("\n\n", $text))];
    }

    /** Ön taramaya hazır (queued_screening) bir gönderim açar. */
    private function submission(string $authorId, string $text, array $o = []): array
    {
        $workId = $o['workId'] ?? null;
        if (! $workId) {
            $workId = Secrets::uuid();
            DB::table('works')->insert(['id' => $workId, 'author_account_id' => $authorId, 'season_id' => $this->seasonId,
                'category_id' => $this->categoryId, 'genre_code' => 'story', 'level_code' => 'high', 'section' => 'everyone',
                'language_code' => 'tr', 'is_serial' => $o['serial'] ?? false, 'is_noncompeting' => true,
                'title' => $o['title'] ?? 'Sınama Eseri', 'synopsis' => 'Sınama.', 'estimated_parts' => 3, 'status' => 'draft']);
        }
        $partId = Secrets::uuid();
        DB::table('work_parts')->insert(['id' => $partId, 'work_id' => $workId, 'part_no' => $o['partNo'] ?? 1, 'status' => 'submitted',
            'is_final' => $o['final'] ?? ! ($o['serial'] ?? false), 'first_submitted_at' => Clock::db()]);
        $revId = Secrets::uuid();
        DB::table('part_revisions')->insert(['id' => $revId, 'part_id' => $partId, 'revision_no' => 1, 'kind' => 'original',
            'body' => json_encode(self::doc($text), JSON_UNESCAPED_UNICODE), 'body_text' => $text,
            'word_count' => count(preg_split('/\s+/u', $text)), 'content_hash' => 'h-'.$partId, 'created_by' => $authorId,
            'created_at' => Clock::db()]);
        $id = Secrets::uuid();
        $now = Clock::now();
        DB::table('submissions')->insert(['id' => $id, 'part_id' => $partId, 'revision_id' => $revId, 'kind' => 'new',
            'language_code' => 'tr', 'submitted_at' => Clock::db($now), 'target_at' => Clock::db($now->modify('+6 hours')),
            'due_at' => Clock::db($now->modify('+24 hours'))]);

        return ['workId' => $workId, 'partId' => $partId, 'revisionId' => $revId, 'id' => $id];
    }

    private function code(\Closure $f): string
    {
        try {
            $f();
        } catch (ApiError $e) {
            return match ($e->status) {
                404 => 'not_found', 403 => 'forbidden', default => $e->errorCode
            };
        }

        return 'ok';
    }

    /** Her çağrıda başka bir metin: benzerlik taraması rastgele eşleşmesin. */
    private static function uniq(): string
    {
        $c = ++self::$counter;
        $w = fn ($n) => implode(' ', array_map(fn ($i) => "k{$c}x{$i}", range(0, $n - 1)));

        return $w(30)." bitti.\n\n".$w(25).' sonra.';
    }

    private function green(): void
    {
        $this->fake->next = fn () => '{"flag":"green","note":null,"findings":[]}';
    }

    private function prepared(string $authorId, ?string $text = null, array $o = []): array
    {
        $s = $this->submission($authorId, $text ?? self::uniq(), $o);
        $this->screening->runDue(50);
        $this->review->take($this->editor, $s['id']);
        $this->review->readEnd($this->editor, $s['id']);

        return $s;
    }

    public function test_on_tarama_yesil_rapor_yazilir_ve_gonderim_editor_kuyruguna_duser(): void
    {
        $s = $this->submission($this->writer, self::uniq());
        $this->screening->runDue(50);
        $this->assertSame('green', DB::table('screening_reports')->where('submission_id', $s['id'])->value('flag'));
        $this->assertSame('queued_review', DB::table('submissions')->where('id', $s['id'])->value('status'));
        $this->assertSame('in_review', DB::table('work_parts')->where('id', $s['partId'])->value('status'));
        $call = DB::table('ai_calls')->where('subject_id', $s['id'])->first(['status', 'purpose']);
        $this->assertSame(['status' => 'ok', 'purpose' => 'screening'], (array) $call);
    }

    public function test_on_tarama_kisisel_veri_saglayiciya_gitmez(): void
    {
        $this->submission($this->writer, "Bana ali@ornek.com adresinden yaz.\n\n".self::TEXT);
        $this->screening->runDue(50);
        $this->assertStringContainsString('[e-posta]', $this->fake->lastUser);
        $this->assertStringNotContainsString('ali@ornek.com', $this->fake->lastUser);
    }

    public function test_on_tarama_saglayici_hata_verirse_uc_denemeden_sonra_taranmadi_ile_editore_gider(): void
    {
        $before = $this->fake->calls;
        $this->fake->next = fn () => throw new AiError('ağ');
        $s = $this->submission($this->writer, self::uniq());
        $this->screening->runDue(50);
        $this->green();
        $this->assertGreaterThanOrEqual(3, $this->fake->calls - $before);
        $this->assertSame('unscanned', DB::table('screening_reports')->where('submission_id', $s['id'])->value('flag'));
        $this->assertSame('queued_review', DB::table('submissions')->where('id', $s['id'])->value('status'));
    }

    public function test_on_tarama_saglayici_reddederse_notta_yazar(): void
    {
        $this->fake->next = fn () => throw new AiRefused('red');
        $s = $this->submission($this->writer, self::uniq());
        $this->screening->runDue(50);
        $this->green();
        $r = DB::table('screening_reports')->where('submission_id', $s['id'])->first(['flag', 'editor_note']);
        $this->assertSame('unscanned', $r->flag);
        $this->assertMatchesRegularExpression('/reddetti/u', (string) $r->editor_note);
    }

    /** Hocam'ın kararı (2026-12-09): günlük bütçe aşılınca ön tarama durur, gönderim "taranmadı" notuyla editöre gider. */
    public function test_on_tarama_gunluk_butce_asilinca_durur_gonderim_taranmadan_editore_gider(): void
    {
        $this->green();
        DB::table('ai_calls')->insert(['id' => Secrets::uuid(), 'purpose' => 'screening', 'subject_type' => 'submission',
            'subject_id' => Secrets::uuid(), 'provider' => 'fake', 'model' => 'fake-1', 'prompt_version' => 'sinama',
            'input_hash' => 'x', 'tokens_in' => 1, 'tokens_out' => 1, 'cost_micros' => 10, 'status' => 'ok', 'created_at' => Clock::db()]);
        config(['qlm.ai_daily_budget_micros' => 5]);
        $before = $this->fake->calls;
        $s = $this->submission($this->writer, self::uniq());
        $this->screening->runDue(50);
        $this->assertSame($before, $this->fake->calls, 'sağlayıcı çağrılmaz');
        $r = DB::table('screening_reports')->where('submission_id', $s['id'])->first(['flag', 'editor_note']);
        $this->assertSame('unscanned', $r->flag);
        $this->assertMatchesRegularExpression('/bütçesi doldu/u', (string) $r->editor_note);
        $this->assertSame('queued_review', DB::table('submissions')->where('id', $s['id'])->value('status'));
        $this->assertSame(1, DB::table('audit_log')->where('action', 'ai.budget_exceeded')->count());
    }

    /** PHP'ye özgü: işçi yarıda kesilirse "taranıyor"da kalan gönderim 15 dakika sonra yeniden kuyruğa girer. */
    public function test_on_tarama_yarida_kalan_gonderim_yeniden_kuyruga_girer(): void
    {
        $s = $this->submission($this->writer, self::uniq());
        DB::table('submissions')->where('id', $s['id'])->update(['status' => 'screening', 'screening_attempts' => 1,
            'last_activity_at' => Clock::db(Clock::now()->modify('-16 minutes'))]);
        $this->screening->runDue(50);
        $this->assertSame('queued_review', DB::table('submissions')->where('id', $s['id'])->value('status'));
        $this->assertSame('green', DB::table('screening_reports')->where('submission_id', $s['id'])->value('flag'));
    }

    public function test_on_tarama_baska_eserle_benzerlik_kirmizi_koruma_isareti_vaka_acar(): void
    {
        $other = $this->account('s5-yazar2');
        $orig = $this->submission($other, self::TEXT, ['title' => 'Özgün']);
        // Yayımlama tetikleyicisi karar ister: önce karar, sonra yayın
        DB::table('submissions')->where('id', $orig['id'])->update(['status' => 'decided']);
        DB::table('review_decisions')->insert(['id' => Secrets::uuid(), 'submission_id' => $orig['id'], 'decided_by' => $this->editor,
            'decider_kind' => 'editor', 'outcome' => 'publish', 'created_at' => Clock::db()]);
        DB::table('work_parts')->where('id', $orig['partId'])->update(['status' => 'published',
            'published_revision_id' => $orig['revisionId'], 'published_at' => Clock::db()]);

        $this->fake->next = fn () => '{"flag":"yellow","note":"Endişe verici bir cümle var.","findings":[{"category":"safeguarding","severity":"medium","excerpt":"kimse göndereni","explanation":"İşaret.","concern":"bullying"}]}';
        $s = $this->submission($this->writer, self::TEXT);
        $this->screening->runDue(50);
        $this->green();
        $r = DB::table('screening_reports')->where('submission_id', $s['id'])->first(['flag', 'findings', 'similarity_max']);
        $this->assertSame('red', $r->flag);
        $f = json_decode($r->findings, true);
        $this->assertTrue(collect($f)->contains(fn ($x) => $x['category'] === 'plagiarism' && ! empty($x['match'])));
        $this->assertTrue(collect($f)->contains(fn ($x) => $x['category'] === 'safeguarding'));
        $this->assertGreaterThan(0.9, (float) $r->similarity_max);
        $this->assertSame(1, DB::table('safeguarding_cases')->where('source_ref_id', $s['id'])->count());
    }

    public function test_kuyruk_gorev_sart_cikar_catismasi_gizler_devredilen_geri_gelmez(): void
    {
        $this->assertSame('forbidden', $this->code(fn () => $this->review->queue($this->writer)));
        $s = $this->submission($this->writer, self::uniq());
        $this->screening->runDue(50);
        $item = collect($this->review->queue($this->editor)['items'])->firstWhere('submissionId', $s['id']);
        $this->assertNotNull($item);
        $this->assertSame('s5-yazar', $item['penName']);
        $this->assertArrayNotHasKey('authorId', $item);

        DB::table('conflict_declarations')->insert(['id' => Secrets::uuid(), 'declarer_account_id' => $this->editor2,
            'subject_account_id' => $this->writer, 'reason' => 'kinship']);
        $this->assertFalse(collect($this->review->queue($this->editor2)['items'])->contains('submissionId', $s['id']));
        $this->assertSame('forbidden', $this->code(fn () => $this->review->take($this->editor2, $s['id'])));

        $this->review->take($this->editor, $s['id']);
        $this->assertSame('forbidden', $this->code(fn () => $this->review->take($this->editor2, $s['id']))); // çatışma
        $this->review->handoff($this->editor, $s['id'], 'Yazarı tanıyorum');
        $this->assertFalse(collect($this->review->queue($this->editor)['items'])->contains('submissionId', $s['id']));
        DB::table('conflict_declarations')->where('declarer_account_id', $this->editor2)->delete();
        $this->assertTrue(collect($this->review->queue($this->editor2)['items'])->contains('submissionId', $s['id']));
    }

    public function test_ayni_gonderimi_iki_editor_alamaz_60_dakikalik_islemsizlikte_kilit_duser(): void
    {
        $s = $this->submission($this->writer, self::uniq());
        $this->screening->runDue(50);
        $this->review->take($this->editor, $s['id']);
        $this->assertSame('not_available', $this->code(fn () => $this->review->take($this->editor2, $s['id'])));
        $this->assertSame('not_yours', $this->code(fn () => $this->review->detail($this->editor2, $s['id'])));
        DB::table('submissions')->where('id', $s['id'])->update(['last_activity_at' => Clock::db(Clock::now()->modify('-61 minutes'))]);
        app(ReviewBase::class)->releaseStale();
        $sub = DB::table('submissions')->where('id', $s['id'])->first(['status', 'assigned_editor_id']);
        $this->assertSame(['status' => 'queued_review', 'assigned_editor_id' => null], (array) $sub);
        $this->assertSame('not_yours', $this->code(fn () => $this->review->decide($this->editor, $s['id'], ['outcome' => 'publish'])));
    }

    public function test_karar_metnin_sonu_okunmadan_kaydedilmez_yayin_bolumu_yayimlar_eseri_tamamlar_bildirir(): void
    {
        $s = $this->submission($this->writer, self::uniq());
        $this->screening->runDue(50);
        $this->review->take($this->editor, $s['id']);
        $d = $this->review->detail($this->editor, $s['id']);
        $this->assertFalse($d['readEnded']);
        $this->assertSame('green', $d['report']['flag']);
        $this->assertSame('read_required', $this->code(fn () => $this->review->decide($this->editor, $s['id'], ['outcome' => 'publish'])));
        $this->review->readEnd($this->editor, $s['id']);
        $ctx = $this->review->decisionContext($this->editor, $s['id']);
        $this->assertTrue($ctx['readEnded']);
        $this->assertCount(5, $ctx['outcomes']);

        $res = $this->review->decide($this->editor, $s['id'], ['outcome' => 'publish']);
        $this->assertSame('publish', $res['outcome']);
        $part = DB::table('work_parts')->where('id', $s['partId'])->first(['status', 'published_revision_id', 'typo_fix_until']);
        $this->assertSame('published', $part->status);
        $this->assertSame($s['revisionId'], $part->published_revision_id);
        $this->assertNotNull($part->typo_fix_until);
        $w = DB::table('works')->where('id', $s['workId'])->first(['status', 'first_published_at']);
        $this->assertSame('completed', $w->status);
        $this->assertNotNull($w->first_published_at);
        $this->assertGreaterThanOrEqual(1, DB::table('notifications')->where('account_id', $this->writer)->where('kind', 'decision')->count());
        // karar değiştirilemez
        $this->assertSame('immutable', $this->dbError(fn () => DB::table('review_decisions')->where('submission_id', $s['id'])->update(['outcome' => 'reject'])));

        $st = $this->author->status($this->writer, $s['workId'], 1);
        $this->assertSame('decided', $st['stage']);
        $this->assertSame('publish', $st['decision']['outcome']);
        $this->assertNull($st['appealUntil']);
        $this->assertNotNull($st['typoFixUntil']);
        $this->assertStringNotContainsString($this->editor, json_encode($st));
    }

    private function dbError(\Closure $f): string
    {
        try {
            DB::transaction($f);
        } catch (QueryException) {
            return 'immutable';
        }

        return 'ok';
    }

    public function test_duzeltme_istegi_yazar_notu_rehber_maddesi_ve_isaretli_pasaji_gorur_ret_icin_zorunlu_alanlar(): void
    {
        $s = $this->submission($this->writer, self::uniq());
        $this->screening->runDue(50);
        $this->review->take($this->editor, $s['id']);
        $this->review->passages($this->editor, $s['id'], [['start' => 0, 'end' => 20, 'note' => 'Bu cümle ağır.']]);
        $this->assertSame('bad_range', $this->code(fn () => $this->review->passages($this->editor, $s['id'], [['start' => 0, 'end' => 99999, 'note' => null]])));
        $this->review->readEnd($this->editor, $s['id']);
        // Ret ve düzeltme için rehber maddesi ve not zorunlu
        $this->assertSame('validation', $this->code(fn () => $this->review->decide($this->editor, $s['id'], ['outcome' => 'reject'])));
        $this->review->decide($this->editor, $s['id'], ['outcome' => 'request_changes', 'reasonCode' => 'YR-4.1',
            'noteToAuthor' => 'İkinci paragrafı açın.']);
        $this->assertSame('changes_requested', DB::table('work_parts')->where('id', $s['partId'])->value('status'));
        $st = $this->author->status($this->writer, $s['workId'], 1);
        $this->assertSame('İkinci paragrafı açın.', $st['decision']['note']);
        $this->assertSame('YR-4.1', $st['decision']['guide']['code'] ?? null);
        $this->assertSame('Bu cümle ağır.', $st['passages'][0]['note'] ?? null);
        $this->assertTrue($st['canResubmit']);
        $this->assertNotNull($st['appealUntil']);
        $this->assertGreaterThanOrEqual(1, DB::table('notifications')->where('account_id', $this->writer)->where('kind', 'changes_requested')->count());
    }

    public function test_duzey_degistirme_kapali_duzeyde_reddedilir_kurula_aktarma_kurul_dosyasi_acar(): void
    {
        $s = $this->prepared($this->writer);
        $this->assertSame('level_closed', $this->code(fn () => $this->review->decide($this->editor, $s['id'], ['outcome' => 'change_level',
            'newLevel' => 'primary', 'levelReason' => 'Daha küçüklere uygun'])));
        $this->review->decide($this->editor, $s['id'], ['outcome' => 'escalate', 'escalateReason' => 'borderline', 'boardNote' => 'Sınırda.', 'urgent' => true]);
        $bc = DB::table('board_cases')->where('submission_id', $s['id'])->first(['reason', 'is_urgent']);
        $this->assertSame('borderline', $bc->reason);
        $this->assertTrue((bool) $bc->is_urgent);
        $st = $this->author->status($this->writer, $s['workId'], 1);
        $this->assertTrue($st['atBoard']);
        $this->assertSame('review', $st['stage']);
    }

    public function test_ucuncu_ret_kendiliginden_kurula_gider(): void
    {
        $w3 = $this->account('s5-yazar3');
        $out = [];
        for ($i = 0; $i < 3; $i++) {
            $s = $this->submission($w3, self::TEXT, ['title' => "Ret {$i}"]);
            $this->screening->runDue(50);
            $this->review->take($this->editor, $s['id']);
            $this->review->readEnd($this->editor, $s['id']);
            $this->assertSame(min($i, 2), $this->review->decisionContext($this->editor, $s['id'])['rejectsInSeason']);
            $r = $this->review->decide($this->editor, $s['id'], ['outcome' => 'reject', 'reasonCode' => 'YR-1.1', 'noteToAuthor' => 'Özgün değil.']);
            $out[] = $r['outcome'].':'.($r['escalatedAutomatically'] ? 'true' : 'false');
        }
        $this->assertSame(['reject:false', 'reject:false', 'escalate:true'], $out);
    }

    public function test_yazim_duzeltmesi_esik_tek_hak_editor_farki_onaylayinca_yeni_surum_yayina_girer(): void
    {
        $text = implode(' ', array_map(fn ($i) => "sözcük{$i}", range(0, 59))).' kıyıya vurdu.';
        $s = $this->prepared($this->writer, $text);
        $this->review->decide($this->editor, $s['id'], ['outcome' => 'publish']);

        $st0 = $this->author->typoFix($this->writer, $s['workId'], 1);
        $this->assertNull($st0['blocker']);
        $this->assertStringContainsString('kıyıya vurdu', $st0['publishedText']);
        // büyük değişiklik
        $this->assertSame('typo_fix_too_big', $this->code(fn () => $this->author->submitTypoFix($this->writer, $s['workId'], 1, 'bambaşka bir metin tamamen')));
        $this->assertSame('no_change', $this->code(fn () => $this->author->submitTypoFix($this->writer, $s['workId'], 1, $st0['publishedText'])));
        $this->author->submitTypoFix($this->writer, $s['workId'], 1, str_replace('vurdu', 'vurdu,', $st0['publishedText']));
        $this->assertSame('pending', $this->author->typoFix($this->writer, $s['workId'], 1)['blocker']);

        $this->screening->runDue(50);
        $sub = DB::table('submissions')->where('part_id', $s['partId'])->where('kind', 'typo_fix')->first(['id', 'revision_id']);
        $this->review->take($this->editor, $sub->id);
        $d = $this->review->detail($this->editor, $sub->id);
        $this->assertNull($d['text']);
        $this->assertTrue(collect($d['diff'])->contains('t', 'add'));
        $this->assertSame('read_required', $this->code(fn () => $this->review->decide($this->editor, $sub->id, ['outcome' => 'escalate',
            'escalateReason' => 'other', 'boardNote' => 'x'])));
        $this->review->readEnd($this->editor, $sub->id);
        $this->assertSame('typo_fix_outcome', $this->code(fn () => $this->review->decide($this->editor, $sub->id, ['outcome' => 'request_changes',
            'reasonCode' => 'YR-4.1', 'noteToAuthor' => 'x'])));
        $this->review->decide($this->editor, $sub->id, ['outcome' => 'publish']);
        $part = DB::table('work_parts')->where('id', $s['partId'])->first(['status', 'published_revision_id']);
        $this->assertSame('published', $part->status);
        $this->assertSame($sub->revision_id, $part->published_revision_id);
        $this->assertSame('already_used', $this->author->typoFix($this->writer, $s['workId'], 1)['blocker']);
    }

    public function test_yazim_duzeltmesi_suresi_gecince_gonderilemez(): void
    {
        $s = $this->prepared($this->writer);
        $this->review->decide($this->editor, $s['id'], ['outcome' => 'publish']);
        Clock::freeze(Clock::now()->modify('+25 hours'));
        $this->assertSame('expired', $this->author->typoFix($this->writer, $s['workId'], 1)['blocker']);
        $text = $this->author->typoFix($this->writer, $s['workId'], 1)['publishedText'];
        $this->assertSame('expired', $this->code(fn () => $this->author->submitTypoFix($this->writer, $s['workId'], 1, $text.'.')));
        // Başkasının eseri: varlığı sızmaz
        $this->assertSame('not_found', $this->code(fn () => $this->author->typoFix($this->editor, $s['workId'], 1)));
    }

    public function test_yeniden_gonderim_onceki_bolum_yayimlanmadan_sonraki_yayimlanmaz(): void
    {
        $first = $this->submission($this->writer, self::uniq(), ['serial' => true, 'final' => false, 'title' => 'Bölümlü']);
        $second = $this->submission($this->writer, self::uniq()."\n\nİkinci bölümün sonu.", ['serial' => true, 'final' => false,
            'workId' => $first['workId'], 'partNo' => 2]);
        $this->screening->runDue(50);
        $this->review->take($this->editor, $second['id']);
        $this->review->readEnd($this->editor, $second['id']);
        $this->assertSame('previous_not_published', $this->code(fn () => $this->review->decide($this->editor, $second['id'], ['outcome' => 'publish'])));
    }

    public function test_yayin_rehberi_yeni_surum_onaylanana_dek_kuyruk_kilitli_sezon_icinde_yeni_ilke_sonraya_kalir(): void
    {
        $guide = app(GuideService::class);
        $this->assertTrue($guide->page($this->editor)['acknowledged']);
        $body = ['code' => 'YR-9.1', 'section' => 'general', 'title' => 'Sınama maddesi', 'body' => 'Sınama.', 'examples' => [], 'explanatory' => false];
        $this->assertSame('forbidden', $this->code(fn () => $guide->upsert($this->editor, $body)));

        DB::table('staff_roles')->insert(['id' => Secrets::uuid(), 'account_id' => $this->coordinator, 'role' => 'board_member']);
        $guide->upsert($this->coordinator, $body);
        // Sezon içi: yürürlük sezon sonunda; kilit yok
        $e = DB::table('publishing_guide_entries')->where('code', 'YR-9.1')->first(['version', 'effective_from']);
        $this->assertGreaterThan(Clock::now(), Clock::parse($e->effective_from));
        $this->assertFalse($this->review->queue($this->editor)['guideLocked']);
        // Yürürlüğe girmiş gibi: kilit açılır ve onayla kalkar
        DB::table('publishing_guide_entries')->where('code', 'YR-9.1')->update(['effective_from' => Clock::db(Clock::now()->modify('-1 second'))]);
        $this->assertTrue($this->review->queue($this->editor)['guideLocked']);
        $sid = $this->submission($this->writer, self::uniq())['id'];
        $this->assertSame('guide_unread', $this->code(fn () => $this->review->take($this->editor, $sid)));
        $guide->acknowledge($this->editor);
        $this->assertFalse($this->review->queue($this->editor)['guideLocked']);
        $this->assertCount(1, $guide->page($this->editor, 'Sınama maddesi')['entries']);
        $this->assertTrue(DB::table('audit_log')->where('actor_account_id', $this->coordinator)->where('action', 'guide.upsert')->exists());
        // Kod biçimi denetlenir; açıklayıcı örnek ilke yoksa eklenemez
        $this->assertSame('validation', $this->code(fn () => $guide->upsert($this->coordinator, ['code' => 'yanlış'] + $body)));
        $this->assertSame('no_entry', $this->code(fn () => $guide->upsert($this->coordinator, ['code' => 'YR-99.1', 'explanatory' => true] + $body)));
    }

    public function test_gostergeler_koordinator_gorur_editor_gormez_csv_uretilir(): void
    {
        $metrics = app(MetricsService::class);
        $s = $this->prepared($this->writer);
        $this->review->decide($this->editor, $s['id'], ['outcome' => 'publish']);
        $this->assertSame('forbidden', $this->code(fn () => $metrics->metrics($this->editor, [])));
        $m = $metrics->metrics($this->coordinator, []);
        $this->assertGreaterThanOrEqual(1, $m['decisions']['publish']);
        $this->assertTrue(collect($m['perEditor'])->contains('editor', 's5-editor'));
        $this->assertNull($m['secondReviewMismatch']);
        $this->assertMatchesRegularExpression('/^gosterge,deger/', $metrics->csv($this->coordinator, []));
        $this->assertSame('validation', $this->code(fn () => $metrics->metrics($this->coordinator, ['from' => '12.03.2027'])));
    }

    public function test_tanitim_yayindan_sonra_degisiklik_editor_onayina_kadar_okura_gecmez(): void
    {
        $studio = app(StudioService::class);
        $publish = function (string $id) {
            $this->screening->runDue(50);
            $this->review->take($this->editor, $id);
            $this->review->readEnd($this->editor, $id);

            return $this->review->detail($this->editor, $id);
        };
        $s1 = $this->submission($this->writer, self::uniq(), ['serial' => true, 'final' => false]);
        $d1 = $publish($s1['id']);
        $this->assertTrue($d1['synopsisNew'], 'ilk yayında ad ve tanıtım editöre gösterilir');
        $this->assertSame('Sınama.', $d1['synopsis']);
        $this->review->decide($this->editor, $s1['id'], ['outcome' => 'publish']);

        $studio->patch($this->writer, $s1['workId'], ['synopsis' => 'Denetlenmemiş yeni tanıtım.']);
        $w1 = DB::table('works')->where('id', $s1['workId'])->first(['synopsis', 'pending_synopsis']);
        $this->assertSame('Sınama.', $w1->synopsis, 'okur eski tanıtımı görür');
        $this->assertSame('Denetlenmemiş yeni tanıtım.', $w1->pending_synopsis);

        $s2 = $this->submission($this->writer, self::uniq(), ['serial' => true, 'workId' => $s1['workId'], 'partNo' => 2]);
        $d2 = $publish($s2['id']);
        $this->assertTrue($d2['synopsisNew']);
        $this->assertSame('Denetlenmemiş yeni tanıtım.', $d2['synopsis']);
        // Editör incelemeye aldıktan sonra yapılan değişiklik bu kararla geçmez
        Clock::freeze(Clock::now()->modify('+1 second'));
        $studio->patch($this->writer, $s1['workId'], ['synopsis' => 'İncelemeden sonra yazılan.']);
        $this->review->decide($this->editor, $s2['id'], ['outcome' => 'publish']);
        $w2 = DB::table('works')->where('id', $s1['workId'])->first(['synopsis', 'pending_synopsis']);
        $this->assertSame('Sınama.', $w2->synopsis);
        $this->assertSame('İncelemeden sonra yazılan.', $w2->pending_synopsis);
    }
}
