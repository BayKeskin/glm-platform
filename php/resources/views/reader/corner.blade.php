{{-- O-03 Kategori sayfası. Köşe yolda; düzey, bölüm ve sıralama adres parametrelerindedir. --}}
@php
  use App\Support\Fmt;
  $c = $p['category'];
  $url = fn (array $over) => href('O-03', ['corner' => $corner], [...['level' => $q['level'], 'section' => $q['section'], 'sort' => $p['sort']], ...$over]);
  $noun = t('genreNoun.'.\App\Support\Taxonomy::CORNER_GENRE[$corner]);
@endphp
@extends('layouts.app', ['title' => t('cornerPage.metaTitle', ['corner' => t('corner.'.$corner), 'level' => $c['levelName']]), 'mainClass' => 'r-page'])
@section('content')
<x-kicker>{{ implode(' · ', [t('cornerPage.kicker'), t('corner.'.$corner), $c['levelName']]) }}</x-kicker>
<h1 class="r-title">{{ t('corner.'.$corner) }} · {{ $c['levelName'] }}</h1>
<p class="r-lede">{{ $c['readerMaxAge'] ? t('cornerPage.ageNote', ['min' => $c['readerMinAge'], 'max' => $c['readerMaxAge'] - 1, 'noun' => $noun])
  : t('cornerPage.ageNoteOpen', ['min' => $c['readerMinAge'], 'noun' => $noun]) }}</p>
@if ($c['readTogether'])<p class="r-note">{{ t('cornerPage.readTogether') }}</p>@endif
<nav class="r-options" aria-label="{{ t('cornerPage.kicker') }}">
  @foreach (['everyone', 'authors'] as $sec)
    <a href="{{ $url(['section' => $sec]) }}" class="{{ $sec === $q['section'] ? 'r-option-on' : 'r-option' }}" @if ($sec === $q['section']) aria-current="page" @endif>{{ t('section.'.$sec) }}</a>
  @endforeach
</nav>
@unless ($c['childLayout'])
  <nav class="r-options" aria-label="{{ t('cornerPage.sort') }}">
    <span class="r-option-label">{{ t('cornerPage.sort') }}</span>
    @foreach (['newest', 'today', 'completed'] as $k)
      <a href="{{ $url(['sort' => $k]) }}" class="{{ $k === $p['sort'] ? 'r-option-on' : 'r-option' }}" @if ($k === $p['sort']) aria-current="page" @endif>{{ t('cornerPage.sort_'.$k) }}</a>
    @endforeach
  </nav>
@endunless
@if ($p['empty'])
  <section class="r-section">
    <p class="r-body">{{ t('home.empty', ['noun' => $noun]) }}</p>
    @if ($p['empty']['writingEndsAt'])<p class="r-note">{{ t('home.emptyPeriod', ['date' => Fmt::day($p['empty']['writingEndsAt'], 'd MMMM')]) }}</p>@endif
  </section>
@else
  <section>
    @if ($c['childLayout'])<p class="r-note">{{ t('cornerPage.childNote') }}</p>@endif
    @foreach ($p['cards'] as $w)
      @php
        $meta = array_filter([$w['penName'], $c['childLayout'] ? null : t('cornerPage.parts', ['count' => $w['partCount']]), t('status.'.$w['status']),
          $c['childLayout'] ? null : t('cornerPage.lastPart', ['date' => Fmt::day($w['lastPartDate'], 'd MMMM')]),
          $w['inTop10'] && ! $c['childLayout'] ? t('cornerPage.top10Badge') : null]);
      @endphp
      <article class="r-card">
        <a href="{{ href('O-05', ['workId' => $w['workId']]) }}" class="r-card-title">{{ $w['title'] }}</a>
        @if ($w['synopsis'])<p class="r-body">{{ $w['synopsis'] }}</p>@endif
        <div class="r-small">{{ implode(' · ', $meta) }}</div>
      </article>
    @endforeach
  </section>
@endif
@endsection
