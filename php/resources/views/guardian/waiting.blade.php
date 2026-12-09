{{-- H-06 Veli onayı bekleniyor. Bu sürede yalnızca okunabilir. Asıl eylem okumaya başlamaktır; davet süresi dolduysa
     ya da veli reddettiyse ekranın işi değişir. --}}
@php
  $date = fn ($d) => $d ? \App\Support\Fmt::dateTime($d, 'd MMMM y') : '';
  $days = $state['expiresAt'] ? max(0, (int) ceil(($state['expiresAt']->getTimestamp() - \App\Support\Clock::now()->getTimestamp()) / 86400)) : 0;
  $expired = $state['status'] === 'expired';
@endphp
@extends('layouts.app', ['title' => t('guardian.waiting.title'), 'mainClass' => 'r-page', 'noindex' => true])
@section('content')
@if ($state['status'] === 'rejected')
  <x-kicker>{{ t('guardian.waiting.kicker') }}</x-kicker>
  <h1 class="r-title">{{ t('guardian.waiting.rejectedTitle') }}</h1>
  <p class="r-body">{{ t('guardian.waiting.rejectedBody') }}</p>
  <p class="r-body">{{ t('guardian.waiting.rejectedClosed') }}</p>
  <div class="r-actions">
    <x-confirm-action :action="href('H-06').'/kapat'" :label="t('guardian.waiting.closeLabel')" :consequence="t('guardian.waiting.closeConsequence')" :confirm="t('guardian.waiting.closeConfirm')" :cancel="t('guardian.waiting.cancel')"/>
  </div>
@else
  <x-kicker>{{ t('guardian.waiting.kicker') }} <x-status-label :kind="$expired ? 'yellow' : 'secondary'">{{ t($expired ? 'guardian.waiting.statusExpired' : 'guardian.waiting.statusWaiting') }}</x-status-label></x-kicker>
  <h1 class="r-title">{{ t($expired ? 'guardian.waiting.expiredTitle' : 'guardian.waiting.title') }}</h1>
  <x-form-error/>
  <p class="r-body">{{ t($expired ? 'guardian.waiting.expiredSent' : 'guardian.waiting.sent', ['target' => $state['maskedContact'] ?? '', 'date' => $date($state['sentAt'])]) }}</p>
  @if (! $expired)<p class="r-body">{{ t('guardian.waiting.valid', ['days' => $days]) }}</p>@endif
  <h2 class="r-section-title">{{ t('guardian.waiting.canTitle') }}</h2>
  <p class="r-body">{{ t('guardian.waiting.can') }}</p>
  <h2 class="r-section-title">{{ t('guardian.waiting.cannotTitle') }}</h2>
  <p class="r-body">{{ t('guardian.waiting.cannot') }}</p>
  <div class="r-actions">
    @if ($expired)
      <form method="post" action="{{ href('H-06') }}/yeniden">@csrf<x-primary-button>{{ t('guardian.waiting.resendNew') }}</x-primary-button></form>
    @else
      <x-primary-button :href="href('O-01')">{{ t('guardian.waiting.read') }}</x-primary-button>
    @endif
  </div>
  <div class="r-inline">
    @if (! $expired)
      <form method="post" action="{{ href('H-06') }}/yeniden">@csrf<x-text-link submit>{{ t('guardian.waiting.resend') }}</x-text-link></form>
    @endif
    <x-text-link :href="href('H-05')">{{ t('guardian.waiting.change') }}</x-text-link>
  </div>
@endif
@endsection
