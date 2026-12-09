<?php

use App\Http\Controllers\Reader\EngagementController as E;
use App\Support\Screens;
use Illuminate\Support\Facades\Route;

// Okur katılımı (P3): oy ve yorum bölüm sayfasının sonunda (O-07 #oy, O-08 #yorumlar); eylemler bölüm kimliğiyle.
Route::post('bolum/{partId}/oy', [E::class, 'vote'])->middleware('throttle:kimlik');
Route::post('bolum/{partId}/oy/geri-al', [E::class, 'voteWithdraw'])->middleware('throttle:kimlik');
Route::post('bolum/{partId}/yorum', [E::class, 'comment'])->middleware('throttle:gonderim');
Route::post('bolum/{partId}/yorum/sil', [E::class, 'commentDelete'])->middleware('throttle:kimlik');
Route::post('bolum/{partId}/ilerleme', [E::class, 'progress'])->middleware('throttle:ilerleme');
Route::post(Screens::pattern('O-05').'/takip', [E::class, 'follow'])->middleware('throttle:kimlik');
Route::post(Screens::pattern('O-05').'/liste', [E::class, 'readingList'])->middleware('throttle:kimlik');
Route::post(Screens::pattern('O-12').'/gizle', [E::class, 'block'])->middleware('throttle:kimlik');

Route::get(Screens::pattern('O-09'), [E::class, 'report'])->name('O-09');
Route::post(Screens::pattern('O-09'), [E::class, 'reportPost'])->middleware('throttle:gonderim');
Route::get(Screens::pattern('O-10'), [E::class, 'searchPage'])->name('O-10')->middleware('throttle:arama');
Route::get(Screens::pattern('O-11'), [E::class, 'library'])->name('O-11');
Route::get(Screens::pattern('O-12'), [E::class, 'author'])->name('O-12');
Route::get(Screens::pattern('O-13'), [E::class, 'notifications'])->name('O-13');
Route::get(Screens::pattern('O-13').'/{id}', [E::class, 'notificationOpen'])->whereUuid('id');
Route::post(Screens::pattern('O-13').'/okundu', [E::class, 'notificationsReadAll']);
