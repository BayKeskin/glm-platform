<?php

use App\Http\Controllers\Account\AccountController;
use App\Http\Controllers\Account\AuthController;
use App\Support\Screens;
use Illuminate\Support\Facades\Route;

// Hesap ve giriş (P2). Ek eylemler ekran yolunun altında; kimlik denemesi yapılan uçlarda IP sınırı (Cloudflare'e ek).
Route::get(Screens::pattern('H-01'), [AuthController::class, 'welcome'])->name('H-01');
Route::post(Screens::pattern('H-01'), [AuthController::class, 'welcomePost']);
Route::post(Screens::pattern('H-01').'/bekleme-listesi', [AuthController::class, 'waitlist'])->middleware('throttle:gonderim');
Route::get(Screens::pattern('H-02'), [AuthController::class, 'register'])->name('H-02');
Route::post(Screens::pattern('H-02'), [AuthController::class, 'registerPost'])->middleware('throttle:kimlik');
Route::get(Screens::pattern('H-03'), [AuthController::class, 'verifyPage'])->name('H-03');
Route::post(Screens::pattern('H-03'), [AuthController::class, 'verifyPost'])->middleware('throttle:kimlik');
Route::post(Screens::pattern('H-03').'/yeniden', [AuthController::class, 'resend'])->middleware('throttle:gonderim');
Route::get(Screens::pattern('H-10'), [AuthController::class, 'login'])->name('H-10');
Route::post(Screens::pattern('H-10'), [AuthController::class, 'loginPost'])->middleware('throttle:kimlik');
Route::get(Screens::pattern('H-11'), [AuthController::class, 'reset'])->name('H-11');
Route::post(Screens::pattern('H-11'), [AuthController::class, 'resetRequest'])->middleware('throttle:gonderim');
Route::post(Screens::pattern('H-11').'/yeni', [AuthController::class, 'resetConfirm'])->middleware('throttle:gonderim');

Route::get(Screens::pattern('H-08'), [AccountController::class, 'profile'])->name('H-08');
Route::post(Screens::pattern('H-08'), [AccountController::class, 'profilePost']);
Route::get(Screens::pattern('H-09'), [AccountController::class, 'terms'])->name('H-09');
Route::post(Screens::pattern('H-09'), [AccountController::class, 'termsPost']);
Route::get(Screens::pattern('H-12'), [AccountController::class, 'settings'])->name('H-12');
Route::post(Screens::pattern('H-12'), [AccountController::class, 'settingsPost']);
Route::post(Screens::pattern('H-12').'/sifre', [AccountController::class, 'passwordPost'])->middleware('throttle:gonderim');
Route::post(Screens::pattern('H-12').'/adres', [AccountController::class, 'contactPost'])->middleware('throttle:gonderim');
Route::post(Screens::pattern('H-12').'/adres/kod', [AccountController::class, 'contactVerifyPost'])->middleware('throttle:kimlik');
Route::post(Screens::pattern('H-12').'/oturum', [AccountController::class, 'revokeSession']);
Route::get(Screens::pattern('H-13'), [AccountController::class, 'notifications'])->name('H-13');
Route::post(Screens::pattern('H-13'), [AccountController::class, 'notificationsPost']);
