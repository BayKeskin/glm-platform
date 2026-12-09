{{-- O-15 Sonuçlar ve ödüller. Sezon ve kategori seçimi bağlantılarla; ilan edilmemiş kategori "değerlendirme sürüyor"
     der. Çocuk kategorisinde yalnızca ilk 3 ve veli izinli ad (yoksa rumuz). Oturum açmış yazar kendi dökümüne (S-13) gider. --}}
@php
  $year = $d['season']['year'] ?? null;
  $link = fn ($q) => href('O-15', [], array_filter($q));
  $shown = $d['selected'] ? array_values(array_filter($d['categories'], fn ($c) => $c['categoryId'] === $d['selected'])) : $d['categories'];
  $day = fn ($x) => \App\Support\Fmt::dateTime($x, 'd MMMM y');
@endphp
@extends('layouts.app', ['title' => t('results.metaTitle'), 'styles' => ['judging']])
@section('content')
@if ($d['season'])<x-kicker>{{ t('results.kicker', ['year' => $year]) }}</x-kicker>@endif
<h1 class="r-cover">{{ t('results.title') }}</h1>
@if ($d['season']['theme'] ?? null)<p class="r-lede">{{ t('results.theme', ['theme' => $d['season']['theme']]) }}</p>@endif
@if (count($d['seasons']) > 1)
  <nav class="r-actions" aria-label="{{ t('results.seasons') }}">
    @foreach ($d['seasons'] as $x)
      @if ($x['year'] === $year)<strong>{{ $x['year'] }}</strong>@else<x-text-link :href="$link(['sezon' => $x['year']])">{{ $x['year'] }}</x-text-link>@endif
    @endforeach
  </nav>
@endif
@if (! $d['season'])<p class="r-body">{{ t('results.none') }}</p>@endif
@if (count($d['categories']) > 1)
  <nav class="r-actions" aria-label="{{ t('results.categories') }}">
    @if ($d['selected'])<x-text-link :href="$link(['sezon' => $year])">{{ t('results.allCategories') }}</x-text-link>@else<strong>{{ t('results.allCategories') }}</strong>@endif
    @foreach ($d['categories'] as $c)
      @if ($c['categoryId'] === $d['selected'])<strong>@include('judging.cat', ['c' => $c])</strong>@else<x-text-link :href="$link(['sezon' => $year, 'kategori' => $c['categoryId']])">@include('judging.cat', ['c' => $c])</x-text-link>@endif
    @endforeach
  </nav>
@endif
@foreach ($shown as $c)
  <section class="r-section">
    <h2 class="r-section-title">@include('judging.cat', ['c' => $c, 'withSection' => true])
      @if ($c['state'] !== 'announced') <x-status-label kind="secondary">{{ t('results.state_'.$c['state']) }}</x-status-label>@endif</h2>
    @if ($c['state'] === 'pending')
      <p class="r-body">{{ t('results.pending') }}</p>
    @elseif ($c['state'] === 'held')
      <p class="r-body">{{ t('results.held') }}</p>
    @else
      @if ($c['noAward'])<p class="r-body">{{ t('results.noAward') }}</p>@endif
      @if ($c['awards'])
        <ol class="jd-places">
          @foreach ($c['awards'] as $a)
            <li class="jd-place">
              <span class="jd-place-no">{{ t('results.short_'.$a['kind']) }}</span>
              <span><span class="r-small">{{ t('results.kind_'.$a['kind']) }}</span><br>
                <a href="{{ href('O-05', ['workId' => $a['workId']]) }}" class="jd-place-title">{{ $a['title'] }}</a><br>
                <span class="r-small">{{ $a['name'] }}@if ($a['promoted']) · {{ t('results.promoted') }}@endif</span></span>
            </li>
          @endforeach
        </ol>
      @endif
      @if ($c['updateNote'])<p class="r-note">{{ t('results.updated', ['note' => $c['updateNote']]) }}</p>@endif
      <p class="r-small">@if ($c['announcedAt']){{ t('results.announced', ['at' => $day($c['announcedAt'])]) }}@endif
        @if ($c['appealUntil']) {{ t('results.appealUntil', ['at' => $day($c['appealUntil'])]) }}@endif
        @if ($c['childLevel']) {{ t('results.childNote') }}@endif</p>
    @endif
  </section>
@endforeach
@if ($d['season'])
  <section class="r-section">
    <h2 class="r-section-title">{{ t('results.methodTitle') }}</h2>
    <p class="r-body">{{ t('results.method', ['judge' => round(($shown[0]['weights']['judge'] ?? 0.6) * 100), 'reader' => round(($shown[0]['weights']['reader'] ?? 0.4) * 100), 'bonus' => $d['season']['bonusPct']]) }}</p>
    <p class="r-small">{{ t('results.appealDays', ['n' => $d['season']['appealDays']]) }}</p>
  </section>
@endif
@if ($mine)
  <section class="r-section">
    <h2 class="r-section-title">{{ t('results.mineTitle') }}</h2>
    <ul class="r-plain">
      @foreach ($mine as $m)<li class="r-row"><x-text-link :href="href('S-13', ['workId' => $m['workId']])">{{ t('results.mine', ['title' => $m['title']]) }}</x-text-link></li>@endforeach
    </ul>
  </section>
@endif
@endsection
