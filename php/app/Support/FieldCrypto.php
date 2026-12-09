<?php

namespace App\Support;

use RuntimeException;

/**
 * Hassas alanların (gerçek ad) uygulama katmanında şifrelenmesi: AES-256-GCM.
 * Biçim: "enc:<anahtar sürümü>:<iv>:<etiket>:<şifreli metin>" (base64url). Ek doğrulama verisi olarak satırın
 * kimliği kullanılır; şifreli değer başka bir satıra kopyalanırsa çözülmez. Biçim TypeScript sürümüyle aynıdır.
 *
 * Anahtarlar sürümlüdür (FIELD_KEYS). Döndürme: yeni anahtar listenin başına eklenir, `php artisan qlm:alanlar`
 * eski sürümle yazılmış kayıtları yeniden şifreler, sonra eski anahtar listeden çıkarılır.
 */
final class FieldCrypto
{
    private const PREFIX = 'enc:';

    /** @var array{current:string, keys:array<string,string>}|null */
    private static ?array $ring = null;

    /** @return array{current:string, keys:array<string,string>} */
    public static function parseKeys(string $raw): array
    {
        $keys = [];
        $current = '';
        foreach (array_filter(array_map('trim', explode(',', $raw))) as $part) {
            [$ver, $b64] = array_pad(explode(':', $part, 2), 2, '');
            if (! preg_match('/^\d+$/', $ver) || $b64 === '') {
                throw new RuntimeException('FIELD_KEYS biçimi hatalı: "2:<base64>,1:<base64>"');
            }
            $key = base64_decode($b64, true);
            if ($key === false || strlen($key) !== 32) {
                throw new RuntimeException("FIELD_KEYS {$ver}. anahtar 32 bayt olmalı");
            }
            if (isset($keys[$ver])) {
                throw new RuntimeException("FIELD_KEYS {$ver}. sürüm iki kez yazılmış");
            }
            $keys[$ver] = $key;
            $current = $current ?: $ver;
        }

        return ['current' => $current, 'keys' => $keys];
    }

    /** @return array{current:string, keys:array<string,string>} */
    private static function ring(): array
    {
        if (self::$ring) {
            return self::$ring;
        }
        $r = self::parseKeys((string) config('qlm.field_keys'));
        if ($r['current'] === '') {
            if (config('qlm.production')) {
                throw new RuntimeException('FIELD_KEYS tanımlı değil; gerçek ad şifrelenemez');
            }
            // Yalnızca geliştirme ve sınama: sabit, gizli olmayan anahtar.
            $r = ['current' => '0', 'keys' => ['0' => hash('sha256', 'qlm-gelistirme-alan-anahtari', true)]];
        }

        return self::$ring = $r;
    }

    public static function reset(): void
    {
        self::$ring = null;
    }

    public static function isEncrypted(string $v): bool
    {
        return str_starts_with($v, self::PREFIX);
    }

    public static function keyVersion(string $v): ?string
    {
        return self::isEncrypted($v) ? (explode(':', $v)[1] ?? null) : null;
    }

    public static function currentVersion(): string
    {
        return self::ring()['current'];
    }

    public static function encrypt(string $plain, string $rowId, ?array $ring = null): string
    {
        $ring ??= self::ring();
        $key = $ring['keys'][$ring['current']];
        $iv = random_bytes(12);
        $tag = '';
        $ct = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, $rowId, 16);
        if ($ct === false) {
            throw new RuntimeException('Alan şifrelenemedi');
        }

        return self::PREFIX.$ring['current'].':'.self::b64($iv).':'.self::b64($tag).':'.self::b64($ct);
    }

    /** Şifreli değeri çözer. Düz metin (eski kayıt) olduğu gibi döner. */
    public static function decrypt(string $stored, string $rowId, ?array $ring = null): string
    {
        if (! self::isEncrypted($stored)) {
            return $stored;
        }
        $ring ??= self::ring();
        [, $ver, $iv, $tag, $ct] = array_pad(explode(':', $stored), 5, '');
        $key = $ring['keys'][$ver] ?? null;
        if ($key === null) {
            throw new RuntimeException("Alan anahtarı {$ver}. sürüm yüklü değil");
        }
        $plain = openssl_decrypt(self::unb64($ct), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, self::unb64($iv), self::unb64($tag), $rowId);
        if ($plain === false) {
            throw new RuntimeException('Alan çözülemedi');
        }

        return $plain;
    }

    public static function encryptNullable(?string $v, string $rowId): ?string
    {
        return $v === null ? null : self::encrypt($v, $rowId);
    }

    public static function decryptNullable(?string $v, string $rowId): ?string
    {
        return $v === null ? null : self::decrypt($v, $rowId);
    }

    private static function b64(string $b): string
    {
        return rtrim(strtr(base64_encode($b), '+/', '-_'), '=');
    }

    private static function unb64(string $s): string
    {
        return (string) base64_decode(strtr($s, '-_', '+/'));
    }
}
