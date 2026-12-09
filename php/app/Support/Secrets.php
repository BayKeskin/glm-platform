<?php

namespace App\Support;

/** Parola, jeton ve kodlar. Veritabanında jeton ve kodların yalnızca özeti durur. */
final class Secrets
{
    /** Parola özeti: Argon2id (yoksa bcrypt). Girdi NFKC ile normalleştirilir. */
    public static function hashPassword(string $password): string
    {
        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;

        return password_hash(self::norm($password), $algo);
    }

    public static function verifyPassword(string $password, ?string $stored): bool
    {
        if (! $stored) {
            // Zamanlama farkı bırakmamak için boş karşılaştırma da bir özet doğrular.
            password_verify($password, '$2y$10$abcdefghijklmnopqrstuuK0Q7r0xYbXvN4c3jvQ2fOq5w3d9vT6');

            return false;
        }

        return password_verify(self::norm($password), $stored);
    }

    public static function needsRehash(string $stored): bool
    {
        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;

        return password_needs_rehash($stored, $algo);
    }

    public static function sha256(string $s): string
    {
        return hash('sha256', $s);
    }

    /** 32 bayt rastgele, base64url. */
    public static function newToken(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    /** Altı haneli kod. */
    public static function newCode(): string
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    public static function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0F) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3F) | 0x80);
        $h = bin2hex($b);

        return substr($h, 0, 8).'-'.substr($h, 8, 4).'-'.substr($h, 12, 4).'-'.substr($h, 16, 4).'-'.substr($h, 20);
    }

    public static function isUuid(mixed $s): bool
    {
        return is_string($s) && (bool) preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $s);
    }

    private static function norm(string $s): string
    {
        return class_exists(\Normalizer::class) ? (\Normalizer::normalize($s, \Normalizer::FORM_KC) ?: $s) : $s;
    }
}
