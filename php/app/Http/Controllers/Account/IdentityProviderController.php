<?php

namespace App\Http\Controllers\Account;

use App\Auth\Flow;
use App\Http\Controllers\Controller;
use App\Modules\Admin\Check;
use App\Modules\Identity\Oidc\Jwt;
use App\Modules\Identity\Oidc\OidcAdminService;
use App\Modules\Identity\Oidc\OidcService;
use App\Modules\Identity\Oidc\OpenApiService;
use App\Support\ApiError;
use App\Support\Secrets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

/**
 * Tefrika hesabıyla giriş (G5): OpenID Connect protokol uçları (/oidc/*), H-16 giriş ve izin ekranı, H-17 bağlı
 * uygulamalar ve açık arayüz (/v1/open/*). Protokol yanıtları önbelleğe alınmaz; jeton uçları CSRF dışında,
 * istemci kimliğiyle doğrulanır.
 */
class IdentityProviderController extends Controller
{
    public function __construct(private readonly OidcService $oidc, private readonly OidcAdminService $keys, private readonly OpenApiService $open) {}

    private static function json(array $body, int $status = 200)
    {
        return response()->json($body, $status, ['Cache-Control' => 'no-store', 'Pragma' => 'no-cache'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private static function browser(Request $r): ?string
    {
        $v = $r->cookie(OidcService::BROWSER_COOKIE);

        return is_string($v) ? $v : null;
    }

    // ------------------------------------------------------------------ protokol
    public function discovery()
    {
        return response()->json($this->oidc->discovery(), 200, ['Cache-Control' => 'public, max-age=300'], JSON_UNESCAPED_SLASHES);
    }

    public function jwks()
    {
        return response()->json(['keys' => Jwt::jwks()], 200, ['Cache-Control' => 'public, max-age=300'], JSON_UNESCAPED_SLASHES);
    }

    public function authorize(Request $r)
    {
        $res = $this->oidc->authorize($r->query(), self::browser($r));
        if (isset($res['error'])) {
            return response()->view('errors.page', ['status' => 400, 'message' => t('api.oidc.badRequest'), 'viewer' => null], 400);
        }
        $out = redirect()->away($res['redirect']);
        if (isset($res['browser'])) {
            $out->withCookie(Cookie::make(OidcService::BROWSER_COOKIE, $res['browser'], 60 * 24 * 365, '/oidc', null,
                (bool) config('session.secure'), true, false, 'lax'));
        }

        return $out;
    }

    public function token(Request $r)
    {
        [$status, $body] = $this->oidc->token($r);

        return self::json($body, $status);
    }

    public function revocation(Request $r)
    {
        [$status, $body] = $this->oidc->revocation($r);

        return self::json($body, $status);
    }

    public function userinfo(Request $r)
    {
        try {
            return self::json($this->oidc->userinfo($r->header('Authorization')));
        } catch (ApiError $e) {
            return self::json(['error' => 'invalid_token'], 401)->header('WWW-Authenticate', 'Bearer error="invalid_token"');
        }
    }

    // ------------------------------------------------------------------ H-16
    public function interactionPage(Request $r, string $uid)
    {
        $viewer = $this->viewer($r);
        $d = $this->oidc->interaction($uid, self::browser($r), $viewer?->accountId);
        if ($d) {
            $u = parse_url($d['redirectUri']);
            $r->attributes->set('qlm.form_action', $u['scheme'].'://'.$u['host'].(isset($u['port']) ? ':'.$u['port'] : ''));
        }
        if ($d && ! $viewer) {
            // Girişten sonra bu ekrana dönülür (dönüş çerezde, adres çubuğunda değil)
            Flow::setOidcReturn($uid);
        }

        return $this->page($r, 'account.oidc-consent', ['d' => $d, 'uid' => $uid])->header('Cache-Control', 'no-store, private');
    }

    public function interactionConfirm(Request $r, string $uid)
    {
        $s = $this->requireMember($r);
        Flow::clearOidcReturn();
        $to = $this->oidc->confirm($uid, self::browser($r), $s->accountId);

        return $to ? redirect()->away($to) : redirect(href('H-16', ['uid' => $uid]));
    }

    public function interactionAbort(Request $r, string $uid)
    {
        Flow::clearOidcReturn();
        $to = $this->oidc->abort($uid, self::browser($r));

        return $to ? redirect()->away($to) : redirect(href('H-16', ['uid' => $uid]));
    }

    // ------------------------------------------------------------------ H-17
    public function connectionsPage(Request $r)
    {
        $s = $this->requireMember($r);

        return $this->page($r, 'account.connections', ['rows' => $this->oidc->connections($s->accountId)]);
    }

    public function connectionRevoke(Request $r)
    {
        $s = $this->requireMember($r);
        $id = $r->input('clientId');
        $this->oidc->revoke($s->accountId, Secrets::isUuid($id) ? $id : throw ApiError::notFound());

        return redirect(href('H-17'));
    }

    // ------------------------------------------------------------------ açık arayüz
    public function catalog(Request $r)
    {
        $this->keys->authKey($r->header('Authorization'), 'catalog:read');
        $cursor = $r->query('cursor');

        return self::json($this->open->catalog(Check::int($r->query('limit', '50'), 'limit', 1, 100),
            is_string($cursor) && Secrets::isUuid($cursor) ? $cursor : null));
    }

    public function connectionClosed(Request $r)
    {
        $k = $this->keys->authKey($r->header('Authorization'), 'connections:close');
        $sub = $r->input('sub');
        if (! is_string($sub) || ! preg_match('/^[0-9a-f]{40}$/', $sub)) {
            throw ApiError::make(400, 'invalid', t('error.invalid'), ['sub' => t('api.admin.fieldChoice')]);
        }
        $this->oidc->connectionClosed($k['clientId'], $sub);

        return self::json(['ok' => true]);
    }

    public function competitionRecord(Request $r)
    {
        $t = $this->oidc->bearer($r->header('Authorization'));
        if (! in_array('competition_record:read', $t['scopes'], true)) {
            throw ApiError::make(403, 'scope', t('api.oidc.recordScope'));
        }

        return self::json($this->open->competitionRecord($t['accountId']));
    }
}
