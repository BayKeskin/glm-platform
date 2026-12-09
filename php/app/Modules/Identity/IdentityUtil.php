<?php

namespace App\Modules\Identity;

/** identity.util.ts karşılığı. */
final class IdentityUtil
{
    /** "ahmet@posta.com" → "a••••@posta.com"; "+905551112233" → "+90 ••• ••• •• 33". */
    public static function maskTarget(string $channel, string $target): string
    {
        if ($channel === 'email') {
            [$u, $d] = array_pad(explode('@', $target, 2), 2, '');

            return mb_substr($u, 0, 1).str_repeat('•', max(3, mb_strlen($u) - 1)).'@'.$d;
        }

        return substr($target, 0, 3).' ••• ••• •• '.substr($target, -2);
    }

    /** Telefonu E.164'e çevirir; çevrilemezse null. Ülke kodu yoksa bölgenin kodu (TR: +90) eklenir. */
    public static function normalizePhone(string $raw, string $regionCode): ?string
    {
        $digits = preg_replace('/[\s().-]/', '', $raw);
        if (preg_match('/^\+\d{8,15}$/', $digits)) {
            return $digits;
        }
        if ($regionCode === 'TR') {
            $d = preg_replace('/^0/', '', $digits);
            if (preg_match('/^5\d{9}$/', $d)) {
                return '+90'.$d;
            }
        }

        return null;
    }

    public static function normalizeEmail(string $raw): string
    {
        return mb_strtolower(trim($raw));
    }

    public static function isEmail(string $s): bool
    {
        return (bool) preg_match('/^[^@\s]+@[^@\s]+\.[^@\s]+$/', $s);
    }

    /** "Windows · Chrome" gibi kısa cihaz adı; ham kullanıcı aracısı gösterilmez. */
    public static function deviceLabel(?string $ua): string
    {
        if (! $ua) {
            return t('api.device.unknown');
        }
        $os = match (true) {
            (bool) preg_match('/iPhone|iPad/', $ua) => 'iPhone',
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Mac OS') => 'Mac',
            str_contains($ua, 'Linux') => 'Linux',
            default => t('api.device.os'),
        };
        $br = match (true) {
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'Firefox/') => 'Firefox',
            str_contains($ua, 'Chrome/') => 'Chrome',
            str_contains($ua, 'Safari/') => 'Safari',
            default => t('api.device.browser'),
        };

        return "{$os} · {$br}";
    }

    /** "Serpil Özcan" → "Serpil ÖZCAN": soyadı dile göre büyük harfle (Türkçede i → İ). */
    public static function formatDisplayName(string $realName, string $locale = 'tr'): string
    {
        $parts = preg_split('/\s+/u', trim($realName));
        if (count($parts) < 2) {
            return trim($realName);
        }
        $last = array_pop($parts);
        $upper = class_exists(\Transliterator::class) && $locale === 'tr'
            ? \Transliterator::create('tr-Upper')?->transliterate($last) ?? mb_strtoupper($last)
            : mb_strtoupper($last);

        return implode(' ', $parts).' '.$upper;
    }
}
