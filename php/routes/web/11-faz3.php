<?php

use App\Http\Controllers\Account\IdentityProviderController as I;
use App\Http\Controllers\Admin\ClientsController as K;
use App\Http\Controllers\Panel\OperationsController as P;
use App\Http\Controllers\Studio\Phase3Controller as S;
use App\Support\Screens;
use Illuminate\Support\Facades\Route;

// Faz 3 (P8): çeviri, medya, eleştiri, ortak eser ve Tefrika hesabıyla giriş (OpenID Connect) ekranları ve uçları.
Route::get(Screens::pattern('S-16'), [S::class, 'translationPage'])->name('S-16')->whereUuid('workId');
foreach (['/izin' => 'grant', '/izni-geri-al' => 'revoke', '/ustlen' => 'claim', '/birak' => 'release'] as $sfx => $m) {
    Route::post(Screens::pattern('S-16').$sfx, [S::class, $m])->whereUuid('workId')->middleware('throttle:kimlik');
}
Route::get(Screens::pattern('S-17'), [S::class, 'mediaPage'])->name('S-17');
foreach (['/baglanti' => 'mediaLink', '/sira' => 'mediaMove', '/kaldir' => 'mediaRemove', '/ekle' => 'mediaAttach', '/cikar' => 'mediaDetach'] as $sfx => $m) {
    Route::post(Screens::pattern('S-17').$sfx, [S::class, $m])->middleware('throttle:kimlik');
}
Route::get('/medya/{mediaId}', [S::class, 'mediaFile'])->whereUuid('mediaId');
Route::get(Screens::pattern('S-18'), [S::class, 'critiquePage'])->name('S-18');
Route::post(Screens::pattern('S-18'), [S::class, 'critiqueCreate'])->middleware('throttle:gonderim');
Route::post(Screens::pattern('S-18').'/duzenle', [S::class, 'critiqueEdit'])->middleware('throttle:gonderim');
Route::post(Screens::pattern('S-18').'/gonder', [S::class, 'critiqueSubmit'])->middleware('throttle:gonderim');
Route::post(Screens::pattern('O-05').'/elestiri-yanit', [S::class, 'critiqueReply'])->whereUuid('workId')->middleware('throttle:gonderim');
Route::get(Screens::pattern('S-19'), [S::class, 'contributorsPage'])->name('S-19')->whereUuid('workId');
foreach (['/davet' => 'invite', '/paylar' => 'shares', '/cikar' => 'removeContributor'] as $sfx => $m) {
    Route::post(Screens::pattern('S-19').$sfx, [S::class, $m])->whereUuid('workId')->middleware('throttle:kimlik');
}
Route::get(Screens::pattern('S-20'), [S::class, 'invitationsPage'])->name('S-20');
foreach (['/kabul' => 'accept', '/ret' => 'decline', '/ayril' => 'leave'] as $sfx => $m) {
    Route::post(Screens::pattern('S-20').$sfx, [S::class, $m])->middleware('throttle:kimlik');
}

Route::get(Screens::pattern('Y-14'), [P::class, 'critiquesPage'])->name('Y-14');
Route::post(Screens::pattern('Y-14'), [P::class, 'critiqueDecide'])->middleware('throttle:kimlik');

Route::get(Screens::pattern('K-20'), [K::class, 'show'])->name('K-20');
foreach (['/yeni' => 'create', '/durum' => 'status', '/anahtar' => 'createKey', '/anahtar-iptal' => 'revokeKey'] as $sfx => $m) {
    Route::post(Screens::pattern('K-20').$sfx, [K::class, $m])->middleware('throttle:kimlik');
}

// OpenID Connect sağlayıcısı (yayıncı APP_URL/oidc)
Route::get('/oidc/.well-known/openid-configuration', [I::class, 'discovery']);
Route::get('/.well-known/openid-configuration', [I::class, 'discovery']);
Route::get('/oidc/jwks', [I::class, 'jwks']);
Route::get('/oidc/auth', [I::class, 'authorize'])->middleware('throttle:kimlik');
Route::post('/oidc/token', [I::class, 'token'])->middleware('throttle:acik');
Route::post('/oidc/token/revocation', [I::class, 'revocation'])->middleware('throttle:acik');
Route::match(['get', 'post'], '/oidc/me', [I::class, 'userinfo'])->middleware('throttle:acik');
Route::get(Screens::pattern('H-16'), [I::class, 'interactionPage'])->name('H-16')->where('uid', '[A-Za-z0-9_-]{20,100}');
Route::post(Screens::pattern('H-16').'/onay', [I::class, 'interactionConfirm'])->where('uid', '[A-Za-z0-9_-]{20,100}')->middleware('throttle:kimlik');
Route::post(Screens::pattern('H-16').'/vazgec', [I::class, 'interactionAbort'])->where('uid', '[A-Za-z0-9_-]{20,100}')->middleware('throttle:kimlik');
Route::get(Screens::pattern('H-17'), [I::class, 'connectionsPage'])->name('H-17');
Route::post(Screens::pattern('H-17').'/kaldir', [I::class, 'connectionRevoke'])->middleware('throttle:kimlik');

// Açık arayüz: dış anahtar (katalog, hesap kapandı bildirimi) ya da kullanıcının erişim jetonu (yarışma kaydı)
Route::get('/v1/open/catalog', [I::class, 'catalog'])->middleware('throttle:acik');
Route::post('/v1/open/connections/closed', [I::class, 'connectionClosed'])->middleware('throttle:acik');
Route::get('/v1/open/me/competition-record', [I::class, 'competitionRecord'])->middleware('throttle:acik');
