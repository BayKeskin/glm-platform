{{-- Y-12 Kuyruk göstergeleri (koordinatör ve Üstad). Eşik aşımları sözcükle vurgulanır. --}}
@php
  $mins = fn ($v) => $v === null ? t('review.metrics.na') : t('review.metrics.minutes', ['m' => (int) round($v)]);
  $qs = http_build_query(array_filter(['from' => request()->query('from'), 'to' => request()->query('to'), 'language' => $m['language'], 'level' => $m['level']], fn ($v) => is_string($v) && $v !== ''));
  $exportHref = href('Y-12').'/disa-aktar'.($qs ? '?'.$qs : '');
  $none = ! $m['perDay'] && ! $m['perEditor'] && $m['waiting'] === 0;
@endphp
@extends('layouts.app', ['title' => t('review.metrics.metaTitle'), 'mainClass' => 's-wide', 'styles' => ['studio', 'review'], 'noindex' => true])
@section('content')
@include('panel.crumbs', ['items' => [[t('review.metrics.toQueue'), href('Y-01')]]])
<h1 class="s-title">{{ t('review.metrics.title') }}</h1>

<form method="get" action="{{ href('Y-12') }}" class="rv-filters">
  <x-field type="date" name="from" :label="t('review.metrics.from')" :value="$m['from']"/>
  <x-field type="date" name="to" :label="t('review.metrics.to')" :value="$m['to']"/>
  <x-field type="select" name="language" :label="t('review.metrics.language')" :value="$m['language']" :options="['' => t('review.metrics.all'), 'tr' => t('review.language.tr')]"/>
  <x-field type="select" name="level" :label="t('review.metrics.level')" :value="$m['level']" :options="['' => t('review.metrics.all')] + collect(\App\Modules\Review\MetricsService::LEVELS)->mapWithKeys(fn ($l) => [$l => t('review.level.'.$l)])->all()"/>
  <x-text-link submit>{{ t('review.metrics.apply') }}</x-text-link>
</form>

@php($flag = fn ($warn) => ['kind' => $warn ? 'yellow' : 'green', 'text' => $warn ? t('review.metrics.warn') : t('review.metrics.ok')])
<section class="s-section">
  <p class="s-text">{{ t('review.metrics.waiting', ['n' => $m['waiting']]) }} <x-status-label :kind="$flag($m['thresholds']['waitingWarn'])['kind']">{{ $flag($m['thresholds']['waitingWarn'])['text'] }}</x-status-label></p>
  <p class="s-text">{{ t('review.metrics.wait', ['avg' => $mins($m['avgWaitMinutes']), 'max' => $mins($m['maxWaitMinutes'])]) }}</p>
  <p class="s-text">{{ $m['targetRate'] === null ? t('review.metrics.na') : t('review.metrics.target', ['pct' => (int) round($m['targetRate'] * 100)]) }} <x-status-label :kind="$flag($m['thresholds']['targetWarn'])['kind']">{{ $flag($m['thresholds']['targetWarn'])['text'] }}</x-status-label></p>
  <p class="s-text">{{ t('review.metrics.overDue', ['n' => $m['overDue']]) }} <x-status-label :kind="$flag($m['thresholds']['overDueWarn'])['kind']">{{ $flag($m['thresholds']['overDueWarn'])['text'] }}</x-status-label></p>
  <p class="s-text">{{ t('review.metrics.nearDue', ['n' => $m['nearDue']]) }}</p>
  @if ($m['flagAgreement'] !== null)<p class="s-text">{{ t('review.metrics.agreement', ['pct' => (int) round($m['flagAgreement'] * 100)]) }}</p>@endif
  <p class="s-text">{{ t('review.metrics.comments', ['n' => $m['commentQueue']]) }}</p>
  <p class="s-small">{{ t('review.metrics.second') }}</p>
</section>

@if ($none)<p class="s-small">{{ t('review.metrics.empty') }}</p>@endif

<section class="s-section">
  <h2 class="s-heading">{{ t('review.metrics.decisionsTitle') }}</h2>
  <ul class="rv-plain">@foreach ($m['decisions'] as $k => $n)<li class="s-text">{{ t('review.outcome.'.$k) }}: {{ \App\Support\Fmt::number($n) }}</li>@endforeach</ul>
</section>

<section class="s-section">
  <h2 class="s-heading">{{ t('review.metrics.perDayTitle') }}</h2>
  <table class="s-table">
    <thead><tr><th scope="col">{{ t('review.metrics.day') }}</th><th scope="col">{{ t('review.metrics.count') }}</th></tr></thead>
    <tbody>@foreach ($m['perDay'] as $d)<tr><td>{{ $d['day'] }}</td><td>{{ \App\Support\Fmt::number($d['count']) }}</td></tr>@endforeach</tbody>
  </table>
</section>

<section class="s-section">
  <h2 class="s-heading">{{ t('review.metrics.editorsTitle') }}</h2>
  <table class="s-table">
    <thead><tr><th scope="col">{{ t('review.metrics.editor') }}</th><th scope="col">{{ t('review.metrics.decisions') }}</th><th scope="col">{{ t('review.metrics.avgRead') }}</th></tr></thead>
    <tbody>@foreach ($m['perEditor'] as $e)<tr><td>{{ $e['editor'] }}</td><td>{{ \App\Support\Fmt::number($e['decisions']) }}</td><td>{{ $mins($e['avgReadMinutes']) }}</td></tr>@endforeach</tbody>
  </table>
</section>

<div><x-primary-button :href="$exportHref">{{ t('review.metrics.export') }}</x-primary-button></div>
@endsection
