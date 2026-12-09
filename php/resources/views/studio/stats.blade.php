{{-- S-09 İstatistikler: yalnızca toplamlar ve ortalamalar; kimin okuduğu ya da oy verdiği gösterilmez. En az oy sayısının
     altında ortalama yazılmaz, yerine açıklama gelir. --}}
@php
  $pct = fn ($v) => $v === null ? t('studio.stats.none') : '%'.\App\Support\Fmt::number($v * 100);
  $avg = fn ($v) => $v === null ? t('studio.stats.belowMin', ['n' => $w['minVotes']]) : \App\Support\Fmt::number($v, 1);
  $cell = fn ($p, $k) => $p['votes'] && $p[$k] === null ? t('studio.stats.belowMinShort') : ($p[$k] === null ? t('studio.stats.none') : \App\Support\Fmt::number($p[$k], 1));
  $day = fn ($d) => \App\Support\Fmt::day($d, 'd MMMM');
  $wid = ['workId' => $w['workId']];
@endphp
@extends('layouts.app', ['title' => t('studio.stats.metaTitle'), 'mainClass' => 's-wide', 'styles' => ['studio', 'review'], 'noindex' => true])
@section('content')
@include('studio.crumbs', ['items' => [[t('studio.stats.back'), href('S-03', $wid)]]])
<h1 class="s-title">{{ $w['title'] }}</h1>
<p class="s-lede">{{ t('studio.stats.range', ['from' => $day($w['from']), 'to' => $day($w['to'])]) }}</p>
<x-form-error name="page"/>
<form method="get" action="{{ href('S-09', $wid) }}" class="rv-filters">
  <x-field type="date" name="from" :label="t('studio.stats.from')" :value="$w['from']"/>
  <x-field type="date" name="to" :label="t('studio.stats.to')" :value="$w['to']"/>
  <x-text-link submit>{{ t('studio.stats.apply') }}</x-text-link>
</form>

<section class="s-section">
  <h2 class="s-heading">{{ t('studio.stats.summary') }}</h2>
  <p class="s-text">{{ t('studio.stats.summaryLine', ['readers' => $w['verifiedReaders'], 'followers' => $w['followers'], 'votes' => $w['votes']]) }}</p>
  <p class="s-text">{{ t('studio.stats.rates', ['completion' => $pct($w['completionRate']), 'continuation' => $pct($w['continuationRate'])]) }}</p>
  <p class="s-text">{{ t('studio.stats.answers', ['theme' => $avg($w['theme']), 'thought' => $avg($w['thought']), 'recommend' => $avg($w['recommend'])]) }}</p>
</section>

<section class="s-section">
  <h2 class="s-heading">{{ t('studio.stats.partsTitle') }}</h2>
  @if (! $w['parts'])
    <p class="s-text">{{ t('studio.stats.noParts') }}</p>
  @else
    <table class="s-table">
      <thead><tr>@foreach (['part', 'readers', 'completion', 'continuation', 'votes', 'theme', 'thought', 'recommend'] as $c)<th scope="col">{{ t('studio.stats.col_'.$c) }}</th>@endforeach</tr></thead>
      <tbody>
        @foreach ($w['parts'] as $p)
          <tr>
            <td>{{ $p['title'] ? $p['partNo'].'. '.$p['title'] : t('studio.stats.partNo', ['n' => $p['partNo']]) }}</td>
            <td>{{ \App\Support\Fmt::number($p['verifiedReaders']) }}</td>
            <td>{{ $pct($p['completionRate']) }}</td>
            <td>{{ $pct($p['continuationRate']) }}</td>
            <td>{{ \App\Support\Fmt::number($p['votes']) }}</td>
            <td>{{ $cell($p, 'theme') }}</td>
            <td>{{ $cell($p, 'thought') }}</td>
            <td>{{ $cell($p, 'recommend') }}</td>
          </tr>
        @endforeach
      </tbody>
    </table>
  @endif
</section>

<section class="s-section">
  <h2 class="s-heading">{{ t('studio.stats.scoreTitle') }}</h2>
  @if (! $w['scores'])
    <p class="s-text">{{ t('studio.stats.noScores') }}</p>
  @else
    <table class="s-table">
      <thead><tr>
        <th scope="col">{{ t('studio.stats.col_date') }}</th>
        @foreach (['read', 'vote', 'continuation', 'consistency', 'total'] as $c)<th scope="col">{{ t('studio.stats.score_'.$c) }}</th>@endforeach
      </tr></thead>
      <tbody>
        @foreach ($w['scores'] as $s)
          <tr><td>{{ $day($s['date']) }}</td>@foreach (['read', 'vote', 'continuation', 'consistency', 'total'] as $c)<td>{{ \App\Support\Fmt::number($s[$c], 2) }}</td>@endforeach</tr>
        @endforeach
      </tbody>
    </table>
  @endif
</section>

<section class="s-section">
  <h2 class="s-heading">{{ t('studio.stats.listsTitle') }}</h2>
  @if (! $w['lists'])
    <p class="s-text">{{ t('studio.stats.noLists') }}</p>
  @else
    <ul class="s-list">
      @foreach ($w['lists'] as $l)
        <li class="s-item"><span class="s-item-main">{{ t('studio.stats.listLine', ['date' => $day($l['date']), 'kind' => t('studio.stats.list_'.$l['kind']), 'rank' => $l['rank']]) }}</span></li>
      @endforeach
    </ul>
  @endif
</section>

@if ($w['invalidVotes']['count'] > 0)
  <section class="s-section">
    <h2 class="s-heading">{{ t('studio.stats.invalidTitle') }}</h2>
    <p class="s-text">{{ t('studio.stats.invalid', ['n' => $w['invalidVotes']['count']]) }}</p>
    @if ($w['invalidVotes']['sanctionId'])<x-text-link :href="href('S-11', ['decisionId' => $w['invalidVotes']['sanctionId']])">{{ t('studio.stats.invalidAppeal') }}</x-text-link>@endif
  </section>
@endif
@endsection
