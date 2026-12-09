<?php

use App\Http\Controllers\Guardian\GuardianController as G;
use App\Support\Screens;
use Illuminate\Support\Facades\Route;

// Yaş ve veli (P4): H-04…H-07, H-14, H-15, V-01, V-03. Veli onay sayfasında jeton yolda; Referrer-Policy no-referrer.
Route::get(Screens::pattern('H-04'), [G::class, 'age'])->name('H-04');
Route::get(Screens::pattern('H-05'), [G::class, 'info'])->name('H-05');
Route::post(Screens::pattern('H-05'), [G::class, 'invite'])->middleware('throttle:gonderim');
Route::get(Screens::pattern('H-06'), [G::class, 'waiting'])->name('H-06');
Route::post(Screens::pattern('H-06').'/yeniden', [G::class, 'resend'])->middleware('throttle:gonderim');
Route::post(Screens::pattern('H-06').'/kapat', [G::class, 'close']);
Route::get(Screens::pattern('H-07'), [G::class, 'consent'])->name('H-07')->middleware('throttle:kimlik');
Route::post(Screens::pattern('H-07'), [G::class, 'approve'])->middleware('throttle:kimlik');
Route::post(Screens::pattern('H-07').'/reddet', [G::class, 'reject'])->middleware('throttle:kimlik');
Route::post(Screens::pattern('H-07').'/hesap', [G::class, 'account']);
Route::get(Screens::pattern('H-14'), [G::class, 'myData'])->name('H-14');
Route::post(Screens::pattern('H-14'), [G::class, 'dataRequest'])->middleware('throttle:kimlik');
Route::post(Screens::pattern('H-14').'/vazgec', [G::class, 'withdrawRequest']);
Route::post(Screens::pattern('H-14').'/onay-geri-al', [G::class, 'revokeConsent']);
Route::get(Screens::pattern('H-15'), [G::class, 'suspended'])->name('H-15');
Route::get(Screens::pattern('V-01'), [G::class, 'panel'])->name('V-01');
Route::get(Screens::pattern('V-03'), [G::class, 'approvals'])->name('V-03');
Route::post(Screens::pattern('V-03').'/karar', [G::class, 'decideRequest'])->middleware('throttle:kimlik');
Route::post(Screens::pattern('V-03').'/geri-al', [G::class, 'revoke']);
