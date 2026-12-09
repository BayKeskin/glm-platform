<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Admin\Check;
use App\Modules\Identity\Oidc\OidcAdminService;
use App\Modules\Identity\Oidc\OidcService;
use App\Support\ApiError;
use App\Support\Secrets;
use Illuminate\Http\Request;

/**
 * K-20 uygulamalar ve dış anahtarlar (yalnızca Üstad). Görevi olmayana ekran 404. Yeni istemci sırrı ve anahtar yalnızca
 * oluşturulduğu yanıtta, bir kez gösterilir (oturum flaşında; adres çubuğuna yazılmaz).
 */
class ClientsController extends Controller
{
    public function __construct(private readonly OidcAdminService $admin) {}

    private function ustad(Request $r): string
    {
        $s = $this->requireMember($r);
        if (! $this->viewer($r)?->has('ustad')) {
            throw ApiError::notFound();
        }

        return $s->accountId;
    }

    private static function id(mixed $v): string
    {
        return Secrets::isUuid($v) ? $v : throw ApiError::notFound();
    }

    public function show(Request $r)
    {
        $me = $this->ustad($r);

        return $this->page($r, 'admin.clients', ['d' => $this->admin->page($me), 'created' => session('qlm_k20')])
            ->header('Cache-Control', 'no-store, private');
    }

    public function create(Request $r)
    {
        $me = $this->ustad($r);
        $uris = array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $r->input('redirectUris', '')))));
        $scopes = array_values(array_intersect(OidcService::SCOPES, (array) $r->input('scopes', [])));
        if (count($uris) > 10) {
            throw ApiError::make(422, 'redirect_uris', t('api.oidc.redirectBad'), ['redirectUris' => t('api.oidc.redirectField')]);
        }
        $res = $this->admin->create($me, ['name' => Check::text($r->input('name'), 'name', 2, 100),
            'type' => Check::enum($r->input('type'), 'type', OidcAdminService::TYPES), 'redirectUris' => $uris,
            'scopes' => array_values(array_unique(['openid', ...$scopes])), 'allowsMinors' => $r->input('allowsMinors') === 'on']);

        return redirect(href('K-20'))->with('qlm_k20', ['kind' => 'client', ...$res]);
    }

    public function status(Request $r)
    {
        $me = $this->ustad($r);
        $this->admin->setStatus($me, self::id($r->input('clientId')), Check::enum($r->input('status'), 'status', ['active', 'suspended']),
            Check::reason($r->input('reason')));

        return redirect(href('K-20'));
    }

    public function createKey(Request $r)
    {
        $me = $this->ustad($r);
        $scopes = array_values(array_intersect(OidcAdminService::KEY_SCOPES, (array) $r->input('keyScopes', [])));
        if (! $scopes) {
            throw ApiError::make(422, 'scopes', t('api.oidc.keyScopes'), ['keyScopes' => t('api.oidc.required')]);
        }
        $res = $this->admin->createKey($me, self::id($r->input('clientId')), $scopes, Check::int($r->input('days'), 'days', 1, 365));

        return redirect(href('K-20'))->with('qlm_k20', ['kind' => 'key', ...$res]);
    }

    public function revokeKey(Request $r)
    {
        $me = $this->ustad($r);
        $this->admin->revokeKey($me, self::id($r->input('keyId')));

        return redirect(href('K-20'));
    }
}
