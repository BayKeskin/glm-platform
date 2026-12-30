<?php

namespace App\Modules\Protection;

use App\Modules\Admin\AdminBase;
use App\Modules\Admin\Check;
use App\Modules\Identity\GuardianService;
use App\Modules\Notify\NotifyService;
use App\Modules\Reader\ReaderBase;
use App\Modules\Review\ContentActions;
use App\Support\ApiError;
use App\Support\Clock;
use App\Support\FieldCrypto;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** K-13 (veri tarafı, data-requests.service.ts): erişim ve dışa aktarma, düzeltme, silme (A5) ve eser kaldırma talepleri (B8). */
class DataRequestsService
{
    private const ADULT = 18;

    private const OPEN = ['open', 'in_progress'];

    public function __construct(private readonly AdminBase $base, private readonly ContentActions $actions, private readonly NotifyService $notify) {}

    /** Görüntüleme: hukuk, veri, koordinatör, Üstad. İşlem: veri sorumlusu hariç. */
    public function access(string $me): array
    {
        $r = $this->base->need($me, 'legal_officer', 'data_officer', 'coordinator', 'ustad');
        $act = collect(['legal_officer', 'coordinator', 'ustad'])->contains(fn ($x) => ($r['has'])($x));

        return ['role' => $r['role'], 'canAct' => $act];
    }

    /** İşlem yetkisi; denetim kaydı için görev adını döndürür. */
    public function actor(string $me): string
    {
        $a = $this->access($me);

        return $a['canAct'] ? $a['role'] : throw ApiError::forbidden(t('api.protection.legalOnly'));
    }

    // ---------------------------------------------------------------- liste
    public function preview(object $r): array
    {
        $id = $r->account_id;
        $count = fn (string $t, string $col) => DB::table($t)->where($col, $id)->count();
        $works = $count('works', 'author_account_id');
        $awards = DB::table('awards as a')->join('works as w', 'w.id', '=', 'a.work_id')->where('w.author_account_id', $id)->count();
        $decisions = DB::table('review_decisions as d')->join('submissions as s', 's.id', '=', 'd.submission_id')->join('work_parts as p', 'p.id', '=', 's.part_id')
            ->join('works as w', 'w.id', '=', 'p.work_id')->where('w.author_account_id', $id)->count();
        $competing = DB::table('works as w')->join('seasons as s', 's.id', '=', 'w.season_id')->where('w.author_account_id', $id)
            ->where('w.is_noncompeting', false)->whereIn('w.status', ['draft', 'active', 'completed', 'incomplete'])
            ->whereNotIn('s.status', ['draft', 'archived'])->exists();
        $waitEnds = Clock::parse($r->requested_at)->modify('+'.GuardianService::ERASE_WAIT_DAYS.' days');
        $retained = array_values(array_filter([
            ['key' => 'revisions', 'count' => $count('part_revisions', 'created_by')],
            ['key' => 'decisions', 'count' => $decisions],
            ['key' => 'sanctions', 'count' => $count('sanctions', 'account_id')],
            ['key' => 'appeals', 'count' => $count('appeals', 'appellant_account_id')],
            ['key' => 'safeguarding', 'count' => $count('safeguarding_cases', 'subject_account_id')],
            ['key' => 'awards', 'count' => $awards],
            ['key' => 'audit', 'count' => $count('audit_log', 'actor_account_id')],
        ], fn ($x) => $x['count'] > 0));

        return ['waitEndsAt' => $waitEnds, 'waitOver' => $waitEnds <= Clock::now(), 'competingWork' => $competing,
            'worksChoice' => $r->works_choice, 'works' => $works, 'retained' => $retained, 'openMatters' => $this->openMatters($id)];
    }

    /** Açık itiraz, geçerli yaptırım ya da koruma vakası. */
    private function openMatters(string $accountId): bool
    {
        return DB::table('appeals')->where('appellant_account_id', $accountId)->whereIn('status', ['submitted', 'under_review'])->exists()
            || DB::table('sanctions')->where('account_id', $accountId)->whereNull('lifted_at')
                ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', Clock::db()))->exists()
            || DB::table('safeguarding_cases')->where('subject_account_id', $accountId)->where('status', '!=', 'closed')->exists();
    }

    public function list(string $me): array
    {
        $canAct = $this->access($me)['canAct'];
        $warn = Clock::now()->modify('+'.Rules::DATA_WARN_DAYS.' days');
        // Çözülmemiş olanlar son tarihe göre; sonuçlananlar arkada.
        $rows = DB::table('data_requests as d')->join('profiles as p', 'p.account_id', '=', 'd.account_id')->leftJoin('works as w', 'w.id', '=', 'd.work_id')
            ->orderByRaw("d.status IN ('completed','rejected','withdrawn')")->orderBy('d.due_at')->limit(200)
            ->get(['d.id', 'd.account_id', 'd.kind', 'd.status', 'd.requested_at', 'd.due_at', 'd.requested_by', 'd.detail', 'd.result_note',
                'd.works_choice', 'd.export_prepared_at', 'p.pen_name', 'w.title as work_title']);
        $items = $rows->map(function ($r) use ($warn) {
            $open = in_array($r->status, self::OPEN, true);
            $due = Clock::parse($r->due_at);

            return ['id' => $r->id, 'kind' => $r->kind, 'penName' => $r->pen_name, 'status' => $r->status, 'requestedAt' => Clock::parse($r->requested_at),
                'dueAt' => $due, 'urgent' => $open && $due <= $warn, 'byGuardian' => $r->requested_by !== null, 'detail' => $r->detail,
                'workTitle' => $r->work_title, 'resultNote' => $r->result_note, 'hasExport' => $r->export_prepared_at !== null,
                'erase' => $r->kind === 'erase' && $open ? $this->preview($r) : null];
        })->all();

        return ['requests' => $items, 'canAct' => $canAct, 'eraseWaitDays' => GuardianService::ERASE_WAIT_DAYS];
    }

    private function open(string $id, array $kinds, bool $lock = false): object
    {
        $q = DB::table('data_requests')->where('id', AdminBase::uuid($id));
        $r = ($lock ? $q->lockForUpdate() : $q)->first() ?? throw ApiError::make(404, 'not_found', t('api.protection.requestMissing'));
        if (! in_array($r->kind, $kinds, true)) {
            throw ApiError::make(409, 'wrong_kind', t('api.protection.wrongKind'));
        }
        if (! in_array($r->status, self::OPEN, true)) {
            throw ApiError::make(409, 'request_closed', t('api.protection.requestClosed'));
        }

        return $r;
    }

    // ---------------------------------------------------------------- veri dosyası (erişim, dışa aktarma)
    /** Hesabın verilerini toplar. 18 yaş altında gerçek ad yoktur (kural 4); şifre ve doğrulama gizleri dışarıda. */
    public function collect(string $accountId): array
    {
        $a = DB::table('accounts')->where('id', $accountId)->first(['id', 'email', 'phone', 'birth_date', 'region_code', 'ui_language', 'timezone', 'created_at']);
        $minor = ReaderBase::age($a->birth_date) < self::ADULT;
        $prof = DB::table('profiles')->where('account_id', $accountId)->first(['pen_name', 'real_name', 'bio', 'content_languages']);
        $rows = fn ($q) => $q->get()->map(fn ($x) => (array) $x)->all();
        $works = DB::table('works')->where('author_account_id', $accountId)
            ->get(['id', 'title', 'synopsis', 'status', 'genre_code', 'level_code', 'language_code', 'created_at']);
        // Eserlerin güncel metni: yazarın kendi içeriği; her bölümün son sürümü.
        $parts = $works->isEmpty() ? collect() : DB::table('work_parts as p')
            ->join('part_revisions as v', fn ($j) => $j->on('v.part_id', '=', 'p.id')
                ->whereRaw('v.revision_no = (SELECT MAX(x.revision_no) FROM part_revisions x WHERE x.part_id = p.id)'))
            ->whereIn('p.work_id', $works->pluck('id'))->orderBy('p.work_id')->orderBy('p.part_no')
            ->get(['p.work_id', 'p.part_no', 'p.title', 'p.status', 'v.body_text', 'v.created_at']);

        return [
            'hazirlanma' => Clock::now()->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
            'hesap' => ['eposta' => $a->email, 'telefon' => $a->phone, 'dogumTarihi' => $a->birth_date, 'bolge' => $a->region_code,
                'dil' => $a->ui_language, 'saatDilimi' => $a->timezone, 'olusturulma' => $a->created_at],
            'profil' => $prof ? ['rumuz' => $prof->pen_name, 'gercekAd' => $minor ? null : FieldCrypto::decryptNullable($prof->real_name, $accountId),
                'hakkinda' => $prof->bio, 'icerikDilleri' => AdminBase::json($prof->content_languages)] : null,
            'eserler' => $works->map(fn ($w) => [...(array) $w, 'bolumler' => $parts->where('work_id', $w->id)
                ->map(fn ($p) => collect((array) $p)->except('work_id')->all())->values()->all()])->all(),
            'onaylar' => $rows(DB::table('consents')->join('legal_documents', 'legal_documents.id', '=', 'consents.document_id')
                ->where('consents.account_id', $accountId)->select(['legal_documents.kind', 'legal_documents.version', 'consents.granted_at', 'consents.revoked_at'])),
            'yorumlar' => $rows(DB::table('comments')->where('author_account_id', $accountId)
                ->select(['id', 'part_id', 'liked_aspect', 'improvable_aspect', 'reply_body', 'status', 'created_at'])),
            'oylar' => $rows(DB::table('votes')->where('account_id', $accountId)
                ->select(['work_id', 'part_id', 'kind', 'q_theme', 'q_thought', 'q_recommend', 'status', 'created_at'])),
            'takipler' => $rows(DB::table('follows')->where('account_id', $accountId)->select(['work_id', 'notify', 'created_at'])),
            'okumaListesi' => $rows(DB::table('reading_list_items')->where('account_id', $accountId)->select(['work_id', 'added_at'])),
            'okumaIlerlemesi' => $rows(DB::table('reading_progress')->where('account_id', $accountId)
                ->select(['part_id', 'max_scroll_pct', 'active_seconds', 'verified_read', 'updated_at'])),
            'cihazlar' => $rows(DB::table('devices')->where('account_id', $accountId)->select(['platform', 'first_seen_at', 'last_seen_at'])),
            'yaptirimlar' => $rows(DB::table('sanctions')->where('account_id', $accountId)
                ->select(['kind', 'reason_code', 'note_to_account', 'starts_at', 'ends_at', 'lifted_at'])),
            'veliBagi' => $rows(DB::table('guardian_links')->where('child_account_id', $accountId)->select(['status', 'relationship', 'requested_at', 'decided_at'])),
        ];
    }

    public function prepare(string $me, string $id): void
    {
        $role = $this->actor($me);
        $r = $this->open($id, ['access', 'export']);
        $data = $this->collect($r->account_id);
        DB::transaction(function () use ($me, $role, $r, $data) {
            DB::table('data_requests')->where('id', $r->id)->whereIn('status', self::OPEN)->update(['export_data' => json_encode($data, JSON_UNESCAPED_UNICODE),
                'export_prepared_at' => Clock::db(), 'status' => 'in_progress', 'handled_by' => $me]);
            AdminBase::audit($me, $role, 'data.export_prepare', 'data_request', $r->id);
        });
    }

    /** @return array{filename:string, content:string} */
    public function download(string $me, string $id): array
    {
        $role = $this->actor($me);
        $r = DB::table('data_requests')->where('id', AdminBase::uuid($id))->first(['id', 'export_data']);
        if (! $r || $r->export_data === null) {
            throw ApiError::make(404, 'not_found', t('api.protection.noExport'));
        }
        // Kişisel verinin kendisi: her indirme kayda düşer.
        AdminBase::audit($me, $role, 'data.export_download', 'data_request', $r->id);

        return ['filename' => 'veri-'.substr($r->id, 0, 8).'.json',
            'content' => json_encode(json_decode($r->export_data, true), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)];
    }

    // ---------------------------------------------------------------- sonuç
    /** Gövde: result (completed|rejected), note. Silme ve eser kaldırma burada yalnızca reddedilir. */
    public function resolve(string $me, string $id, array $b): void
    {
        $role = $this->actor($me);
        $result = Check::enum($b['result'] ?? null, 'result', ['completed', 'rejected']);
        $note = Check::text($b['note'] ?? null, 'note', 3, 2000);
        DB::transaction(function () use ($me, $role, $id, $result, $note) {
            $r = $this->open($id, ['access', 'export', 'rectify', 'erase', 'work_removal'], true);
            if ($result === 'completed' && in_array($r->kind, ['erase', 'work_removal'], true)) {
                throw ApiError::make(409, 'wrong_kind', t('api.protection.ownAction'));
            }
            if ($result === 'completed' && $r->kind !== 'rectify' && ! $r->export_prepared_at) {
                throw ApiError::make(409, 'prepare_first', t('api.protection.prepareFirst'));
            }
            // Teslimden sonra kişisel veri kopyası tutulmaz.
            DB::table('data_requests')->where('id', $r->id)->update(['status' => $result, 'completed_at' => Clock::db(), 'handled_by' => $me,
                'result_note' => $note, 'export_data' => null]);
            AdminBase::audit($me, $role, "data.{$result}", 'data_request', $r->id,
                ['old' => ['status' => $r->status], 'new' => ['status' => $result, 'kind' => $r->kind], 'reason' => $note]);
        });
    }

    // ---------------------------------------------------------------- eser kaldırma (B8)
    public function removeWork(string $me, string $id, array $b): void
    {
        $role = $this->actor($me);
        $note = Check::text($b['note'] ?? null, 'note', 3, 2000);
        $w = DB::transaction(function () use ($me, $role, $id, $note) {
            $r = $this->open($id, ['work_removal'], true);
            if (! $r->work_id) {
                throw ApiError::make(409, 'no_work', t('api.protection.noWork'));
            }
            $w = DB::table('works')->where('id', $r->work_id)->lockForUpdate()->first(['id', 'title', 'status']);
            if (in_array($w->status, ['active', 'completed', 'incomplete'], true)) {
                $this->actions->removeWork($w->id, $note, $me);
            }
            DB::table('data_requests')->where('id', $r->id)->update(['status' => 'completed', 'completed_at' => Clock::db(), 'handled_by' => $me, 'result_note' => $note]);
            AdminBase::audit($me, $role, 'data.work_removal', 'data_request', $r->id, ['new' => ['workId' => $w->id], 'reason' => $note]);

            return $w;
        });
        $this->notify->closeFollows($w->id, $w->title, 'removed');
    }

    // ---------------------------------------------------------------- silme (A5)
    /** Gövde: note, confirm (true). */
    public function erase(string $me, string $id, array $b): void
    {
        $role = $this->actor($me);
        $note = Check::text($b['note'] ?? null, 'note', 3, 2000);
        if (($b['confirm'] ?? null) !== true) {
            throw ApiError::make(422, 'validation', t('api.admin.validation'), ['confirm' => t('api.protection.confirmErase')]);
        }
        $r = $this->open($id, ['erase']);
        if (Clock::parse($r->requested_at)->modify('+'.GuardianService::ERASE_WAIT_DAYS.' days') > Clock::now()) {
            throw ApiError::make(409, 'wait_not_over', t('api.protection.waitNotOver', ['days' => GuardianService::ERASE_WAIT_DAYS]));
        }
        $retained = $this->preview($r);
        $ended = [];
        DB::transaction(function () use ($me, $role, $r, $note, $retained, &$ended) {
            // Aynı anda iki işlem yapılmasın: talep satırı kilitlenir ve durum yeniden bakılır.
            $st = DB::table('data_requests')->where('id', $r->id)->lockForUpdate()->value('status');
            if (! in_array($st, self::OPEN, true)) {
                throw ApiError::make(409, 'request_closed', t('api.protection.requestTaken'));
            }
            AdminBase::protectSuperadmin($r->account_id);
            $ended = $this->eraseAccount($r->account_id, $r->works_choice === 'keep_pen_name');
            DB::table('data_requests')->where('id', $r->id)->update(['status' => 'completed', 'completed_at' => Clock::db(), 'handled_by' => $me,
                'result_note' => $note, 'retention_summary' => json_encode($retained['retained']), 'export_data' => null]);
            // Kayıtta kimlik yok: hesap kimliği yerine talep kimliği.
            AdminBase::audit($me, $role, 'data.erase', 'data_request', $r->id,
                ['new' => ['works' => $retained['works'], 'worksChoice' => $r->works_choice, 'retained' => $retained['retained']], 'reason' => $note]);
        });
        foreach ($ended as $w) {
            $this->notify->closeFollows($w['id'], $w['title'], 'withdrawn');
        }
        Log::info("Silme tamamlandı: talep {$r->id}");
    }

    /**
     * Süperadmin'in K-22'den doğrudan silmesi: talep ve 30 günlük bekleme aranmaz, sonuç A5 ile aynıdır (kişisel veri
     * silinir, değiştirilemez kayıtlar kimliksiz hesaba bağlı kalır). Hesabın açık veri talepleri de kapanır.
     */
    public function eraseByAdmin(string $me, string $accountId, bool $keepWorks, string $reason): void
    {
        $this->eraseNow($me, $this->base->need($me, 'superadmin')['role'], $accountId, $keepWorks, $reason);
    }

    /** /kurulum'dan geçici test hesabı silme (TestAccounts): işlemi yapan "system" olarak yazılır, eserler kaldırılır. */
    public function eraseBySystem(string $accountId, string $reason): void
    {
        $this->eraseNow(null, 'system', $accountId, false, $reason);
    }

    private function eraseNow(?string $me, string $role, string $accountId, bool $keepWorks, string $reason): void
    {
        $ended = [];
        DB::transaction(function () use ($me, $role, $accountId, $keepWorks, $reason, &$ended) {
            $st = DB::table('accounts')->where('id', $accountId)->lockForUpdate()->value('status') ?? throw ApiError::notFound();
            if ($st === 'closed') {
                throw ApiError::make(409, 'account_closed', t('api.users.closed'));
            }
            AdminBase::protectSuperadmin($accountId);
            $ended = $this->eraseAccount($accountId, $keepWorks);
            $open = fn () => DB::table('data_requests')->where('account_id', $accountId)->whereIn('status', self::OPEN);
            $done = ['completed_at' => Clock::db(), 'handled_by' => $me, 'result_note' => t('api.protection.erasedReason'), 'export_data' => null];
            $open()->where('kind', 'erase')->update(['status' => 'completed', ...$done]);
            $open()->update(['status' => 'rejected', ...$done]);
            // Kayıtta rumuz ve adres yok; yalnızca kimliksizleşen hesabın kimliği.
            AdminBase::audit($me, $role, 'user.delete', 'account', $accountId,
                ['new' => ['works' => $keepWorks ? 'keep_pen_name' : 'remove', 'withdrawn' => count($ended)], 'reason' => $reason]);
        });
        foreach ($ended as $w) {
            $this->notify->closeFollows($w['id'], $w['title'], 'withdrawn');
        }
    }

    /**
     * Hesabı kişisel verilerden arındırır; satır kalır (değiştirilemez kayıtlar ona bağlıdır) ama kimliksizdir.
     * Eserler seçime göre: kaldır (geri çekilir, bölümler yayından kalkar) ya da rumuzla yayında kalır;
     * sezon sürerken kalan eser yarışma dışına alınır. Oy ve okuma kayıtları anonim hesaba bağlı kalır.
     *
     * @return list<array{id:string,title:string}> geri çekilen eserler
     */
    private function eraseAccount(string $id, bool $keepWorks): array
    {
        $now = Clock::db();
        $reason = t('api.protection.erasedReason');
        $works = DB::table('works')->where('author_account_id', $id)->lockForUpdate()->get(['id', 'title', 'status']);
        $keptAny = false;
        $ended = [];
        foreach ($works as $w) {
            if (in_array($w->status, ['withdrawn', 'removed', 'disqualified'], true)) {
                continue;
            }
            if ($keepWorks && $w->status !== 'draft') {
                $keptAny = true;
                DB::table('works')->where('id', $w->id)->update(['is_noncompeting' => true]);

                continue;
            }
            DB::table('works')->where('id', $w->id)->update(['status' => 'withdrawn', 'withdrawn_at' => $now, 'withdraw_reason' => $reason, 'listed' => false]);
            DB::table('work_parts')->where('work_id', $w->id)->where('status', 'published')
                ->update(['status' => 'unpublished', 'unpublished_at' => $now, 'unpublish_reason' => $reason]);
            DB::table('work_parts')->where('work_id', $w->id)->whereIn('status', ['scheduled', 'submitted', 'screening', 'in_review', 'at_board'])
                ->update(['status' => 'draft', 'scheduled_for' => null]);
            $ended[] = ['id' => $w->id, 'title' => $w->title];
        }
        $awarded = DB::table('awards as a')->join('works as w', 'w.id', '=', 'a.work_id')->where('w.author_account_id', $id)->exists();

        // Kişisel veriler
        DB::table('comments')->where('author_account_id', $id)->where('status', '!=', 'removed')->update(['status' => 'removed', 'moderated_at' => $now,
            'moderation_reason' => 'account_erased', 'liked_aspect' => null, 'improvable_aspect' => null, 'reply_body' => null]);
        foreach (['devices', 'sessions', 'account_verifications', 'password_resets', 'notifications', 'notification_preferences',
            'notification_settings', 'follows', 'reading_list_items', 'account_blocks', 'author_hidden_commenters'] as $t) {
            $col = match ($t) {
                'account_blocks' => 'blocker_account_id', 'author_hidden_commenters' => 'author_account_id', default => 'account_id',
            };
            DB::table($t)->where($col, $id)->delete();
        }
        DB::table('guardian_links')->where('child_account_id', $id)->update(['guardian_contact' => 'silindi', 'guardian_name' => null, 'token_enc' => null]);
        DB::table('staff_roles')->where('account_id', $id)->whereNull('revoked_at')->update(['revoked_at' => $now]);
        // Rumuz yalnızca yayında kalan eser ya da ödül varsa korunur (A5: sonuç kaydı rumuzla saklanır).
        $keepPen = $keptAny || $awarded;
        DB::table('profiles')->where('account_id', $id)->update(['real_name' => null, 'bio' => null, 'avatar_media_id' => null, 'show_real_name' => false,
            ...($keepPen ? [] : ['pen_name' => 'silinen-'.substr($id, 0, 8)])]);
        DB::table('accounts')->where('id', $id)->update(['email' => "silindi-{$id}@silindi.invalid", 'phone' => null, 'password_hash' => null,
            'status' => 'closed', 'closed_at' => $now, 'two_factor_enabled' => false,
            // Yalnızca doğum yılı kalır (yaş grubu istatistiği için).
            'birth_date' => DB::raw('MAKEDATE(YEAR(birth_date), 1)')]);

        return $ended;
    }
}
