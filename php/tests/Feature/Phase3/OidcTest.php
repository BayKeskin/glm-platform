<?php

namespace Tests\Feature\Phase3;

use App\Modules\Identity\Oidc\Jwt;
use App\Modules\Identity\Oidc\OidcAdminService;
use App\Modules\Identity\Oidc\OidcService;
use App\Support\Secrets;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Admin\AdminCase;

/** Tefrika hesabıyla giriş (oidc.test.ts): kod + PKCE, istemciye özel kimlik, çocuk hesabı, dış anahtarlar, açık arayüz. */
class OidcTest extends AdminCase
{
    private const CB = 'https://uygulama.example/donus';

    private function client(array $o = []): array
    {
        return app(OidcAdminService::class)->create($this->accountId('serpil'), ['name' => 'Sınama uygulaması', 'type' => 'web',
            'redirectUris' => [self::CB], 'scopes' => ['openid', 'nickname', 'email', 'age_band', 'offline_access', 'competition_record:read'],
            'allowsMinors' => false, ...$o]);
    }

    private static function pkce(): array
    {
        $v = Secrets::newToken().'abc';

        return [$v, Jwt::b64(hash('sha256', $v, true))];
    }

    private function authQuery(string $clientId, string $challenge, array $o = []): string
    {
        return '/oidc/auth?'.http_build_query(['client_id' => $clientId, 'redirect_uri' => self::CB, 'response_type' => 'code',
            'scope' => 'openid nickname email offline_access competition_record:read', 'state' => 'durum-1', 'nonce' => 'n-1',
            'code_challenge' => $challenge, 'code_challenge_method' => 'S256', ...$o]);
    }

    /** Etkileşimi tarayıcı anahtarıyla başlatır, kullanıcı onaylar; kodu döner. */
    private function codeFor(string $pen, string $clientId, string $challenge, array $o = []): string
    {
        $browser = Secrets::newToken();
        $res = app(OidcService::class)->authorize(array_merge(['client_id' => $clientId, 'redirect_uri' => self::CB, 'response_type' => 'code',
            'scope' => 'openid nickname email offline_access competition_record:read', 'state' => 'durum-1', 'nonce' => 'n-1',
            'code_challenge' => $challenge, 'code_challenge_method' => 'S256'], $o), $browser);
        $uid = basename($res['redirect']);
        $this->defaultCookies = [];
        $page = $this->as($pen)->withCookie(OidcService::BROWSER_COOKIE, $browser)->get(href('H-16', ['uid' => $uid]))->assertOk()
            ->assertSee(e('Sınama uygulaması'), false);
        // İzin formu gönderimden sonra yalnızca kayıtlı dönüş adresinin kökenine yönlenebilir
        $this->assertStringContainsString("form-action 'self' https://uygulama.example;", $page->headers->get('Content-Security-Policy'));
        $to = $this->as($pen)->withCookie(OidcService::BROWSER_COOKIE, $browser)->post(href('H-16', ['uid' => $uid]).'/onay')
            ->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith(self::CB.'?', $to);
        parse_str(parse_url($to, PHP_URL_QUERY), $q);
        $this->assertSame('durum-1', $q['state']);
        $this->assertSame(OidcService::issuer(), $q['iss']);

        return $q['code'];
    }

    private function token(array $c, array $body)
    {
        $this->defaultCookies = [];

        return $this->post('/oidc/token', ['client_id' => $c['id'], 'client_secret' => $c['secret'], ...$body]);
    }

    public function test_kod_ve_pkce_ile_giris_kimlik_jetonu_imzali_sub_istemciye_ozel_gercek_ad_yok(): void
    {
        $c = $this->client();
        [$verifier, $challenge] = self::pkce();
        $this->get('/oidc/.well-known/openid-configuration')->assertOk()->assertJsonPath('code_challenge_methods_supported', ['S256']);
        $this->get('/oidc/jwks')->assertOk()->assertJsonPath('keys.0.alg', 'ES256');
        // Tarayıcıdan /oidc/auth: etkileşime yönlenir ve tarayıcı çerezi kurulur
        $r = $this->get($this->authQuery($c['id'], $challenge));
        $r->assertRedirect();
        $this->assertStringContainsString('/oidc/etkilesim/', $r->headers->get('Location'));
        $r->assertCookie(OidcService::BROWSER_COOKIE);
        // Başka tarayıcıdan etkileşim açılmaz
        $uid = basename($r->headers->get('Location'));
        $this->defaultCookies = [];
        $this->as('zeynep')->withCookie(OidcService::BROWSER_COOKIE, Secrets::newToken())->get(href('H-16', ['uid' => $uid]))
            ->assertOk()->assertSee(e(t('identity.consent.expired')), false);

        $code = $this->codeFor('zeynep', $c['id'], $challenge);
        $this->token($c, ['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => self::CB, 'code_verifier' => 'yanlis-'.str_repeat('x', 40)])
            ->assertStatus(400)->assertJsonPath('error', 'invalid_grant');
        // Yanlış doğrulayıcı kodu tüketti: yeni kodla
        $code = $this->codeFor('zeynep', $c['id'], $challenge);
        $t = $this->token($c, ['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => self::CB, 'code_verifier' => $verifier])
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json();
        $claims = Jwt::verify($t['id_token']);
        $zeynep = $this->accountId('zeynep');
        $this->assertSame(OidcService::pairwiseSub($c['id'], $zeynep), $claims['sub']);
        $this->assertNotSame($zeynep, $claims['sub']);
        $this->assertSame($c['id'], $claims['aud']);
        $this->assertSame('n-1', $claims['nonce']);
        $this->assertArrayNotHasKey('name', $claims);
        $this->assertArrayHasKey('refresh_token', $t);
        // Kod ikinci kez kullanılamaz; çalınmış sayılır, jetonlar düşer
        $this->token($c, ['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => self::CB, 'code_verifier' => $verifier])
            ->assertStatus(400);
        $this->defaultCookies = [];
        $this->get('/oidc/me', ['Authorization' => 'Bearer '.$t['access_token']])->assertStatus(401);
        // Yeniden giriş: kullanıcı bilgisi kapsama göre; gerçek ad, doğum tarihi yok
        $t = $this->token($c, ['grant_type' => 'authorization_code', 'code' => $this->codeFor('zeynep', $c['id'], $challenge),
            'redirect_uri' => self::CB, 'code_verifier' => $verifier])->json();
        $this->defaultCookies = [];
        $me = $this->get('/oidc/me', ['Authorization' => 'Bearer '.$t['access_token']])->assertOk()->json();
        $this->assertSame('zeynep', $me['nickname']);
        $this->assertArrayNotHasKey('birthdate', $me);
        $this->assertArrayNotHasKey('name', $me);
        // Yenileme jetonu döner; eskisi bir daha kullanılamaz
        $r1 = $this->token($c, ['grant_type' => 'refresh_token', 'refresh_token' => $t['refresh_token']])->assertOk()->json();
        $this->assertNotSame($t['refresh_token'], $r1['refresh_token']);
        $this->token($c, ['grant_type' => 'refresh_token', 'refresh_token' => $t['refresh_token']])->assertStatus(400);
        // İstemci sırrı yanlışsa
        $this->token(['id' => $c['id'], 'secret' => 'yanlis'], ['grant_type' => 'refresh_token', 'refresh_token' => 'x'])->assertStatus(401);
        // Veritabanında jetonun kendisi değil özeti durur
        $this->assertFalse(DB::table('oidc_store')->where('id', $t['access_token'])->exists());
    }

    public function test_pkce_olmadan_ve_kayitsiz_adresle_yetkilendirme_reddedilir(): void
    {
        $c = $this->client();
        [, $challenge] = self::pkce();
        $loc = $this->get($this->authQuery($c['id'], $challenge, ['code_challenge' => '']))->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith(self::CB.'?error=invalid_request', $loc);
        $loc = $this->get($this->authQuery($c['id'], $challenge, ['code_challenge_method' => 'plain']))->headers->get('Location');
        $this->assertStringContainsString('error=invalid_request', $loc);
        $this->get($this->authQuery($c['id'], $challenge, ['redirect_uri' => 'https://saldirgan.example/cb']))->assertStatus(400);
        $this->get($this->authQuery(Secrets::uuid(), $challenge))->assertStatus(400);
        $this->assertStringContainsString('error=invalid_scope', $this->get($this->authQuery($c['id'], $challenge, ['scope' => 'nickname']))->headers->get('Location'));
        // Hizmet istemcisi kullanıcı girişi yapamaz
        $s = $this->client(['type' => 'service', 'redirectUris' => [], 'scopes' => ['openid']]);
        $this->get($this->authQuery($s['id'], $challenge))->assertStatus(400);
        // Yönetimde adres denetimi
        $this->assertSame('redirect_uris', $this->code(fn () => $this->client(['redirectUris' => ['http://uygulama.example/cb']])));
        $this->assertSame('redirect_uris', $this->code(fn () => $this->client(['redirectUris' => ['https://uygulama.example/cb#x']])));
        $this->assertSame('scopes', $this->code(fn () => $this->client(['type' => 'service', 'redirectUris' => [], 'scopes' => ['openid', 'email']])));
    }

    public function test_cocuk_hesabi_varsayilan_kapali_izinli_istemcide_yalniz_onayli_veliyle_ve_en_az_kapsamla(): void
    {
        $svc = app(OidcService::class);
        $child = $this->account('cocuk-oidc', '2013-06-01');
        $closed = DB::table('oauth_clients')->where('id', $this->client()['id'])->first();
        $req = ['openid', 'nickname', 'email', 'age_band', 'competition_record:read'];
        $this->assertSame('minors_closed', $svc->grantable($child, $closed, $req)['blocked']);
        $open = DB::table('oauth_clients')->where('id', $this->client(['allowsMinors' => true])['id'])->first();
        $this->assertSame('guardian_needed', $svc->grantable($child, $open, $req)['blocked']);
        DB::table('guardian_links')->insert(['id' => Secrets::uuid(), 'child_account_id' => $child, 'guardian_account_id' => $this->account('veli-oidc'),
            'status' => 'approved', 'guardian_contact' => 'veli-oidc@ornek.qlm', 'token_hash' => hash('sha256', Secrets::newToken()),
            'expires_at' => '2030-01-01 00:00:00']);
        $g = $svc->grantable($child, $open, $req);
        $this->assertNull($g['blocked']);
        $this->assertSame(['openid', 'nickname', 'age_band'], $g['scopes']);
        $this->assertSame('13-17', OidcService::ageBand(13));
        $this->assertSame('10-12', OidcService::ageBand(12));
        $this->assertSame('18+', OidcService::ageBand(18));
        // Askıdaki istemci
        DB::table('oauth_clients')->where('id', $open->id)->update(['status' => 'suspended']);
        $this->assertSame('client_suspended', $svc->grantable($child, DB::table('oauth_clients')->where('id', $open->id)->first(), $req)['blocked']);
    }

    public function test_yarisma_kaydi_yalniz_kapsamli_jetonla_ve_yalniz_yetiskine(): void
    {
        $c = $this->client();
        [$verifier, $challenge] = self::pkce();
        $t = $this->token($c, ['grant_type' => 'authorization_code', 'code' => $this->codeFor('zeynep', $c['id'], $challenge),
            'redirect_uri' => self::CB, 'code_verifier' => $verifier])->json();
        $this->defaultCookies = [];
        $rec = $this->get('/v1/open/me/competition-record', ['Authorization' => 'Bearer '.$t['access_token']])->assertOk()->json();
        $this->assertIsArray($rec['works']);
        foreach ($rec['works'] as $w) {
            $this->assertSame(['workId', 'title', 'genre', 'status', 'seasonYear'], array_keys($w));
        }
        // Kapsamsız jeton
        $t2 = $this->token($c, ['grant_type' => 'authorization_code', 'code' => $this->codeFor('zeynep', $c['id'], $challenge, ['scope' => 'openid nickname']),
            'redirect_uri' => self::CB, 'code_verifier' => $verifier])->json();
        $this->defaultCookies = [];
        $this->get('/v1/open/me/competition-record', ['Authorization' => 'Bearer '.$t2['access_token']])->assertStatus(403);
        $this->get('/v1/open/me/competition-record')->assertStatus(401);
        // Bağlantı kaldırılınca jeton geçersiz
        app(OidcService::class)->revoke($this->accountId('zeynep'), $c['id']);
        $this->get('/v1/open/me/competition-record', ['Authorization' => 'Bearer '.$t['access_token']])->assertStatus(401);
    }

    public function test_dis_anahtarlar_yalniz_ustad_ozet_saklanir_kapsam_ve_iptal_denetlenir(): void
    {
        $c = $this->client(['type' => 'service', 'redirectUris' => [], 'scopes' => ['openid']]);
        $adm = app(OidcAdminService::class);
        $this->assertSame('forbidden', $this->code(fn () => $adm->createKey($this->accountId('ahmet'), $c['id'], ['catalog:read'], 30)));
        $k = $adm->createKey($this->accountId('serpil'), $c['id'], ['catalog:read'], 30);
        $this->assertStringStartsWith('qlk_', $k['key']);
        $row = DB::table('api_keys')->where('id', $k['id'])->first();
        $this->assertSame(hash('sha256', $k['key']), $row->key_hash);
        $this->assertSame(substr($k['key'], 0, 8), $row->prefix);
        $this->assertTrue(DB::table('audit_log')->where('action', 'api_key.create')->where('subject_id', $k['id'])->exists());
        $h = ['Authorization' => 'Bearer '.$k['key']];
        $cat = $this->get('/v1/open/catalog?limit=2', $h)->assertOk()->json();
        $this->assertLessThanOrEqual(2, count($cat['works']));
        foreach ($cat['works'] as $w) {
            $this->assertArrayNotHasKey('authorAccountId', $w);
        }
        if ($cat['nextCursor']) {
            $this->get('/v1/open/catalog?limit=2&cursor='.$cat['nextCursor'], $h)->assertOk();
        }
        $this->assertSame(1, (int) DB::table('api_key_usage')->where('key_id', $k['id'])->value('calls') >= 1 ? 1 : 0);
        // Kapsam ihlali denetim kaydına yazılır
        $this->postJson('/v1/open/connections/closed', ['sub' => str_repeat('a', 40)], $h)->assertStatus(403);
        $this->assertTrue(DB::table('audit_log')->where('action', 'api_key.scope_violation')->where('subject_id', $k['id'])->exists());
        $this->get('/v1/open/catalog', ['Authorization' => 'Bearer qlk_'.str_repeat('x', 40)])->assertStatus(401);
        $adm->revokeKey($this->accountId('serpil'), $k['id']);
        $this->get('/v1/open/catalog', $h)->assertStatus(401);
        // Askıya alınan istemcinin anahtarı da geçersiz
        $k2 = $adm->createKey($this->accountId('serpil'), $c['id'], ['catalog:read'], 30);
        $adm->setStatus($this->accountId('serpil'), $c['id'], 'suspended', 'Sözleşme askıda, inceleme sürüyor.');
        $this->get('/v1/open/catalog', ['Authorization' => 'Bearer '.$k2['key']])->assertStatus(401);
        $this->assertSame('suspended', $this->code(fn () => $adm->createKey($this->accountId('serpil'), $c['id'], ['catalog:read'], 30)));
    }

    public function test_karsi_uygulamada_hesap_kapaninca_baglanti_kalkar_qlm_hesabi_surer(): void
    {
        $c = $this->client();
        [$verifier, $challenge] = self::pkce();
        $this->token($c, ['grant_type' => 'authorization_code', 'code' => $this->codeFor('zeynep', $c['id'], $challenge),
            'redirect_uri' => self::CB, 'code_verifier' => $verifier])->assertOk();
        $zeynep = $this->accountId('zeynep');
        $this->defaultCookies = [];
        $this->as('zeynep')->get(href('H-17'))->assertOk()->assertSee(e('Sınama uygulaması'), false);
        $k = app(OidcAdminService::class)->createKey($this->accountId('serpil'), $c['id'], ['connections:close'], 30);
        $this->defaultCookies = [];
        $this->postJson('/v1/open/connections/closed', ['sub' => OidcService::pairwiseSub($c['id'], $zeynep)], ['Authorization' => 'Bearer '.$k['key']])
            ->assertOk();
        $this->assertNotNull(DB::table('oauth_grants')->where('account_id', $zeynep)->where('client_id', $c['id'])->value('revoked_at'));
        $this->assertSame('active', DB::table('accounts')->where('id', $zeynep)->value('status'));
        $this->assertTrue(DB::table('notifications')->where('account_id', $zeynep)->where('kind', 'connection')->exists());
        $this->assertSame(0, DB::table('oidc_store')->whereIn('model', ['AccessToken', 'RefreshToken'])
            ->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(payload, '$.accountId')) = ?", [$zeynep])->count());
    }

    public function test_jwt_der_ve_ham_imza_donusumu(): void
    {
        $raw = random_bytes(64);
        $this->assertSame($raw, Jwt::derToRaw(Jwt::rawToDer($raw)));
        $raw2 = "\0\0".random_bytes(30)."\x80".random_bytes(31);
        $this->assertSame($raw2, Jwt::derToRaw(Jwt::rawToDer($raw2)));
        $jwt = Jwt::sign(['sub' => 'x']);
        $this->assertSame(['sub' => 'x'], Jwt::verify($jwt));
        $parts = explode('.', $jwt);
        $this->assertNull(Jwt::verify($parts[0].'.'.Jwt::b64('{"sub":"y"}').'.'.$parts[2]));
    }
}
