<?php

use App\Http\Controllers\Panel\ReviewController as R;
use App\Support\Screens;
use Illuminate\Support\Facades\Route;

// Yayın denetimi (P4): Y-01, Y-02, Y-03, Y-10, Y-12. Görev denetimi denetleyicide ve serviste.
Route::get(Screens::pattern('Y-01'), [R::class, 'queue'])->name('Y-01');
Route::post(Screens::pattern('Y-01').'/siradaki', [R::class, 'next'])->middleware('throttle:kimlik');
Route::get(Screens::pattern('Y-02'), [R::class, 'inspect'])->name('Y-02')->whereUuid('submissionId');
Route::post(Screens::pattern('Y-02').'/al', [R::class, 'take'])->whereUuid('submissionId')->middleware('throttle:kimlik');
Route::post(Screens::pattern('Y-02').'/okundu', [R::class, 'readEnd'])->whereUuid('submissionId');
Route::post(Screens::pattern('Y-02').'/pasaj', [R::class, 'passage'])->whereUuid('submissionId')->middleware('throttle:taslak');
Route::post(Screens::pattern('Y-02').'/puan', [R::class, 'score'])->whereUuid('submissionId')->middleware('throttle:taslak');
Route::post(Screens::pattern('Y-02').'/devret', [R::class, 'handoff'])->whereUuid('submissionId');
Route::post(Screens::pattern('Y-02').'/koruma', [R::class, 'safeguarding'])->whereUuid('submissionId')->middleware('throttle:gonderim');
Route::get(Screens::pattern('Y-03'), [R::class, 'decideForm'])->name('Y-03')->whereUuid('submissionId');
Route::post(Screens::pattern('Y-03'), [R::class, 'decide'])->whereUuid('submissionId')->middleware('throttle:kimlik');
Route::get(Screens::pattern('Y-10'), [R::class, 'guidePage'])->name('Y-10');
Route::post(Screens::pattern('Y-10').'/onay', [R::class, 'acknowledge']);
Route::post(Screens::pattern('Y-10'), [R::class, 'upsertGuide'])->middleware('throttle:kimlik');
Route::get(Screens::pattern('Y-12'), [R::class, 'metricsPage'])->name('Y-12');
Route::get(Screens::pattern('Y-12').'/disa-aktar', [R::class, 'export']);
