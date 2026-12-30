<?php

namespace App\Modules\Admin;

use App\Mail\Mailer;
use App\Modules\Identity\AuthRules;
use App\Modules\Identity\AuthService;
use App\Modules\Identity\IdentityUtil;
use App\Modules\Identity\ProfileService;
use App\Modules\Reader\ReaderBase;
use App\Support\ApiError;
use App\Support\Clock;
use App\Support\Secrets;
use Illuminate\Support\Facades\DB;

/**
 * Ekip davetleri (P9, göç 0006). İlk açılış yalnızca ekibe: QLM_REGISTRATION=invite iken kayıt (H-02) yalnızca
 * geçerli daveti olan e-posta adresiyle başlar. Daveti Üstad ya da koordinatör K-21'de verir; her davet ve geri alma
 * denetim kaydına yazılır (değişmez kural 8). Davet tek kullanımlıktır: adres doğrulanınca kapanır.
 */
class InviteService
{
    public function __construct(private readonly AdminBase $base, private readonly Mailer $mailer) {}

    public static function inviteOnly(): bool
    {
        return config('qlm.registration') !== 'open';
    }

    public static function days(): int
    {
        return max(1, (int) config('qlm.invite_days', 14));
    }

    /** Kayıt bu adresle başlayabilir mi (davet kipi kapalıysa her zaman evet). */
    public static function allows(string $email): bool
    {
        if (! self::inviteOnly()) {
            return true;
        }

        return self::active()->where('email', IdentityUtil::normalizeEmail($email))->exists();
    }

    /**
     * Görevli davet (göç 0008): hesap etkinleşince (onaylar verilince) davetteki görev, daveti gönderenin adına ve
     * RolesService'in bütün kurallarıyla verilir. Verilemezse neden davete yazılır (K-21'de görünür). Tekrar
     * çağrılabilir: görev verilmiş ya da hata yazılmış davet yeniden denenmez.
     */
    public static function grantPendingRole(string $accountId): void
    {
        $rows = DB::table('registration_invites')->where('used_by', $accountId)->whereNotNull('role')
            ->whereNull('role_granted_at')->whereNull('role_error')->get(['id', 'invited_by', 'role', 'role_language_code', 'role_season_scoped', 'role_specialties']);
        if ($rows->isEmpty() || DB::table('accounts')->where('id', $accountId)->value('status') !== 'active') {
            return;
        }
        $pen = DB::table('profiles')->where('account_id', $accountId)->value('pen_name');
        foreach ($rows as $i) {
            try {
                app(RolesService::class)->grant($i->invited_by, ['penName' => $pen, 'role' => $i->role, 'languageCode' => $i->role_language_code,
                    'seasonScoped' => (bool) $i->role_season_scoped, 'specialties' => AdminBase::json($i->role_specialties), 'validUntil' => null, 'moveWorksOutOfContest' => false]);
                DB::table('registration_invites')->where('id', $i->id)->update(['role_granted_at' => Clock::db()]);
            } catch (ApiError $e) {
                DB::table('registration_invites')->where('id', $i->id)->update(['role_error' => mb_substr($e->getMessage(), 0, 500)]);
            }
        }
    }

    /** Adres doğrulanınca açık davet kapanır. */
    public static function markUsed(string $accountId): void
    {
        $email = DB::table('accounts')->where('id', $accountId)->value('email');
        if ($email) {
            self::active()->where('email', $email)->update(['used_at' => Clock::db(), 'used_by' => $accountId]);
        }
    }

    private static function active()
    {
        return DB::table('registration_invites')->whereNull('used_at')->whereNull('revoked_at')->where('expires_at', '>', Clock::db());
    }

    public function page(string $me): array
    {
        $this->base->need($me, 'ustad', 'coordinator');
        $rows = DB::table('registration_invites as i')->leftJoin('profiles as p', 'p.account_id', '=', 'i.invited_by')
            ->leftJoin('accounts as a', 'a.id', '=', 'i.used_by')->leftJoin('profiles as up', 'up.account_id', '=', 'i.used_by')
            ->orderByDesc('i.created_at')->limit(100)
            ->get(['i.id', 'i.email', 'i.note', 'i.created_at', 'i.expires_at', 'i.used_at', 'i.revoked_at', 'p.pen_name',
                'i.role', 'i.role_language_code', 'i.role_specialties', 'i.role_granted_at', 'i.role_error', 'a.status as account_status',
                'a.password_hash', 'up.pen_name as used_pen_name']);
        $now = Clock::now();

        return [
            'inviteOnly' => self::inviteOnly(),
            'days' => self::days(),
            'items' => $rows->map(fn ($r) => [
                'id' => $r->id, 'email' => $r->email, 'note' => $r->note, 'by' => $r->pen_name,
                'createdAt' => Clock::parse($r->created_at), 'expiresAt' => Clock::parse($r->expires_at),
                'role' => $r->role, 'roleLanguage' => $r->role_language_code, 'roleSpecialties' => AdminBase::json($r->role_specialties),
                'roleGranted' => $r->role_granted_at !== null, 'roleError' => $r->role_error,
                // Hesap açıldı ama sahibi henüz şifre belirlemedi (e-postasız açılan hesap): yeni bağlantı üretilebilir.
                'usedPenName' => $r->used_pen_name,
                'needsPassword' => $r->used_at !== null && $r->account_status === 'active' && $r->password_hash === null,
                'state' => $r->used_at ? 'used' : ($r->revoked_at ? 'revoked' : (Clock::parse($r->expires_at) <= $now ? 'expired' : 'open')),
            ])->all(),
        ];
    }

    /** $staffRole: davetle birlikte verilecek görev (boşsa düz davet); $lang: editörlükte dil; $scoped: yalnız bu sezon; $specialties: uzmanlık alanları. */
    public function create(string $me, mixed $email, mixed $note, mixed $staffRole = null, mixed $lang = null, mixed $scoped = true,
        mixed $specialties = null): void
    {
        $need = $this->base->need($me, 'ustad', 'coordinator');
        $role = $need['role'];
        $staffRole = is_string($staffRole) && $staffRole !== '' ? Check::enum($staffRole, 'role', RoleCatalog::codes()) : null;
        // Görev kuralı davette de geçerli: Üstad ve koordinatör görevini yalnızca koordinatör verebilir.
        if (in_array($staffRole, RolesService::COORDINATOR_ONLY, true) && ! ($need['has'])('coordinator')) {
            throw ApiError::make(403, 'forbidden', t($staffRole === 'ustad' ? 'api.roles.ustadOnlyCoordinator' : 'api.roles.coordinatorOnlyCoordinator'));
        }
        if ($staffRole === 'superadmin' && $role !== 'superadmin') {
            throw ApiError::make(403, 'forbidden', t('api.roles.superadminOnly'));
        }
        $lang = $staffRole ? Check::optText($lang, 'languageCode', 8, 2) : null;
        if ($lang !== null && ! DB::table('languages')->where('code', $lang)->exists()) {
            throw ApiError::make(400, 'validation', t('api.admin.validation'), ['languageCode' => t('api.admin.fieldChoice')]);
        }
        $scoped = Check::bool($scoped);
        $specInputs = RoleCatalog::parseTags($specialties);
        // Uzmanlık göreve yazılır; rolsüz davette sessizce kaybolmasın.
        if ($specInputs && ! $staffRole) {
            throw ApiError::make(422, 'validation', t('api.invite.specialtiesNeedRole'), ['role' => t('api.invite.specialtiesNeedRoleField')]);
        }
        $addr = IdentityUtil::normalizeEmail((string) $email);
        if (! IdentityUtil::isEmail($addr) || mb_strlen($addr) > 191) {
            throw ApiError::make(400, 'validation', t('api.invite.emailInvalid'), ['email' => t('api.invite.emailInvalidField')]);
        }
        $note = trim((string) $note);
        if (mb_strlen($note) > 200) {
            throw ApiError::make(400, 'validation', t('api.invite.noteLong'), ['note' => t('api.invite.noteLongField')]);
        }
        if (DB::table('accounts')->where('email', $addr)->whereIn('status', ['active', 'pending_guardian', 'suspended'])->exists()) {
            throw ApiError::make(409, 'invite_has_account', t('api.invite.hasAccount'));
        }
        $id = Secrets::uuid();
        DB::transaction(function () use ($id, $addr, $note, $me, $role, $staffRole, $lang, $scoped, $specInputs) {
            $specs = RoleCatalog::resolveTags($specInputs, $me);
            // Aynı adrese açık davet varsa yenisi onun yerine geçer (süre baştan başlar).
            self::active()->where('email', $addr)->update(['revoked_at' => Clock::db()]);
            DB::table('registration_invites')->insert(['id' => $id, 'email' => $addr, 'note' => $note === '' ? null : $note,
                'invited_by' => $me, 'created_at' => Clock::db(), 'expires_at' => Clock::db(Clock::now()->modify('+'.self::days().' days')),
                'role' => $staffRole, 'role_language_code' => $lang, 'role_season_scoped' => $scoped,
                'role_specialties' => $specs ? json_encode($specs, JSON_UNESCAPED_UNICODE) : null]);
            AdminBase::audit($me, $role, 'invite.create', 'registration_invite', $id, ['new' => ['email' => $addr, 'role' => $staffRole, 'language' => $lang,
                'specialties' => $specs]]);
        });
        $this->mailer->send('email', $addr, t('api.mail.inviteSubject'), $staffRole
            ? t('api.mail.inviteRoleBody', ['role' => RoleCatalog::name($staffRole), 'link' => url(href('H-02')), 'days' => self::days()])
            : t('api.mail.inviteBody', ['link' => url(href('H-02')), 'days' => self::days()]));
    }

    /**
     * E-postasız hesap açma (Hocam, 2026-12-11; SMTP yokken ekip hesapları için). Açık davetten hesabı doğrudan etkin
     * açar: kayıt (H-02) ve e-posta doğrulama kodunun yerini, kişiyi tanıyan görevlinin kefaleti ve elden verilen şifre
     * belirleme bağlantısı alır. Kurallar aynen geçerlidir: rumuz denetimi, 18 yaş altına bu yol kapalı, davetteki görev
     * RolesService::grant ile (kendine görev yok, editör/hakem çakışması, görevli yarışma dışı). Görev verilemezse
     * hesap da açılmaz. Gerçek ad istenmez; kişi isterse profilinden ekler (şifreli saklanır). Onaylar ilk girişte alınır.
     *
     * @return array{penName:string, link:string, expiresAt:\DateTimeImmutable}
     */
    public function openDirect(string $me, mixed $inviteId, mixed $penName, mixed $birthDate): array
    {
        $role = $this->base->need($me, 'ustad', 'coordinator')['role'];
        $id = AdminBase::uuid((string) $inviteId);
        $pen = trim((string) $penName);
        $birth = trim((string) $birthDate);
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $birth);
        if (! $d || $d->format('Y-m-d') !== $birth || ReaderBase::age($birth) > 120) {
            throw ApiError::make(400, 'validation', t('api.invite.birthInvalid'), ['birthDate' => t('api.invite.birthInvalidField')]);
        }
        if (ReaderBase::age($birth) < AuthRules::ADULT_AGE) {
            throw ApiError::make(409, 'minor_account', t('api.invite.directMinor'), ['birthDate' => t('api.invite.directMinorField')]);
        }
        $chk = app(ProfileService::class)->checkPenName($pen, null);
        if (! $chk['available']) {
            throw ApiError::make(400, 'validation', t('api.boot.pen_'.$chk['reason'], ['min' => ProfileService::PEN_NAME_MIN, 'max' => ProfileService::PEN_NAME_MAX]),
                ['penName' => t('api.boot.penField')]);
        }
        $region = DB::table('regions')->where('code', DB::table('accounts')->where('id', $me)->value('region_code'))->first()
            ?? DB::table('regions')->orderBy('code')->first();

        return DB::transaction(function () use ($me, $role, $id, $pen, $birth, $region) {
            $inv = self::active()->where('id', $id)->lockForUpdate()->first();
            if (! $inv) {
                throw ApiError::make(409, 'invite_closed', t('api.invite.closed'));
            }
            $existing = DB::table('accounts')->where('email', $inv->email)->lockForUpdate()->first(['id', 'status']);
            // Doğrulanmamış yarım kayıt (kişisel veri yok) yeniden kullanılır; başka her durumda hesap zaten vardır.
            if ($existing && $existing->status !== 'pending_verification') {
                throw ApiError::make(409, 'invite_has_account', t('api.invite.hasAccount'));
            }
            $values = ['status' => 'active', 'birth_date' => $birth, 'password_hash' => null, 'region_code' => $region->code,
                'ui_language' => $region->default_language, 'timezone' => $region->default_timezone];
            $accountId = $existing->id ?? Secrets::uuid();
            if ($existing) {
                DB::table('accounts')->where('id', $accountId)->update($values);
            } else {
                DB::table('accounts')->insert(['id' => $accountId, 'email' => $inv->email, ...$values, 'created_at' => Clock::db()]);
            }
            DB::table('profiles')->updateOrInsert(['account_id' => $accountId], ['pen_name' => $pen,
                'content_languages' => json_encode([$inv->role_language_code ?: $region->default_language]), 'updated_at' => Clock::db()]);
            DB::table('registration_invites')->where('id', $inv->id)->update(['used_at' => Clock::db(), 'used_by' => $accountId]);
            if ($inv->role) {
                // Görev, işlemi yapan görevlinin adına ve bütün kurallarıyla; engel olursa hata yukarı çıkar, hiçbir şey yazılmaz.
                app(RolesService::class)->grant($me, ['penName' => $pen, 'role' => $inv->role, 'languageCode' => $inv->role_language_code,
                    'seasonScoped' => (bool) $inv->role_season_scoped, 'specialties' => AdminBase::json($inv->role_specialties), 'validUntil' => null, 'moveWorksOutOfContest' => false]);
                DB::table('registration_invites')->where('id', $inv->id)->update(['role_granted_at' => Clock::db()]);
            }
            $link = app(AuthService::class)->issueHandoverLink($accountId);
            AdminBase::audit($me, $role, 'invite.open_direct', 'account', $accountId, ['new' => ['invite' => $inv->id, 'email' => $inv->email,
                'penName' => $pen, 'role' => $inv->role, 'language' => $inv->role_language_code],
                'reason' => 'E-postasız hesap açma; şifre bağlantısı elden verilir']);

            return ['penName' => $pen, ...$link];
        });
    }

    /** E-postasız açılmış ve sahibi henüz şifre belirlememiş hesaba yeni elden bağlantı (öncekiler kapanır). */
    public function passwordLink(string $me, mixed $inviteId): array
    {
        $role = $this->base->need($me, 'ustad', 'coordinator')['role'];
        $id = AdminBase::uuid((string) $inviteId);
        $acc = DB::table('registration_invites as i')->join('accounts as a', 'a.id', '=', 'i.used_by')->join('profiles as p', 'p.account_id', '=', 'a.id')
            ->where('i.id', $id)->where('a.status', 'active')->whereNull('a.password_hash')->first(['a.id', 'p.pen_name']);
        if (! $acc) {
            throw ApiError::make(409, 'password_set', t('api.invite.passwordSet'));
        }
        // Süperadmin hesabının şifre bağlantısını yalnızca süperadmin üretir (K-22): yoksa hesap ele geçirilebilirdi.
        if ($role !== 'superadmin' && AdminBase::isSuperadmin($acc->id)) {
            throw ApiError::make(403, 'forbidden', t('api.roles.superadminOnly'));
        }
        $link = app(AuthService::class)->issueHandoverLink($acc->id);
        AdminBase::audit($me, $role, 'invite.password_link', 'account', $acc->id, ['reason' => 'Elden şifre bağlantısı yenilendi']);

        return ['penName' => $acc->pen_name, ...$link];
    }

    public function revoke(string $me, mixed $id): void
    {
        $role = $this->base->need($me, 'ustad', 'coordinator')['role'];
        $id = AdminBase::uuid((string) $id);
        $done = self::active()->where('id', $id)->update(['revoked_at' => Clock::db()]);
        if (! $done) {
            throw ApiError::make(409, 'invite_closed', t('api.invite.closed'));
        }
        AdminBase::audit($me, $role, 'invite.revoke', 'registration_invite', $id);
    }
}
