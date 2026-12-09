<?php

namespace App\Modules\Admin;

use App\Support\ApiError;
use App\Support\Secrets;

/** Yönetim formlarının alan denetimi (contracts/admin.ts zod şemalarının karşılığı). Hata alanı işaretler. */
final class Check
{
    private static function fail(string $field, string $msg): never
    {
        throw ApiError::make(422, 'validation', t('api.admin.validation'), [$field => $msg]);
    }

    /** Kırpılmış metin, uzunluk sınırıyla. */
    public static function text(mixed $v, string $field, int $min, int $max): string
    {
        $s = is_string($v) ? trim($v) : '';
        $n = mb_strlen($s);

        return $n < $min || $n > $max ? self::fail($field, t('api.admin.fieldLength', ['min' => $min, 'max' => $max])) : $s;
    }

    /** İsteğe bağlı metin: boşsa null. */
    public static function optText(mixed $v, string $field, int $max, int $min = 1): ?string
    {
        $s = is_string($v) ? trim($v) : '';

        return $s === '' ? null : self::text($s, $field, $min, $max);
    }

    /** Gerekçe: 5–500 karakter. */
    public static function reason(mixed $v, string $field = 'reason'): string
    {
        return self::text($v, $field, 5, 500);
    }

    public static function date(mixed $v, string $field = 'date'): string
    {
        $s = is_string($v) ? $v : '';
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) || ! checkdate((int) substr($s, 5, 2), (int) substr($s, 8, 2), (int) substr($s, 0, 4))) {
            self::fail($field, t('api.admin.fieldDate'));
        }

        return $s;
    }

    public static function optDate(mixed $v, string $field): ?string
    {
        return is_string($v) && $v !== '' ? self::date($v, $field) : null;
    }

    /** Tarih ve saat (ISO ya da yerel giriş "2027-03-12T10:00"); programın saat dilimiyle yorumlanır. */
    public static function dateTime(mixed $v, string $field, string $tz = 'Europe/Istanbul'): \DateTimeImmutable
    {
        $s = is_string($v) ? trim($v) : '';
        try {
            if ($s === '' || ! preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}/', $s)) {
                throw new \Exception;
            }

            return (new \DateTimeImmutable($s, new \DateTimeZone($tz)))->setTimezone(new \DateTimeZone('UTC'));
        } catch (\Exception) {
            self::fail($field, t('api.admin.fieldDateTime'));
        }
    }

    public static function optDateTime(mixed $v, string $field, string $tz = 'Europe/Istanbul'): ?\DateTimeImmutable
    {
        return is_string($v) && trim($v) !== '' ? self::dateTime($v, $field, $tz) : null;
    }

    /** @param string[] $allowed */
    public static function enum(mixed $v, string $field, array $allowed): string
    {
        return is_string($v) && in_array($v, $allowed, true) ? $v : self::fail($field, t('api.admin.fieldChoice'));
    }

    public static function int(mixed $v, string $field, int $min, int $max): int
    {
        $ok = is_int($v) || (is_string($v) && preg_match('/^-?\d+$/', trim($v)));
        $n = $ok ? (int) $v : 0;

        return $ok && $n >= $min && $n <= $max ? $n : self::fail($field, t('api.admin.fieldRange', ['min' => $min, 'max' => $max]));
    }

    public static function num(mixed $v, string $field, float $min, float $max): float
    {
        $s = is_string($v) ? str_replace(',', '.', trim($v)) : $v;
        $ok = is_int($s) || is_float($s) || (is_string($s) && is_numeric($s));

        return $ok && (float) $s >= $min && (float) $s <= $max ? (float) $s
            : self::fail($field, t('api.admin.fieldRange', ['min' => $min, 'max' => $max]));
    }

    public static function bool(mixed $v): bool
    {
        return $v === true || $v === 'on' || $v === '1' || $v === 1 || $v === 'true';
    }

    public static function uuid(mixed $v, string $field): string
    {
        return is_string($v) && Secrets::isUuid($v) ? $v : self::fail($field, t('api.admin.fieldChoice'));
    }

    /** https ile başlayan, en çok 500 karakterlik adres (HttpsUrl). */
    public static function https(mixed $v, string $field): string
    {
        $s = is_string($v) ? trim($v) : '';
        $ok = mb_strlen($s) <= 500 && str_starts_with($s, 'https://') && filter_var($s, FILTER_VALIDATE_URL) !== false
            && ! preg_match('/[\s<>"\\\\]/', $s);

        return $ok ? $s : self::fail($field, t('api.admin.fieldHttps'));
    }

    /** İsteğe bağlı tam sayı: boşsa null. */
    public static function optInt(mixed $v, string $field, int $min, int $max): ?int
    {
        return $v === null || $v === '' ? null : self::int($v, $field, $min, $max);
    }
}
