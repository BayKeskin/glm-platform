<?php

use App\Http\Middleware\ResolveSession;
use App\Http\Middleware\SecurityHeaders;
use App\Support\ApiError;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

// Forma geri dönerken eski değer olarak taşınmayan alanlar (şifre, kod, bağlantı jetonu).
defined('SECRET_INPUTS') || define('SECRET_INPUTS', ['password', 'password2', 'current', 'next', 'next2', 'code', 'bag', '_token']);

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [ResolveSession::class, SecurityHeaders::class]);
        // Oturum jetonu ve geliştirme çerezi şifrelenmez: yalnızca HttpOnly çerezde durur, özeti veritabanındadır.
        $middleware->encryptCookies(except: ['qlm_oturum', 'qlm_dev']);
        // OpenID Connect jeton uçları ve açık arayüz tarayıcı formu değildir: CSRF yerine istemci kimliği ve anahtar denetlenir.
        $middleware->validateCsrfTokens(except: ['oidc/token', 'oidc/token/revocation', 'oidc/me', 'v1/open/*']);
        // Cloudflare'in arkasında: şema X-Forwarded-Proto'dan (IP için ClientIp kullanılır). Ana makine üstbilgisine
        // güvenilmez; mutlak bağlantılar (şifre sıfırlama e-postası) APP_URL'den kurulur (AppServiceProvider).
        $middleware->trustProxies(at: '*', headers: Request::HEADER_X_FORWARDED_PROTO);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontReport([ApiError::class]);

        $exceptions->render(function (ApiError $e, Request $r) {
            if ($r->is('v1/*') || $r->expectsJson()) {
                return response()->json($e->toArray(), $e->status);
            }
            if (($r->isMethod('GET') || $r->isMethod('HEAD')) && $e->status === 401) {
                return redirect(href('H-10'));
            }
            if ($r->isMethod('GET') || $r->isMethod('HEAD')) {
                return response()->view('errors.page', ['status' => $e->status, 'message' => $e->getMessage(), 'viewer' => null], $e->status);
            }

            // Form gönderimi: aynı sayfaya, formun üstünde iki cümlelik hata ve alan hatalarıyla.
            return back()->withInput($r->except(SECRET_INPUTS))
                ->with('qlm_error', $e->getMessage())->with('qlm_fields', $e->fields)->with('qlm_extra', $e->extra)->with('qlm_form', $r->input('_form'));
        });

        $exceptions->render(function (TokenMismatchException $e, Request $r) {
            return back()->with('qlm_error', t('error.csrf'));
        });

        $exceptions->render(function (ValidationException $e, Request $r) {
            $fields = array_map(fn ($m) => $m[0], $e->errors());
            if ($r->is('v1/*') || $r->expectsJson()) {
                return response()->json(['error' => ['code' => 'invalid', 'message' => t('error.invalid'), 'fields' => $fields]], 400);
            }

            return back()->withInput($r->except(SECRET_INPUTS))
                ->with('qlm_error', t('error.invalid'))->with('qlm_fields', $fields)->with('qlm_form', $r->input('_form'));
        });

        $exceptions->render(function (Throwable $e, Request $r) {
            if ($e instanceof HttpExceptionInterface) {
                $status = $e->getStatusCode();
                if ($r->is('v1/*') || $r->expectsJson()) {
                    return response()->json(['error' => ['code' => $status === 404 ? 'not_found' : 'error', 'message' => t('error.http'.$status)]], $status);
                }

                return response()->view('errors.page', ['status' => $status, 'message' => t('error.http'.$status), 'viewer' => null], $status);
            }
            if (config('app.debug')) {
                return null;
            }
            // Beklenmeyen hata: olay numarası verilir, ayrıntı yalnızca günlükte.
            $incident = substr(bin2hex(random_bytes(4)), 0, 8);
            Log::error("olay {$incident}", ['exception' => $e]);
            if ($r->is('v1/*') || $r->expectsJson()) {
                return response()->json(['error' => ['code' => 'internal', 'message' => t('error.internal'), 'incident' => $incident]], 500);
            }

            return response()->view('errors.page', ['status' => 500, 'message' => t('error.internal'), 'incident' => $incident, 'viewer' => null], 500);
        });
    })->create();
