{{-- O-01 Ana sayfa: günün sayısı (Issue.tsx karşılığı). Kapak her zaman günün listesinin birincisidir. --}}
@extends('layouts.app', ['title' => t('home.metaTitle'), 'styles' => ['home'], 'mainClass' => 'home-page'])
@php
  $m = $issue['masthead'];
  $cat = $issue['category'];
@endphp
@section('content')
<div class="home-masthead">
  <x-kicker>{{ \App\Support\Fmt::day($m['date']) }}@if ($m['writingDay']) · {{ t('home.writingDay', ['day' => $m['writingDay']]) }}@endif</x-kicker>
  @if ($m['themeTitle'])<div class="home-theme">{{ t('home.theme', ['title' => $m['themeTitle']]) }}</div>@endif
  <x-kicker>{{ implode(' · ', array_filter([$m['programName'], $m['organizer']])) }}</x-kicker>
</div>

@if ($waiting)
  @php [$first, $rest] = [array_slice($waiting, 0, 6), array_slice($waiting, 6)]; @endphp
  <section class="home-waiting" aria-labelledby="home-waiting-title">
    <h2 id="home-waiting-title" class="home-continue-title"><x-kicker as="span" strong>{{ t('home.waiting.title') }}</x-kicker></h2>
    <ul class="home-waiting-list">@each('reader.partials.waiting-row', $first, 'w')</ul>
    @if ($rest)
      <details class="home-how">
        <summary>{{ t('home.waiting.more', ['n' => count($rest)]) }}</summary>
        <ul class="home-waiting-list">@each('reader.partials.waiting-row', $rest, 'w')</ul>
      </details>
    @endif
  </section>
@endif

@if ($continuing ?? [])
  <section class="home-continue" aria-labelledby="home-continue-title">
    <h2 id="home-continue-title" class="home-continue-title"><x-kicker as="span" strong>{{ t('home.continueTitle') }}</x-kicker></h2>
    <ul class="home-continue-list">
      @foreach ($continuing as $c)
        <li>
          <a class="home-continue-link" href="{{ href('S-04', ['workId' => $c['workId'], 'partNo' => $c['partNo']]) }}">
            <span class="home-continue-name">{{ $c['title'] }}</span>
            <span class="home-small">{{ $c['newPart'] ? t('home.continueNew', ['no' => $c['partNo']]) : t('home.continuePart_'.$c['pending'], ['no' => $c['partNo']]) }}</span>
          </a>
        </li>
      @endforeach
    </ul>
    <x-text-link :href="href('S-01')">{{ t('home.continueAll') }}</x-text-link>
  </section>
@endif

@if ($issue['empty'])
  @php $e = $issue['empty']; @endphp
  <x-empty-state :href="href('S-02')" :cta="t('home.emptyCta')"
    :note="$e['writingEndsAt'] ? t('home.emptyPeriod', ['date' => \App\Support\Fmt::day($e['writingEndsAt'], 'd MMMM')]) : null">{{ t('home.empty') }}</x-empty-state>
  <div class="home-empty-corners">@include('reader.partials.corners', ['empty' => true])</div>
@elseif ($cat['childLayout'])
  {{-- Çocuk kategorileri: kapak ve numaralı liste yok; ilk 3 eser eşit büyüklükte, sırasız. --}}
  <section class="home-child">
    @foreach ($issue['top10'] as $w)
      <div class="home-column">
        <a href="{{ href('O-05', ['workId' => $w['workId']]) }}" class="home-column-title">{{ $w['title'] }}</a>
        <div class="home-small">{{ $w['penName'] }}</div>
      </div>
    @endforeach
  </section>
@else
  <div class="home-issue">
    @php $c = $issue['cover']; $workHref = href('O-05', ['workId' => $c['workId']]); @endphp
    <article class="home-cover">
      <x-kicker>{{ implode(' · ', [t('corner.'.$cat['corner']), $cat['levelName'], t('home.coverRank')]) }}</x-kicker>
      <h1 class="home-cover-title"><a href="{{ $workHref }}">{{ $c['title'] }}</a></h1>
      @if ($c['synopsis'])<p class="home-lede">{{ $c['synopsis'] }}</p>@endif
      <div class="home-byline">{{ t('home.byline', ['pen' => $c['penName'], 'part' => $c['partNo'], 'title' => $c['partTitle'] ?? 'none', 'minutes' => $c['readingMinutes']]) }}</div>
      @if ($c['opening'])
        <div class="home-opening">{!! \App\View\Prose::dropCapParagraph($c['opening']) !!}</div>
      @endif
      <div class="home-actions">
        @if ($c['continuePartNo'])
          <x-primary-button :href="href('O-06', ['workId' => $c['workId'], 'partNo' => $c['continuePartNo']])">{{ t('home.continue') }}</x-primary-button>
        @else
          <x-primary-button :href="$workHref">{{ t('home.read') }}</x-primary-button>
        @endif
      </div>
      @include('reader.partials.corners', ['empty' => false])
    </article>

    <aside class="home-aside">
      <h2 class="home-aside-title"><x-kicker as="span" strong>{{ t('home.top10') }}</x-kicker></h2>
      <ol class="home-list">
        @foreach ($issue['top10'] as $w)
          <li class="home-list-item">
            <span class="home-rank">{{ $w['rank'] }}</span>
            <span class="home-item-text">
              <a href="{{ href('O-05', ['workId' => $w['workId']]) }}" class="home-item-title">{{ $w['title'] }}</a>
              <span class="home-small">{{ t('home.partShort', ['pen' => $w['penName'], 'part' => $w['partNo']]) }}</span>
            </span>
          </li>
        @endforeach
      </ol>
      {{-- "Bu liste nasıl hesaplanır?" istekle açılır (Tasarım ilkesi 4). --}}
      <details class="home-how">
        <summary>{{ t('home.howTitle') }}</summary>
        <p class="home-small">{{ t('home.howBody') }}</p>
      </details>
    </aside>
  </div>

  <section class="home-columns">
    @foreach ($issue['columns'] as $col)
      <div class="home-column">
        <x-kicker as="h2" strong>{{ t('home.col_'.$col['kind']) }}</x-kicker>
        @if ($col['work'])
          <a href="{{ href('O-05', ['workId' => $col['work']['workId']]) }}" class="home-column-title">{{ $col['work']['title'] }}</a>
          @if ($col['work']['synopsis'])<p class="home-column-lede">{{ $col['work']['synopsis'] }}</p>@endif
          <div class="home-small">{{ t('home.partShort', ['pen' => $col['work']['penName'], 'part' => $col['work']['partNo']]) }} · {{ t('home.colNote_'.$col['kind']) }}</div>
        @else
          <p class="home-small">{{ t('home.colEmpty') }}</p>
        @endif
      </div>
    @endforeach
  </section>
@endif
<footer class="home-footer">{{ t('home.footer') }}</footer>
@endsection
