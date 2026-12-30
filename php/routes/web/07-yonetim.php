<?php

use App\Http\Controllers\Admin\AdminController as A;
use App\Http\Controllers\Admin\ProtectionController as P;
use App\Http\Controllers\Admin\StaffController as S;
use App\Http\Controllers\Admin\UsersController as U;
use App\Support\Screens;
use Illuminate\Support\Facades\Route;

// Yönetim (P5): sezon, tema, kategori, kural, roller, liste denetimi, hukuki metinler, kaynaklar,
// koruma, veri talepleri, yaptırımlar, denetim kaydı. Yetki denetimi denetleyicide ve serviste.
$post = function (string $code, string $suffix, array $action, ?string $uuid = null) {
    $r = Route::post(Screens::pattern($code).$suffix, $action)->middleware('throttle:kimlik');
    if ($uuid) {
        $r->whereUuid($uuid);
    }

    return $r;
};

Route::get(Screens::pattern('K-01'), [A::class, 'home'])->name('K-01');

Route::get(Screens::pattern('K-02'), [A::class, 'season'])->name('K-02');
foreach ([
    '/yeni' => 'seasonCreate', '/kaydet' => 'seasonSave', '/program' => 'programSave', '/duyur' => 'announce',
    '/gecis' => 'advance', '/uzatma' => 'extend', '/uzatma-onay' => 'approveExtension', '/iptal' => 'cancel',
] as $s => $m) {
    $post('K-02', $s, [A::class, $m]);
}

Route::get(Screens::pattern('K-03'), [A::class, 'theme'])->name('K-03');
foreach (['/kaydet' => 'themeSave', '/onaya' => 'themeReview', '/onay' => 'themeApprove', '/kaynak' => 'resourceSave', '/kaynak-sil' => 'resourceDelete'] as $s => $m) {
    $post('K-03', $s, [A::class, $m]);
}

Route::get(Screens::pattern('K-04'), [A::class, 'categories'])->name('K-04');
$post('K-04', '/ekle', [A::class, 'categoryCreate']);
$post('K-04', '/kaydet', [A::class, 'categorySave']);

Route::get(Screens::pattern('K-05'), [A::class, 'rules'])->name('K-05');
$post('K-05', '/kaydet', [A::class, 'rulesSave']);
$post('K-05', '/kilit', [A::class, 'rulesLock']);

Route::get(Screens::pattern('K-06'), [S::class, 'rolesPage'])->name('K-06');
foreach (['/ver' => 'grant', '/kaldir' => 'revoke', '/dogrula' => 'verify', '/yarisma-disi' => 'noncompeting', '/ogretmen' => 'teacher', '/rol-ekle' => 'defineRole'] as $s => $m) {
    $post('K-06', $s, [S::class, $m]);
}

Route::get(Screens::pattern('K-21'), [S::class, 'invitesPage'])->name('K-21');
foreach (['/gonder' => 'invite', '/geri-al' => 'inviteRevoke', '/hesap-ac' => 'inviteOpenDirect', '/sifre-baglantisi' => 'invitePasswordLink'] as $s => $m) {
    $post('K-21', $s, [S::class, $m]);
}

Route::get(Screens::pattern('K-22'), [U::class, 'index'])->name('K-22');
foreach (['/ekle' => 'create', '/kaydet' => 'update', '/sifre-baglantisi' => 'passwordLink', '/askiya-al' => 'suspend', '/aski-kaldir' => 'unsuspend',
    '/sil' => 'delete', '/rol-ver' => 'grant', '/rol-kaldir' => 'revoke', '/rol-uzmanlik' => 'specialties'] as $s => $m) {
    $post('K-22', $s, [U::class, $m]);
}

Route::get(Screens::pattern('K-08'), [S::class, 'listsPage'])->name('K-08');
foreach ([
    '/isaret' => 'flagResult', '/oy-gecersiz' => 'flagInvalidate', '/kurul' => 'flagBoard', '/yeniden-hesap' => 'recompute',
    '/duzeltme' => 'recomputePublish', '/gun-cikar' => 'excludeDay', '/yeniden-uret' => 'rerun',
] as $s => $m) {
    $post('K-08', $s, [S::class, $m]);
}

Route::get(Screens::pattern('K-12'), [P::class, 'safeguarding'])->name('K-12');
foreach (['/ustlen' => 'claim', '/kaydet' => 'caseUpdate', '/veli' => 'contact', '/bildir' => 'refer', '/dondur' => 'freeze', '/kapat' => 'close'] as $s => $m) {
    $post('K-12', '/{caseId}'.$s, [P::class, $m], 'caseId');
}

Route::get(Screens::pattern('K-13'), [P::class, 'data'])->name('K-13');
Route::get(Screens::pattern('K-13').'/{requestId}/dosya', [P::class, 'download'])->whereUuid('requestId')->middleware('throttle:kimlik');
foreach ([
    '/hazirla' => 'prepare', '/sonuc' => 'resolve', '/eser-kaldir' => 'removeWork', '/sil' => 'erase',
    '/telif/yazar' => 'askAuthor', '/telif/aciklama' => 'explanation', '/telif/karar' => 'decide', '/telif/kurul' => 'forward',
] as $s => $m) {
    $post('K-13', $s, [P::class, $m]);
}

Route::get(Screens::pattern('K-14'), [P::class, 'sanctions'])->name('K-14');
$post('K-14', '/uygula', [P::class, 'apply']);
$post('K-14', '/kaldir', [P::class, 'lift']);

Route::get(Screens::pattern('K-15'), [P::class, 'auditLog'])->name('K-15');
Route::get(Screens::pattern('K-15').'/disa-aktar', [P::class, 'auditExport'])->middleware('throttle:kimlik');

Route::get(Screens::pattern('K-17'), [A::class, 'legal'])->name('K-17');
$post('K-17', '/taslak', [A::class, 'legalSave']);
$post('K-17', '/taslak-sil', [A::class, 'legalDelete']);
$post('K-17', '/yayimla', [A::class, 'legalPublish']);

Route::get(Screens::pattern('K-19'), [A::class, 'scripture'])->name('K-19');
$post('K-19', '/kaydet', [A::class, 'scriptureSave']);
$post('K-19', '/dogrula', [A::class, 'scriptureVerify']);
$post('K-19', '/oneri', [A::class, 'suggestion']);
