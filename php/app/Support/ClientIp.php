<?php

namespace App\Support;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * İsteğin ziyaretçi IP'si. Cloudflare önündeyken bağlantı Cloudflare'den gelir; o durumda ve yalnızca o
 * durumda CF-Connecting-IP başlığına güvenilir. Hız sınırı Cloudflare'dedir; bu değer günlük ve hesap dışı
 * sınırlar içindir.
 */
final class ClientIp
{
    public static function of(Request $r): ?string
    {
        $remote = $r->server('REMOTE_ADDR');
        $given = $r->header('CF-Connecting-IP');
        $trusted = config('qlm.trusted_proxies', []);
        if ($remote && $given && $trusted && IpUtils::checkIp($remote, $trusted)) {
            $ip = trim($given);
            if (filter_var($ip, FILTER_VALIDATE_IP)) {
                return $ip;
            }
        }

        return $remote ?: null;
    }
}
