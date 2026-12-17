<?php

namespace App\Auth;

use App\Support\Secrets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

/**
 * Hesap akışının çerezleri (lib/session.ts karşılığı). Hepsi HttpOnly; değerler adres çubuğuna yazılmaz.
 * qlm_device: yeni cihaz doğrulaması için cihaz anahtarı (sunucuda yalnızca özeti).
 * qlm_challenge: kod bekleyen doğrulama isteği. qlm_age_block: yaş engeline takılan cihaz (1 gün).
 * qlm_region / qlm_lang: karşılama ekranındaki seçim. qlm_reset: şifre sıfırlama jetonu (adres çubuğundan alınır).
 */
final class Flow
{
    private const DAY = 1440;

    public static function deviceKey(Request $r): string
    {
        $have = $r->cookie('qlm_device');
        if (is_string($have) && preg_match('/^[\w-]{16,100}$/', $have)) {
            return $have;
        }
        $key = Secrets::newToken();
        self::set('qlm_device', $key, 5 * 365 * self::DAY);

        return $key;
    }

    public static function challenge(Request $r): ?string
    {
        $v = $r->cookie('qlm_challenge');

        return Secrets::isUuid($v) ? $v : null;
    }

    public static function setChallenge(string $id): void
    {
        self::set('qlm_challenge', $id, 15);
    }

    public static function clearChallenge(): void
    {
        Cookie::queue(Cookie::forget('qlm_challenge'));
    }

    public static function ageBlocked(Request $r): bool
    {
        return $r->cookie('qlm_age_block') === '1';
    }

    public static function setAgeBlock(): void
    {
        self::set('qlm_age_block', '1', self::DAY);
    }

    public static function region(Request $r): string
    {
        $v = $r->cookie('qlm_region');

        return is_string($v) && preg_match('/^[A-Z]{2}$/', $v) ? $v : 'TR';
    }

    public static function language(Request $r): ?string
    {
        $v = $r->cookie('qlm_lang');

        return is_string($v) && preg_match('/^[a-z]{2,3}(-[A-Za-z]{2,4})?$/', $v) ? $v : null;
    }

    public static function setWelcome(?string $lang, string $region): void
    {
        if ($lang) {
            self::set('qlm_lang', $lang, 365 * self::DAY);
        }
        self::set('qlm_region', $region, 365 * self::DAY);
    }

    public static function resetToken(Request $r): ?string
    {
        $v = $r->cookie('qlm_reset');

        return is_string($v) && preg_match('/^[\w-]{20,200}$/', $v) ? $v : null;
    }

    public static function setResetToken(string $token): void
    {
        self::set('qlm_reset', $token, 30);
    }

    public static function clearResetToken(): void
    {
        Cookie::queue(Cookie::forget('qlm_reset'));
    }

    /** Veli onay sayfasından girişe ya da kayda giden veli (H-07, P4): oturumdan sonra onay sayfasına döner. */
    public static function guardianReturn(Request $r): ?string
    {
        $v = $r->cookie('qlm_guardian_return');

        return is_string($v) && preg_match('/^[\w-]{8,200}$/', $v) ? $v : null;
    }

    /** Veli onay sayfasından girişe/kayda giderken dönüş jetonu (1 gün). Jeton çerezde kalır, adres çubuğuna yazılmaz. */
    public static function setGuardianReturn(string $token): void
    {
        self::set('qlm_guardian_return', $token, self::DAY);
    }

    public static function clearGuardianReturn(): void
    {
        Cookie::queue(Cookie::forget('qlm_guardian_return'));
    }

    /** Tefrika hesabıyla giriş (H-16): girişten sonra izin ekranına dönülecek etkileşim (1 saat). */
    public static function oidcReturn(Request $r): ?string
    {
        $v = $r->cookie('qlm_oidc_return');

        return is_string($v) && preg_match('/^[\w-]{20,100}$/', $v) ? $v : null;
    }

    public static function setOidcReturn(string $uid): void
    {
        self::set('qlm_oidc_return', $uid, 60);
    }

    public static function clearOidcReturn(): void
    {
        Cookie::queue(Cookie::forget('qlm_oidc_return'));
    }

    /** Oturumdan sonra gidilecek ekran. */
    public static function afterAuth(Request $r, string $next): string
    {
        if ($next === 'home' && ($token = self::guardianReturn($r))) {
            return href('H-07', ['token' => $token]);
        }
        if ($next === 'home' && ($uid = self::oidcReturn($r))) {
            return href('H-16', ['uid' => $uid]);
        }

        return self::nextHref($next);
    }

    public static function nextHref(string $next): string
    {
        return match ($next) {
            'profile' => href('H-08'),
            'terms' => href('H-09'),
            'guardian' => href('H-05'),
            'guardian_waiting' => href('H-06'),
            'suspended' => href('H-15'),
            default => href('O-01'),
        };
    }

    private static function set(string $name, string $value, int $minutes): void
    {
        Cookie::queue(Cookie::make($name, $value, $minutes, '/', null, (bool) config('session.secure'), true, false, 'lax'));
    }
}
