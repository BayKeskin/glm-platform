{{-- S-01 Stüdyo ana sayfası: eserlerim, yapılacaklar, bu haftanın yayın düzeni. --}}
@php
  $se = $home['season'];
  $date = fn ($d) => \App\Support\Fmt::dateTime($d, 'd MMMM');
  $seasonLine = ! $se ? t('studio.home.noSeason') : match ($se['phase']) {
      'not_open' => $se['opensAt'] ? t('studio.home.phase_not_open', ['name' => $se['name'], 'date' => $date($se['opensAt'])]) : t('studio.home.phase_not_open_nodate', ['name' => $se['name']]),
      'closed' => t('studio.home.phase_closed', ['name' => $se['name']]),
      default => t('studio.home.phase_'.$se['phase'], ['name' => $se['name'], 'days' => $se['daysLeft'] ?? 0]),
  };
  $cadWorks = array_filter($home['works'], fn ($w) => $w['cadence']);
@endphp
@extends('layouts.app', ['title' => t('studio.home.metaTitle'), 'mainClass' => 's-page', 'styles' => ['studio'], 'noindex' => true])
@section('content')
@include('studio.crumbs', ['items' => array_merge([[t('studio.home.themeLink'), href('O-02')], [t('studio.home.mediaLink'), href('S-17')], [t('studio.home.coauthorLink'), href('S-20')]],
  $viewer?->has('critic') ? [[t('faz3.critique.title'), href('S-18')]] : [])])
<x-kicker>{{ t('studio.home.kicker') }}</x-kicker>
<h1 class="s-title">{{ t('studio.home.title') }}</h1>
@if ($durum ?? null)<p class="s-warn" role="status">{{ t('studio.home.durum_'.$durum) }}</p>@endif
@if (session('qlm_notice'))<p class="s-warn" role="status">{{ session('qlm_notice') }}</p>@endif
@if ($requests ?? [])
  <section class="s-section">
    <h2 class="s-heading">{{ t('studio.home.requestsTitle') }}</h2>
    @foreach ($requests as $q)
      <p class="s-text">
        @if ($q['status'] === 'invited')
          <x-status-label kind="green">{{ t('studio.home.request_invited') }}</x-status-label>
          {{ t('studio.home.requestLine', ['title' => $q['title'], 'language' => $q['language']]) }}
          <x-text-link :href="href('S-02', [], ['talep' => $q['id']])">{{ t('studio.home.requestStart') }}</x-text-link>
        @else
          <x-status-label kind="yellow">{{ t('studio.home.request_waiting') }}</x-status-label>
          {{ t('studio.home.requestLine', ['title' => $q['title'], 'language' => $q['language']]) }}
        @endif
      </p>
    @endforeach
    <p class="s-small">{{ t('studio.home.requestsNote') }}</p>
  </section>
@endif

@if ($home['firstVisit'])
  <section class="s-section">
    <h2 class="s-heading">{{ t('studio.home.firstTitle') }}</h2>
    <p class="s-text">{{ t('studio.home.firstBody') }}</p>
  </section>
@endif

<p class="s-lede">{{ $seasonLine }}</p>
@if ($home['theme'])<p class="s-small">{{ t('studio.home.theme', ['title' => $home['theme']['title']]) }}</p>@endif

@if ($home['start']['blocked'])
  @php($gapKey = ['suspended' => 'account_suspended', 'banned' => 'submission_banned'][$home['start']['blocked']] ?? null)
  <x-gap tag="p" class="s-warn" :label="false" :fix="$gapKey ? \App\Support\Gap::fix($gapKey) : null">{{ t('studio.home.blocked_'.$home['start']['blocked']) }}</x-gap>
@elseif ($home['start']['limitFull'])
  <p class="s-warn">{{ t('studio.home.limitFull') }}</p>
@endif
@if ($home['start']['allowed'])
  <div class="s-actions"><x-primary-button :href="href('S-02')">{{ $home['start']['limitFull'] ? t('studio.home.newWorkNc') : t('studio.home.newWork') }}</x-primary-button></div>
@endif

<section class="s-section">
  <h2 class="s-heading">{{ t('studio.home.todosTitle') }}</h2>
  @if ($home['todos'])
    <ul class="s-list">
      @foreach ($home['todos'] as $x)
        <li class="s-item">
          <span class="s-item-main">{{ t('studio.home.todo_'.$x['kind'], ['work' => $x['workTitle'], 'no' => $x['partNo']]) }}</span>
          <x-text-link :href="href('S-04', ['workId' => $x['workId'], 'partNo' => $x['partNo']])">{{ t('studio.home.todoGo_'.$x['kind']) }}</x-text-link>
        </li>
      @endforeach
    </ul>
  @else
    <p class="s-text">{{ t('studio.home.noTodos') }}</p>
  @endif
</section>

<section class="s-section">
  <h2 class="s-heading">{{ t('studio.home.worksTitle') }}</h2>
  @if ($home['works'])
    <ul class="s-list">
      @foreach ($home['works'] as $w)
        <li class="s-item">
          <span class="s-item-main">
            <x-text-link :href="href('S-03', ['workId' => $w['workId']])">{{ $w['title'] }}</x-text-link><br>
            <span class="s-small">{{ t('studio.genre.'.$w['genre']) }} · {{ t('studio.home.parts', ['count' => $w['partCount']]) }}</span>
          </span>
          @if ($w['pending'] && $w['pendingPartNo'])
            <x-status-label :kind="$w['pending'] === 'changes_requested' ? 'yellow' : 'secondary'">{{ t('studio.home.pending_'.$w['pending'], ['no' => $w['pendingPartNo']]) }}</x-status-label>
          @endif
          <x-status-label>{{ t('studio.workStatus.'.$w['status']) }}</x-status-label>
        </li>
      @endforeach
    </ul>
  @else
    <p class="s-text">{{ t('studio.home.noWorks') }}</p>
  @endif
</section>

@if ($cadWorks)
  <section class="s-section">
    <h2 class="s-heading">{{ t('studio.home.weekTitle') }}</h2>
    <ul class="s-list">
      @foreach ($cadWorks as $w)
        @php($c = $w['cadence'])
        <li class="s-item">
          <span class="s-item-main">
            @if ($c['delisted']){{ t('studio.home.week_delisted', ['work' => $w['title']]) }}
            @elseif ($c['daysLeft'] !== null && $c['daysLeft'] <= 1 && ($c['daysSinceLast'] ?? 0) > 0){{ t('studio.home.week_warn', ['work' => $w['title'], 'days' => $c['daysLeft']]) }}
            @elseif ($c['overBreak']){{ t('studio.home.week_over', ['work' => $w['title']]) }}
            @else{{ t('studio.home.week_ok', ['work' => $w['title'], 'used' => $c['breakUsed'], 'limit' => $c['breakLimit']]) }}
            @endif
          </span>
          <x-text-link :href="href('S-08', ['workId' => $w['workId']])">{{ t('studio.home.calendar') }}</x-text-link>
        </li>
      @endforeach
    </ul>
  </section>
@endif

@if ($home['yesterday'])
  <section class="s-section">
    <h2 class="s-heading">{{ t('studio.home.yesterdayTitle') }}</h2>
    <ul class="s-list">
      @foreach ($home['yesterday'] as $y)
        <li class="s-item"><span class="s-item-main">{{ $y['rank'] ? t('studio.home.yesterday_rank', ['work' => $y['title'], 'rank' => $y['rank']]) : ($y['listed'] ? t('studio.home.yesterday_none', ['work' => $y['title']]) : t('studio.home.yesterday_unlisted', ['work' => $y['title']])) }}</span></li>
      @endforeach
    </ul>
  </section>
@endif

<section class="s-section">
  <h2 class="s-heading">{{ t('studio.home.ranksTitle') }}</h2>
  <p class="s-text">{{ implode(', ', array_column($home['ranks'], 'title')) }}</p>
</section>
@endsection
