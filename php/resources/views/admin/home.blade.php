{{-- K-01 Yönetim ana sayfası. Görünüm göreve göre sınırlıdır: koruma vakalarının yalnızca sayısı görünür. --}}
@php
  $when = fn ($x) => \App\Support\Fmt::dateTime($x);
  $target = ['overdue' => href('Y-12'), 'empty_category' => href('K-04'), 'fraud' => href('K-08'), 'list_failed' => href('K-08'), 'data_deadline' => href('K-13')];
  $links = ['K-22' => ['superadmin'], 'K-02' => ['coordinator', 'ustad'], 'K-03' => ['coordinator', 'ustad', 'board_member'], 'K-04' => ['coordinator', 'ustad'],
    'K-05' => ['coordinator', 'ustad'], 'K-06' => ['coordinator', 'ustad'], 'K-21' => ['coordinator', 'ustad'], 'K-08' => ['coordinator', 'ustad', 'data_officer'],
    'K-12' => ['safeguarding_officer'], 'K-13' => ['coordinator', 'ustad', 'legal_officer', 'data_officer'],
    'K-14' => ['coordinator', 'ustad', 'data_officer', 'legal_officer'], 'K-15' => ['coordinator', 'ustad', 'data_officer', 'legal_officer'],
    'K-17' => ['coordinator', 'ustad', 'legal_officer'], 'K-19' => ['coordinator', 'ustad', 'board_member'],
    'K-09' => ['coordinator', 'ustad', 'board_member'], 'K-10' => ['coordinator', 'ustad', 'data_officer'], 'K-11' => ['coordinator', 'ustad'],
    'K-07' => ['coordinator'], 'K-16' => ['coordinator'], 'K-18' => ['coordinator'], 'K-20' => ['ustad']];
  $mine = array_keys(array_filter($links, fn ($rs) => array_intersect($rs, $roles)));
  $officer = in_array('safeguarding_officer', $roles, true);
@endphp
@extends('layouts.app', ['title' => t('admin.home.metaTitle'), 'mainClass' => 's-wide', 'styles' => ['studio', 'admin'], 'noindex' => true])
@section('content')
<div class="yn-head"><h1 class="yn-title">{{ t('admin.home.title') }}</h1></div>
<x-card :title="t('admin.home.alertsTitle')">
  @if (! $d['alerts'])
    <p class="yn-soft">{{ t('admin.home.noAlerts') }}</p>
  @else
    <ul class="yn-rows">
      @foreach ($d['alerts'] as $a)
        @php($to = in_array($a['kind'], ['safeguarding', 'safeguarding_overdue'], true) ? ($officer ? href('K-12') : null) : ($target[$a['kind']] ?? null))
        <li>
          <div class="yn-row-main"><span class="yn-text">{{ t('admin.home.alert_'.$a['kind'], ['n' => $a['count']]) }}</span></div>
          @if ($to)<a class="q-outline is-small" href="{{ $to }}">{{ t('admin.home.open') }}</a>@endif
        </li>
      @endforeach
    </ul>
  @endif
  @if ($d['limited'])<p class="yn-soft">{{ t('admin.home.limited') }}</p>
  @elseif ($d['safeguardingOpen'] > 0)<p class="yn-soft">{{ t('admin.home.safeguardingNote') }}</p>@endif
</x-card>
@if ($d['season'])
  <x-card :title="t('admin.home.season', ['name' => $d['season']['name']])">
    <x-slot:status><x-status-label kind="secondary">{{ t('admin.status.'.$d['season']['status']) }}</x-status-label></x-slot:status>
    @if ($d['season']['nextStatus'])
      <p class="yn-soft">{{ $d['season']['nextAt'] ? t('admin.home.next', ['to' => t('admin.status.'.$d['season']['nextStatus']), 'at' => $when($d['season']['nextAt'])])
        : t('admin.home.nextNoDate', ['to' => t('admin.status.'.$d['season']['nextStatus'])]) }}</p>
    @endif
  </x-card>
@else
  <x-gap tag="p" class="yn-text" :fix="\App\Support\Gap::fix('no_season')">{{ t('admin.home.noSeason') }}</x-gap>
@endif
@if ($d['today'])
  <x-card :title="t('admin.home.todayTitle')">
    <p class="yn-text">{{ t('admin.home.today', ['accounts' => $d['today']['newAccounts'], 'incoming' => $d['today']['incomingParts'],
      'published' => $d['today']['publishedParts'], 'readers' => $d['today']['activeReaders']]) }}</p>
    @if ($d['queue'])<p class="yn-text">{{ t('admin.home.queue', ['waiting' => $d['queue']['waiting'], 'overdue' => $d['queue']['overdue']]) }}</p>@endif
  </x-card>
@endif
<x-card :title="t('admin.home.screensTitle')">
  <ul class="yn-links">
    @foreach ($mine as $code)<li><x-text-link :href="href($code)">{{ t('admin.screen_'.$code) }}</x-text-link></li>@endforeach
  </ul>
</x-card>
@if ($d['recent'])
  <x-card :title="t('admin.home.recentTitle')">
    <ul class="yn-rows">
      @foreach ($d['recent'] as $x)
        <li><div class="yn-row-main"><span>{{ t('admin.home.recentLine', ['at' => $when($x['at']), 'actor' => $x['actor'], 'action' => $x['action']]) }}</span>
          @if ($x['reason'])<span class="yn-soft">{{ $x['reason'] }}</span>@endif</div></li>
      @endforeach
    </ul>
  </x-card>
@endif
@endsection
