<?php

namespace App\Modules\Identity\Oidc;

use App\Modules\Notify\NotifyService;
use App\Modules\Reader\ReaderBase;
use App\Support\ApiError;
use App\Support\Clock;
use App\Support\FieldCrypto;
use App\Support\Secrets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * OpenID Connect sağlayıcısı (G5; oidc.service.ts). Node'daki kütüphanenin yerine yalnızca gereken akış yazıldı:
 * Authorization Code + PKCE (yalnız S256, her istemcide zorunlu), ES256 imzalı kimlik jetonu, istemciye özel `sub`,
 * opak erişim ve yenileme jetonları (veritabanında yalnızca özetleri), yenileme jetonu her kullanımda döner.
 * Gerçek ad, okul, şehir ve doğum tarihi hiçbir zaman verilmez; 18 yaş altında e-posta da verilmez (değişmez kural 4).
 */
class OidcService
{
    public const SCOPES = ['openid', 'nickname', 'email', 'age_band', 'offline_access', 'competition_record:read'];

    /** 18 yaş altı hesaplara yalnızca bu kapsamlar verilebilir. */
    public const MINOR_SCOPES = ['openid', 'nickname', 'age_band'];

    /** İzin ekranındaki metnin sürümü; metin değişince artar. */
    public const CONSENT_TEXT_VERSION = '1';

    public const TTL = ['AccessToken' => 600, 'IdToken' => 300, 'AuthorizationCode' => 60, 'RefreshToken' => 14 * 86400, 'Interaction' => 600];

    /** Tarayıcıyı etkileşime bağlayan çerez (başkasına gönderilen etkileşim bağlantısı işe yaramaz). */
    public const BROWSER_COOKIE = 'qlm_oidc_tarayici';

    private const DEV_SALT = 'qlm-dev-pairwise-salt-yalnizca-gelistirme';

    private const TOKEN_MODELS = ['AccessToken', 'RefreshToken', 'AuthorizationCode'];

    public function __construct(private readonly NotifyService $notify) {}

    public static function issuer(): string
    {
        return rtrim((string) config('app.url'), '/').'/oidc';
    }

    /** İstemciye özel kullanıcı kimliği: aynı kişi iki uygulamada eşleştirilemez. */
    public static function pairwiseSub(string $clientId, string $accountId): string
    {
        $salt = (string) config('qlm.oidc_pairwise_salt');
        if ($salt === '') {
            if (config('qlm.production')) {
                throw new RuntimeException('Canlıda OIDC_PAIRWISE_SALT tanımlı olmalı.');
            }
            $salt = self::DEV_SALT;
        }

        return substr(hash_hmac('sha256', "{$clientId}:{$accountId}", $salt), 0, 40);
    }

    public static function ageBand(int $age): string
    {
        return $age >= 18 ? '18+' : ($age >= 13 ? '13-17' : '10-12');
    }

    public function discovery(): array
    {
        $i = self::issuer();

        return ['issuer' => $i, 'authorization_endpoint' => "{$i}/auth", 'token_endpoint' => "{$i}/token", 'userinfo_endpoint' => "{$i}/me",
            'jwks_uri' => "{$i}/jwks", 'revocation_endpoint' => "{$i}/token/revocation", 'scopes_supported' => self::SCOPES,
            'response_types_supported' => ['code'], 'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'subject_types_supported' => ['pairwise'], 'id_token_signing_alg_values_supported' => ['ES256'],
            'code_challenge_methods_supported' => ['S256'], 'token_endpoint_auth_methods_supported' => ['client_secret_basic', 'client_secret_post', 'none'],
            'claims_supported' => ['sub', 'nickname', 'email', 'email_verified', 'age_band']];
    }

    // ------------------------------------------------------------ depo (yalnızca özetler)
    private function put(string $model, string $id, array $payload, ?string $grantId = null, ?int $ttl = null): void
    {
        DB::table('oidc_store')->insert(['model' => $model, 'id' => $id, 'payload' => json_encode($payload), 'grant_id' => $grantId,
            'uid' => $payload['uid'] ?? null, 'expires_at' => Clock::db(Clock::now()->modify('+'.($ttl ?? self::TTL[$model]).' seconds'))]);
    }

    private function find(string $model, string $id): ?array
    {
        $r = DB::table('oidc_store')->where('model', $model)->where('id', $id)->where('expires_at', '>', Clock::db())->first();

        return $r ? [...json_decode($r->payload, true), '_consumed' => $r->consumed_at !== null] : null;
    }

    /** Tek kullanımlık kaydı tüketir; başka bir istek önce tükettiyse false. */
    private function consume(string $model, string $id): bool
    {
        return DB::table('oidc_store')->where('model', $model)->where('id', $id)->whereNull('consumed_at')
            ->update(['consumed_at' => Clock::db()]) === 1;
    }

    /** Hesabın (ya da bütün hesapların) bu istemcideki jetonlarını siler. */
    public static function dropTokens(?string $accountId, string $clientId): void
    {
        $q = DB::table('oidc_store')->whereIn('model', self::TOKEN_MODELS)
            ->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(payload, '$.clientId')) = ?", [$clientId]);
        if ($accountId) {
            $q->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(payload, '$.accountId')) = ?", [$accountId]);
        }
        $q->delete();
    }

    /** Süresi dolmuş kayıtları temizler (görev). */
    public static function sweep(): int
    {
        return DB::table('oidc_store')->where('expires_at', '<', Clock::db(Clock::now()->modify('-1 day')))->delete();
    }

    // ------------------------------------------------------------ yetkilendirme
    private function client(string $id): ?object
    {
        return Secrets::isUuid($id) ? DB::table('oauth_clients')->where('id', $id)->first() : null;
    }

    private static function list(mixed $raw): array
    {
        $v = is_string($raw) ? json_decode($raw, true) : $raw;

        return is_array($v) ? array_values(array_filter($v, 'is_string')) : [];
    }

    private static function withQuery(string $uri, array $q): string
    {
        return $uri.(str_contains($uri, '?') ? '&' : '?').http_build_query(array_filter($q, fn ($v) => $v !== null && $v !== ''));
    }

    /**
     * /oidc/auth. İstemci ya da yönlendirme adresi geçersizse kullanıcıya hata sayfası (`error`); öteki hatalar istemciye
     * yönlendirilir. Geçerli istek etkileşim kaydı açar ve H-16'ya gider.
     *
     * @return array{error?:string, redirect?:string, browser?:string}
     */
    public function authorize(array $q, ?string $browserKey): array
    {
        $c = $this->client((string) ($q['client_id'] ?? ''));
        if (! $c || $c->client_type === 'service') {
            return ['error' => 'invalid_client'];
        }
        $redirect = (string) ($q['redirect_uri'] ?? '');
        if (! in_array($redirect, self::list($c->redirect_uris), true)) {
            return ['error' => 'invalid_redirect_uri'];
        }
        $state = is_string($q['state'] ?? null) ? substr($q['state'], 0, 500) : null;
        $fail = fn (string $e) => ['redirect' => self::withQuery($redirect, ['error' => $e, 'state' => $state, 'iss' => self::issuer()])];
        if (($q['response_type'] ?? '') !== 'code') {
            return $fail('unsupported_response_type');
        }
        $scopes = array_values(array_unique(array_filter(explode(' ', (string) ($q['scope'] ?? '')))));
        if (! in_array('openid', $scopes, true)) {
            return $fail('invalid_scope');
        }
        $challenge = (string) ($q['code_challenge'] ?? '');
        if (($q['code_challenge_method'] ?? '') !== 'S256' || ! preg_match('/^[A-Za-z0-9._~-]{43,128}$/', $challenge)) {
            return $fail('invalid_request');
        }
        if (in_array('none', explode(' ', (string) ($q['prompt'] ?? '')), true)) {
            return $fail('consent_required');
        }
        if ($c->status !== 'active') {
            return $fail('access_denied');
        }
        $browser = $browserKey && preg_match('/^[\w-]{20,100}$/', $browserKey) ? $browserKey : Secrets::newToken();
        $uid = Secrets::newToken();
        $nonce = is_string($q['nonce'] ?? null) ? substr($q['nonce'], 0, 500) : null;
        $this->put('Interaction', $uid, ['uid' => $uid, 'clientId' => $c->id, 'redirectUri' => $redirect, 'scopes' => $scopes,
            'state' => $state, 'nonce' => $nonce, 'codeChallenge' => $challenge, 'browser' => Secrets::sha256($browser)]);

        return ['redirect' => href('H-16', ['uid' => $uid]), 'browser' => $browser];
    }

    private function interactionRow(string $uid, ?string $browserKey): ?array
    {
        if (! preg_match('/^[\w-]{20,100}$/', $uid)) {
            return null;
        }
        $i = $this->find('Interaction', $uid);
        if (! $i || $i['_consumed'] || ! $browserKey || ! hash_equals($i['browser'], Secrets::sha256($browserKey))) {
            return null;
        }

        return $i;
    }

    /** Bu hesabın bu istemciye verebileceği kapsamlar ve engel varsa nedeni. */
    public function grantable(string $accountId, object $client, array $requested): array
    {
        $acc = DB::table('accounts')->where('id', $accountId)->first(['birth_date', 'status']);
        if (! $acc || $acc->status !== 'active') {
            return ['scopes' => [], 'blocked' => 'account'];
        }
        if ($client->status !== 'active') {
            return ['scopes' => [], 'blocked' => 'client_suspended'];
        }
        $allowed = self::list($client->allowed_scopes);
        $scopes = array_values(array_filter($requested, fn ($s) => in_array($s, $allowed, true) && in_array($s, self::SCOPES, true)));
        if (ReaderBase::age($acc->birth_date) < 18) {
            if (! $client->allows_minors) {
                return ['scopes' => [], 'blocked' => 'minors_closed'];
            }
            // Çocuk hesabı yalnızca onaylı veliyle ve en az kapsamla
            if (! DB::table('guardian_links')->where('child_account_id', $accountId)->where('status', 'approved')->exists()) {
                return ['scopes' => [], 'blocked' => 'guardian_needed'];
            }
            $scopes = array_values(array_filter($scopes, fn ($s) => in_array($s, self::MINOR_SCOPES, true)));
        }
        if (! in_array('openid', $scopes, true)) {
            array_unshift($scopes, 'openid');
        }

        return ['scopes' => $scopes, 'blocked' => null];
    }

    /** H-16 sayfa verisi; süresi dolmuş ya da başka tarayıcının etkileşimiyse null. */
    public function interaction(string $uid, ?string $browserKey, ?string $accountId): ?array
    {
        $i = $this->interactionRow($uid, $browserKey);
        $c = $i ? $this->client($i['clientId']) : null;
        if (! $c) {
            return null;
        }
        $g = $accountId ? $this->grantable($accountId, $c, $i['scopes']) : ['scopes' => [], 'blocked' => null];

        return ['uid' => $uid, 'prompt' => $accountId ? 'consent' : 'login', 'clientName' => $c->name, 'scopes' => $g['scopes'],
            'blocked' => $g['blocked'] === 'account' ? 'client_suspended' : $g['blocked'], 'redirectUri' => $i['redirectUri']];
    }

    /** Kullanıcı izni verir: izin kaydı yazılır, tek kullanımlık kod üretilir; istemcinin adresine dönülür. */
    public function confirm(string $uid, ?string $browserKey, string $accountId): ?string
    {
        $i = $this->interactionRow($uid, $browserKey);
        $c = $i ? $this->client($i['clientId']) : null;
        if (! $c || ! $this->consume('Interaction', $uid)) {
            return null;
        }
        $back = fn (array $q) => self::withQuery($i['redirectUri'], [...$q, 'state' => $i['state'], 'iss' => self::issuer()]);
        $g = $this->grantable($accountId, $c, $i['scopes']);
        if ($g['blocked']) {
            return $back(['error' => 'access_denied']);
        }
        $now = Clock::db();
        $sub = self::pairwiseSub($c->id, $accountId);
        $grantId = DB::transaction(function () use ($accountId, $c, $g, $sub, $now) {
            $row = DB::table('oauth_grants')->where('account_id', $accountId)->where('client_id', $c->id)->lockForUpdate()->first(['id']);
            $vals = ['scopes' => json_encode($g['scopes']), 'consent_text_version' => self::CONSENT_TEXT_VERSION, 'granted_at' => $now, 'revoked_at' => null];
            if ($row) {
                DB::table('oauth_grants')->where('id', $row->id)->update($vals);

                return $row->id;
            }
            $id = Secrets::uuid();
            DB::table('oauth_grants')->insert(['id' => $id, 'account_id' => $accountId, 'client_id' => $c->id, 'pairwise_sub' => $sub, ...$vals]);

            return $id;
        });
        $code = Secrets::newToken().Secrets::newToken();
        $this->put('AuthorizationCode', Secrets::sha256($code), ['accountId' => $accountId, 'clientId' => $c->id, 'redirectUri' => $i['redirectUri'],
            'scopes' => $g['scopes'], 'nonce' => $i['nonce'], 'codeChallenge' => $i['codeChallenge'], 'authTime' => Clock::now()->getTimestamp()], $grantId);

        return $back(['code' => $code]);
    }

    public function abort(string $uid, ?string $browserKey): ?string
    {
        $i = $this->interactionRow($uid, $browserKey);
        if (! $i || ! $this->consume('Interaction', $uid)) {
            return null;
        }

        return self::withQuery($i['redirectUri'], ['error' => 'access_denied', 'state' => $i['state'], 'iss' => self::issuer()]);
    }

    // ------------------------------------------------------------ jeton ucu
    /** İstemci kimlik doğrulaması: web istemcisi sırla (basic ya da post), mobil istemci sırsız (PKCE ile). */
    private function authClient(Request $r): ?object
    {
        $id = (string) $r->input('client_id', '');
        $secret = $r->input('client_secret');
        $basic = $r->header('Authorization', '');
        if (str_starts_with($basic, 'Basic ')) {
            [$bid, $bsec] = array_pad(explode(':', (string) base64_decode(substr($basic, 6), true), 2), 2, '');
            [$id, $secret] = [urldecode($bid), urldecode($bsec)];
        }
        $c = $this->client($id);
        if (! $c || $c->client_type === 'service' || $c->status !== 'active') {
            return null;
        }
        if ($c->client_type === 'web') {
            if (! is_string($secret) || $secret === '' || ! $c->secret_enc
                || ! hash_equals(FieldCrypto::decrypt($c->secret_enc, $c->id), $secret)) {
                return null;
            }
        }

        return $c;
    }

    private static function err(string $e, int $status = 400): array
    {
        return [$status, ['error' => $e]];
    }

    /** @return array{0:int, 1:array} */
    public function token(Request $r): array
    {
        $c = $this->authClient($r);
        if (! $c) {
            return self::err('invalid_client', 401);
        }

        return match ($r->input('grant_type')) {
            'authorization_code' => $this->codeGrant($r, $c),
            'refresh_token' => $this->refreshGrant($r, $c),
            default => self::err('unsupported_grant_type'),
        };
    }

    private function grantOpen(string $accountId, string $clientId): ?object
    {
        $acc = DB::table('accounts')->where('id', $accountId)->value('status');

        return $acc === 'active' ? DB::table('oauth_grants')->where('account_id', $accountId)->where('client_id', $clientId)
            ->whereNull('revoked_at')->first(['id', 'scopes']) : null;
    }

    private function codeGrant(Request $r, object $c): array
    {
        $code = (string) $r->input('code', '');
        $id = Secrets::sha256($code);
        $p = $code !== '' ? $this->find('AuthorizationCode', $id) : null;
        if (! $p || $p['clientId'] !== $c->id) {
            return self::err('invalid_grant');
        }
        if (! $this->consume('AuthorizationCode', $id)) {
            // Kod ikinci kez kullanıldı: çalınmış olabilir, bu bağlantının jetonları düşer.
            self::dropTokens($p['accountId'], $c->id);

            return self::err('invalid_grant');
        }
        $verifier = (string) $r->input('code_verifier', '');
        if ((string) $r->input('redirect_uri', '') !== $p['redirectUri'] || ! preg_match('/^[A-Za-z0-9._~-]{43,128}$/', $verifier)
            || ! hash_equals($p['codeChallenge'], Jwt::b64(hash('sha256', $verifier, true)))) {
            return self::err('invalid_grant');
        }
        $g = $this->grantOpen($p['accountId'], $c->id);
        if (! $g) {
            return self::err('invalid_grant');
        }

        return [200, $this->issue($c, $p['accountId'], $p['scopes'], $g->id, $p['nonce'], $p['authTime'])];
    }

    private function refreshGrant(Request $r, object $c): array
    {
        $token = (string) $r->input('refresh_token', '');
        $id = Secrets::sha256($token);
        $p = $token !== '' ? $this->find('RefreshToken', $id) : null;
        if (! $p || $p['clientId'] !== $c->id || ! $this->consume('RefreshToken', $id)) {
            if ($p && $p['clientId'] === $c->id) {
                self::dropTokens($p['accountId'], $c->id);
            }

            return self::err('invalid_grant');
        }
        $g = $this->grantOpen($p['accountId'], $c->id);
        if (! $g) {
            return self::err('invalid_grant');
        }
        // İzin daraldıysa yenilenen jeton da daralır.
        $scopes = array_values(array_intersect($p['scopes'], self::list($g->scopes)));

        return [200, $this->issue($c, $p['accountId'], $scopes, $g->id, null, $p['authTime'] ?? null, false)];
    }

    private function issue(object $c, string $accountId, array $scopes, string $grantId, ?string $nonce, ?int $authTime, bool $idToken = true): array
    {
        $now = Clock::now()->getTimestamp();
        $access = Secrets::newToken().Secrets::newToken();
        $base = ['accountId' => $accountId, 'clientId' => $c->id, 'scopes' => $scopes];
        $this->put('AccessToken', Secrets::sha256($access), $base, $grantId);
        $out = ['access_token' => $access, 'token_type' => 'Bearer', 'expires_in' => self::TTL['AccessToken'], 'scope' => implode(' ', $scopes)];
        if (in_array('offline_access', $scopes, true)) {
            $refresh = Secrets::newToken().Secrets::newToken();
            $this->put('RefreshToken', Secrets::sha256($refresh), [...$base, 'authTime' => $authTime], $grantId);
            $out['refresh_token'] = $refresh;
        }
        if ($idToken) {
            $out['id_token'] = Jwt::sign(array_filter(['iss' => self::issuer(), 'sub' => self::pairwiseSub($c->id, $accountId), 'aud' => $c->id,
                'iat' => $now, 'exp' => $now + self::TTL['IdToken'], 'auth_time' => $authTime, 'nonce' => $nonce], fn ($v) => $v !== null));
        }

        return $out;
    }

    public function revocation(Request $r): array
    {
        $c = $this->authClient($r);
        if (! $c) {
            return self::err('invalid_client', 401);
        }
        $id = Secrets::sha256((string) $r->input('token', ''));
        // RFC 7009: bilinmeyen jeton için de 200
        DB::table('oidc_store')->whereIn('model', ['AccessToken', 'RefreshToken'])->where('id', $id)
            ->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(payload, '$.clientId')) = ?", [$c->id])->delete();

        return [200, []];
    }

    /** Erişim jetonundan hesap ve kapsam. Geçersiz, süresi dolmuş ya da izni kalkmışsa 401. */
    public function bearer(?string $authorization): array
    {
        $bad = fn () => ApiError::make(401, 'invalid_token', t('api.oidc.invalidToken'));
        if (! preg_match('/^Bearer ([\w-]{20,200})$/', (string) $authorization, $m)) {
            throw $bad();
        }
        $t = $this->find('AccessToken', Secrets::sha256($m[1]));
        if (! $t || ! $this->grantOpen($t['accountId'], $t['clientId'])
            || DB::table('oauth_clients')->where('id', $t['clientId'])->value('status') !== 'active') {
            throw $bad();
        }

        return ['accountId' => $t['accountId'], 'clientId' => $t['clientId'], 'scopes' => $t['scopes']];
    }

    /** /oidc/me: kapsama göre talepler. Gerçek ad/okul/şehir/doğum tarihi hiç yok; 18 yaş altında e-posta yok. */
    public function userinfo(?string $authorization): array
    {
        $t = $this->bearer($authorization);
        $a = DB::table('accounts as a')->join('profiles as p', 'p.account_id', '=', 'a.id')->where('a.id', $t['accountId'])
            ->first(['a.email', 'a.birth_date', 'p.pen_name']);
        $age = ReaderBase::age($a->birth_date);
        $s = $t['scopes'];
        $out = ['sub' => self::pairwiseSub($t['clientId'], $t['accountId'])];
        if (in_array('nickname', $s, true)) {
            $out['nickname'] = $a->pen_name;
        }
        if (in_array('age_band', $s, true)) {
            $out['age_band'] = self::ageBand($age);
        }
        if (in_array('email', $s, true) && $age >= 18 && $a->email) {
            $out += ['email' => $a->email, 'email_verified' => true];
        }

        return $out;
    }

    // ------------------------------------------------------------ bağlı uygulamalar (H-17)
    public function connections(string $accountId): array
    {
        return DB::table('oauth_grants as g')->join('oauth_clients as c', 'c.id', '=', 'g.client_id')->where('g.account_id', $accountId)
            ->whereNull('g.revoked_at')->orderByDesc('g.granted_at')->get(['c.id', 'c.name', 'g.scopes', 'g.granted_at'])
            ->map(fn ($r) => ['clientId' => $r->id, 'name' => $r->name, 'scopes' => self::list($r->scopes), 'grantedAt' => $r->granted_at])->all();
    }

    /** Bağlantıyı kaldırır: izin geri alınır ve bu istemcinin bu hesaptaki bütün jetonları düşer. */
    public function revoke(string $accountId, string $clientId): void
    {
        $n = DB::table('oauth_grants')->where('account_id', $accountId)->where('client_id', $clientId)->whereNull('revoked_at')
            ->update(['revoked_at' => Clock::db()]);
        if (! $n) {
            throw ApiError::notFound();
        }
        self::dropTokens($accountId, $clientId);
    }

    /**
     * Karşı uygulamadaki hesap kapandığında istemci bildirir (`sub` = istemciye özel kimlik). Tefrika hesabı etkilenmez;
     * bağlantı kaldırılır ve kullanıcıya haber verilir.
     */
    public function connectionClosed(string $clientId, string $sub): void
    {
        $acc = DB::table('oauth_grants')->where('client_id', $clientId)->where('pairwise_sub', $sub)->whereNull('revoked_at')->value('account_id');
        if (! $acc) {
            return;
        }
        $this->revoke($acc, $clientId);
        $name = DB::table('oauth_clients')->where('id', $clientId)->value('name');
        $this->notify->notifyDecision($acc, 'connection', ['event' => 'closed', 'app' => $name], "conn-closed-{$clientId}-{$acc}-".hrtime(true));
    }
}
