{{-- H-15 Askıya alınmış hesap: gerekçe, süre ve itiraz süresi. Askıdaki hesap okuyabilir, yazamaz. --}}
@php($date = fn ($v) => \App\Support\Fmt::dateTime($v, 'd MMMM y'))
@extends('layouts.app', ['title' => t('guardian.suspended.title'), 'mainClass' => 'r-page', 'noindex' => true])
@section('content')
<x-kicker>{{ t('guardian.suspended.kicker') }} <x-status-label kind="yellow">{{ t('guardian.suspended.status') }}</x-status-label></x-kicker>
<h1 class="r-title">{{ t('guardian.suspended.title') }}</h1>
<p class="r-body">{{ $info['reason'] ?? t('guardian.suspended.noReason') }}</p>
@if ($info['startsAt'])
  <p class="r-body">{{ $info['endsAt'] ? t('guardian.suspended.period', ['from' => $date($info['startsAt']), 'to' => $date($info['endsAt'])]) : t('guardian.suspended.periodOpen', ['from' => $date($info['startsAt'])]) }}</p>
@endif
@if ($info['appealUntil'])
  <p class="r-body">{{ t($info['canAppeal'] ? 'guardian.suspended.appealUntil' : 'guardian.suspended.appealClosed', ['date' => $date($info['appealUntil'])]) }}</p>
@endif
<div class="r-actions">
  @if ($info['canAppeal'] && $info['sanctionId'])
    <x-primary-button :href="href('S-11', ['decisionId' => $info['sanctionId']])">{{ t('guardian.suspended.appeal') }}</x-primary-button>
  @endif
  <form method="post" action="/cikis">@csrf<x-text-link submit>{{ t('guardian.suspended.logout') }}</x-text-link></form>
</div>
@endsection
