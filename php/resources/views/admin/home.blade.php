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
<h1 class="s-title">{{ t('admin.home.title') }}</h1>
@if ($d['season'])
  <section class="s-section">
    <p class="s-text">{{ t('admin.home.season', ['name' => $d['season']['name']]) }} <x-status-label kind="secondary">{{ t('admin.status.'.$d['season']['status']) }}</x-status-label></p>
    @if ($d['season']['nextStatus'])
      <p class="s-text">{{ $d['season']['nextAt'] ? t('admin.home.next', ['to' => t('admin.status.'.$d['season']['nextStatus']), 'at' => $when($d['season']['nextAt'])])
        : t('admin.home.nextNoDate', ['to' => t('admin.status.'.$d['season']['nextStatus'])]) }}</p>
    @endif
  </section>
@else
  <x-gap tag="p" class="s-text" :fix="\App\Support\Gap::fix('no_season')">{{ t('admin.home.noSeason') }}</x-gap>
@endif
@if ($d['today'])
  <section class="s-section">
    <h2 class="s-heading">{{ t('admin.home.todayTitle') }}</h2>
    <p class="s-text">{{ t('admin.home.today', ['accounts' => $d['today']['newAccounts'], 'incoming' => $d['today']['incomingParts'],
      'published' => $d['today']['publishedParts'], 'readers' => $d['today']['activeReaders']]) }}</p>
    @if ($d['queue'])<p class="s-text">{{ t('admin.home.queue', ['waiting' => $d['queue']['waiting'], 'overdue' => $d['queue']['overdue']]) }}</p>@endif
  </section>
@endif
<section class="s-section">
  <h2 class="s-heading">{{ t('admin.home.alertsTitle') }}</h2>
  @if (! $d['alerts'])
    <p class="s-text">{{ t('admin.home.noAlerts') }}</p>
  @else
    <ul class="ad-plain">
      @foreach ($d['alerts'] as $a)
        @php($to = in_array($a['kind'], ['safeguarding', 'safeguarding_overdue'], true) ? ($officer ? href('K-12') : null) : ($target[$a['kind']] ?? null))
        <li class="ad-item">
          <span class="s-text">{{ t('admin.home.alert_'.$a['kind'], ['n' => $a['count']]) }}</span>
          @if ($to)<x-text-link :href="$to">{{ t('admin.home.open') }}</x-text-link>@endif
        </li>
      @endforeach
    </ul>
  @endif
  @if ($d['limited'])<p class="s-small">{{ t('admin.home.limited') }}</p>
  @elseif ($d['safeguardingOpen'] > 0)<p class="s-small">{{ t('admin.home.safeguardingNote') }}</p>@endif
</section>
<section class="s-section">
  <h2 class="s-heading">{{ t('admin.home.screensTitle') }}</h2>
  <ul class="ad-plain">
    @foreach ($mine as $code)<li><x-text-link :href="href($code)">{{ t('admin.screen_'.$code) }}</x-text-link></li>@endforeach
  </ul>
</section>
@if ($d['recent'])
  <section class="s-section">
    <h2 class="s-heading">{{ t('admin.home.recentTitle') }}</h2>
    <ul class="ad-plain">
      @foreach ($d['recent'] as $x)
        <li class="s-small">{{ t('admin.home.recentLine', ['at' => $when($x['at']), 'actor' => $x['actor'], 'action' => $x['action']]) }}@if ($x['reason']) — {{ $x['reason'] }}@endif</li>
      @endforeach
    </ul>
  </section>
@endif
@endsection
