<?php

use App\Http\Controllers\Panel\BoardController as B;
use App\Support\Screens;
use Illuminate\Support\Facades\Route;

// Kurul, itiraz, yorum denetimi ve şikâyet (P5): Y-04…Y-08. Görev ve çıkar çatışması denetimi serviste.
Route::get(Screens::pattern('Y-04'), [B::class, 'list'])->name('Y-04');
Route::get(Screens::pattern('Y-05'), [B::class, 'show'])->name('Y-05')->whereUuid('caseId');
Route::post(Screens::pattern('Y-05').'/oy', [B::class, 'vote'])->whereUuid('caseId')->middleware('throttle:kimlik');
Route::post(Screens::pattern('Y-05').'/cekil', [B::class, 'recuse'])->whereUuid('caseId')->middleware('throttle:kimlik');
Route::post(Screens::pattern('Y-05').'/kesinlestir', [B::class, 'finalize'])->whereUuid('caseId')->middleware('throttle:kimlik');
Route::get(Screens::pattern('Y-06'), [B::class, 'appeal'])->name('Y-06')->whereUuid('appealId');
Route::post(Screens::pattern('Y-06').'/sonuc', [B::class, 'appealResult'])->whereUuid('appealId')->middleware('throttle:kimlik');
Route::post(Screens::pattern('Y-06').'/kurul', [B::class, 'appealEscalate'])->whereUuid('appealId')->middleware('throttle:kimlik');
Route::get(Screens::pattern('Y-07'), [B::class, 'comments'])->name('Y-07');
Route::post(Screens::pattern('Y-07').'/{commentId}/karar', [B::class, 'commentDecide'])->whereUuid('commentId')->middleware('throttle:kimlik');
Route::post(Screens::pattern('Y-07').'/{commentId}/hak', [B::class, 'commentBan'])->whereUuid('commentId')->middleware('throttle:kimlik');
Route::post(Screens::pattern('Y-07').'/{commentId}/koruma', [B::class, 'commentSafeguarding'])->whereUuid('commentId')->middleware('throttle:gonderim');
Route::get(Screens::pattern('Y-08'), [B::class, 'reports'])->name('Y-08');
Route::post(Screens::pattern('Y-08').'/sonuc', [B::class, 'reportResolve'])->middleware('throttle:kimlik');
