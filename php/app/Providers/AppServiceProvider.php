<?php

namespace App\Providers;

use App\Auth\ViewerResolver;
use App\Mail\LogMailer;
use App\Mail\Mailer;
use App\Mail\SmtpMailer;
use App\Modules\Ai\AiProvider;
use App\Modules\Identity\IdentityService;
use App\Support\ClientIp;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // E-posta: MAIL_MAILER=log ise günlüğe (geliştirme; canlıda hata verir), değilse Laravel posta katmanı (SMTP).
        $this->app->singleton(Mailer::class, fn () => config('mail.default') === 'log' ? new LogMailer : new SmtpMailer);
        $this->app->singleton(ViewerResolver::class, IdentityService::class);
        // Yapay zekâ sağlayıcısı yalnızca geçitte (AiGateway) kullanılır; anahtar yoksa NoProvider.
        $this->app->singleton(AiProvider::class, fn () => AiProvider::fromConfig());
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // E-postadaki mutlak bağlantılar isteğin Host üstbilgisinden değil APP_URL'den kurulur (bağlantı zehirleme).
        if ($root = config('app.url')) {
            URL::forceRootUrl($root);
            if (str_starts_with($root, 'https://')) {
                URL::forceScheme('https');
            }
        }
        // İstek sınırları gerçek istemci adresine göre (Cloudflare'in arkasında ClientIp). Asıl sınır Cloudflare'dedir;
        // bunlar ikinci kattır. kimlik: giriş, kod ve şifre uçları; gonderim: bekleme listesi, sıfırlama isteği.
        RateLimiter::for('kimlik', fn (Request $r) => Limit::perMinute(30)->by('k:'.ClientIp::of($r)));
        RateLimiter::for('gonderim', fn (Request $r) => Limit::perMinute(10)->by('g:'.ClientIp::of($r)));
        // ilerleme: okuma sayfası 15 saniyede bir bildirir; arama: sorgu başına tam tarama, kaba tarama sınırı.
        RateLimiter::for('ilerleme', fn (Request $r) => Limit::perMinute(30)->by('i:'.ClientIp::of($r)));
        // taslak: editör 1,5 saniyelik durakla otomatik kaydeder; hesap başına sınır.
        RateLimiter::for('taslak', fn (Request $r) => Limit::perMinute(90)->by('t:'.($r->attributes->get('qlm.session')?->accountId ?? ClientIp::of($r))));
        // Açık arayüz ve jeton ucu: istemci başına değil IP başına (anahtar kaba kuvvetine karşı).
        RateLimiter::for('acik', fn (Request $r) => Limit::perMinute(120)->by('o:'.ClientIp::of($r)));
        RateLimiter::for('arama', fn (Request $r) => Limit::perMinute(30)->by('a:'.ClientIp::of($r)));
    }
}
