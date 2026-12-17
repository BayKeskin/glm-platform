{{-- H-16 Tefrika hesabıyla giriş ve izin. Uygulamanın göreceği bilgiler sade dille listelenir; gerçek ad, okul, şehir ve
     doğum tarihi hiçbir uygulamaya verilmez. Çocuk hesabı yalnızca izinli uygulamada ve onaylı veliyle girer. --}}
@php($p = 'identity.consent.')
@extends('layouts.app', ['title' => t($p.'metaTitle'), 'styles' => ['studio'], 'noindex' => true])
@section('content')
<x-kicker>{{ t($p.'kicker') }}</x-kicker>
@if (! $d)
  <p class="s-text">{{ t($p.'expired') }}</p>
  <x-text-link :href="href('O-01')">{{ t($p.'toHome') }}</x-text-link>
@elseif ($d['prompt'] === 'login')
  <h1 class="s-title">{{ t($p.'title', ['client' => $d['clientName']]) }}</h1>
  <p class="s-lede">{{ t($p.'loginLede') }}</p>
  <div class="s-actions"><x-primary-button :href="href('H-10')">{{ t($p.'login') }}</x-primary-button></div>
  <form method="post" action="{{ href('H-16', ['uid' => $uid]) }}/vazgec">@csrf<x-text-link submit>{{ t($p.'cancel') }}</x-text-link></form>
@elseif ($d['blocked'])
  <h1 class="s-title">{{ t($p.'title', ['client' => $d['clientName']]) }}</h1>
  <p class="s-warn">{{ t($p.'blocked_'.$d['blocked']) }}</p>
  <form method="post" action="{{ href('H-16', ['uid' => $uid]) }}/vazgec">@csrf<x-text-link submit>{{ t($p.'back') }}</x-text-link></form>
@else
  <h1 class="s-title">{{ t($p.'title', ['client' => $d['clientName']]) }}</h1>
  <p class="s-text">{{ t($p.'willSee', ['client' => $d['clientName']]) }}</p>
  <ul class="s-text">
    @foreach ($d['scopes'] as $s)<li>{{ t('identity.scope.'.$s) }}</li>@endforeach
  </ul>
  <p class="s-small">{{ t($p.'never') }} <x-text-link :href="href('H-17')">{{ t($p.'toConnections') }}</x-text-link></p>
  <x-form-error name="page"/>
  <x-form :action="href('H-16', ['uid' => $uid]).'/onay'" name="consent" :submit="t($p.'allow')"></x-form>
  <form method="post" action="{{ href('H-16', ['uid' => $uid]) }}/vazgec">@csrf<x-text-link submit>{{ t($p.'cancel') }}</x-text-link></form>
@endif
@endsection
