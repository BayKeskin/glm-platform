<?php

/*
 * Ekran yolları docs/ekranlar.json'dan gelir: Route::get(Screens::pattern('O-05'), ...)->name('O-05').
 * Yol elle yazılmaz; bağlantılar href('O-05', [...]) ile kurulur. Dilimler kendi dosyalarını ekler (routes/web/*.php).
 */

use App\Auth\Sessions;
use App\Http\Controllers\System\SetupController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/kurulum', [SetupController::class, 'show']);
Route::post('/kurulum', [SetupController::class, 'check']);

// Geliştirme oturumu: /dev/oturum?rumuz=serpil (yalnızca DEV_AUTH=1 ve canlı dışı).
Route::get('/dev/oturum', function (Request $r) {
    abort_unless(config('qlm.dev_auth'), 404);
    Sessions::devLogin((string) $r->query('rumuz', 'serpil'));

    return redirect(href('O-01'));
});

Route::match(['get', 'post'], '/cikis', function (Request $r) {
    // GET yalnızca onay sayfasına düşmesin diye kabul edilir; CSRF gerektirmeyen tek eylem çıkıştır.
    Sessions::end($r);

    return redirect(href('O-01'));
});

foreach (glob(__DIR__.'/web/*.php') ?: [] as $file) {
    require $file;
}
