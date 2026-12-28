<?php

namespace App\Modules\Identity;

use App\Modules\Admin\AdminBase;
use App\Modules\Reader\ReaderBase;
use App\Support\ApiError;
use App\Support\AppealWindow;
use App\Support\Clock;
use App\Support\Secrets;
use Illuminate\Support\Facades\DB;

/** H-14 verilerim ve hesap silme, H-15 askı bilgisi (data.service.ts). */
class DataService
{
    public const KINDS = ['export', 'rectify', 'erase'];

    public function __construct(private readonly AuthService $auth, private readonly GuardianService $guardian) {}

    /** Talebin konusu hesap: kendisi ya da (veli) bağlı çocuğu. @return array{id:string, child:?string} */
    private function target(string $me, ?string $childLinkId): array
    {
        if (! $childLinkId) {
            return ['id' => $me, 'child' => null];
        }
        $l = $this->guardian->ownedLink($me, $childLinkId);

        return ['id' => $l->child_account_id, 'child' => $l->pen_name];
    }

    public function overview(string $me, ?string $childLinkId = null): array
    {
        $t = $this->target($me, $childLinkId);
        $minor = ReaderBase::age((string) DB::table('accounts')->where('id', $t['id'])->value('birth_date')) < GuardianService::ADULT_AGE;
        $prof = DB::table('profiles')->where('account_id', $t['id'])->first(['real_name']);
        $holdings = ['contact', 'birth_date'];
        if ($prof) {
            $holdings[] = 'pen_name';
        }
        if ($prof?->real_name && ! $minor) {
            $holdings[] = 'real_name';
        }
        if (DB::table('works')->where('author_account_id', $t['id'])->exists()) {
            $holdings[] = 'works';
        }
        array_push($holdings, 'reading', 'votes_comments', 'devices');
        if ($minor) {
            $holdings[] = 'guardian';
        }
        $consents = DB::table('consents')->join('legal_documents', 'legal_documents.id', '=', 'consents.document_id')
            ->where('consents.account_id', $t['id'])->whereNull('consents.revoked_at')->orderByDesc('consents.granted_at')
            ->get(['consents.id', 'consents.granted_at', 'legal_documents.title', 'legal_documents.version', 'legal_documents.kind']);
        $reqs = DB::table('data_requests')->where('account_id', $t['id'])->whereIn('kind', ['access', 'export', 'rectify', 'erase'])
            ->orderByDesc('requested_at')->limit(20)->get();
        $competing = DB::table('works')->join('seasons', 'seasons.id', '=', 'works.season_id')->where('works.author_account_id', $t['id'])
            ->where('works.is_noncompeting', false)->whereIn('works.status', ['draft', 'active', 'completed', 'incomplete'])
            ->whereNotIn('seasons.status', ['draft', 'archived'])->exists();
        $now = Clock::now();
        $sanction = DB::table('sanctions')->where('account_id', $t['id'])->whereNull('lifted_at')
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', Clock::db($now)))->exists();

        return [
            'forChild' => $t['child'],
            'linkId' => $childLinkId,
            'holdings' => $holdings,
            'consents' => $consents->map(fn ($c) => ['id' => $c->id, 'title' => $c->title, 'version' => $c->version,
                'grantedAt' => Clock::parse($c->granted_at), 'revocable' => ! $t['child'] && ! $minor && $c->kind !== 'guardian_consent'])->all(),
            'requests' => $reqs->map(fn ($r) => ['id' => $r->id, 'kind' => $r->kind === 'access' ? 'export' : $r->kind, 'status' => $r->status,
                'requestedAt' => Clock::parse($r->requested_at), 'dueAt' => Clock::parse($r->due_at), 'worksChoice' => $r->works_choice,
                'canWithdraw' => $r->kind === 'erase'
                    // Veli istediyse yalnızca veli vazgeçer (çocuk kendi ekranında göremez).
                    && ($t['child'] ? $r->requested_by === $me : ($r->requested_by === null || $r->requested_by === $me))
                    && $r->status === 'open'
                    && Clock::parse($r->requested_at)->modify('+'.GuardianService::ERASE_WAIT_DAYS.' days') > $now])->all(),
            'notices' => ['competingWork' => $competing, 'openCase' => $sanction],
            'waitDays' => GuardianService::ERASE_WAIT_DAYS,
            'erasureByGuardianOnly' => $minor && ! $t['child'],
        ];
    }

    /** @param array{kind:string, password:string, detail?:?string, worksChoice?:?string, childLinkId?:?string} $b */
    public function request(string $me, array $b): void
    {
        $kind = $b['kind'] ?? '';
        $f = [];
        if (! in_array($kind, self::KINDS, true)) {
            $f['kind'] = t('api.data.kindField');
        }
        $detail = trim((string) ($b['detail'] ?? ''));
        if (mb_strlen($detail) > 2000) {
            $f['detail'] = t('api.data.detailField');
        }
        $choice = $b['worksChoice'] ?? null;
        if ($kind === 'erase' && $choice !== null && $choice !== '' && ! in_array($choice, ['remove', 'keep_pen_name'], true)) {
            $f['worksChoice'] = t('api.data.worksChoiceField');
        }
        if (($b['password'] ?? '') === '') {
            $f['password'] = t('api.data.passwordField');
        }
        if ($f) {
            throw ApiError::make(422, 'validation', t('api.studio.formInvalid'), $f);
        }
        $t = $this->target($me, $b['childLinkId'] ?? null);
        $self = $t['id'] === $me;
        $a = DB::table('accounts')->where('id', $me)->first(['birth_date', 'password_hash']);
        if ($self && $kind === 'erase' && ReaderBase::age($a->birth_date) < GuardianService::ADULT_AGE) {
            throw ApiError::make(403, 'guardian_needed', t('api.data.guardianNeeded'));
        }
        if ($kind === 'erase') {
            AdminBase::protectSuperadmin($t['id']);
        }
        // Ele geçirilmiş oturumdan silme istenmesin: şifre girişteki bekleme kuralıyla yeniden doğrulanır.
        $attempt = $this->auth->beginAttempt(Secrets::sha256("password:{$me}"));
        if (! Secrets::verifyPassword((string) $b['password'], $a->password_hash)) {
            throw ApiError::make(422, 'bad_credentials', t('api.data.badPassword'), ['password' => t('api.data.badPasswordField')]);
        }
        $this->auth->settleAttempt($attempt);
        DB::transaction(function () use ($t, $self, $me, $kind, $detail, $choice) {
            // Aynı türde iki açık talep yarışmasın: hesap satırı kilitlenir.
            DB::table('accounts')->where('id', $t['id'])->lockForUpdate()->value('id');
            if (DB::table('data_requests')->where('account_id', $t['id'])->where('kind', $kind)->whereIn('status', ['open', 'in_progress'])->exists()) {
                throw ApiError::make(409, 'conflict', t('api.data.duplicate'));
            }
            DB::table('data_requests')->insert(['id' => Secrets::uuid(), 'account_id' => $t['id'], 'requested_by' => $self ? null : $me,
                'kind' => $kind, 'detail' => $detail === '' ? null : $detail, 'works_choice' => $kind === 'erase' && $choice ? $choice : null,
                'requested_at' => Clock::db(), 'due_at' => Clock::db(Clock::now()->modify('+'.GuardianService::DATA_DUE_DAYS.' days'))]);
        });
    }

    public function withdraw(string $me, string $id): void
    {
        $this->guardian->attach($me);
        $r = Secrets::isUuid($id) ? DB::table('data_requests')->where('id', $id)
            ->first(['id', 'account_id', 'requested_by', 'kind', 'status', 'requested_at']) : null;
        // Talepten yalnızca isteyen vazgeçer: velinin çocuk adına istediği silmeyi çocuk geri çeviremez;
        // veli de bağı geri alındıktan sonra çocuğun talebine dokunamaz.
        $own = $r && $r->account_id === $me && ($r->requested_by === null || $r->requested_by === $me);
        $forChild = $r && $r->account_id !== $me && $r->requested_by === $me
            && DB::table('guardian_links')->where('guardian_account_id', $me)->where('child_account_id', $r->account_id)
                ->where('status', 'approved')->exists();
        if (! $r || ! ($own || $forChild)) {
            throw ApiError::make(404, 'not_found', t('api.data.requestNotFound'));
        }
        if ($r->kind !== 'erase' || $r->status !== 'open'
            || Clock::parse($r->requested_at)->modify('+'.GuardianService::ERASE_WAIT_DAYS.' days') <= Clock::now()) {
            throw ApiError::make(409, 'conflict', t('api.data.tooLate'));
        }
        DB::table('data_requests')->where('id', $id)->where('status', 'open')->update(['status' => 'withdrawn']);
    }

    public function revokeConsent(string $me, string $id): void
    {
        if (ReaderBase::age((string) DB::table('accounts')->where('id', $me)->value('birth_date')) < GuardianService::ADULT_AGE) {
            throw ApiError::make(403, 'guardian_needed', t('api.data.consentGuardianOnly'));
        }
        // Veli onay metni (guardian_consent) bu ekrandan geri alınmaz: overview de geri alınamaz gösterir.
        $n = Secrets::isUuid($id) ? DB::table('consents')->where('id', $id)->where('account_id', $me)->whereNull('revoked_at')
            ->whereNotIn('document_id', DB::table('legal_documents')->select('id')->where('kind', 'guardian_consent'))
            ->update(['revoked_at' => Clock::db()]) : 0;
        if (! $n) {
            throw ApiError::make(404, 'not_found', t('api.data.consentNotFound'));
        }
    }

    // ---------------------------------------------------------------- H-15
    public function suspension(string $me): array
    {
        if (DB::table('accounts')->where('id', $me)->value('status') !== 'suspended') {
            throw ApiError::make(404, 'not_found', t('api.data.notSuspended'));
        }
        $s = DB::table('sanctions')->where('account_id', $me)->where('kind', 'suspension')->whereNull('lifted_at')
            ->orderByDesc('starts_at')->first(['id', 'note_to_account', 'starts_at', 'ends_at', 'subject_type', 'subject_id']);
        if (! $s) {
            return ['cause' => 'unknown', 'sanctionId' => null, 'reason' => null, 'startsAt' => null, 'endsAt' => null,
                'appealUntil' => null, 'canAppeal' => false];
        }
        $until = AppealWindow::of(AppealWindow::sanctionSeasonId($s), Clock::parse($s->starts_at))['until'];

        return ['cause' => 'suspension', 'sanctionId' => $s->id, 'reason' => $s->note_to_account, 'startsAt' => Clock::parse($s->starts_at),
            'endsAt' => Clock::parse($s->ends_at), 'appealUntil' => $until, 'canAppeal' => $until > Clock::now()];
    }
}
