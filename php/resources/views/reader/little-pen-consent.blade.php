{{-- Küçük Kalemler veli onayı (B9; ekran listesinde yok). Öğretmenin gönderdiği yazı veli onay vermeden incelemeye
     girmez. Onay bağlantının gittiği adresin yetişkin hesabıyla verilir; reddetmek oturumsuz da olur. --}}
@php($action = href('O-18').'/onay/'.$token)
@extends('layouts.app', ['title' => t('faz2.consent.title'), 'noindex' => true])
@section('content')
<x-kicker>{{ t('faz2.consent.kicker') }}</x-kicker>
<h1 class="r-title">{{ t('faz2.consent.title') }}</h1>
<p class="r-lede">{{ t('faz2.consent.lede', ['name' => $d['childPenName'], 'age' => $d['childAge'], 'institution' => $d['institutionName'] ?? '', 'hasInstitution' => $d['institutionName'] ? 'yes' : 'no']) }}</p>
<h2 class="r-section-title">{{ $d['title'] }}</h2>
<p class="r-body">{{ $d['text'] }}</p>
@if ($d['status'] === 'pending')
  <p class="r-small">@if ($d['dueOn']){{ t('faz2.consent.due', ['date' => \App\Support\Fmt::day($d['dueOn'], 'd MMMM')]) }}@endif {{ t('faz2.consent.meaning') }}</p>
  @unless ($viewer)<p class="r-small">{{ t('faz2.consent.signIn') }} <x-text-link :href="href('H-10')">{{ t('faz2.consent.login') }}</x-text-link></p>@endunless
  <x-form :action="$action" :submit="t('faz2.consent.approve')">
    <input type="hidden" name="approve" value="yes">
  </x-form>
  <x-post-link :action="$action" :fields="['approve' => 'no']">{{ t('faz2.consent.reject') }}</x-post-link>
@else
  <p class="r-body"><x-status-label :kind="$d['status'] === 'approved' ? 'green' : 'secondary'">{{ t('faz2.consent.status_'.$d['status']) }}</x-status-label></p>
@endif
@if ($d['canWithdraw'])
  <x-confirm-action :action="$action.'/kaldir'" :label="t('faz2.consent.withdraw')" :consequence="t('faz2.consent.withdrawConsequence')" :confirm="t('faz2.consent.withdrawConfirm')" :cancel="t('faz2.consent.cancel')"/>
@endif
@endsection
