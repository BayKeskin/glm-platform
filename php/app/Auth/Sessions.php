<?php

namespace App\Auth;

use App\Support\Clock;
use App\Support\Secrets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Cookie as SymfonyCookie;

/**
 * Oturumlar. Jeton yalnızca çerezde (HttpOnly, Secure, SameSite=Lax) durur; veritabanında özeti tutulur.
 * Laravel'in kendi oturumu (qlm_web) yalnızca CSRF ve tek seferlik iletiler içindir, kimlik taşımaz.
 */
final class Sessions
{
    private const TOUCH_AFTER_SECONDS = 300;

    private const DEV_COOKIE = 'qlm_dev';

    public static function resolve(Request $r): ?SessionRef
    {
        if (config('qlm.dev_auth') && ($pen = $r->cookie(self::DEV_COOKIE))) {
            $row = DB::table('profiles')->join('accounts', 'accounts.id', '=', 'profiles.account_id')
                ->where('profiles.pen_name', $pen)->where('accounts.status', '!=', 'closed')
                ->select('accounts.id', 'accounts.status')->first();

            // Gerçek oturum gibi: veli onayı bekleyen ve askıdaki hesaplar da açılır, durumlarıyla.
            return $row ? new SessionRef($row->id, null, $row->status) : null;
        }
        $token = $r->cookie(config('qlm.session_cookie'));
        if (! is_string($token) || $token === '') {
            return null;
        }
        $now = Clock::db();
        $row = DB::table('sessions')->join('accounts', 'accounts.id', '=', 'sessions.account_id')
            ->where('sessions.token_hash', Secrets::sha256($token))
            ->whereNull('sessions.revoked_at')
            ->where('sessions.expires_at', '>', $now)
            ->where('accounts.status', '!=', 'closed')
            ->select('sessions.id', 'sessions.last_seen_at', 'accounts.id as account_id', 'accounts.status')
            ->first();
        if (! $row) {
            return null;
        }
        if (Clock::now()->getTimestamp() - Clock::parse($row->last_seen_at)->getTimestamp() > self::TOUCH_AFTER_SECONDS) {
            DB::table('sessions')->where('id', $row->id)->update(['last_seen_at' => $now]);
        }

        return new SessionRef($row->account_id, $row->id, $row->status);
    }

    /** Yeni oturum açar ve çerezi kuyruğa ekler. */
    public static function start(string $accountId, ?string $userAgent = null, ?string $deviceId = null): string
    {
        $token = Secrets::newToken();
        $id = Secrets::uuid();
        $days = (int) config('qlm.session_days', 30);
        DB::table('sessions')->insert([
            'id' => $id,
            'account_id' => $accountId,
            'device_id' => $deviceId,
            'token_hash' => Secrets::sha256($token),
            'user_agent' => $userAgent ? mb_substr($userAgent, 0, 300) : null,
            'created_at' => Clock::db(),
            'last_seen_at' => Clock::db(),
            'expires_at' => Clock::db(Clock::now()->modify("+{$days} days")),
        ]);
        DB::table('accounts')->where('id', $accountId)->update(['last_login_at' => Clock::db()]);
        Cookie::queue(self::cookie($token, $days * 1440));

        return $id;
    }

    public static function end(Request $r): void
    {
        $token = $r->cookie(config('qlm.session_cookie'));
        if (is_string($token) && $token !== '') {
            DB::table('sessions')->where('token_hash', Secrets::sha256($token))->whereNull('revoked_at')
                ->update(['revoked_at' => Clock::db()]);
        }
        Cookie::queue(Cookie::forget(config('qlm.session_cookie')));
        Cookie::queue(Cookie::forget(self::DEV_COOKIE));
    }

    /** Bir hesabın bütün oturumlarını kapatır (parola değişikliği, askıya alma). */
    public static function revokeAll(string $accountId, ?string $exceptSessionId = null): void
    {
        DB::table('sessions')->where('account_id', $accountId)->whereNull('revoked_at')
            ->when($exceptSessionId, fn ($q) => $q->where('id', '!=', $exceptSessionId))
            ->update(['revoked_at' => Clock::db()]);
    }

    public static function devLogin(string $penName): void
    {
        Cookie::queue(self::cookie($penName, 60 * 24, self::DEV_COOKIE));
    }

    private static function cookie(string $value, int $minutes, ?string $name = null): SymfonyCookie
    {
        return Cookie::make($name ?? config('qlm.session_cookie'), $value, $minutes, '/', null,
            (bool) config('session.secure'), true, false, 'lax');
    }
}
