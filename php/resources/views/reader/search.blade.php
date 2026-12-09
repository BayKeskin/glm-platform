{{-- O-10 Arama. Süzgeçler adres satırındadır; yayımlanmamış içerik hiçbir zaman aranmaz. --}}
@php
  use App\Support\Taxonomy;
  $selects = [
    'tur' => [t('search.corner'), collect(Taxonomy::corners())->mapWithKeys(fn ($c) => [$c => t('corner.'.$c)])->all()],
    'duzey' => [t('search.level'), collect($levels)->mapWithKeys(fn ($l) => [$l => t('level.'.$l)])->all()],
    'dil' => [t('search.language'), ['tr' => t('language.tr')]],
    'bolum' => [t('search.section'), collect(Taxonomy::SECTIONS)->mapWithKeys(fn ($x) => [$x => t('section.'.$x)])->all()],
    'durum' => [t('search.status'), collect(['ongoing', 'completed', 'incomplete'])->mapWithKeys(fn ($x) => [$x => t('status.'.$x)])->all()],
    'sezon' => [t('search.season'), collect($result['seasons'] ?? [])->mapWithKeys(fn ($x) => [(string) $x['year'] => $x['name']])->all()],
  ];
  $short = mb_strlen($text) === 1 || (array_key_exists('q', $raw) && $text === '');
  $nothing = $result && ! $result['works'] && ! $result['authors'] && ! $result['resources'];
@endphp
@extends('layouts.app', ['title' => t('search.metaTitle'), 'mainClass' => 'r-wide'])
@section('content')
<x-kicker>{{ t('search.kicker') }}</x-kicker>
<h1 class="r-title">{{ t('search.title') }}</h1>
<search>
  <form action="{{ href('O-10') }}" method="get" class="f-form">
    <div class="f-field">
      <label for="q" class="f-label">{{ t('search.query') }}</label>
      <input id="q" name="q" type="search" value="{{ $text }}" minlength="2" maxlength="100" class="f-input" aria-describedby="q-yardim">
      <p id="q-yardim" class="f-help">{{ $short ? t('search.tooShort') : t('search.hint') }}</p>
    </div>
    <div class="r-options">
      @foreach ($selects as $name => [$label, $options])
        <div class="f-field">
          <label for="f-{{ $name }}" class="f-label">{{ $label }}</label>
          <select id="f-{{ $name }}" name="{{ $name }}" class="f-input">
            <option value="">{{ t('search.any') }}</option>
            @foreach ($options as $v => $l)<option value="{{ $v }}" @selected(($raw[$name] ?? '') === (string) $v)>{{ $l }}</option>@endforeach
          </select>
        </div>
      @endforeach
    </div>
    <div><x-primary-button type="submit">{{ t('search.submit') }}</x-primary-button></div>
  </form>
</search>
@if ($result)
  @if ($result['works'])
    <section class="r-section">
      <h2 class="r-section-title">{{ t('search.works') }}</h2>
      <ul class="r-plain">
        @foreach ($result['works'] as $w)
          <li class="r-card">
            <a href="{{ href('O-05', ['workId' => $w['workId']]) }}" class="r-card-title">{{ $w['title'] }}</a>
            <div class="r-small">{{ implode(' · ', [t('corner.'.$w['corner']), $w['levelName'], t('status.'.$w['status'])]) }} · <a href="{{ href('O-12', ['penName' => $w['penName']]) }}">{{ $w['penName'] }}</a></div>
            @if ($w['synopsis'])<p class="r-body">{{ $w['synopsis'] }}</p>@endif
          </li>
        @endforeach
      </ul>
    </section>
  @endif
  @if ($result['authors'])
    <section class="r-section">
      <h2 class="r-section-title">{{ t('search.authors') }}</h2>
      <ul class="r-plain">
        @foreach ($result['authors'] as $a)
          <li class="r-row"><a href="{{ href('O-12', ['penName' => $a['penName']]) }}" class="r-row-link"><span class="r-row-title">{{ $a['penName'] }}</span><span class="r-small">{{ t('search.authorWorks', ['count' => $a['works']]) }}</span></a></li>
        @endforeach
      </ul>
    </section>
  @endif
  @if ($result['resources'])
    <section class="r-section">
      <h2 class="r-section-title">{{ t('search.resources') }}</h2>
      <ul class="r-plain">
        @foreach ($result['resources'] as $x)
          <li class="r-card"><a href="{{ href('O-02') }}" class="r-card-title">{{ $x['title'] }}</a><p class="r-body">{{ $x['excerpt'] }}</p></li>
        @endforeach
      </ul>
    </section>
  @endif
  @if ($nothing)
    <section class="r-section">
      <p class="r-body">{{ t('search.none', ['q' => $text]) }}</p>
      @if ($result['suggestions'])
        <p class="r-small">{{ t('search.suggest') }}</p>
        <ul class="r-plain">
          @foreach ($result['suggestions'] as $w)
            <li class="r-row"><a href="{{ href('O-05', ['workId' => $w['workId']]) }}" class="r-row-link"><span class="r-row-title">{{ $w['title'] }}</span><span class="r-small">{{ $w['penName'] }}</span></a></li>
          @endforeach
        </ul>
      @endif
    </section>
  @endif
@endif
<p class="r-small"><x-text-link :href="href('O-01')">{{ t('search.home') }}</x-text-link></p>
@endsection
