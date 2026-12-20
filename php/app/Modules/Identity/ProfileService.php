<?php

namespace App\Modules\Identity;

use App\Modules\Admin\InviteService;
use App\Support\ApiError;
use App\Support\Clock;
use App\Support\FieldCrypto;
use App\Support\Secrets;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** Profil (H-08), sözleşme onayı (H-09), hesap ayarları (H-12), bildirim ayarları (H-13). profile.service.ts. */
class ProfileService
{
    public const PEN_NAME_MIN = 3;

    public const PEN_NAME_MAX = 24;

    public const PASSWORD_MIN = 10;

    public const NOTIFICATION_KINDS = ['new_part', 'decision', 'changes_requested', 'appeal_result', 'list_entry',
        'comment_reply', 'report_result', 'guardian_request', 'announcement', 'result', 'judging', 'workshop',
        'application', 'anthology', 'little_pens', 'shift', 'translation', 'critique', 'co_work', 'connection'];

    /** Kapatılamayan bildirimler: karar, sonuç, görev gibi kişinin bilmesi gereken haberler. */
    public const LOCKED_KINDS = ['decision', 'changes_requested', 'appeal_result', 'result', 'judging', 'application',
        'anthology', 'little_pens', 'shift', 'translation', 'co_work', 'connection'];

    public function __construct(private readonly AuthService $auth) {}

    // ------------------------------------------------------------------ rumuz
    /** @return array{available:bool, reason:?string, suggestions:list<string>} */
    public function checkPenName(string $name, ?string $accountId): array
    {
        $n = trim($name);
        $fail = fn ($reason) => ['available' => false, 'reason' => $reason, 'suggestions' => []];
        $len = mb_strlen($n);
        if ($len < self::PEN_NAME_MIN || $len > self::PEN_NAME_MAX) {
            return $fail('length');
        }
        if (! preg_match('/^[\p{L}\p{N}_]+$/u', $n)) {
            return $fail('chars');
        }
        if ($this->isBlocked($n)) {
            return $fail('blocked');
        }
        if ($this->isTaken($n, $accountId)) {
            $out = [];
            foreach (["{$n}_kalem", "{$n}27", "yaz{$n}", $n.'_'.random_int(10, 98)] as $c) {
                if (count($out) === 3) {
                    break;
                }
                if (mb_strlen($c) <= self::PEN_NAME_MAX && ! $this->isTaken($c, $accountId) && ! $this->isBlocked($c)) {
                    $out[] = $c;
                }
            }

            return ['available' => false, 'reason' => 'taken', 'suggestions' => $out];
        }

        return ['available' => true, 'reason' => null, 'suggestions' => []];
    }

    private function isTaken(string $name, ?string $accountId): bool
    {
        return DB::table('profiles')->where('pen_name', $name)
            ->when($accountId, fn ($q) => $q->where('account_id', '!=', $accountId))->exists();
    }

    private function isBlocked(string $name): bool
    {
        return DB::table('pen_name_blocklist')
            ->whereRaw('LOCATE(LOWER(word), ?) > 0', [mb_strtolower($name)])->exists();
    }

    /** Sezon içinde yarışan eseri olan ya da bu yıl rumuz değiştirmiş hesap rumuzunu değiştiremez. */
    private function penNameLock(string $accountId, ?string $changedAt): ?array
    {
        $w = DB::table('works')->join('seasons', 'seasons.id', '=', 'works.season_id')
            ->where('works.author_account_id', $accountId)->where('works.is_noncompeting', false)
            ->whereIn('works.status', ['draft', 'active', 'completed', 'incomplete'])
            ->whereNotIn('seasons.status', ['draft', 'archived'])->exists();
        if ($w) {
            return ['reason' => 'season', 'until' => null];
        }
        if ($changedAt) {
            $until = Clock::parse($changedAt)->modify('+'.AuthRules::PEN_NAME_CHANGE_INTERVAL_DAYS.' days');
            if ($until > Clock::now()) {
                return ['reason' => 'yearly', 'until' => $until->format('Y-m-d')];
            }
        }

        return null;
    }

    // ------------------------------------------------------------------ H-08 / H-12 profil
    /** @param array{penName:string, contentLanguages:list<string>, interestGenres:list<string>, showRealName:bool, realName:?string} $b */
    public function saveProfile(string $accountId, array $b): void
    {
        $acc = DB::table('accounts')->where('id', $accountId)->first(['status', 'birth_date']);
        $isMinor = AuthService::age($acc->birth_date) < AuthRules::ADULT_AGE;
        $prof = DB::table('profiles')->where('account_id', $accountId)->first(['pen_name', 'pen_name_changed_at']);
        $name = trim($b['penName']);
        $renamed = $prof && mb_strtolower($prof->pen_name) !== mb_strtolower($name);
        if (! $prof || $prof->pen_name !== $name) {
            $chk = $this->checkPenName($name, $accountId);
            if (! $chk['available']) {
                $msg = t('api.pen.'.$chk['reason'], ['min' => self::PEN_NAME_MIN, 'max' => self::PEN_NAME_MAX]);
                throw ApiError::make($chk['reason'] === 'taken' ? 409 : 400, 'pen_name_invalid', $msg,
                    ['penName' => $msg], ['suggestions' => $chk['suggestions']]);
            }
        }
        if ($renamed && $acc->status === 'active' && ($lock = $this->penNameLock($accountId, $prof->pen_name_changed_at))) {
            throw ApiError::make(403, 'pen_name_locked', $lock['reason'] === 'season'
                ? t('api.pen.lockedSeason') : t('api.pen.lockedYearly', ['date' => $lock['until']]),
                ['penName' => t('api.pen.lockedField')]);
        }
        $langs = array_values(array_unique($b['contentLanguages']));
        if ($langs && DB::table('languages')->whereIn('code', $langs)->count() !== count($langs)) {
            throw ApiError::make(400, 'validation', t('api.profile.languageUnknown'), ['contentLanguages' => t('api.profile.languageUnknownField')]);
        }
        $genres = array_values(array_unique($b['interestGenres']));
        if ($genres && DB::table('genres')->whereIn('code', $genres)->count() !== count($genres)) {
            throw ApiError::make(400, 'validation', t('api.profile.genreUnknown'), ['interestGenres' => t('api.profile.genreUnknownField')]);
        }
        // 18 yaş altında gerçek ad hiçbir yerde saklanmaz ve gösterilmez.
        $real = $isMinor ? null : (trim((string) ($b['realName'] ?? '')) ?: null);
        $values = [
            'pen_name' => $name,
            'real_name' => FieldCrypto::encryptNullable($real, $accountId),
            'show_real_name' => ! $isMinor && $b['showRealName'] && $real !== null,
            'content_languages' => json_encode($langs),
            'interest_genres' => json_encode($genres),
            'updated_at' => Clock::db(),
        ];
        if ($renamed && $acc->status === 'active') {
            $values['pen_name_changed_at'] = Clock::db();
        }
        try {
            DB::table('profiles')->upsert([['account_id' => $accountId, ...$values]], ['account_id'], array_keys($values));
        } catch (UniqueConstraintViolationException) {
            // Denetimle kayıt arasında aynı rumuzu başkası aldı.
            $msg = t('api.pen.taken');
            throw ApiError::make(409, 'pen_name_invalid', $msg, ['penName' => $msg]);
        }
    }

    // ------------------------------------------------------------------ H-09 sözleşme
    public function pendingConsents(string $accountId): array
    {
        $a = DB::table('accounts')->where('id', $accountId)->first(['status', 'birth_date']);
        $isUpdate = in_array($a->status, ['active', 'suspended'], true);

        return [
            'documents' => Legal::pending($accountId),
            'isUpdate' => $isUpdate,
            'needsGuardian' => $isUpdate && AuthService::age($a->birth_date) < AuthRules::ADULT_AGE,
        ];
    }

    /** Onay hatası, bekleyen belge sayısına göre ("iki kutu" yalnızca iki belge varken). */
    public static function consentError(int $count): string
    {
        return t($count > 1 ? 'account.errors.consentBoth' : 'account.errors.consentOne');
    }

    /** @param list<string> $documentIds */
    public function consent(string $accountId, array $documentIds, bool $announcements): string
    {
        $pending = $this->pendingConsents($accountId);
        if ($pending['needsGuardian']) {
            throw ApiError::make(403, 'guardian_needed', t('api.consent.guardianNeeded'));
        }
        $status = DB::table('accounts')->where('id', $accountId)->value('status');
        if ($status === 'pending_verification') {
            if (! DB::table('profiles')->where('account_id', $accountId)->exists()) {
                throw ApiError::make(409, 'profile_missing', t('api.consent.profileMissing'));
            }
        } elseif (in_array($status, ['pending_guardian', 'closed'], true)) {
            throw ApiError::make(409, 'conflict', t('api.consent.notReady'));
        }
        $ids = array_column($pending['documents'], 'id');
        $wanted = array_values(array_intersect($documentIds, $ids));
        if (count(array_unique($wanted)) !== count($ids)) {
            throw ApiError::make(400, 'validation', self::consentError(count($ids)), ['documentIds' => t('api.consent.bothField')]);
        }
        DB::transaction(function () use ($accountId, $wanted, $announcements, $status) {
            foreach (array_unique($wanted) as $id) {
                DB::table('consents')->insert(['id' => Secrets::uuid(), 'account_id' => $accountId, 'document_id' => $id, 'granted_at' => Clock::db()]);
            }
            if ($announcements) {
                DB::table('notification_preferences')->upsert([['account_id' => $accountId, 'kind' => 'announcement', 'email' => true]],
                    ['account_id', 'kind'], ['email']);
            }
            if ($status === 'pending_verification') {
                DB::table('accounts')->where('id', $accountId)->where('status', 'pending_verification')->update(['status' => 'active']);
            }
        });
        // Görevli davetle gelen hesap etkinleşti: davetteki görev şimdi verilir (göç 0008).
        if ($status === 'pending_verification') {
            InviteService::grantPendingRole($accountId);
        }

        return $this->auth->nextStep($accountId);
    }

    // ------------------------------------------------------------------ H-12 ayarlar
    public function settings(string $accountId, ?string $sessionId): array
    {
        $a = DB::table('accounts')->where('id', $accountId)->first();
        $p = DB::table('profiles')->where('account_id', $accountId)->first();
        $isMinor = AuthService::age($a->birth_date) < AuthRules::ADULT_AGE;
        $lang = $a->ui_language;
        $crafts = DB::table('account_crafts')->join('crafts', 'crafts.code', '=', 'account_crafts.craft_code')
            ->where('account_id', $accountId)->get(['crafts.name_i18n', 'crafts.rank_titles_i18n', 'account_crafts.rank']);
        $guardians = DB::table('guardian_links')->where('child_account_id', $accountId)->where('status', 'approved')->pluck('guardian_contact');
        $children = DB::table('guardian_links')->join('profiles', 'profiles.account_id', '=', 'guardian_links.child_account_id')
            ->where('guardian_account_id', $accountId)->where('guardian_links.status', 'approved')->pluck('profiles.pen_name');
        $sessions = DB::table('sessions')->where('account_id', $accountId)->whereNull('revoked_at')
            ->where('expires_at', '>', Clock::db())->orderByDesc('last_seen_at')->get(['id', 'user_agent', 'last_seen_at']);

        return [
            'status' => $a->status,
            'hasProfile' => (bool) $p,
            'isMinor' => $isMinor,
            'penName' => $p?->pen_name,
            'realName' => $isMinor ? null : FieldCrypto::decryptNullable($p?->real_name, $accountId),
            'showRealName' => ! $isMinor && (bool) $p?->show_real_name,
            'email' => $a->email ? IdentityUtil::maskTarget('email', $a->email) : null,
            'phone' => $a->phone ? IdentityUtil::maskTarget('phone', $a->phone) : null,
            'birthDate' => substr($a->birth_date, 0, 10),
            'regionCode' => trim($a->region_code),
            'uiLanguage' => $a->ui_language,
            'timezone' => $a->timezone,
            'contentLanguages' => $p ? json_decode($p->content_languages, true) : [],
            'interestGenres' => $p ? json_decode($p->interest_genres, true) : [],
            'penNameLock' => $p && $a->status === 'active' ? $this->penNameLock($accountId, $p->pen_name_changed_at) : null,
            'crafts' => $crafts->map(fn ($c) => [
                'name' => json_decode($c->name_i18n, true)[$lang] ?? '',
                'rank' => (json_decode($c->rank_titles_i18n, true)[$lang] ?? [])[$c->rank] ?? $c->rank,
            ])->all(),
            'linked' => [
                ...$guardians->map(fn ($g) => ['relation' => 'guardian',
                    'label' => IdentityUtil::maskTarget(str_contains($g, '@') ? 'email' : 'phone', $g)])->all(),
                ...$children->map(fn ($c) => ['relation' => 'child', 'label' => $c])->all(),
            ],
            'sessions' => $sessions->map(fn ($s) => [
                'id' => $s->id, 'label' => IdentityUtil::deviceLabel($s->user_agent),
                'lastSeenAt' => $s->last_seen_at, 'current' => $s->id === $sessionId,
            ])->all(),
            'passwordChangedAt' => $a->password_changed_at,
        ];
    }

    /** @param array{uiLanguage?:?string, regionCode?:?string, timezone?:?string} $patch */
    public function patchAccount(string $accountId, array $patch): void
    {
        $set = [];
        if (! empty($patch['uiLanguage'])) {
            $l = DB::table('languages')->where('code', $patch['uiLanguage'])->where('ui_enabled', true)->value('code');
            if (! $l) {
                throw ApiError::make(400, 'validation', t('api.profile.uiLanguageClosed'), ['uiLanguage' => t('api.profile.uiLanguageClosedField')]);
            }
            $set['ui_language'] = $l;
        }
        if (! empty($patch['timezone'])) {
            if (! in_array($patch['timezone'], \DateTimeZone::listIdentifiers(), true)) {
                throw ApiError::make(400, 'validation', t('api.profile.timezoneUnknown'), ['timezone' => t('api.profile.timezoneUnknownField')]);
            }
            $set['timezone'] = $patch['timezone'];
        }
        if (! empty($patch['regionCode'])) {
            $r = DB::table('regions')->where('code', strtoupper($patch['regionCode']))->first();
            $birth = DB::table('accounts')->where('id', $accountId)->value('birth_date');
            if (! $r || ! $r->is_open || AuthService::age($birth) < ($r->open_min_age ?? $r->min_account_age)) {
                throw ApiError::make(400, 'validation', t('api.profile.regionClosed'), ['regionCode' => t('api.profile.regionClosedField')]);
            }
            $set['region_code'] = $r->code;
        }
        if ($set) {
            DB::table('accounts')->where('id', $accountId)->update($set);
        }
    }

    /** Geçerli şifreyi doğrular; tahmin denemesi girişteki bekleme kuralına düşer. */
    private function assertPassword(string $accountId, string $password, string $field): void
    {
        $hash = DB::table('accounts')->where('id', $accountId)->value('password_hash');
        $attempt = $this->auth->beginAttempt(Secrets::sha256("password:{$accountId}"));
        if (! Secrets::verifyPassword($password, $hash)) {
            throw ApiError::make(400, 'bad_credentials', t('api.profile.passwordWrong'), [$field => t('api.profile.passwordWrongField')]);
        }
        $this->auth->settleAttempt($attempt);
    }

    public function changePassword(string $accountId, ?string $sessionId, string $current, string $next): void
    {
        $this->assertPassword($accountId, $current, 'current');
        $hash = Secrets::hashPassword($next);
        DB::transaction(function () use ($accountId, $sessionId, $hash) {
            DB::table('accounts')->where('id', $accountId)->update(['password_hash' => $hash, 'password_changed_at' => Clock::db()]);
            DB::table('sessions')->where('account_id', $accountId)->whereNull('revoked_at')
                ->when($sessionId, fn ($q) => $q->where('id', '!=', $sessionId))->update(['revoked_at' => Clock::db()]);
        });
    }

    public function changeContact(string $accountId, string $channel, string $address, string $password): array
    {
        $this->assertPassword($accountId, $password, 'password');
        $region = trim(DB::table('accounts')->where('id', $accountId)->value('region_code'));
        $target = $channel === 'email' ? IdentityUtil::normalizeEmail($address) : IdentityUtil::normalizePhone($address, $region);
        if (! $target || ($channel === 'email' && ! IdentityUtil::isEmail($target))) {
            throw ApiError::make(400, 'validation', t('api.auth.addressInvalid'), ['address' => t('api.profile.addressInvalidField')]);
        }

        return $this->auth->startContactChange($accountId, $channel, $target);
    }

    public function revokeSession(string $accountId, string $id): void
    {
        DB::table('sessions')->where('id', $id)->where('account_id', $accountId)->update(['revoked_at' => Clock::db()]);
    }

    // ------------------------------------------------------------------ H-13 bildirim ayarları
    public function notificationSettings(string $accountId): array
    {
        $prefs = DB::table('notification_preferences')->where('account_id', $accountId)->get()->keyBy('kind');
        $set = DB::table('notification_settings')->where('account_id', $accountId)->first();
        $isMinor = AuthService::age(DB::table('accounts')->where('id', $accountId)->value('birth_date')) < AuthRules::ADULT_AGE;
        $hhmm = fn ($t) => $t ? substr((string) $t, 0, 5) : null;

        return [
            'kinds' => array_map(function ($kind) use ($prefs) {
                $p = $prefs[$kind] ?? null;
                $locked = in_array($kind, self::LOCKED_KINDS, true);

                return ['kind' => $kind, 'inApp' => $locked || ($p ? (bool) $p->in_app : true),
                    'push' => $p ? (bool) $p->push : true, 'email' => $p ? (bool) $p->email : false, 'locked' => $locked];
            }, self::NOTIFICATION_KINDS),
            // Çocuk hesabında sessiz saatler dolu gelir (kayıtlı değer yoksa varsayılan).
            'quietFrom' => $set ? $hhmm($set->quiet_from) : ($isMinor ? AuthRules::CHILD_QUIET_FROM : null),
            'quietTo' => $set ? $hhmm($set->quiet_to) : ($isMinor ? AuthRules::CHILD_QUIET_TO : null),
            'dailyPushLimit' => $set?->daily_push_limit,
            'quietLockedByGuardian' => DB::table('guardian_links')->where('child_account_id', $accountId)->where('status', 'approved')->exists(),
        ];
    }

    /** @param array<string, array{inApp:bool, push:bool, email:bool}> $kinds */
    public function saveNotificationSettings(string $accountId, array $kinds, ?string $quietFrom, ?string $quietTo, ?int $dailyPushLimit): void
    {
        $time = '/^([01]\d|2[0-3]):[0-5]\d$/';
        foreach (['quietFrom' => $quietFrom, 'quietTo' => $quietTo] as $f => $v) {
            if ($v !== null && ! preg_match($time, $v)) {
                throw ApiError::make(400, 'validation', t('api.notify.timeInvalid'), [$f => t('api.notify.timeInvalidField')]);
            }
        }
        if ($dailyPushLimit !== null && ($dailyPushLimit < 0 || $dailyPushLimit > 50)) {
            throw ApiError::make(400, 'validation', t('api.notify.limitInvalid'), ['limit' => t('api.notify.limitInvalidField')]);
        }
        DB::transaction(function () use ($accountId, $kinds, $quietFrom, $quietTo, $dailyPushLimit) {
            foreach ($kinds as $kind => $k) {
                if (! in_array($kind, self::NOTIFICATION_KINDS, true)) {
                    continue;
                }
                $locked = in_array($kind, self::LOCKED_KINDS, true);
                DB::table('notification_preferences')->upsert([[
                    'account_id' => $accountId, 'kind' => $kind, 'in_app' => $locked || $k['inApp'], 'push' => $k['push'], 'email' => $k['email'],
                ]], ['account_id', 'kind'], ['in_app', 'push', 'email']);
            }
            // Velisi olan çocukta sessiz saatleri veli belirler (V-02); çocuğun kaydı onları değiştirmez.
            $guarded = DB::table('guardian_links')->where('child_account_id', $accountId)->where('status', 'approved')->exists();
            $v = $guarded ? ['daily_push_limit' => $dailyPushLimit]
                : ['quiet_from' => $quietFrom, 'quiet_to' => $quietTo, 'daily_push_limit' => $dailyPushLimit];
            DB::table('notification_settings')->upsert([['account_id' => $accountId, ...$v]], ['account_id'], array_keys($v));
        });
    }
}
