<?php

use App\Http\Controllers\Admin\JudgingAdminController as K;
use App\Http\Controllers\Judge\JudgeController as J;
use App\Http\Controllers\Reader\ResultsController as R;
use App\Support\Screens;
use Illuminate\Support\Facades\Route;

// Hakemlik ve sonuç (P6): J-01…J-05, K-09…K-11, S-13, O-14, O-15. Yetki denetimi denetleyicide ve serviste.
$code = '[A-Z]{2}-[0-9]{4}';

Route::get(Screens::pattern('J-01'), [J::class, 'declaration'])->name('J-01');
Route::post(Screens::pattern('J-01'), [J::class, 'sign'])->middleware('throttle:kimlik');
Route::get(Screens::pattern('J-05'), [J::class, 'final'])->name('J-05');
Route::post(Screens::pattern('J-05'), [J::class, 'minutes'])->middleware('throttle:kimlik');
Route::get(Screens::pattern('J-02'), [J::class, 'home'])->name('J-02');
Route::get(Screens::pattern('J-03'), [J::class, 'work'])->name('J-03')->where('blindCode', $code);
Route::post(Screens::pattern('J-03'), [J::class, 'score'])->where('blindCode', $code)->middleware('throttle:taslak');
Route::post(Screens::pattern('J-03').'/not', [J::class, 'note'])->where('blindCode', $code)->middleware('throttle:taslak');
Route::get(Screens::pattern('J-04'), [J::class, 'recusePage'])->name('J-04')->where('blindCode', $code);
Route::post(Screens::pattern('J-04'), [J::class, 'recuse'])->where('blindCode', $code)->middleware('throttle:kimlik');

$post = fn (string $c, string $s, string $m) => Route::post(Screens::pattern($c).$s, [K::class, $m])->middleware('throttle:kimlik');

Route::get(Screens::pattern('K-09'), [K::class, 'roundsPage'])->name('K-09');
foreach ([
    '/tur' => 'roundSave', '/kurul' => 'panel', '/kodlar' => 'codes', '/dagit' => 'distribute', '/ac' => 'open',
    '/hatirlat' => 'remind', '/kilitle' => 'lock', '/yeniden-ata' => 'reassign', '/kilit-ac' => 'unlock',
    '/cekilme' => 'recusal', '/dogruluk' => 'accuracy',
] as $s => $m) {
    $post('K-09', $s, $m);
}

Route::get(Screens::pattern('K-10'), [K::class, 'resultsPage'])->name('K-10');
foreach (['/hesapla' => 'compute', '/onay' => 'approve', '/ilan' => 'announce', '/itiraz' => 'resultAppeal'] as $s => $m) {
    $post('K-10', $s, $m);
}

Route::get(Screens::pattern('K-11'), [K::class, 'awardsPage'])->name('K-11');
foreach (['/teslim' => 'delivery', '/veli-adi' => 'guardianName', '/geri-al' => 'revoke', '/paylar' => 'adjustShares', '/antoloji' => 'anthologyCreate', '/antoloji/basildi' => 'anthologyPrinted'] as $s => $m) {
    $post('K-11', $s, $m);
}

Route::get(Screens::pattern('K-11').'/antoloji/{anthologyId}', [K::class, 'anthologyExport'])->whereUuid('anthologyId');

Route::get(Screens::pattern('S-13'), [R::class, 'breakdown'])->name('S-13')->whereUuid('workId');
Route::get(Screens::pattern('O-14'), [R::class, 'badges'])->name('O-14');
Route::get(Screens::pattern('O-15'), [R::class, 'results'])->name('O-15');
