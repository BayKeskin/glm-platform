{{-- O-02 Tema sayfası. --}}
@extends('layouts.app', ['title' => t('theme.metaTitle'), 'mainClass' => 'r-page'])
@php
  use App\Support\Fmt;
  $day = fn ($d) => $d ? Fmt::day($d, 'd MMMM') : '';
  $c = $theme['calendar'];
  $of = fn (...$k) => array_values(array_filter($theme['resources'], fn ($r) => in_array($r['kind'], $k, true)));
  $scripture = $of('verse', 'hadith');
  $questions = $of('sample_question');
  $guides = $of('writing_guide', 'sample_text', 'common_mistakes');
  $openCorners = array_values(array_filter(\App\Support\Taxonomy::corners(), fn ($k) => collect($theme['openCategories'])->contains('corner', $k)));
@endphp
@section('content')
<x-kicker>{{ t('theme.kicker', ['year' => $theme['seasonYear']]) }}</x-kicker>
<h1 class="r-cover">{{ $theme['title'] }}</h1>
@if ($theme['isFallbackLanguage'])<p class="r-note">{{ t('theme.fallback') }}</p>@endif
<p class="r-lede">{{ $theme['body'] }}</p>
<div class="r-actions">
  <x-primary-button :href="href('S-02')">{{ t('theme.start') }}</x-primary-button>
  <x-text-link :href="href('O-03', ['corner' => 'tefrika'])">{{ t('theme.readWorks') }}</x-text-link>
</div>
@if ($scripture)
  <section class="r-section">
    <h2 class="r-section-title">{{ t('theme.scripture') }}</h2>
    @foreach ($scripture as $r)
      <blockquote class="r-quote"><p class="r-body">{{ $r['body'] }}</p><footer class="r-quote-ref">{{ $r['title'] }}</footer></blockquote>
    @endforeach
  </section>
@endif
@if ($questions)
  <section class="r-section">
    <h2 class="r-section-title">{{ t('theme.questions') }}</h2>
    <ul class="r-plain">@foreach ($questions as $r)<li class="r-row">{{ $r['body'] }}</li>@endforeach</ul>
  </section>
@endif
@if ($guides)
  <section class="r-section">
    <h2 class="r-section-title">{{ t('theme.guides') }}</h2>
    @foreach ($guides as $r)
      <div class="r-card">
        <span class="r-row-title">{{ $r['kind'] === 'writing_guide' ? $r['title'] : t('theme.kind_'.$r['kind']) }}</span>
        <span class="r-small">{{ $r['body'] }}</span>
      </div>
    @endforeach
  </section>
@endif
<section class="r-section">
  <h2 class="r-section-title">{{ t('theme.calendar') }}</h2>
  <ul class="r-plain">
    @if ($c['writingStartsAt'] && $c['writingEndsAt'])<li class="r-row">{{ t('theme.writing', ['start' => $day($c['writingStartsAt']), 'end' => $day($c['writingEndsAt'])]) }}</li>@endif
    @if ($c['completionEndsAt'])<li class="r-row">{{ t('theme.completion', ['end' => $day($c['completionEndsAt'])]) }}</li>@endif
    @if ($c['readingEndsAt'])<li class="r-row">{{ t('theme.reading', ['end' => $day($c['readingEndsAt'])]) }}</li>@endif
    @if ($c['resultsAt'])<li class="r-row">{{ t('theme.results', ['date' => $day($c['resultsAt'])]) }}</li>@endif
  </ul>
</section>
<section class="r-section">
  <h2 class="r-section-title">{{ t('theme.categories') }}</h2>
  <div class="r-options">
    @foreach ($openCorners as $k)<x-text-link :href="href('O-03', ['corner' => $k])">{{ t('corner.'.$k) }}</x-text-link>@endforeach
  </div>
  <p class="r-small">{{ t('theme.prizes') }}</p>
</section>
@endsection
