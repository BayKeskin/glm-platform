<?php

namespace Tests\Feature\Admin;

use App\Mail\Mailer;
use App\Modules\Admin\AdminBase;
use App\Modules\Protection\AuditLogService;
use App\Modules\Protection\CopyrightService;
use App\Modules\Protection\DataRequestsService;
use App\Modules\Protection\SafeguardingService;
use App\Modules\Protection\SanctionsService;
use App\Support\Clock;
use App\Support\FieldCrypto;
use App\Support\Secrets;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/** Koruma ve kayıt (Dilim 9) sınamaları: protection.test.ts'nin karşılığı. */
class ProtectionTest extends AdminCase
{
    private SafeguardingService $sg;

    private DataRequestsService $data;

    private CopyrightService $copyright;

    private SanctionsService $sanctions;

    private AuditLogService $audit;

    private object $mail;

    private string $officerA;

    private string $officerB;

    private string $legal;

    private string $coord;

    private string $dataOfficer;

    private string $nobody;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mail = new class implements Mailer
        {
            public array $sent = [];

            public function send(string $channel, string $to, string $subject, string $body): void
            {
                $this->sent[] = ['to' => $to, 'subject' => $subject, 'body' => $body];
            }
        };
        $this->app->instance(Mailer::class, $this->mail);
        $this->sg = app(SafeguardingService::class);
        $this->data = app(DataRequestsService::class);
        $this->copyright = app(CopyrightService::class);
        $this->sanctions = app(SanctionsService::class);
        $this->audit = app(AuditLogService::class);
        foreach (['officerA' => 'safeguarding_officer', 'officerB' => 'safeguarding_officer', 'legal' => 'legal_officer', 'coord' => 'coordinator',
            'dataOfficer' => 'data_officer', 'nobody' => null] as $k => $r) {
            $this->{$k} = $this->account('kv-'.strtolower($k));
            if ($r) {
                $this->give($this->{$k}, $r);
            }
        }
    }

    private function work(string $author, string $status = 'active', string $title = 'Koruma Sınaması'): string
    {
        $id = Secrets::uuid();
        DB::table('works')->insert(['id' => $id, 'author_account_id' => $author, 'genre_code' => 'story', 'level_code' => 'high', 'section' => 'everyone',
            'language_code' => 'tr', 'is_serial' => false, 'is_noncompeting' => true, 'title' => $title, 'synopsis' => 'Sınama.', 'status' => $status]);

        return $id;
    }

    private function boardCase(string $type, string $subject, string $opener, ?string $outcome): string
    {
        $id = Secrets::uuid();
        DB::table('board_cases')->insert(['id' => $id, 'subject_type' => $type, 'subject_id' => $subject, 'reason' => 'other', 'opened_by' => $opener,
            'opened_at' => Clock::db(), 'status' => $outcome ? 'decided' : 'open', 'outcome' => $outcome, 'decided_at' => $outcome ? Clock::db() : null]);

        return $id;
    }

    private function sgCase(string $subject, array $o): string
    {
        $id = Secrets::uuid();
        DB::table('safeguarding_cases')->insert(['id' => $id, 'subject_account_id' => $subject, 'opened_at' => Clock::db(), ...$o]);

        return $id;
    }

    private function request(string $account, array $o): string
    {
        $id = Secrets::uuid();
        DB::table('data_requests')->insert(['id' => $id, 'account_id' => $account, 'requested_at' => Clock::db(),
            'due_at' => Clock::db(Clock::now()->modify('+30 days')), ...$o]);

        return $id;
    }

    private function claim(string $workId, string $email = 'ali@ornek.qlm'): string
    {
        $id = Secrets::uuid();
        DB::table('copyright_claims')->insert(['id' => $id, 'claimant_name' => 'Ali Veli', 'claimant_email' => $email, 'work_id' => $workId,
            'original_ref' => 'Kitap, 1999', 'detail' => 'Birebir alıntı.', 'created_at' => Clock::db()]);

        return $id;
    }

    private static function ago(string $m): string
    {
        return Clock::db(Clock::now()->modify($m));
    }

    // ------------------------------------------------------------------ K-12
    public function test_koruma_yalnizca_sorumlu_girer_erisim_kayda_duser_notlar_sifreli(): void
    {
        $child = $this->account('kv-cocuk', '2016-03-04');
        $c = $this->sgCase($child, ['source' => 'report', 'concern' => 'bullying', 'severity' => 'medium']);
        $this->assertSame('forbidden', $this->code(fn () => $this->sg->page($this->nobody)));
        $this->assertSame('forbidden', $this->code(fn () => $this->sg->page($this->coord)), 'koordinatör vaka ayrıntısını görmez');

        $before = DB::table('audit_log')->where('action', 'safeguarding.view')->count();
        $page = $this->sg->page($this->officerA, $c);
        $this->assertSame(1, DB::table('audit_log')->where('action', 'safeguarding.view')->count() - $before);
        $this->assertSame($this->pen($child), $page['selected']['penName'], 'çocukta yalnızca rumuz');
        $this->assertSame('under_pen_name_age', $page['selected']['ageGroup']);

        $this->assertSame('claim_first', $this->code(fn () => $this->sg->update($this->officerA, $c, ['severity' => 'high', 'notes' => 'x', 'guardianIsConcern' => false])));
        $this->sg->claim($this->officerA, $c);
        $this->assertSame('already_claimed', $this->code(fn () => $this->sg->claim($this->officerB, $c)));
        $this->sg->update($this->officerA, $c, ['severity' => 'high', 'notes' => 'Gizli not metni', 'guardianIsConcern' => false]);
        $raw = DB::table('safeguarding_cases')->where('id', $c)->value('notes');
        $this->assertNotSame('Gizli not metni', $raw);
        $this->assertTrue(FieldCrypto::isEncrypted($raw), 'not düz metin değil');
        $this->assertSame('Gizli not metni', FieldCrypto::decrypt($raw, $c));
        $this->assertSame('Gizli not metni', $this->sg->page($this->officerA, $c)['selected']['notes']);
        $audited = DB::table('audit_log')->where('action', 'safeguarding.update')->where('subject_id', $c)->value('new_data');
        $this->assertStringNotContainsString('Gizli', (string) $audited, 'not kayda yazılmaz');
    }

    public function test_koruma_veli_endisesinde_aranmaz_kapanis_gerekceli_dondurma_askiya_alir(): void
    {
        $child = $this->account('kv-cocuk2', '2012-05-05');
        $c = $this->sgCase($child, ['source' => 'guardian', 'concern' => 'abuse', 'severity' => 'high']);
        $a = $this->officerA;
        $this->sg->claim($a, $c);
        $this->sg->update($a, $c, ['severity' => 'high', 'notes' => null, 'guardianIsConcern' => true]);
        $this->assertSame('guardian_is_concern', $this->code(fn () => $this->sg->guardianContact($a, $c, ['contactedAt' => Clock::now(), 'note' => null])));
        $this->sg->update($a, $c, ['severity' => 'high', 'notes' => null, 'guardianIsConcern' => false]);
        $this->assertSame('future_date', $this->code(fn () => $this->sg->guardianContact($a, $c, ['contactedAt' => Clock::now()->modify('+1 day'), 'note' => null])));
        $this->sg->guardianContact($a, $c, ['contactedAt' => Clock::now(), 'note' => 'Arandı.']);
        $this->sg->refer($a, $c, ['referredAt' => Clock::now(), 'note' => null]);
        $this->assertStringContainsString('Arandı.', $this->sg->page($a, $c)['selected']['notes']);
        $this->sg->freeze($a, $c, ['reason' => 'Güvenlik için dondurma.']);
        $this->assertSame('suspended', DB::table('accounts')->where('id', $child)->value('status'));
        $this->assertSame('already_frozen', $this->code(fn () => $this->sg->freeze($a, $c, ['reason' => 'Yeniden dondurma.'])));
        $note = DB::table('sanctions')->where('account_id', $child)->value('note_to_account');
        $this->assertDoesNotMatchRegularExpression('/istismar|abuse|vaka/i', $note, 'hesaba vaka ayrıntısı gitmez');
        $this->sg->close($a, $c, ['kind' => 'referred', 'reason' => 'Yetkili kuruma bildirildi.']);
        $this->assertSame('case_closed', $this->code(fn () => $this->sg->close($a, $c, ['kind' => 'resolved', 'reason' => 'Tekrar kapatma.'])));
        $closed = DB::table('safeguarding_cases')->where('id', $c)->first();
        $this->assertSame('closed', $closed->status);
        $this->assertSame('referred', $closed->closure_kind);
        // Karar (Hocam): kapanış dondurmayı kaldırmaz; Yaptırımlar ekranından elle kalkar.
        $this->assertSame('suspended', DB::table('accounts')->where('id', $child)->value('status'));
        // Veritabanı da gerekçesiz kapanışı reddeder.
        $open = $this->sgCase($child, ['source' => 'editor', 'concern' => 'other', 'severity' => 'low']);
        $this->expectException(QueryException::class);
        DB::table('safeguarding_cases')->where('id', $open)->update(['status' => 'closed']);
    }

    public function test_koruma_ustlenilmeyen_acil_vaka_bir_saat_sonra_yukseltilir_yedek_devralir(): void
    {
        $child = $this->account('kv-cocuk3', '2013-01-01');
        $c = $this->sgCase($child, ['source' => 'ai_flag', 'concern' => 'self_harm', 'severity' => 'urgent', 'opened_at' => self::ago('-61 minutes')]);
        $it = collect($this->sg->page($this->officerB)['items'])->firstWhere('id', $c);
        $this->assertLessThan(0, $it['minutesLeft'], 'süre geçti');
        $this->sg->escalateDue();
        $count = fn () => DB::table('audit_log')->where('action', 'safeguarding.escalate')->where('subject_id', $c)->count();
        $this->assertSame(1, $count());
        $this->sg->escalateDue();
        $this->assertSame(1, $count(), 'ikinci yükseltme yok');
        $this->assertTrue(collect($this->sg->page($this->officerB)['items'])->firstWhere('id', $c)['escalated']);
        // A üstlenmiş olsa da yükseltilmiş vakayı yedek devralır
        $this->sg->claim($this->officerA, $c);
        $this->sg->claim($this->officerB, $c);
        $this->assertSame($this->officerB, DB::table('safeguarding_cases')->where('id', $c)->value('assigned_to'));
    }

    // ------------------------------------------------------------------ K-13
    public function test_veri_talebi_dosyasiz_tamamlanmaz_indirme_kayda_duser_veri_sorumlusu_islem_yapamaz(): void
    {
        $u = $this->account('kv-kisi');
        DB::table('profiles')->where('account_id', $u)->update(['real_name' => FieldCrypto::encrypt('Gerçek Ad', $u)]);
        $r = $this->request($u, ['kind' => 'export']);
        $this->assertSame('forbidden', $this->code(fn () => $this->data->prepare($this->dataOfficer, $r)));
        $this->assertFalse($this->data->list($this->dataOfficer)['canAct']);
        $this->assertSame('prepare_first', $this->code(fn () => $this->data->resolve($this->legal, $r, ['result' => 'completed', 'note' => 'Teslim edildi.'])));
        $this->data->prepare($this->legal, $r);
        $f = $this->data->download($this->legal, $r);
        $parsed = json_decode($f['content'], true);
        $this->assertSame($this->pen($u), $parsed['profil']['rumuz']);
        $this->assertSame('Gerçek Ad', $parsed['profil']['gercekAd'], 'yetişkinde gerçek ad dosyadadır');
        $this->assertSame(1, DB::table('audit_log')->where('action', 'data.export_download')->where('subject_id', $r)->count());
        $this->data->resolve($this->legal, $r, ['result' => 'completed', 'note' => 'Dosya kullanıcıya iletildi.']);
        $done = DB::table('data_requests')->where('id', $r)->first();
        $this->assertSame('completed', $done->status);
        $this->assertNull($done->export_data, 'teslimden sonra kopya tutulmaz');
        $this->assertSame('request_closed', $this->code(fn () => $this->data->resolve($this->legal, $r, ['result' => 'rejected', 'note' => 'Tekrar.'])));

        // Çocuğun dosyasında gerçek ad yoktur (kural 4)
        $child = $this->account('kv-cocuk4', '2014-02-02');
        DB::table('profiles')->where('account_id', $child)->update(['real_name' => FieldCrypto::encrypt('Çocuk Adı', $child)]);
        $this->assertNull($this->data->collect($child)['profil']['gercekAd']);
    }

    public function test_silme_bekleme_dolmadan_uygulanmaz_dolunca_hesap_kimliksizlesir(): void
    {
        $u = $this->account('kv-silinen');
        $wKeep = $this->work($u, 'active', 'Kalan Eser');
        $wDraft = $this->work($u, 'draft', 'Taslak Eser');
        DB::table('profiles')->where('account_id', $u)->update(['real_name' => 'Gizli Ad', 'bio' => 'Hakkında']);
        DB::table('devices')->insert(['id' => Secrets::uuid(), 'account_id' => $u, 'fingerprint_hash' => 'fp-'.mt_rand(), 'platform' => 'web']);
        $r = $this->request($u, ['kind' => 'erase', 'works_choice' => 'keep_pen_name', 'due_at' => self::ago('+25 days'), 'requested_at' => self::ago('-5 days')]);
        $this->assertSame('wait_not_over', $this->code(fn () => $this->data->erase($this->legal, $r, ['note' => 'Silme.', 'confirm' => true])));
        $this->assertSame('forbidden', $this->code(fn () => $this->data->erase($this->dataOfficer, $r, ['note' => 'Silme.', 'confirm' => true])));
        $this->assertSame('validation', $this->code(fn () => $this->data->erase($this->legal, $r, ['note' => 'Silme.', 'confirm' => false])));
        DB::table('data_requests')->where('id', $r)->update(['requested_at' => self::ago('-31 days')]);
        $pen = $this->pen($u);
        $this->data->erase($this->legal, $r, ['note' => 'Bekleme doldu, kimlik doğrulandı.', 'confirm' => true]);

        $acc = DB::table('accounts')->where('id', $u)->first();
        $this->assertSame('closed', $acc->status);
        $this->assertStringEndsWith('@silindi.invalid', $acc->email);
        $this->assertNull($acc->password_hash);
        $this->assertStringEndsWith('-01-01', $acc->birth_date);
        $prof = DB::table('profiles')->where('account_id', $u)->first();
        $this->assertNull($prof->real_name);
        $this->assertNull($prof->bio);
        $this->assertSame($pen, $prof->pen_name, 'eser rumuzla kaldığı için rumuz korunur');
        $this->assertSame(0, DB::table('devices')->where('account_id', $u)->count());
        $keep = DB::table('works')->where('id', $wKeep)->first();
        $this->assertSame('active', $keep->status);
        $this->assertTrue((bool) $keep->is_noncompeting);
        $this->assertSame('withdrawn', DB::table('works')->where('id', $wDraft)->value('status'));
        $req = DB::table('data_requests')->where('id', $r)->first();
        $this->assertSame('completed', $req->status);
        $this->assertNotNull($req->retention_summary);
        $this->assertSame('request_closed', $this->code(fn () => $this->data->erase($this->legal, $r, ['note' => 'Tekrar.', 'confirm' => true])));
    }

    public function test_silme_eserler_kaldirilacaksa_rumuz_da_anonimlesir(): void
    {
        $u = $this->account('kv-silinen2');
        $w = $this->work($u, 'active', 'Kalkan Eser');
        $r = $this->request($u, ['kind' => 'erase', 'works_choice' => 'remove', 'due_at' => self::ago('+1 day'), 'requested_at' => self::ago('-31 days')]);
        $this->data->erase($this->coord, $r, ['note' => 'Silme uygulandı.', 'confirm' => true]);
        $this->assertSame('withdrawn', DB::table('works')->where('id', $w)->value('status'));
        $this->assertStringStartsWith('silinen-', $this->pen($u));
    }

    public function test_eser_kaldirma_talebi_hukuk_sorumlusu_eseri_kaldirir_ve_talebi_kapatir(): void
    {
        $u = $this->account('kv-yazar');
        $w = $this->work($u, 'completed', 'Kaldırılan Eser');
        $r = $this->request($u, ['kind' => 'work_removal', 'work_id' => $w]);
        $this->assertSame('wrong_kind', $this->code(fn () => $this->data->resolve($this->legal, $r, ['result' => 'completed', 'note' => 'Yanlış yol.'])));
        $this->data->removeWork($this->legal, $r, ['note' => 'Yarışma bitti, yazar isteği.']);
        $this->assertSame('removed', DB::table('works')->where('id', $w)->value('status'));
        $this->assertSame('completed', DB::table('data_requests')->where('id', $r)->value('status'));
    }

    public function test_telif_once_yazardan_aciklama_hakliysa_eser_kalkar_sikayet_edene_yazilir(): void
    {
        $u = $this->account('kv-telifli');
        $w = $this->work($u, 'active', 'Telifli Eser');
        $claim = $this->claim($w);
        $l = $this->legal;
        $this->assertSame('ask_author_first', $this->code(fn () => $this->copyright->decide($l, $claim, ['decision' => 'upheld', 'note' => 'Haklı.'])));
        $this->assertSame('ask_author_first', $this->code(fn () => $this->copyright->explanation($l, $claim, ['text' => 'Özgün.'])));
        $this->copyright->askAuthor($l, $claim);
        $this->copyright->explanation($l, $claim, ['text' => 'Metin özgündür, kaynak yok.']);
        $this->mail->sent = [];
        $this->copyright->decide($l, $claim, ['decision' => 'upheld', 'note' => 'Birebir alıntı doğrulandı.']);
        $this->assertSame('removed', DB::table('works')->where('id', $w)->value('status'));
        $this->assertTrue(collect($this->mail->sent)->contains('to', 'ali@ornek.qlm'));
        $this->assertNotNull(DB::table('copyright_claims')->where('id', $claim)->value('claimant_notified_at'));
        $this->assertSame('claim_closed', $this->code(fn () => $this->copyright->decide($l, $claim, ['decision' => 'rejected', 'note' => 'Tekrar karar.'])));

        $w2 = $this->work($u, 'active', 'Asılsız Şikâyet');
        $c2 = $this->claim($w2, 'b@ornek.qlm');
        $this->copyright->decide($l, $c2, ['decision' => 'rejected', 'note' => 'Kaynak gösterilmedi.']);
        $this->assertSame('active', DB::table('works')->where('id', $w2)->value('status'));
    }

    public function test_telif_intihal_suphesi_kurul_dosyasi_acar_ikinci_aktarma_olmaz(): void
    {
        $u = $this->account('kv-intihal');
        $claim = $this->claim($this->work($u, 'active', 'İntihal Şüphesi'), 'c@ornek.qlm');
        $this->copyright->forward($this->legal, $claim, ['note' => 'Kurul incelesin.']);
        $this->assertNotNull(DB::table('copyright_claims')->where('id', $claim)->value('board_case_id'));
        $this->assertSame('already_escalated', $this->code(fn () => $this->copyright->forward($this->legal, $claim, ['note' => 'Yine.'])));
    }

    // ------------------------------------------------------------------ K-14
    public function test_yaptirim_kurul_turleri_kurul_karari_olmadan_uygulanmaz(): void
    {
        $u = $this->account('kv-yaptirim');
        $w = $this->work($u, 'active', 'Yaptırımlı Eser');
        $pen = $this->pen($u);
        $body = ['penName' => $pen, 'kind' => 'disqualification', 'reasonCode' => 'plagiarism', 'reason' => 'İntihal kurul kararıyla doğrulandı.',
            'workId' => $w, 'boardCaseId' => null, 'days' => null];
        $this->assertSame('forbidden', $this->code(fn () => $this->sanctions->apply($this->dataOfficer,
            [...$body, 'boardCaseId' => $this->boardCase('work', $w, $this->coord, 'remove')])), 'veri sorumlusu kurul türünü uygulayamaz');
        // Açık (sonuçlanmamış) dosya geçersiz
        $open = $this->boardCase('work', $w, $this->coord, null);
        $this->assertSame('board_case_invalid', $this->code(fn () => $this->sanctions->apply($this->coord, [...$body, 'boardCaseId' => $open])));
        // Başka eserin dosyası geçersiz
        $other = $this->work($u, 'active', 'Başka Eser');
        $this->assertSame('board_case_mismatch', $this->code(fn () => $this->sanctions->apply($this->coord,
            [...$body, 'boardCaseId' => $this->boardCase('work', $other, $this->coord, 'remove')])));
        // Veritabanı doğrudan eklemeyi de reddeder
        try {
            DB::table('sanctions')->insert(['id' => Secrets::uuid(), 'account_id' => $u, 'kind' => 'disqualification', 'reason_code' => 'x',
                'note_to_account' => 'x', 'imposed_by' => $this->coord]);
            $this->fail('kurulsuz yaptırım eklendi');
        } catch (QueryException $e) {
            $this->assertStringContainsString('kurul kararıyla', $e->getMessage());
        }
        $ok = $this->boardCase('work', $w, $this->coord, 'remove');
        $this->sanctions->apply($this->coord, [...$body, 'boardCaseId' => $ok]);
        $this->assertSame('disqualified', DB::table('works')->where('id', $w)->value('status'));
        $this->assertSame('conflict', $this->code(fn () => $this->sanctions->apply($this->coord, [...$body, 'boardCaseId' => $ok])));
        $page = $this->sanctions->page($this->coord, $pen);
        $this->assertCount(1, $page['account']['history']);
        $this->assertSame($ok, $page['account']['history'][0]['boardCaseId']);
        $s = $page['account']['history'][0]['id'];
        $this->assertSame('forbidden', $this->code(fn () => $this->sanctions->lift($this->dataOfficer, $s, ['reason' => 'Yetkisiz kaldırma.'])));
        $this->sanctions->lift($this->coord, $s, ['reason' => 'İtiraz kabul edildi.']);
        $this->assertNotSame('disqualified', DB::table('works')->where('id', $w)->value('status'), 'eser geri yüklenir');
        $this->assertSame('conflict', $this->code(fn () => $this->sanctions->lift($this->coord, $s, ['reason' => 'Tekrar kaldırma.'])));
    }

    public function test_yaptirim_aski_hesabi_askiya_alir_suresi_dolunca_acilir_oy_gecersiz_sayma_kurulsuz(): void
    {
        $u = $this->account('kv-aski');
        $pen = $this->pen($u);
        $this->assertSame('self', $this->code(fn () => $this->sanctions->apply($this->coord, ['penName' => $this->pen($this->coord), 'kind' => 'suspension',
            'reasonCode' => 'fraud', 'reason' => 'Kendi hesabı.', 'workId' => null, 'boardCaseId' => null, 'days' => 3])));
        $this->sanctions->apply($this->dataOfficer, ['penName' => $pen, 'kind' => 'suspension', 'reasonCode' => 'fraud', 'reason' => 'Oy kampanyasına katıldınız.',
            'workId' => null, 'boardCaseId' => null, 'days' => 3]);
        $this->assertSame('suspended', DB::table('accounts')->where('id', $u)->value('status'));
        DB::table('sanctions')->where('account_id', $u)->update(['ends_at' => self::ago('-1 second')]);
        $this->sanctions->expireDue();
        $this->assertSame('active', DB::table('accounts')->where('id', $u)->value('status'));

        $w = $this->work($u, 'active', 'Oy Sınaması');
        $vote = ['penName' => $pen, 'kind' => 'votes_invalidated', 'reasonCode' => 'fraud', 'reason' => 'Sahte oylar geçersiz sayıldı.', 'workId' => $w,
            'boardCaseId' => null, 'days' => null];
        $this->assertSame('forbidden', $this->code(fn () => $this->sanctions->apply($this->legal, $vote)), 'hukuk sorumlusu yalnızca görür');
        $this->assertSame('validation', $this->code(fn () => $this->sanctions->apply($this->dataOfficer, [...$vote, 'workId' => null])), 'eser seçilmeli');
        $this->sanctions->apply($this->dataOfficer, $vote);
        $this->assertTrue(DB::table('sanctions')->where('account_id', $u)->where('kind', 'votes_invalidated')->exists());
    }

    // ------------------------------------------------------------------ K-15
    public function test_denetim_kaydi_suzulur_disa_aktarma_kayda_duser_formul_calismaz_silinemez(): void
    {
        $pen = $this->pen($this->coord);
        AdminBase::audit($this->coord, 'coordinator', 'sinama.islem', 'sinama', null, ['reason' => '=HYPERLINK("x")']);
        $this->assertSame('forbidden', $this->code(fn () => $this->audit->page($this->nobody, [])));
        $p = $this->audit->page($this->legal, ['kisi' => $pen, 'islem' => 'sinama']);
        $this->assertGreaterThanOrEqual(1, $p['total']);
        foreach ($p['items'] as $i) {
            $this->assertSame($pen, $i['actor']);
            $this->assertStringStartsWith('sinama', $i['action']);
        }
        $this->assertSame(0, $this->audit->page($this->legal, ['islem' => 'sinam%'])['total'], 'joker karakter etkisiz');
        $x = $this->audit->export($this->coord, ['kisi' => $pen, 'islem' => 'sinama']);
        $this->assertStringStartsWith("\u{FEFF}", $x['content']);
        $this->assertStringContainsString("'=HYPERLINK", $x['content'], 'formül öneki etkisizleşir');
        $this->assertTrue(collect($this->audit->page($this->coord, ['islem' => 'audit.export'])['items'])->contains('actor', $pen), 'dışa aktarma kayda yazıldı');
        foreach (["DELETE FROM audit_log WHERE action = 'sinama.islem'", "UPDATE audit_log SET reason = 'x' WHERE action = 'sinama.islem'"] as $sql) {
            try {
                DB::statement($sql);
                $this->fail('denetim kaydı değişti');
            } catch (QueryException $e) {
                $this->assertStringContainsString('değiştirilemez', $e->getMessage());
            }
        }
    }
}
