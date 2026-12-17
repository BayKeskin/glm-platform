<?php

use App\Http\Controllers\Admin\Phase2AdminController as K;
use App\Http\Controllers\Guardian\FamilyController as F;
use App\Http\Controllers\Panel\OperationsController as P;
use App\Http\Controllers\Reader\CommunityController as C;
use App\Http\Controllers\Studio\Phase2Controller as S;
use App\Support\Screens;
use Illuminate\Support\Facades\Route;

// Faz 2 (P7): arşiv, atölyeler, Küçük Kalemler, veli ve öğretmen ekranları, yayın ve yönetim ekleri.
Route::get(Screens::pattern('O-16'), [C::class, 'archivePage'])->name('O-16');
Route::get(Screens::pattern('O-17'), [C::class, 'workshopsPage'])->name('O-17');
Route::post(Screens::pattern('O-17').'/kayit', [C::class, 'register'])->middleware('throttle:kimlik');
Route::post(Screens::pattern('O-17').'/iptal', [C::class, 'unregister'])->middleware('throttle:kimlik');
Route::get(Screens::pattern('O-17').'/{id}/taslaklar', [C::class, 'draftsPage'])->whereUuid('id');
Route::post(Screens::pattern('O-17').'/{id}/taslaklar', [C::class, 'shareDraft'])->whereUuid('id')->middleware('throttle:gonderim');
Route::post(Screens::pattern('O-17').'/{id}/taslaklar/{draftId}', [C::class, 'giveFeedback'])->whereUuid(['id', 'draftId'])->middleware('throttle:gonderim');
Route::get(Screens::pattern('O-18'), [C::class, 'littlePensPage'])->name('O-18');
Route::get(Screens::pattern('O-18').'/onay/{token}', [C::class, 'consentPage'])->where('token', '[A-Za-z0-9_-]{20,64}')->middleware('throttle:kimlik');
Route::post(Screens::pattern('O-18').'/onay/{token}', [C::class, 'consent'])->where('token', '[A-Za-z0-9_-]{20,64}')->middleware('throttle:kimlik');
Route::post(Screens::pattern('O-18').'/onay/{token}/kaldir', [C::class, 'consentWithdraw'])->where('token', '[A-Za-z0-9_-]{20,64}')->middleware('throttle:kimlik');

Route::get(Screens::pattern('V-02'), [F::class, 'child'])->name('V-02')->whereUuid('childId');
Route::post(Screens::pattern('V-02').'/ayarlar', [F::class, 'childSettings'])->whereUuid('childId')->middleware('throttle:kimlik');
Route::post(Screens::pattern('V-02').'/dondur', [F::class, 'childFreeze'])->whereUuid('childId')->middleware('throttle:kimlik');
Route::get(Screens::pattern('V-04'), [F::class, 'teacherPage'])->name('V-04');
Route::post(Screens::pattern('V-04'), [F::class, 'teacherApply'])->middleware('throttle:gonderim');
Route::get(Screens::pattern('V-05'), [F::class, 'submitPage'])->name('V-05');
Route::post(Screens::pattern('V-05'), [F::class, 'submit'])->middleware('throttle:gonderim');
Route::post(Screens::pattern('V-05').'/duzelt', [F::class, 'resubmit'])->middleware('throttle:gonderim');
Route::post(Screens::pattern('V-05').'/kaldir', [F::class, 'withdraw'])->middleware('throttle:kimlik');

Route::get(Screens::pattern('S-12'), [S::class, 'applyPage'])->name('S-12');
Route::post(Screens::pattern('S-12'), [S::class, 'apply'])->middleware('throttle:gonderim');
Route::post(Screens::pattern('S-12').'/geri-cek', [S::class, 'withdraw'])->middleware('throttle:kimlik');
Route::get(Screens::pattern('S-14'), [S::class, 'anthologyPage'])->name('S-14')->whereUuid('invitationId');
Route::post(Screens::pattern('S-14'), [S::class, 'anthologyRespond'])->whereUuid('invitationId')->middleware('throttle:kimlik');
Route::post(Screens::pattern('S-14').'/geri-al', [S::class, 'anthologyWithdraw'])->whereUuid('invitationId')->middleware('throttle:kimlik');

Route::get(Screens::pattern('Y-09'), [P::class, 'secondPage'])->name('Y-09');
Route::post(Screens::pattern('Y-09'), [P::class, 'secondSave'])->middleware('throttle:kimlik');
Route::post(Screens::pattern('Y-09').'/orneklem', [P::class, 'secondSample'])->middleware('throttle:kimlik');
Route::get(Screens::pattern('Y-11'), [P::class, 'shiftsPage'])->name('Y-11');
Route::post(Screens::pattern('Y-11').'/ata', [P::class, 'shiftAssign'])->middleware('throttle:kimlik');
Route::post(Screens::pattern('Y-11').'/iptal', [P::class, 'shiftCancel'])->middleware('throttle:kimlik');
Route::post(Screens::pattern('Y-11').'/yedek', [P::class, 'shiftBackup'])->middleware('throttle:kimlik');
Route::post(Screens::pattern('Y-11').'/devir', [P::class, 'shiftHandover'])->middleware('throttle:kimlik');
Route::get(Screens::pattern('Y-13'), [P::class, 'boardPage'])->name('Y-13');
Route::post(Screens::pattern('Y-13').'/gorus', [P::class, 'boardVerdict'])->middleware('throttle:kimlik');
Route::post(Screens::pattern('Y-13').'/cekil', [P::class, 'boardRecuse'])->middleware('throttle:kimlik');

$admin = fn (string $c, string $s, string $m) => Route::post(Screens::pattern($c).$s, [K::class, $m])->middleware('throttle:kimlik');
Route::get(Screens::pattern('K-07'), [K::class, 'languagesPage'])->name('K-07');
foreach (['/dil' => 'languageSave', '/olcut' => 'languageCheck', '/ac' => 'languageOpen', '/bolge' => 'regionSave', '/bolge-ac' => 'regionOpen',
    '/varsayilan' => 'languageDefault', '/dil-sil' => 'languageDelete', '/bolge-sil' => 'regionDelete'] as $s => $m) {
    $admin('K-07', $s, $m);
}
Route::get(Screens::pattern('K-16'), [K::class, 'analyticsPage'])->name('K-16');
Route::get(Screens::pattern('K-16').'/disa-aktar', [K::class, 'analyticsExport'])->middleware('throttle:kimlik');
$admin('K-16', '/sorular', 'questionsExport');
Route::get(Screens::pattern('K-18'), [K::class, 'workshopsPage'])->name('K-18');
foreach (['' => 'workshopCreate', '/iptal' => 'workshopCancel', '/kayit' => 'workshopRecording', '/katilim' => 'workshopAttendance', '/tamamla' => 'workshopComplete'] as $s => $m) {
    $admin('K-18', $s, $m);
}
