<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Güvenlik başlıkları. Satır içi betik ve stil yoktur (tasarım kuralı da satır içi stili yasaklar), bu yüzden
 * içerik güvenlik politikası yalnızca kendi kaynaklarımıza izin verir.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        $h = $response->headers;
        // Yanıt kendi (daha sıkı) politikasını koymuşsa o kalır (medya dosyası: sandbox). H-16 izin formu, gönderimden sonra
        // uygulamanın kayıtlı dönüş adresine yönlenir: yalnızca o köken form-action'a eklenir.
        if (! $h->has('Content-Security-Policy')) {
            $extra = $request->attributes->get('qlm.form_action');
            $formAction = "'self'".(is_string($extra) && preg_match('#^https?://[A-Za-z0-9.-]+(:\d+)?$#', $extra) ? ' '.$extra : '');
            $h->set('Content-Security-Policy', "default-src 'self'; img-src 'self' data:; style-src 'self'; script-src 'self'; font-src 'self'; connect-src 'self'; frame-ancestors 'none'; form-action {$formAction}; base-uri 'none'; object-src 'none'");
        }
        $h->set('X-Content-Type-Options', 'nosniff');
        $h->set('X-Frame-Options', 'DENY');
        // Ekran daha sıkı bir politika koymuşsa (H-07 jetonlu yol: no-referrer) o kalır.
        if (! $h->has('Referrer-Policy')) {
            $h->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        }
        $h->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), interest-cohort=()');
        if (config('qlm.production')) {
            $h->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }
        // İlk açılış yalnızca ekibe (davet kipi): arama motorları siteyi dizine almaz.
        if (config('qlm.registration') !== 'open') {
            $h->set('X-Robots-Tag', 'noindex, nofollow');
        }
        // Sayfalar kişiye özel üst çubuk taşır: ara bellekte (Cloudflare dahil) tutulmaz.
        if (str_starts_with((string) $h->get('Content-Type'), 'text/html')) {
            $h->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }
}
