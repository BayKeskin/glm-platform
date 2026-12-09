<?php

namespace Tests\Feature\Reader;

use App\Modules\Notify\NotifyService;
use App\Modules\Reader\AuthorService;
use App\Modules\Reader\CommentService;
use App\Modules\Reader\ProgressService;
use App\Modules\Reader\ReaderBase;
use App\Modules\Reader\ShelfService;
use App\Modules\Reader\VoteService;
use App\Modules\Reader\WorkService;
use App\Modules\Review\ReportService;
use App\Modules\Search\SearchService;
use App\Support\ApiError;
use App\Support\Clock;
use App\Support\Secrets;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Okur katılımı (engagement.test.ts): okuma doğrulaması, oy, yorum, engelleme, şikâyet, kitaplık, yazar, arama, bildirim. */
class EngagementTest extends TestCase
{
    private string $me;      // serpil: yetişkin okur

    private string $author;  // kırlangıç: Saatçinin Çırağı yazarı

    private object $p;       // Saatçinin Çırağı 7. bölüm

    protected function setUp(): void
    {
        parent::setUp();
        $this->me = $this->accountId('serpil');
        $this->author = $this->accountId('kırlangıç');
        $this->p = $this->part('Saatçinin Çırağı', 7);
        DB::table('votes')->where('account_id', $this->me)->delete();
        DB::table('comments')->where('author_account_id', $this->me)->delete();
        DB::table('reading_progress')->where('account_id', $this->me)->where('part_id', $this->p->id)->delete();
        // Önceki testlerden kalan, okuma doğrulaması yapılmış bölüm: oy ve yorum açılsın
        DB::table('reading_progress')->insert(['account_id' => $this->me, 'part_id' => $this->p->id, 'max_scroll_pct' => 100,
            'active_seconds' => 600, 'verified_read' => true, 'verified_at' => Clock::db(), 'updated_at' => Clock::db()]);
    }

    private function part(string $title, int $no): object
    {
        return DB::table('work_parts')->join('works', 'works.id', '=', 'work_parts.work_id')
            ->where('works.title', $title)->where('work_parts.part_no', $no)
            ->first(['work_parts.id', 'works.id as workId']);
    }

    private function svc(string $class): object
    {
        return app($class);
    }

    private function fails(callable $fn, string $pattern = '/./'): ApiError
    {
        try {
            $fn();
        } catch (ApiError $e) {
            $this->assertMatchesRegularExpression($pattern, $e->getMessage());

            return $e;
        }
        $this->fail('ApiError bekleniyordu');
    }

    private function freshProgress(): void
    {
        DB::table('reading_progress')->where('account_id', $this->me)->where('part_id', $this->p->id)->delete();
    }

    public function test_okuma_dogrulamasi_hizli_kaydirma_sayilmaz_yeterli_sure_ve_ilerleme_dogrular(): void
    {
        $this->freshProgress();
        $progress = $this->svc(ProgressService::class);
        $this->assertSame(['verified' => false, 'counted' => true], $progress->record($this->p->id, $this->me, 100, 60));
        DB::table('reading_progress')->where('account_id', $this->me)->where('part_id', $this->p->id)
            ->update(['updated_at' => Clock::db(Clock::now()->modify('-120 seconds'))]);
        $this->assertTrue($progress->record($this->p->id, $this->me, 100, 60)['verified']);
        $this->assertTrue($progress->record($this->p->id, $this->me, 10, 0)['verified']); // doğrulanmış okuma geri alınmaz
        $this->assertGreaterThan(0, (int) DB::table('reader_daily_activity')->where('account_id', $this->me)->sum('active_seconds'));
    }

    public function test_yazar_kendi_eserini_okursa_sayilmaz(): void
    {
        $r = $this->svc(ProgressService::class)->record($this->p->id, $this->author, 100, 60);
        $this->assertSame(['verified' => false, 'counted' => false], $r);
        $this->assertFalse(DB::table('reading_progress')->where('account_id', $this->author)->exists());
    }

    public function test_oy_formu_misafir_yazar_ve_okunmamis_bolum_kapali_okuduktan_sonra_acilir(): void
    {
        $votes = $this->svc(VoteService::class);
        $this->assertSame('guest', $votes->view($this->p->id, null)['gate']);
        $this->assertSame('own_work', $votes->view($this->p->id, $this->author)['gate']);
        $other = $this->part('Tuz Kokusu', 5);
        DB::table('reading_progress')->where('account_id', $this->me)->where('part_id', $other->id)->delete();
        $this->assertSame('needs_read', $votes->view($other->id, $this->me)['gate']);
        $this->fails(fn () => $votes->submit($other->id, $this->me, ['theme' => 4, 'thought' => 4, 'recommend' => 4]));
        $this->assertSame('open', $votes->view($this->p->id, $this->me)['gate']);
    }

    public function test_oy_verme_24_saat_icinde_degistirme_sonra_sabitlenme_ve_geri_alma(): void
    {
        $votes = $this->svc(VoteService::class);
        $votes->submit($this->p->id, $this->me, ['theme' => 4, 'thought' => 5, 'recommend' => 3]);
        $v = $votes->view($this->p->id, $this->me);
        $this->assertSame(5, $v['mine']['thought']);
        $this->assertNotNull($v['mine']['changeableUntil']);
        $votes->submit($this->p->id, $this->me, ['theme' => 5, 'thought' => 5, 'recommend' => 5]);
        $this->assertSame(5, $votes->view($this->p->id, $this->me)['mine']['theme']);

        $this->fails(fn () => $votes->submit($this->p->id, $this->me, ['like' => true])); // yetişkin "beğendim" ile oy veremez
        DB::table('votes')->where('account_id', $this->me)->update(['created_at' => Clock::db(Clock::now()->modify('-25 hours'))]);
        $this->fails(fn () => $votes->submit($this->p->id, $this->me, ['theme' => 1, 'thought' => 1, 'recommend' => 1]), '/sabittir/');
        $this->assertNull($votes->view($this->p->id, $this->me)['mine']['changeableUntil']);

        $rows = DB::table('votes')->where('account_id', $this->me)->get();
        $this->assertCount(1, $rows);
        $this->assertEquals(1, (float) $rows[0]->weight);
        $voteId = $rows[0]->id;
        $votes->withdraw($this->p->id, $this->me);
        $after = $votes->view($this->p->id, $this->me);
        $this->assertNull($after['mine']);
        // Geri alınan oy aynı bölüme yeniden verilemez; kaydı (kimliğiyle) saklanır
        $this->assertSame('withdrawn', $after['gate']);
        $this->fails(fn () => $votes->submit($this->p->id, $this->me, ['theme' => 2, 'thought' => 2, 'recommend' => 2]), '/yeniden oy verilmez/');
        $kept = DB::table('vote_withdrawals')->where('account_id', $this->me)->where('part_id', $this->p->id)->first(['vote_id', 'vote_status']);
        $this->assertSame([$voteId, 'valid'], [$kept->vote_id, $kept->vote_status]);
    }

    private function endReading(): void
    {
        $season = app(ReaderBase::class)->season();
        DB::table('seasons')->where('id', $season->id)->update(['reading_ends_at' => Clock::db(Clock::now()->modify('-1 minute'))]);
    }

    public function test_oylama_donemi_bittiyse_form_kapanir(): void
    {
        $this->endReading();
        $this->assertSame('closed', $this->svc(VoteService::class)->view($this->p->id, $this->me)['gate']);
    }

    public function test_oy_geri_alma_okur_donemi_bittiyse_ve_oy_gecersiz_sayildiysa_geri_alinamaz(): void
    {
        $votes = $this->svc(VoteService::class);
        $votes->submit($this->p->id, $this->me, ['theme' => 3, 'thought' => 3, 'recommend' => 3]);
        $season = app(ReaderBase::class)->season();
        $this->endReading();
        $this->fails(fn () => app(VoteService::class)->withdraw($this->p->id, $this->me), '/Oylama sona erdi/');
        DB::table('seasons')->where('id', $season->id)->update(['reading_ends_at' => null]);
        DB::table('votes')->where('account_id', $this->me)->update(['status' => 'invalid']);
        $this->fails(fn () => app(VoteService::class)->withdraw($this->p->id, $this->me), '/geri alınamaz/');
        $this->assertSame(['invalid'], DB::table('votes')->where('account_id', $this->me)->pluck('status')->all());
    }

    public function test_hizli_oylar_supheli_isaretlenir_ve_kabul_edilir(): void
    {
        $rules = app(ReaderBase::class)->rules();
        // Kategori oy sınırına takılmadan, farklı kategorilerden yeterince bölüm seçilir.
        $need = (int) $rules['voteBurstCount'];
        $used = [];
        $parts = collect();
        $rows = DB::table('reader_parts as p')->join('categories as c', 'c.id', '=', 'p.category_id')
            ->where('p.author_account_id', '!=', $this->me)->whereIn('p.level_code', ['high', 'adult'])->where('p.section', '!=', 'little_pens')
            ->where('p.is_noncompeting', false)->orderBy('p.part_id')->get(['p.part_id', 'p.category_id', 'c.max_votes_per_reader']);
        foreach ($rows as $r) {
            $cap = $r->max_votes_per_reader === null ? PHP_INT_MAX : (int) $r->max_votes_per_reader;
            if (($used[$r->category_id] ?? 0) < $cap && $parts->count() < $need) {
                $used[$r->category_id] = ($used[$r->category_id] ?? 0) + 1;
                $parts->push($r->part_id);
            }
        }
        if ($parts->count() < $need) {
            $this->markTestSkipped('tohumda yeterli bölüm yok');
        }
        foreach ($parts as $id) {
            DB::table('reading_progress')->insertOrIgnore(['account_id' => $this->me, 'part_id' => $id, 'verified_read' => true,
                'max_scroll_pct' => 100, 'active_seconds' => 600, 'updated_at' => Clock::db()]);
            DB::table('reading_progress')->where('account_id', $this->me)->where('part_id', $id)->update(['verified_read' => true]);
            app(VoteService::class)->submit($id, $this->me, ['theme' => 5, 'thought' => 5, 'recommend' => 5]);
        }
        $last = DB::table('votes')->where('account_id', $this->me)->where('part_id', $parts->last())->first();
        $this->assertSame('suspicious', $last->status);
        $this->assertTrue(DB::table('fraud_flags')->where('subject_id', $last->id)->exists());
    }

    public function test_yorum_okunmadan_kapali_yazilan_yorum_onay_bekler_yalnizca_sahibine_gorunur_silinir(): void
    {
        $comments = $this->svc(CommentService::class);
        $other = $this->part('Tuz Kokusu', 6);
        DB::table('reading_progress')->where('account_id', $this->me)->where('part_id', $other->id)->delete();
        $this->assertSame('needs_read', $comments->list($other->id, $this->me)['gate']);
        $this->fails(fn () => $comments->write($other->id, $this->me, 'güzel', null));

        $before = $comments->list($this->p->id, $this->me);
        $this->assertSame('open', $before['gate']);
        // Çocuk eseri: yazar 18 altı ya da çocuk düzeyi (tohumdaki yazar sınama saatinde 18'ine girmiş olabilir)
        $this->assertSame(app(ReaderBase::class)->viewerAge($this->author) < 18, $before['childWork']);
        $this->assertTrue(collect($before['items'])->contains(fn ($c) => $c['penName'] === 'okur1' && $c['reply']));
        $this->assertFalse(collect($before['items'])->contains('status', 'pending')); // başkasının bekleyen yorumu görünmez

        $this->fails(fn () => $comments->write($this->p->id, $this->me, ' ', ''), '/en az birini/');
        $comments->write($this->p->id, $this->me, 'Çok güzeldi.', '');
        $mine = collect($comments->list($this->p->id, $this->me)['items'])->firstWhere('mine', true);
        $this->assertSame('pending', $mine['status']);
        $this->assertFalse(collect($comments->list($this->p->id, null)['items'])->contains('mine', true));
        $this->assertFalse(collect($comments->list($this->p->id, $this->accountId('okur1'))['items'])->contains('penName', 'serpil'));

        $comments->write($this->p->id, $this->me, 'Düzenledim.', null); // ikinci yorum değil, düzenleme
        $this->assertSame(1, DB::table('comments')->where('author_account_id', $this->me)->where('status', '!=', 'removed')->count());
        $this->assertSame(2, (int) DB::table('comments')->where('author_account_id', $this->me)->value('version'));

        $comments->remove($this->p->id, $this->me);
        $this->assertFalse(collect($comments->list($this->p->id, $this->me)['items'])->contains('mine', true));
        $comments->write($this->p->id, $this->me, 'Yeniden yazdım.', null); // silince yeniden yazabilir
    }

    public function test_yorum_hakki_kaldirilmissa_form_kapanir_ve_sure_bilgisi_verilir(): void
    {
        DB::table('sanctions')->insert(['id' => Secrets::uuid(), 'account_id' => $this->me, 'kind' => 'comment_ban', 'reason_code' => 'harassment',
            'note_to_account' => 'Deneme', 'imposed_by' => $this->author, 'starts_at' => Clock::db(Clock::now()->modify('-1 minute')),
            'ends_at' => Clock::db(Clock::now()->modify('+5 days'))]);
        $page = $this->svc(CommentService::class)->list($this->p->id, $this->me);
        $this->assertSame('banned', $page['gate']);
        $this->assertNotNull($page['bannedUntil']);
    }

    public function test_engelleme_yalnizca_engelleyenin_gordugu_yorumlar_suzulur(): void
    {
        $shelf = $this->svc(ShelfService::class);
        $comments = $this->svc(CommentService::class);
        $shelf->block('okur1', $this->me, true);
        $this->assertFalse(collect($comments->list($this->p->id, $this->me)['items'])->contains('penName', 'okur1'));
        $this->assertTrue(collect($comments->list($this->p->id, null)['items'])->contains('penName', 'okur1'));
        $this->assertTrue($this->svc(AuthorService::class)->author('okur1', $this->me)['hidden']);
        $this->fails(fn () => $shelf->block('serpil', $this->me, true)); // kendini engelleyemez
        $shelf->block('okur1', $this->me, false);
        $this->assertTrue(collect($comments->list($this->p->id, $this->me)['items'])->contains('penName', 'okur1'));
    }

    public function test_sikayet_alinti_gelir_ikinci_sikayet_reddedilir_ve_onceki_durum_gorunur(): void
    {
        $reports = $this->svc(ReportService::class);
        $ctx = $reports->context('part', $this->p->id, $this->me);
        $this->assertMatchesRegularExpression('/Saatçinin Çırağı/', $ctx['title']);
        $this->assertNotSame('', $ctx['excerpt']);
        $this->assertNull($ctx['previous']);
        $reports->create('part', $this->p->id, 'wrong_level', null, $this->me);
        $this->fails(fn () => $reports->create('part', $this->p->id, 'other', null, $this->me), '/daha önce/');
        $this->assertSame('open', $reports->context('part', $this->p->id, $this->me)['previous']['status']);
        $this->fails(fn () => $reports->context('part', '00000000-0000-4000-8000-000000000000', $this->me));
        $this->fails(fn () => $reports->create('work', $this->p->workId, 'plagiarism', null, $this->me), '/kaynak/');
    }

    public function test_cocuk_guvenligi_sikayeti_koruma_vakasi_acar_ve_saatlik_sinir(): void
    {
        $reports = $this->svc(ReportService::class);
        $reports->create('work', $this->p->workId, 'child_safety', 'Deneme', $this->me);
        $this->assertTrue(DB::table('safeguarding_cases')->where('source', 'report')->where('source_ref_id', $this->p->workId)
            ->where('subject_account_id', $this->author)->exists());
        $limit = (int) app(ReaderBase::class)->rules()['reportsPerHour'];
        for ($i = 1; $i < $limit; $i++) {
            DB::table('reports')->insert(['id' => Secrets::uuid(), 'reporter_account_id' => $this->me, 'subject_type' => 'profile',
                'subject_id' => Secrets::uuid(), 'reason' => 'other', 'created_at' => Clock::db()]);
        }
        $this->fails(fn () => $reports->create('part', $this->p->id, 'other', null, $this->me), '/saat sonra/');
    }

    public function test_takip_ve_okuma_listesi_eser_sayfasina_ve_kitapliga_yansir(): void
    {
        $shelf = $this->svc(ShelfService::class);
        $works = $this->svc(WorkService::class);
        $wp = $this->p->workId;
        $shelf->follow($wp, $this->me, true);
        $this->assertTrue($works->work($wp, $this->me)['following']);
        $shelf->follow($wp, $this->me, false);
        $shelf->readingList($wp, $this->me, true);
        $after = $works->work($wp, $this->me);
        $this->assertFalse($after['following']);
        $this->assertTrue($after['inReadingList']);
        $lib = $shelf->library($this->me);
        $this->assertTrue(collect($lib['list'])->contains(fn ($i) => $i['workId'] === $wp && $i['available']));
        $this->assertFalse(collect($lib['following'])->contains('workId', $wp));
        $this->assertTrue(collect($lib['continue'])->contains(fn ($i) => $i['title'] === 'Tuz Kokusu' && $i['partNo'] === 3));
    }

    public function test_kitaplikta_kaldirilan_eser_basliksiz_ve_yayinda_degil_gelir(): void
    {
        $w = $this->part('Fenerci', 1);
        DB::table('works')->where('id', $w->workId)->update(['status' => 'removed']);
        DB::table('reading_list_items')->insertOrIgnore(['account_id' => $this->me, 'work_id' => $w->workId]);
        $item = collect($this->svc(ShelfService::class)->library($this->me)['list'])->firstWhere('workId', $w->workId);
        $this->assertFalse($item['available']);
        $this->assertNull($item['title']);
    }

    public function test_yazar_profili_unvan_eserler_gunun_ilk_10_gunleri_18_altinda_ozgecmis_yok(): void
    {
        $authors = $this->svc(AuthorService::class);
        $a = $authors->author('kırlangıç', null);
        $this->assertSame(['Yazar Adayı'], array_column($a['titles'], 'title'));
        $this->assertCount(2, $a['items']); // 2027 tefrikası ve 2026 sezonunda ödül alan eseri
        $this->assertSame(3, collect($a['items'])->first(fn ($w) => $w['title'] !== 'Eski Pusula')['top10Days']);
        $this->assertNotEmpty($a['awards'], 'ilan edilmiş ödül yazar sayfasında görünür');
        $this->assertNull($a['bio']);
        $this->assertSame('producer', $authors->author('poyraz', null)['titles'][0]['rank']);
        $this->fails(fn () => $authors->author('olmayanrumuz', null));
        DB::table('profiles')->where('account_id', $this->author)->update(['bio' => 'Gizli']);
        $this->assertNull($authors->author('kırlangıç', null)['bio']);
    }

    public function test_arama_eser_yazar_ve_kaynak_bulunur_yayimlanmamis_ve_suzulen_sonuc_bulunmaz(): void
    {
        $search = $this->svc(SearchService::class);
        $this->assertTrue(collect($search->search(['q' => 'saatçi'], null)['works'])->contains('title', 'Saatçinin Çırağı'));
        $this->assertTrue(collect($search->search(['q' => 'kırlang'], null)['authors'])->contains('penName', 'kırlangıç'));
        $this->assertNotEmpty($search->search(['q' => 'emanet'], null)['resources']);
        $none = $search->search(['q' => 'zzzzqx'], null);
        $this->assertSame([], $none['works']);
        $this->assertNotEmpty($none['suggestions']);
        $this->assertSame([], $search->search(['q' => 'a', 'corner' => 'siir'], null)['works']);
        $this->assertSame([], $search->search(['q' => '%'], null)['works']); // joker karakter kaçışlı
        DB::table('works')->insert(['id' => Secrets::uuid(), 'author_account_id' => $this->author, 'genre_code' => 'story', 'level_code' => 'high',
            'section' => 'everyone', 'language_code' => 'tr', 'is_serial' => true, 'title' => 'Yayımlanmamış Gizli Eser',
            'status' => 'active', 'is_noncompeting' => true]);
        $this->assertSame([], $search->search(['q' => 'Gizli Eser'], null)['works']);
    }

    public function test_bildirim_yeni_bolumde_takipciye_yazilir_tekrar_cagri_cift_uretmez_okundu_sayilir(): void
    {
        $notify = $this->svc(NotifyService::class);
        $tp = $this->part('Tuz Kokusu', 12);
        DB::table('follows')->insertOrIgnore(['account_id' => $this->me, 'work_id' => $tp->workId]);
        $this->assertGreaterThanOrEqual(2, $notify->notifyNewPart($tp->id)); // uygulama içi + anlık
        $this->assertSame(0, $notify->notifyNewPart($tp->id));
        $item = collect($notify->list($this->me)['items'])->first(fn ($i) => $i['kind'] === 'new_part' && $i['params']['partNo'] === '12');
        $this->assertNotNull($item);
        $this->assertMatchesRegularExpression('#^/eser/.+/12$#', $item['href']);
        $this->assertFalse($item['read']);
        $this->assertSame($item['href'], $notify->open($this->me, $item['id']));
        $this->assertNull($notify->open($this->author, $item['id'])); // başkasının bildirimi açılmaz
        $this->assertTrue(collect($notify->list($this->me)['items'])->firstWhere('id', $item['id'])['read']);
        $notify->readAll($this->me);
        $this->assertSame(0, $notify->list($this->me)['unread']);
        $this->assertTrue(DB::table('notifications')->where('account_id', $this->me)->where('channel', 'push')->whereNull('sent_at')->exists());
        $this->assertLessThanOrEqual(1, $notify->dispatchDue(1));
    }

    public function test_sessiz_saatte_bildirim_sabaha_ertelenir(): void
    {
        $at = fn ($iso) => new DateTimeImmutable($iso);
        // 23:30 yerel (UTC+3 = 20:30Z), sessiz saat 22:00-08:00 → 08:00 yerel (05:00Z)
        $later = NotifyService::afterQuiet($at('2027-03-12T20:30:00Z'), '22:00', '08:00', 'Europe/Istanbul');
        $this->assertSame('2027-03-13T05:00:00+00:00', $later->format('c'));
        $now = $at('2027-03-12T12:00:00Z');
        $this->assertSame($now, NotifyService::afterQuiet($now, '22:00', '08:00', 'Europe/Istanbul'));
        $this->assertSame($now, NotifyService::afterQuiet($now, null, null, 'Europe/Istanbul'));
    }
}
