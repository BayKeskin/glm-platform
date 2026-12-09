<?php

use App\Http\Controllers\Studio\AfterPublishController as A;
use App\Http\Controllers\Studio\StudioController as S;
use App\Support\Screens;
use Illuminate\Support\Facades\Route;

// Stüdyo yazımı (P3): S-01…S-05, S-08. Eser kimliği UUID, bölüm numarası sayı; başkasının eseri 404.
Route::get(Screens::pattern('S-01'), [S::class, 'home'])->name('S-01');
Route::get(Screens::pattern('S-02'), [S::class, 'wizard'])->name('S-02');
Route::post(Screens::pattern('S-02'), [S::class, 'create'])->middleware('throttle:gonderim');
Route::get(Screens::pattern('S-03'), [S::class, 'work'])->name('S-03')->whereUuid('workId');
Route::post(Screens::pattern('S-03'), [S::class, 'patch'])->whereUuid('workId')->middleware('throttle:kimlik');
Route::get(Screens::pattern('S-08'), [S::class, 'calendar'])->name('S-08')->whereUuid('workId');
Route::get(Screens::pattern('S-04'), [S::class, 'editor'])->name('S-04')->whereUuid('workId')->whereNumber('partNo');
Route::post(Screens::pattern('S-04'), [S::class, 'save'])->whereUuid('workId')->whereNumber('partNo')->middleware('throttle:taslak');
Route::post(Screens::pattern('S-04').'/sil', [S::class, 'remove'])->whereUuid('workId')->whereNumber('partNo');
Route::get(Screens::pattern('S-05'), [S::class, 'check'])->name('S-05')->whereUuid('workId')->whereNumber('partNo');
Route::post(Screens::pattern('S-05'), [S::class, 'submit'])->whereUuid('workId')->whereNumber('partNo')->middleware('throttle:gonderim');
Route::post(Screens::pattern('S-04').'/zamanla', [S::class, 'reschedule'])->whereUuid('workId')->whereNumber('partNo')->middleware('throttle:kimlik');
Route::post(Screens::pattern('S-04').'/zamanlama-iptal', [S::class, 'cancelSchedule'])->whereUuid('workId')->whereNumber('partNo');

// Denetim durumu ve yazım düzeltmesi (P4): S-06, S-07.
Route::get(Screens::pattern('S-06'), [S::class, 'reviewStatus'])->name('S-06')->whereUuid('workId')->whereNumber('partNo');
Route::post(Screens::pattern('S-06').'/geri-al', [S::class, 'withdraw'])->whereUuid('workId')->whereNumber('partNo');
Route::get(Screens::pattern('S-07'), [S::class, 'typoForm'])->name('S-07')->whereUuid('workId')->whereNumber('partNo');
Route::post(Screens::pattern('S-07'), [S::class, 'typoSubmit'])->whereUuid('workId')->whereNumber('partNo')->middleware('throttle:gonderim');

// Yayından sonra (P5): S-09 istatistik, S-10 yorumlar, S-11 itiraz, S-15 geri çekme.
Route::get(Screens::pattern('S-09'), [A::class, 'stats'])->name('S-09')->whereUuid('workId');
Route::get(Screens::pattern('S-10'), [A::class, 'commentsPage'])->name('S-10');
Route::post(Screens::pattern('S-10').'/{commentId}/yanit', [A::class, 'reply'])->whereUuid('commentId')->middleware('throttle:gonderim');
Route::post(Screens::pattern('S-10').'/{commentId}/gizle', [A::class, 'hide'])->whereUuid('commentId')->middleware('throttle:kimlik');
Route::get(Screens::pattern('S-11'), [A::class, 'appealForm'])->name('S-11')->whereUuid('decisionId');
Route::post(Screens::pattern('S-11'), [A::class, 'appealFile'])->whereUuid('decisionId')->middleware('throttle:gonderim');
Route::post(Screens::pattern('S-11').'/geri-cek', [A::class, 'appealWithdraw'])->whereUuid('decisionId')->middleware('throttle:kimlik');
Route::get(Screens::pattern('S-15'), [A::class, 'retireForm'])->name('S-15')->whereUuid('workId');
Route::post(Screens::pattern('S-15'), [A::class, 'retire'])->whereUuid('workId')->middleware('throttle:kimlik');
