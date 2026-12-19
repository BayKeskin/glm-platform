<?php

namespace App\Modules\Identity;

use App\Mail\Mailer;
use App\Mail\MailLog;
use App\Modules\Admin\InviteService;
use App\Modules\Reader\ReaderBase;
use App\Support\ApiError;
use App\Support\Clock;
use App\Support\DefaultLanguage;
use App\Support\Secrets;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Kayıt, doğrulama kodu, giriş ve şifre sıfırlama (auth.service.ts karşılığı).
 * Hesabın varlığı hiçbir yanıttan (içerik ya da süre) anlaşılmaz.
 */
class AuthService
{
    public function __construct(private readonly Mailer $mailer) {}

    // ------------------------------------------------------------------ H-01
    public function regions(): array
    {
        $lang = DefaultLanguage::code();
        $regions = DB::table('regions')->orderBy('code')->get();
        $languages = DB::table('languages')->where('ui_enabled', true)->get(['code', 'name_native']);
        $theme = DB::table('themes')->where('language_code', $lang)->whereNotNull('approved_at')
            ->orderByDesc('approved_at')->value('title');

        return [
            'regions' => $regions->map(fn ($r) => [
                'code' => trim($r->code),
                'name' => json_decode($r->name_i18n, true)[$lang] ?? $r->code,
                'isOpen' => (bool) $r->is_open,
                'defaultLanguage' => $r->default_language,
                'channels' => array_values(array_intersect(json_decode($r->verification_channels, true) ?: [], ['email', 'phone'])),
            ])->all(),
            'languages' => $languages->map(fn ($l) => ['code' => $l->code, 'name' => $l->name_native])->all(),
            'themeTitle' => $theme,
        ];
    }

    public function waitlist(string $regionCode, string $email): void
    {
        DB::table('region_waitlist')->insertOrIgnore([
            'region_code' => strtoupper($regionCode), 'email' => IdentityUtil::normalizeEmail($email),
        ]);
    }

    // ------------------------------------------------------------------ H-02
    /**
     * @param  array{regionCode:string, birthDate:string, channel:string, address:string, password:string, uiLanguage:string}  $b
     * @return array{next:string, challengeId?:string, maskedTarget?:string, expiresAt?:string, resendAt?:string}
     */
    public function register(array $b): array
    {
        $region = DB::table('regions')->where('code', strtoupper($b['regionCode']))->first();
        if (! $region || ! $region->is_open) {
            return ['next' => 'region_closed'];
        }
        $birth = \DateTimeImmutable::createFromFormat('!Y-m-d', $b['birthDate']);
        $age = $birth && $birth->format('Y-m-d') === $b['birthDate'] ? self::age($b['birthDate']) : -1;
        if ($age < 0 || $age > 120) {
            throw ApiError::make(400, 'validation', t('api.auth.birthInvalid'), ['birthDate' => t('api.auth.birthInvalidField')]);
        }
        // Doğum tarihi bu noktadan sonra yalnızca hesap açılırsa saklanır.
        if ($age < ($region->open_min_age ?? $region->min_account_age)) {
            return ['next' => 'age_block'];
        }
        $channels = json_decode($region->verification_channels, true) ?: [];
        if (! in_array($b['channel'], $channels, true)) {
            throw ApiError::make(400, 'validation', t('api.auth.channelClosed'), ['address' => t('api.auth.channelClosedField')]);
        }
        $address = $b['channel'] === 'email' ? IdentityUtil::normalizeEmail($b['address'])
            : IdentityUtil::normalizePhone($b['address'], $region->code);
        if (! $address || ($b['channel'] === 'email' && ! IdentityUtil::isEmail($address))) {
            throw ApiError::make(400, 'validation', t('api.auth.addressInvalid'),
                ['address' => t($b['channel'] === 'email' ? 'api.auth.emailInvalidField' : 'api.auth.phoneInvalidField')]);
        }
        // İlk açılış yalnızca ekibe (P9): davet kipinde kayıt yalnızca açık daveti olan e-posta adresiyle başlar.
        if (InviteService::inviteOnly() && ($b['channel'] !== 'email' || ! InviteService::allows($address))) {
            throw ApiError::make(403, 'invite_only', t('api.auth.inviteOnly'), ['address' => t('api.auth.inviteOnlyField')]);
        }
        $uiLanguage = DB::table('languages')->where('code', $b['uiLanguage'])->where('ui_enabled', true)->value('code')
            ?? $region->default_language;

        $column = $b['channel'] === 'email' ? 'email' : 'phone';
        $existing = DB::table('accounts')->where($column, $address)->first(['id', 'status']);
        $accountId = null;
        // Her dalda bir parola özeti hesaplanır; yanıt süresinden adresin kayıtlı olduğu anlaşılmasın.
        $hash = Secrets::hashPassword($b['password']);
        $values = ['birth_date' => $b['birthDate'], 'password_hash' => $hash, 'region_code' => $region->code,
            'ui_language' => $uiLanguage, 'timezone' => $region->default_timezone];
        if ($existing) {
            if ($existing->status === 'pending_verification' && ! $this->hasVerified($existing->id)) {
                // Doğrulanmamış kayıt yeni bilgilerle yeniden başlar (kayıtta kişisel veri yoktur).
                DB::table('accounts')->where('id', $existing->id)->update($values);
                $accountId = $existing->id;
            }
        } else {
            try {
                $accountId = Secrets::uuid();
                DB::table('accounts')->insert(['id' => $accountId, $column => $address, ...$values]);
            } catch (UniqueConstraintViolationException) {
                $accountId = null; // eşzamanlı kayıt: var sayılır
            }
        }

        if ($accountId) {
            return ['next' => 'verify', ...self::pick($this->issueChallenge($accountId, $b['channel'], $address, 'register'))];
        }
        // Adres başka bir hesapta: varlık açık edilmez. Doğru kodu hiç gönderilmemiş bir doğrulama kaydı döner;
        // adrese "giriş yapın" iletisi gider.
        $owner = $existing ?? $this->accountByAddress($b['channel'], $address);
        $c = $this->issueChallenge($owner?->id, $b['channel'], $address, 'register', send: false);
        $this->mailer->send($b['channel'], $address, t('api.mail.existsSubject'),
            t('api.mail.existsBody', ['login' => url(href('H-10')), 'reset' => url(href('H-11'))]));

        return ['next' => 'verify', ...self::pick($c)];
    }

    private function accountByAddress(string $channel, string $address): ?object
    {
        return DB::table('accounts')->where($channel === 'email' ? 'email' : 'phone', $address)->first(['id']);
    }

    private function hasVerified(string $accountId): bool
    {
        return DB::table('account_verifications')->where('account_id', $accountId)->where('purpose', 'register')
            ->whereNotNull('verified_at')->exists();
    }

    // ------------------------------------------------------------------ doğrulama kodu
    /**
     * Kod üretir ve gönderir. send:false (ya da hesap yok) iken kayıt gerçekten oluşur ama doğru kod kimseye
     * gitmez; dışarıdan gerçek kayıttan ayırt edilemez.
     */
    private function issueChallenge(?string $accountId, string $channel, string $target, string $purpose,
        bool $send = true, ?string $fingerprint = null): array
    {
        $this->assertChallengeBudget($target, $purpose);
        $id = Secrets::uuid();
        $code = Secrets::newCode();
        $send = $send && $accountId !== null;
        $now = Clock::now();
        if ($accountId) {
            DB::table('account_verifications')->where('account_id', $accountId)->where('purpose', $purpose)
                ->whereNull('verified_at')->where('expires_at', '>', Clock::db($now))
                ->update(['expires_at' => Clock::db($now)]);
            DB::table('account_verifications')->insert([
                'id' => $id, 'account_id' => $accountId, 'channel' => $channel, 'target' => $target,
                'purpose' => $purpose, 'device_fingerprint' => $fingerprint,
                'code_hash' => Secrets::sha256($id.':'.($send ? $code : Secrets::uuid())),
                'expires_at' => Clock::db($now->modify('+'.AuthRules::CODE_TTL.' seconds')),
                'created_at' => Clock::db($now),
            ]);
        }
        if ($send) {
            $this->mailer->send($channel, $target, t('api.mail.codeSubject', ['code' => $code]),
                t('api.mail.codeBody', ['code' => $code, 'minutes' => intdiv(AuthRules::CODE_TTL, 60)]));
        }

        return [
            'challengeId' => $id,
            'maskedTarget' => IdentityUtil::maskTarget($channel, $target),
            'expiresAt' => self::iso($now->modify('+'.AuthRules::CODE_TTL.' seconds')),
            'resendAt' => self::iso($now->modify('+'.AuthRules::RESEND_WAIT.' seconds')),
            'attemptsLeft' => AuthRules::CODE_MAX_ATTEMPTS,
        ];
    }

    /** Aynı adrese aynı amaçla saatte sınırlı kod; sahte kayıt da satır yazdığından sınır varlık açık etmez. */
    private function assertChallengeBudget(string $target, string $purpose): void
    {
        $n = DB::table('account_verifications')->where('target', $target)->where('purpose', $purpose)
            ->where('created_at', '>', Clock::db(Clock::now()->modify('-'.AuthRules::CHALLENGE_WINDOW.' seconds')))->count();
        if ($n >= AuthRules::CHALLENGE_MAX_PER_WINDOW) {
            throw ApiError::make(429, 'throttled', t('api.auth.tooManyCodes'));
        }
    }

    /** İletişim adresi değişikliği: yeni adrese kod gider. Adres başkasındaysa kod gitmez ama yanıt aynıdır. */
    public function startContactChange(string $accountId, string $channel, string $target): array
    {
        return $this->issueChallenge($accountId, $channel, $target, 'contact_change', send: ! $this->accountByAddress($channel, $target));
    }

    private function openChallenge(string $id): object
    {
        $v = Secrets::isUuid($id) ? DB::table('account_verifications')->where('id', $id)->whereNull('verified_at')->first() : null;
        if (! $v) {
            throw ApiError::make(404, 'not_found', t('api.auth.challengeMissing'));
        }

        return $v;
    }

    public function challengeInfo(string $id): array
    {
        $v = $this->openChallenge($id);

        return [
            'challengeId' => $v->id,
            'maskedTarget' => IdentityUtil::maskTarget($v->channel, $v->target),
            'expiresAt' => self::iso(Clock::parse($v->expires_at)),
            'resendAt' => self::iso(Clock::parse($v->created_at)->modify('+'.AuthRules::RESEND_WAIT.' seconds')),
            'attemptsLeft' => max(0, AuthRules::CODE_MAX_ATTEMPTS - (int) $v->attempts),
            'purpose' => $v->purpose,
        ];
    }

    public function resend(string $id): array
    {
        $v = $this->openChallenge($id);
        $wait = Clock::parse($v->created_at)->getTimestamp() + AuthRules::RESEND_WAIT - Clock::now()->getTimestamp();
        if ($wait > 0) {
            throw ApiError::make(429, 'throttled', t('api.auth.resendWait', ['seconds' => $wait]));
        }
        // Sahte doğrulama kaydı yeniden gönderimde de gerçek koda dönüşmez.
        $decoy = match ($v->purpose) {
            'register' => $this->hasVerified($v->account_id),
            'contact_change' => (bool) $this->accountByAddress($v->channel, $v->target),
            default => false,
        };

        return $this->issueChallenge($v->account_id, $v->channel, $v->target, $v->purpose, ! $decoy, $v->device_fingerprint);
    }

    /**
     * @return array{accountId:?string, deviceId:?string, next:string} accountId doluysa çağıran oturum açar.
     */
    public function verify(string $challengeId, string $code, ?string $sessionAccountId, string $deviceKey): array
    {
        $v = Secrets::isUuid($challengeId) ? DB::table('account_verifications')->where('id', $challengeId)->whereNull('verified_at')->first() : null;
        $wrong = fn () => ApiError::make(400, 'code_wrong', t('api.auth.codeInvalid'), ['code' => t('api.auth.codeInvalidField')]);
        if (! $v) {
            throw $wrong();
        }
        if (Clock::parse($v->expires_at) < Clock::now()) {
            throw ApiError::make(400, 'code_expired', t('api.auth.codeExpired'), ['code' => t('api.auth.codeExpiredField')]);
        }
        // İletişim adresi değişikliği oturumdaki hesaba aittir; başka biri denemeyi harcayamaz.
        if ($v->purpose === 'contact_change' && $sessionAccountId !== $v->account_id) {
            throw ApiError::forbidden(t('api.auth.loginRequired'));
        }
        $locked = fn () => ApiError::make(400, 'code_locked', t('api.auth.codeLocked'), ['code' => t('api.auth.codeLockedField')]);
        // Deneme hakkı karşılaştırmadan önce ve tek deyimde düşülür: eşzamanlı isteklerle beş hak aşılamaz.
        $tried = DB::table('account_verifications')->where('id', $v->id)->whereNull('verified_at')
            ->where('attempts', '<', AuthRules::CODE_MAX_ATTEMPTS)->increment('attempts');
        if (! $tried) {
            throw $locked();
        }
        if (! hash_equals($v->code_hash, Secrets::sha256($v->id.':'.$code))) {
            $left = AuthRules::CODE_MAX_ATTEMPTS - (int) DB::table('account_verifications')->where('id', $v->id)->value('attempts');
            if ($left <= 0) {
                throw $locked();
            }
            throw ApiError::make(400, 'code_wrong', t('api.auth.codeWrong', ['left' => $left]), ['code' => t('api.auth.codeWrongField')]);
        }
        // Kod tek kullanımlık: eşzamanlı iki doğru istekten yalnızca biri geçer.
        if (! DB::table('account_verifications')->where('id', $v->id)->whereNull('verified_at')->update(['verified_at' => Clock::db()])) {
            throw $wrong();
        }

        if ($v->purpose === 'contact_change') {
            $col = $v->channel === 'email' ? 'email' : 'phone';
            $old = DB::table('accounts')->where('id', $v->account_id)->value($col);
            try {
                DB::table('accounts')->where('id', $v->account_id)->update([$col => $v->target]);
            } catch (UniqueConstraintViolationException) {
                throw ApiError::make(409, 'conflict', t('api.auth.addressTaken'));
            }
            if ($old) {
                $this->mailer->send($v->channel, $old, t('api.mail.contactChangedSubject'), t('api.mail.contactChangedBody'));
            }

            return ['accountId' => null, 'deviceId' => null, 'next' => 'home'];
        }

        $acc = DB::table('accounts')->join('regions', 'regions.code', '=', 'accounts.region_code')
            ->where('accounts.id', $v->account_id)
            ->first(['accounts.id', 'accounts.status', 'accounts.birth_date', 'regions.guardian_until_age']);
        // Yaşa göre dal: veli onayı gereken hesap doğrulamadan sonra veli adımına geçer.
        if ($v->purpose === 'register' && $acc->status === 'pending_verification'
            && self::age($acc->birth_date) < (int) $acc->guardian_until_age) {
            DB::table('accounts')->where('id', $acc->id)->update(['status' => 'pending_guardian']);
        }
        if ($v->purpose === 'register') {
            InviteService::markUsed($acc->id);
        }
        $deviceId = $this->touchDevice($acc->id, $deviceKey, $v->device_fingerprint);

        return ['accountId' => $acc->id, 'deviceId' => $deviceId, 'next' => $this->nextStep($acc->id)];
    }

    // ------------------------------------------------------------------ cihaz, sonraki adım
    public function touchDevice(string $accountId, string $deviceKey, ?string $fingerprint = null): string
    {
        $fp = $fingerprint ?? Secrets::sha256($deviceKey);
        $id = DB::table('devices')->where('account_id', $accountId)->where('fingerprint_hash', $fp)->value('id');
        if ($id) {
            DB::table('devices')->where('id', $id)->update(['last_seen_at' => Clock::db()]);

            return $id;
        }
        $id = Secrets::uuid();
        DB::table('devices')->insertOrIgnore(['id' => $id, 'account_id' => $accountId, 'fingerprint_hash' => $fp, 'platform' => 'web']);

        return DB::table('devices')->where('account_id', $accountId)->where('fingerprint_hash', $fp)->value('id');
    }

    /** Hesabın şu an gitmesi gereken adım (kayıt akışı, sözleşme güncellemesi, askı). */
    public function nextStep(string $accountId): string
    {
        $status = DB::table('accounts')->where('id', $accountId)->value('status');
        $hasProfile = fn () => DB::table('profiles')->where('account_id', $accountId)->exists();
        if ($status === 'suspended') {
            return 'suspended';
        }
        if ($status === 'pending_guardian') {
            // Rumuz önce kurulur: veli onay sayfası (H-07) çocuğun rumuzunu gösterir.
            if (! $hasProfile()) {
                return 'profile';
            }

            return DB::table('guardian_links')->where('child_account_id', $accountId)->where('status', 'pending')->exists()
                ? 'guardian_waiting' : 'guardian';
        }
        if ($status === 'pending_verification') {
            return $hasProfile() ? 'terms' : 'profile';
        }

        return Legal::pending($accountId) ? 'terms' : 'home';
    }

    // ------------------------------------------------------------------ H-10
    /**
     * @return array{result:'ok', accountId:string, deviceId:string, next:string}|array{result:'code', reason:string, challengeId:string, maskedTarget:string, expiresAt:string}
     */
    public function login(string $identifier, string $password, string $deviceKey): array
    {
        $id = trim($identifier);
        $isEmail = str_contains($id, '@');
        $phone = $isEmail ? null : IdentityUtil::normalizePhone($id, 'TR');
        // Bekleme anahtarı normalleştirilmiş adresten: "0555…", "+90555…" aynı sayaca düşer.
        $key = Secrets::sha256('login:'.($isEmail ? IdentityUtil::normalizeEmail($id) : ($phone ?? preg_replace('/\s/', '', mb_strtolower($id)))));
        $attempt = $this->beginAttempt($key);

        $acc = ($isEmail || $phone) ? DB::table('accounts')
            ->where($isEmail ? 'email' : 'phone', $isEmail ? IdentityUtil::normalizeEmail($id) : $phone)
            ->first(['id', 'status', 'password_hash', 'email', 'phone', 'two_factor_enabled']) : null;
        // Hesap yokken de aynı işi yaparak yanıt süresinden varlık sızmasın.
        $ok = Secrets::verifyPassword($password, $acc?->password_hash ?? self::dummyHash());
        if (! $acc || ! $ok || $acc->status === 'closed') {
            throw ApiError::make(401, 'bad_credentials', t('api.auth.badCredentials'));
        }
        $this->settleAttempt($attempt);
        if (Secrets::needsRehash($acc->password_hash)) {
            DB::table('accounts')->where('id', $acc->id)->update(['password_hash' => Secrets::hashPassword($password)]);
        }

        $channel = $acc->email ? 'email' : 'phone';
        $target = $acc->email ?? $acc->phone;
        $fp = Secrets::sha256($deviceKey);
        $code = function (string $reason) use ($acc, $channel, $target, $fp) {
            $c = $this->issueChallenge($acc->id, $channel, $target, $reason === 'unverified' ? 'register' : 'login', fingerprint: $fp);

            return ['result' => 'code', 'reason' => $reason, 'challengeId' => $c['challengeId'],
                'maskedTarget' => $c['maskedTarget'], 'expiresAt' => $c['expiresAt']];
        };
        if ($acc->status === 'pending_verification' && ! $this->hasVerified($acc->id)) {
            return $code('unverified');
        }
        $known = DB::table('devices')->where('account_id', $acc->id)->where('fingerprint_hash', $fp)->value('id');
        if (config('qlm.login_code', true)) {
            $staff = DB::table('staff_roles')->where('account_id', $acc->id)->whereNull('revoked_at')->exists();
            // Görevli hesaplarda ikinci adım her girişte; diğerlerinde yalnızca yeni cihazda.
            if ($staff || $acc->two_factor_enabled) {
                return $code('second_step');
            }
            if (! $known) {
                return $code('new_device');
            }
        }
        $deviceId = $known ?? $this->touchDevice($acc->id, $deviceKey, $fp);
        if ($known) {
            DB::table('devices')->where('id', $known)->update(['last_seen_at' => Clock::db()]);
        }

        return ['result' => 'ok', 'accountId' => $acc->id, 'deviceId' => $deviceId, 'next' => $this->nextStep($acc->id)];
    }

    /**
     * Parola denemesini başlatır: deneme önce başarısız olarak yazılır, sonra bekleme denetlenir. Böylece
     * eşzamanlı istekler birbirini görür. Bekleme sürüyorsa kayıt geri alınır ve 429 döner.
     * Anahtar amaca göre önekli olmalı (login:…, password:…).
     */
    public function beginAttempt(string $key): int
    {
        $mine = (int) DB::table('login_attempts')->insertGetId(['key_hash' => $key, 'succeeded' => false, 'created_at' => Clock::db()]);
        $rows = DB::table('login_attempts')->where('key_hash', $key)
            ->where('created_at', '>', Clock::db(Clock::now()->modify('-'.AuthRules::LOGIN_WINDOW.' seconds')))
            ->where('id', '!=', $mine)->orderByDesc('created_at')->orderByDesc('id')->get(['succeeded', 'created_at']);
        $fails = 0;
        foreach ($rows as $r) {
            if ($r->succeeded) {
                break;
            }
            $fails++;
        }
        if ($fails < AuthRules::LOGIN_FREE_FAILURES) {
            return $mine;
        }
        $wait = min(AuthRules::LOGIN_BASE_WAIT * 2 ** ($fails - AuthRules::LOGIN_FREE_FAILURES), AuthRules::LOGIN_MAX_WAIT);
        $left = Clock::parse($rows[0]->created_at)->getTimestamp() + $wait - Clock::now()->getTimestamp();
        if ($left <= 0) {
            return $mine;
        }
        DB::table('login_attempts')->where('id', $mine)->delete();
        throw ApiError::make(429, 'throttled', $left > 60
            ? t('api.auth.waitMinutes', ['n' => (int) ceil($left / 60)]) : t('api.auth.waitSeconds', ['n' => $left]));
    }

    public function settleAttempt(int $id): void
    {
        DB::table('login_attempts')->where('id', $id)->update(['succeeded' => true]);
    }

    // ------------------------------------------------------------------ H-11
    public function requestPasswordReset(string $identifier): void
    {
        // Ekranda her durumda aynı "gönderildi" bildirimi çıkar (adres var mı belli olmasın); neden gönderilmediği
        // yalnızca günlüğe yazılır ("Şifre sıfırlama: …", alıcı maskeli) ve /kurulum'daki posta kayıtlarında görünür.
        $id = trim($identifier);
        $isEmail = str_contains($id, '@');
        $phone = $isEmail ? null : IdentityUtil::normalizePhone($id, 'TR');
        if (! $isEmail && ! $phone) {
            Log::info('Şifre sıfırlama: tanınmayan giriş, gönderilmedi');

            return;
        }
        $acc = DB::table('accounts')->where($isEmail ? 'email' : 'phone', $isEmail ? IdentityUtil::normalizeEmail($id) : $phone)
            ->first(['id', 'email', 'phone', 'status']);
        if (! $acc || $acc->status === 'closed') {
            Log::info('Şifre sıfırlama: '.MailLog::mask($id).' '.($acc ? 'hesabı kapalı' : 'adresiyle hesap yok').', gönderilmedi');

            return;
        }
        $recent = DB::table('password_resets')->where('account_id', $acc->id)
            ->where('created_at', '>', Clock::db(Clock::now()->modify('-'.AuthRules::RESEND_WAIT.' seconds')))->exists();
        if ($recent) {
            Log::info('Şifre sıfırlama: '.MailLog::mask($id).' için '.AuthRules::RESEND_WAIT.' saniye içinde ikinci istek, gönderilmedi');

            return;
        }
        $token = Secrets::newToken();
        $resetId = Secrets::uuid();
        DB::table('password_resets')->insert([
            'id' => $resetId, 'account_id' => $acc->id, 'token_hash' => Secrets::sha256($token),
            'expires_at' => Clock::db(Clock::now()->modify('+'.AuthRules::RESET_LINK_TTL.' seconds')), 'created_at' => Clock::db(),
        ]);
        try {
            $this->mailer->send($acc->email ? 'email' : 'phone', $acc->email ?? $acc->phone, t('api.mail.resetSubject'),
                t('api.mail.resetBody', ['minutes' => intdiv(AuthRules::RESET_LINK_TTL, 60), 'link' => url(href('H-11', [], ['bag' => $token]))]));
        } catch (Throwable $e) {
            // Gönderilemeyen bağlantı kaydı silinir: yoksa yeniden deneme bekleme süresine takılıp sessizce düşerdi.
            DB::table('password_resets')->where('id', $resetId)->delete();
            throw $e;
        }
    }

    /**
     * Elden verilecek şifre belirleme bağlantısı (e-postasız hesap açma). E-posta gitmez: bağlantıyı yalnızca onu
     * üreten görevli bir kez görür ve kişiye kendisi iletir. Hesabın önceki kullanılmamış bağlantıları kapanır.
     *
     * @return array{link:string, expiresAt:\DateTimeImmutable}
     */
    public function issueHandoverLink(string $accountId): array
    {
        $now = Clock::now();
        DB::table('password_resets')->where('account_id', $accountId)->whereNull('used_at')->where('expires_at', '>', Clock::db($now))
            ->update(['expires_at' => Clock::db($now)]);
        $token = Secrets::newToken();
        $until = $now->modify('+'.AuthRules::HANDOVER_LINK_TTL.' seconds');
        DB::table('password_resets')->insert(['id' => Secrets::uuid(), 'account_id' => $accountId, 'token_hash' => Secrets::sha256($token),
            'expires_at' => Clock::db($until), 'created_at' => Clock::db($now)]);

        return ['link' => url(href('H-11', [], ['bag' => $token])), 'expiresAt' => $until];
    }

    public function confirmPasswordReset(string $token, string $password): void
    {
        $r = DB::table('password_resets')->where('token_hash', Secrets::sha256($token))->whereNull('used_at')
            ->where('expires_at', '>', Clock::db())->first(['id', 'account_id']);
        if (! $r) {
            throw ApiError::make(400, 'link_expired', t('api.auth.linkExpired'));
        }
        $hash = Secrets::hashPassword($password);
        DB::transaction(function () use ($r, $hash) {
            // Bağlantı tek kullanımlık: eşzamanlı ikinci istek hiçbir şey değiştirmez.
            if (! DB::table('password_resets')->where('id', $r->id)->whereNull('used_at')->update(['used_at' => Clock::db()])) {
                throw ApiError::make(400, 'link_expired', t('api.auth.linkExpired'));
            }
            DB::table('accounts')->where('id', $r->account_id)->update(['password_hash' => $hash, 'password_changed_at' => Clock::db()]);
            DB::table('sessions')->where('account_id', $r->account_id)->whereNull('revoked_at')->update(['revoked_at' => Clock::db()]);
        });
    }

    // ------------------------------------------------------------------ yardımcılar
    public static function age(string $birthDate): int
    {
        return ReaderBase::age($birthDate);
    }

    private static function pick(array $c): array
    {
        return array_intersect_key($c, array_flip(['challengeId', 'maskedTarget', 'expiresAt', 'resendAt']));
    }

    private static function iso(\DateTimeImmutable $d): string
    {
        return $d->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
    }

    /** Var olmayan hesapta parola doğrulama süresini eşitlemek için (bir kez üretilir). */
    private static function dummyHash(): string
    {
        static $h = null;

        return $h ??= Secrets::hashPassword(Secrets::newToken());
    }
}
