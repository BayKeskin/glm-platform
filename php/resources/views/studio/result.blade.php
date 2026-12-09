{{-- S-13 Sonuç ve puan dökümü. Okur puanı, hakem ölçütleri (ağırlıklarıyla), düzenlilik katkısı ve birleşik puan;
     hakemlerin paylaşmayı seçtiği gerekçeler hakem adı olmadan. Çocuk kategorisinde sıra yalnızca ilk 3 için.
     İtiraz süresi içinde S-11'e bağlantı. --}}
@php
  $fmt = fn ($n) => $n === null ? '—' : \App\Support\Fmt::number($n, 3);
  $pct = fn ($n) => '%'.round($n * 100);
  $wid = ['workId' => $r['workId']];
  $c = ['genre' => $r['genre'], 'level' => $r['level'], 'section' => $r['section']];
@endphp
@extends('layouts.app', ['title' => t('studio.result.metaTitle'), 'styles' => ['studio', 'judging'], 'noindex' => true])
@section('content')
@include('studio.crumbs', ['items' => [[t('studio.result.toWork'), href('S-03', $wid)]]])
<p class="s-small">@include('judging.cat', ['c' => $c, 'withSection' => true])@if ($r['seasonYear']) · {{ t('studio.result.season', ['year' => $r['seasonYear']]) }}@endif</p>
<h1 class="s-title">{{ $r['title'] }}</h1>
@if (! $r['published'])
  <p class="s-lede">{{ t('studio.result.pending') }}</p>
@else
  <p class="s-lede">
    @if ($r['awards'])
      {{ t('studio.result.awards', ['list' => implode(', ', array_map(fn ($a) => t('studio.result.award_'.$a), $r['awards']))]) }}
    @elseif (! $r['eligible'] && $r['reason'])
      {{ t('studio.result.reason_'.$r['reason']) }}
    @elseif ($r['rank'] && $r['total'])
      {{ t('studio.result.rank', ['rank' => $r['rank'], 'total' => $r['total']]) }}
    @else
      {{ t('studio.result.noRank') }}
    @endif
  </p>
  <section class="s-section">
    <h2 class="s-heading">{{ t('studio.result.numbersTitle') }}</h2>
    <dl class="jd-numbers">
      <dt>{{ t('studio.result.reader', ['w' => $pct($r['weights']['reader'])]) }}</dt>
      <dd>{{ t('studio.result.readerLine', ['score' => $fmt($r['readerScore']), 'votes' => $r['voteCount']]) }}</dd>
      <dt>{{ t('studio.result.judge', ['w' => $pct($r['weights']['judge'])]) }}</dt>
      <dd>{{ $fmt($r['judgeScore']) }}</dd>
      <dt>{{ t('studio.result.bonus', ['pct' => $r['bonusPct']]) }}</dt>
      <dd>{{ $fmt($r['bonus']) }}</dd>
      <dt>{{ t('studio.result.combined') }}</dt>
      <dd>{{ $fmt($r['combined']) }}</dd>
    </dl>
  </section>
  @if ($r['criteria'])
    <section class="s-section">
      <h2 class="s-heading">{{ t('studio.result.criteriaTitle') }}</h2>
      <dl class="jd-numbers">
        @foreach (array_keys(\App\Modules\Judging\Results::COLS) as $k)
          <dt>{{ t('studio.result.criterion', ['name' => t('studio.result.c_'.$k), 'w' => $pct($r['criteriaWeights'][$k] ?? 0)]) }}</dt>
          <dd>{{ $fmt($r['criteria'][$k] ?? null) }}</dd>
        @endforeach
      </dl>
      <p class="s-small">{{ t('studio.result.criteriaNote') }}</p>
    </section>
  @endif
  @if ($r['rationales'])
    <section class="s-section">
      <h2 class="s-heading">{{ t('studio.result.rationalesTitle') }}</h2>
      @foreach ($r['rationales'] as $x)
        <div><p class="s-small">{{ $x['label'] }}</p><p class="s-text">{{ $x['text'] }}</p></div>
      @endforeach
    </section>
  @endif
  <section class="s-section">
    <h2 class="s-heading">{{ t('studio.result.appealTitle') }}</h2>
    @if ($r['appeal']['filed'])
      <p class="s-text"><x-status-label kind="yellow">{{ t('studio.result.appealFiled') }}</x-status-label>
        <x-text-link :href="href('S-11', ['decisionId' => $r['workId']])">{{ t('studio.result.appealOpen') }}</x-text-link></p>
    @elseif ($r['appeal']['open'] && $r['appeal']['deadlineAt'])
      <p class="s-text">{{ t('studio.result.appealUntil', ['at' => \App\Support\Fmt::dateTime($r['appeal']['deadlineAt'], 'd MMMM y')]) }}
        <x-text-link :href="href('S-11', ['decisionId' => $r['workId']])">{{ t('studio.result.appealLink') }}</x-text-link></p>
    @else
      <p class="s-text">{{ t('studio.result.appealClosed') }}</p>
    @endif
  </section>
@endif
@endsection
