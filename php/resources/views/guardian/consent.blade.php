{{--
  H-07 Veli onay sayfası (oturumsuz açılır). Bölge adult_account isterse onay, davet adresiyle açılmış yetişkin hesapla
  verilir: veli giriş ya da kayıt için ayrılır, oturum açılınca bu sayfaya döner (qlm_guardian_return çerezi).
  Reddetmek hesapsız da olur.
--}}
@php
  $base = href('H-07', ['token' => $token]);
  $ok = $result === 'onaylandi';
@endphp
@extends('layouts.app', ['title' => t('guardian.consent.kicker'), 'mainClass' => 'r-page', 'noindex' => true])
@section('content')
<x-kicker>{{ t('guardian.consent.kicker') }}</x-kicker>
@if ($result)
  <h1 class="r-title">{{ t($ok ? 'guardian.consent.doneTitle' : 'guardian.consent.rejectedTitle') }}</h1>
  <p class="r-body">{{ t($ok ? 'guardian.consent.doneBody' : 'guardian.consent.rejectedBody') }}</p>
  @if ($ok)
    @if (! $signedIn)<p class="r-body">{{ t('guardian.consent.openAccountBody') }}</p>@endif
    <div class="r-actions">
      <x-primary-button :href="$signedIn ? href('V-01') : href('H-01')">{{ t('guardian.consent.openAccount') }}</x-primary-button>
      @if (! $signedIn)<x-text-link :href="href('H-10')">{{ t('guardian.consent.login') }}</x-text-link>@endif
    </div>
  @endif
@elseif ($c['state'] !== 'open')
  <h1 class="r-title">{{ t($c['state'] === 'expired' ? 'guardian.consent.expiredTitle' : 'guardian.consent.usedTitle') }}</h1>
  <p class="r-body">{{ t($c['state'] === 'expired' ? 'guardian.consent.expiredBody' : 'guardian.consent.usedBody') }}</p>
@else
  <h1 class="r-title">{{ t('guardian.consent.title', ['child' => $c['childPenName'] ?? '']) }}</h1>
  <p class="r-lede">{{ t('guardian.consent.who', ['child' => $c['childPenName'] ?? '', 'age' => $c['ageGroup'] ?? '']) }}</p>
  @foreach (['what', 'can', 'data', 'safety', 'rights'] as $k)
    <h2 class="r-section-title">{{ t('guardian.consent.'.$k.'Title') }}</h2>
    <p class="r-body">{{ t('guardian.consent.'.$k) }}</p>
  @endforeach
  <x-rule/>
  @foreach ($c['documents'] as $d)
    <section aria-labelledby="d-{{ $d['id'] }}">
      <h2 id="d-{{ $d['id'] }}" class="r-section-title">{{ $d['title'] }}</h2>
      <p class="r-body">{{ $d['body'] }}</p>
    </section>
  @endforeach
  <x-rule/>
  @if ($c['method'] === 'adult_account' && $c['viewerAccount'] !== 'matches')
    <h2 class="r-section-title">{{ t('guardian.consent.accountTitle') }}</h2>
    @if ($c['viewerAccount'] === 'other')
      <p class="r-body">{{ t('guardian.consent.otherAccount', ['contact' => $c['maskedContact'] ?? '']) }}</p>
      <form method="post" action="{{ $base }}/hesap">@csrf<input type="hidden" name="target" value="switch"><x-primary-button>{{ t('guardian.consent.switchAccount') }}</x-primary-button></form>
    @else
      <p class="r-body">{{ t('guardian.consent.accountBody', ['contact' => $c['maskedContact'] ?? '']) }}</p>
      <form method="post" action="{{ $base }}/hesap" class="r-actions">
        @csrf
        <x-primary-button name="target" value="register">{{ t('guardian.consent.createAccount') }}</x-primary-button>
        <x-text-link submit name="target" value="login">{{ t('guardian.consent.login') }}</x-text-link>
      </form>
    @endif
  @else
    @if ($c['viewerAccount'] !== 'anonymous')
      <p class="r-small">{{ t('guardian.consent.signedIn') }}</p>
    @else
      <p class="r-small">{{ t('guardian.consent.haveAccount') }} <x-text-link :href="href('H-10')">{{ t('guardian.consent.login') }}</x-text-link></p>
    @endif
    <p class="r-small">{{ t($c['method'] === 'adult_account' ? 'guardian.consent.methodAccount' : 'guardian.consent.method') }}</p>
    <x-form :action="$base" name="consent" :submit="t('guardian.consent.approve')">
      <x-field name="name" :label="t('guardian.consent.name')" autocomplete="name" maxlength="120" required/>
      <x-group name="consent" :legend="t('guardian.consent.declarations')">
        @foreach (['declareGuardian', 'acceptPrivacy', 'acceptTerms', 'acceptContest'] as $k)
          <x-check :name="$k" :label="t('guardian.consent.'.$k)"/>
        @endforeach
      </x-group>
    </x-form>
  @endif
  <x-confirm-action :action="$base.'/reddet'" :label="t('guardian.consent.reject')" :consequence="t('guardian.consent.rejectConsequence')" :confirm="t('guardian.consent.rejectConfirm')" :cancel="t('guardian.consent.cancel')"/>
@endif
@endsection
