<?php

namespace App\Modules\Identity\Oidc;

use App\Support\Clock;
use App\Support\FieldCrypto;
use App\Support\Secrets;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * ES256 imza anahtarları ve kimlik jetonu (keys.ts karşılığı). Özel anahtar PEM olarak alan şifrelemesiyle saklanır;
 * genel anahtar JWK olarak JWKS'te yayımlanır. Döndürme: yeni anahtar eklenir (`createKey`), eskisi `retired_at` ile
 * kapatılana dek doğrulama için JWKS'te kalır; imza her zaman en yeni anahtarla atılır.
 */
final class Jwt
{
    /** P-256 genel anahtarının SubjectPublicKeyInfo öneki (sıkıştırılmamış nokta 04||x||y'den önce). */
    private const SPKI_P256 = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    public static function b64(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    public static function unb64(string $s): string
    {
        return (string) base64_decode(strtr($s, '-_', '+/'), true);
    }

    public static function createKey(): string
    {
        $k = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'])
            ?: throw new RuntimeException('EC anahtarı üretilemedi');
        openssl_pkey_export($k, $pem);
        $d = openssl_pkey_get_details($k);
        $kid = Secrets::uuid();
        $pub = ['kty' => 'EC', 'crv' => 'P-256', 'x' => self::b64(str_pad($d['ec']['x'], 32, "\0", STR_PAD_LEFT)),
            'y' => self::b64(str_pad($d['ec']['y'], 32, "\0", STR_PAD_LEFT)), 'kid' => $kid, 'use' => 'sig', 'alg' => 'ES256'];
        DB::table('oidc_signing_keys')->insert(['kid' => $kid, 'private_enc' => FieldCrypto::encrypt($pem, $kid),
            'public_jwk' => json_encode($pub), 'created_at' => Clock::db()]);

        return $kid;
    }

    /** @return list<array> yayımlanan genel anahtarlar, en yenisi önce. Hiç yoksa ilki üretilir. */
    public static function jwks(): array
    {
        $rows = DB::table('oidc_signing_keys')->whereNull('retired_at')->orderByDesc('created_at')->get(['kid', 'public_jwk']);
        if ($rows->isEmpty()) {
            self::createKey();

            return self::jwks();
        }

        return $rows->map(fn ($r) => json_decode($r->public_jwk, true))->all();
    }

    public static function sign(array $claims): string
    {
        self::jwks();
        $k = DB::table('oidc_signing_keys')->whereNull('retired_at')->orderByDesc('created_at')->first(['kid', 'private_enc']);
        $head = self::b64(json_encode(['alg' => 'ES256', 'typ' => 'JWT', 'kid' => $k->kid]));
        $body = self::b64(json_encode($claims, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $key = openssl_pkey_get_private(FieldCrypto::decrypt($k->private_enc, $k->kid)) ?: throw new RuntimeException('İmza anahtarı okunamadı');
        openssl_sign("{$head}.{$body}", $der, $key, OPENSSL_ALGO_SHA256);

        return "{$head}.{$body}.".self::b64(self::derToRaw($der));
    }

    /** İmzayı JWKS'teki anahtarla doğrular; geçerliyse yükü döner (sınamalar ve olası istemci araçları için). */
    public static function verify(string $jwt): ?array
    {
        $p = explode('.', $jwt);
        if (count($p) !== 3) {
            return null;
        }
        $head = json_decode(self::unb64($p[0]), true);
        $jwk = collect(self::jwks())->firstWhere('kid', $head['kid'] ?? null);
        if (! $jwk || ($head['alg'] ?? '') !== 'ES256') {
            return null;
        }
        $der = hex2bin(self::SPKI_P256).chr(4).self::unb64($jwk['x']).self::unb64($jwk['y']);
        $pem = "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END PUBLIC KEY-----\n";
        $ok = openssl_verify("{$p[0]}.{$p[1]}", self::rawToDer(self::unb64($p[2])), $pem, OPENSSL_ALGO_SHA256);

        return $ok === 1 ? json_decode(self::unb64($p[1]), true) : null;
    }

    /** OpenSSL'in DER (SEQUENCE{INTEGER r, INTEGER s}) imzasını JWS'in 64 baytlık r||s biçimine çevirir. */
    public static function derToRaw(string $der): string
    {
        $pos = 2;
        if (ord($der[1]) & 0x80) {
            $pos += ord($der[1]) & 0x7F;
        }
        $out = '';
        for ($i = 0; $i < 2; $i++) {
            $len = ord($der[$pos + 1]);
            $int = ltrim(substr($der, $pos + 2, $len), "\0");
            $out .= str_pad($int, 32, "\0", STR_PAD_LEFT);
            $pos += 2 + $len;
        }

        return $out;
    }

    public static function rawToDer(string $raw): string
    {
        if (strlen($raw) !== 64) {
            return '';
        }
        $int = function (string $b) {
            $b = ltrim($b, "\0");
            if ($b === '' || ord($b[0]) & 0x80) {
                $b = "\0".$b;
            }

            return "\x02".chr(strlen($b)).$b;
        };
        $seq = $int(substr($raw, 0, 32)).$int(substr($raw, 32));

        return "\x30".chr(strlen($seq)).$seq;
    }
}
