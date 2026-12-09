<?php

namespace App\Modules\Identity\Oidc;

use App\Modules\Admin\AdminBase;
use App\Support\ApiError;
use App\Support\Clock;
use App\Support\FieldCrypto;
use App\Support\Secrets;
use Illuminate\Support\Facades\DB;

/**
 * K-20 istemci kaydı ve dış anahtarlar (oidc-admin.service.ts; yalnızca Üstad). Her işlem `audit_log`'a yazılır. Gizli
 * değerler (istemci sırrı, anahtar) yalnızca oluşturulurken bir kez gösterilir; sır alan şifrelemesiyle, anahtar
 * özetle saklanır.
 */
class OidcAdminService
{
    public const TYPES = ['web', 'native', 'service'];

    public const KEY_SCOPES = ['catalog:read', 'connections:close'];

    public function __construct(private readonly AdminBase $admin) {}

    private function ustad(string $me): string
    {
        return $this->admin->need($me, 'ustad')['role'];
    }

    /** Yönlendirme adresi: https; canlı dışında yalnızca localhost için http. Parça (#) ve kullanıcı bilgisi olamaz. */
    public static function okRedirect(string $u): bool
    {
        $x = parse_url($u);
        if (! $x || ! isset($x['scheme'], $x['host']) || isset($x['fragment']) || isset($x['user']) || preg_match('/[\s<>"\\\\]/', $u)) {
            return false;
        }
        if ($x['scheme'] === 'https') {
            return true;
        }

        return $x['scheme'] === 'http' && ! config('qlm.production') && $x['host'] === 'localhost';
    }

    private static function list(mixed $raw): array
    {
        $v = is_string($raw) ? json_decode($raw, true) : $raw;

        return is_array($v) ? $v : [];
    }

    public function page(string $me): array
    {
        $this->ustad($me);
        $keys = DB::table('api_keys')->orderByDesc('created_at')->get();
        $grants = DB::table('oauth_grants')->whereNull('revoked_at')->groupBy('client_id')->selectRaw('client_id, COUNT(*) AS n')->pluck('n', 'client_id');

        return ['issuer' => OidcService::issuer(), 'clients' => DB::table('oauth_clients')->orderByDesc('created_at')->get()
            ->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'type' => $c->client_type, 'redirectUris' => self::list($c->redirect_uris),
                'scopes' => self::list($c->allowed_scopes), 'allowsMinors' => (bool) $c->allows_minors, 'status' => $c->status,
                'createdAt' => $c->created_at, 'grants' => (int) ($grants[$c->id] ?? 0),
                'keys' => $keys->where('client_id', $c->id)->map(fn ($k) => ['id' => $k->id, 'prefix' => $k->prefix,
                    'scopes' => self::list($k->scopes), 'expiresAt' => $k->expires_at, 'revokedAt' => $k->revoked_at,
                    'lastUsedAt' => $k->last_used_at])->values()->all()])->all()];
    }

    /**
     * @param  array{name:string, type:string, redirectUris:list<string>, scopes:list<string>, allowsMinors:bool}  $b
     * @return array{id:string, secret:?string}
     */
    public function create(string $me, array $b): array
    {
        $role = $this->ustad($me);
        if ($b['type'] !== 'service' && ! $b['redirectUris']) {
            throw ApiError::make(422, 'redirect_uris', t('api.oidc.redirectRequired'), ['redirectUris' => t('api.oidc.required')]);
        }
        if (array_filter($b['redirectUris'], fn ($u) => ! self::okRedirect($u))) {
            throw ApiError::make(422, 'redirect_uris', t('api.oidc.redirectBad'), ['redirectUris' => t('api.oidc.redirectField')]);
        }
        if ($b['type'] === 'service' && ($b['redirectUris'] || array_diff($b['scopes'], ['openid']))) {
            throw ApiError::make(422, 'scopes', t('api.oidc.serviceScopes'));
        }
        if ($b['type'] === 'service' && $b['allowsMinors']) {
            throw ApiError::make(422, 'scopes', t('api.oidc.serviceScopes'));
        }
        $id = Secrets::uuid();
        $secret = $b['type'] === 'web' ? Secrets::newToken() : null;
        DB::transaction(function () use ($me, $role, $b, $id, $secret) {
            DB::table('oauth_clients')->insert(['id' => $id, 'name' => $b['name'], 'client_type' => $b['type'],
                'redirect_uris' => json_encode(array_values($b['redirectUris']), JSON_UNESCAPED_SLASHES), 'allowed_scopes' => json_encode(array_values($b['scopes'])),
                'allows_minors' => $b['allowsMinors'], 'secret_enc' => $secret ? FieldCrypto::encrypt($secret, $id) : null,
                'created_by' => $me, 'created_at' => Clock::db()]);
            AdminBase::audit($me, $role, 'oauth_client.create', 'oauth_client', $id,
                ['new' => ['name' => $b['name'], 'type' => $b['type'], 'scopes' => $b['scopes'], 'allowsMinors' => $b['allowsMinors']]]);
        });

        return ['id' => $id, 'secret' => $secret];
    }

    public function setStatus(string $me, string $id, string $status, string $reason): void
    {
        $role = $this->ustad($me);
        DB::transaction(function () use ($me, $role, $id, $status, $reason) {
            if (! DB::table('oauth_clients')->where('id', $id)->lockForUpdate()->exists()) {
                throw ApiError::notFound();
            }
            DB::table('oauth_clients')->where('id', $id)->update(['status' => $status]);
            if ($status === 'suspended') {
                // Askıya alınan istemcinin bütün jetonları düşer
                OidcService::dropTokens(null, $id);
            }
            AdminBase::audit($me, $role, "oauth_client.{$status}", 'oauth_client', $id, ['reason' => $reason]);
        });
    }

    /** @return array{id:string, key:string, expiresAt:string} */
    public function createKey(string $me, string $clientId, array $scopes, int $days): array
    {
        $role = $this->ustad($me);
        $c = DB::table('oauth_clients')->where('id', $clientId)->first(['id', 'status']) ?? throw ApiError::notFound();
        if ($c->status !== 'active') {
            throw ApiError::make(409, 'suspended', t('api.oidc.keySuspended'));
        }
        $key = 'qlk_'.Secrets::newToken();
        $expires = Clock::db(Clock::now()->modify("+{$days} days"));
        $id = Secrets::uuid();
        DB::transaction(function () use ($me, $role, $c, $key, $expires, $id, $scopes) {
            DB::table('api_keys')->insert(['id' => $id, 'client_id' => $c->id, 'prefix' => substr($key, 0, 8), 'key_hash' => Secrets::sha256($key),
                'scopes' => json_encode(array_values($scopes)), 'expires_at' => $expires, 'created_by' => $me, 'created_at' => Clock::db()]);
            AdminBase::audit($me, $role, 'api_key.create', 'api_key', $id, ['new' => ['clientId' => $c->id, 'scopes' => $scopes, 'expiresAt' => $expires]]);
        });

        return ['id' => $id, 'key' => $key, 'expiresAt' => $expires];
    }

    public function revokeKey(string $me, string $keyId): void
    {
        $role = $this->ustad($me);
        DB::transaction(function () use ($me, $role, $keyId) {
            $n = DB::table('api_keys')->where('id', $keyId)->whereNull('revoked_at')->update(['revoked_at' => Clock::db()]);
            if (! $n) {
                throw ApiError::notFound();
            }
            AdminBase::audit($me, $role, 'api_key.revoke', 'api_key', $keyId);
        });
    }

    /**
     * Dış anahtarı doğrular. Süresi dolmuş, iptal edilmiş ya da istemcisi askıdaki anahtar 401; kapsamı yetmeyen anahtar
     * 403 ve denetim kaydı. Her çağrı yalnızca günlük sayaca eklenir.
     *
     * @return array{keyId:string, clientId:string}
     */
    public function authKey(?string $authorization, string $scope): array
    {
        $bad = fn () => ApiError::make(401, 'invalid_key', t('api.oidc.invalidKey'));
        if (! preg_match('/^Bearer (qlk_[A-Za-z0-9_-]{20,})$/', (string) $authorization, $m)) {
            throw $bad();
        }
        $k = DB::table('api_keys as k')->join('oauth_clients as c', 'c.id', '=', 'k.client_id')->where('k.key_hash', Secrets::sha256($m[1]))
            ->first(['k.id', 'k.client_id', 'k.scopes', 'k.expires_at', 'k.revoked_at', 'c.status']);
        if (! $k || $k->revoked_at || $k->status !== 'active' || Clock::parse($k->expires_at) <= Clock::now()) {
            throw $bad();
        }
        if (! in_array($scope, self::list($k->scopes), true)) {
            AdminBase::audit(null, 'api_key', 'api_key.scope_violation', 'api_key', $k->id, ['new' => ['wanted' => $scope]]);
            throw ApiError::make(403, 'scope', t('api.oidc.keyScope'));
        }
        DB::table('api_keys')->where('id', $k->id)->update(['last_used_at' => Clock::db()]);
        DB::statement('INSERT INTO api_key_usage (key_id, day, calls) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE calls = calls + 1',
            [$k->id, Clock::now()->format('Y-m-d')]);

        return ['keyId' => $k->id, 'clientId' => $k->client_id];
    }
}
