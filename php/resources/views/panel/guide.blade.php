{{-- Y-10 Yayın Rehberi: editör, kurul üyesi ve Üstad okur; yetkililer madde ekler. --}}
@php
  $sections = \App\Modules\Review\GuideService::SECTIONS;
  $date = fn ($x) => \App\Support\Fmt::dateTime($x, 'd MMMM y');
  $needAck = $g['isEditor'] && ! $g['acknowledged'];
@endphp
@extends('layouts.app', ['title' => t('review.guide.metaTitle'), 'mainClass' => 's-page', 'styles' => ['studio', 'review'], 'noindex' => true])
@section('content')
@if ($g['isEditor'])@include('panel.crumbs', ['items' => [[t('review.guide.toQueue'), href('Y-01')]]])@endif
<h1 class="s-title">{{ t('review.guide.title') }}</h1>
<p class="s-small">{{ t('review.guide.version', ['v' => $g['version']]) }}</p>
@if ($g['inSeason'] && $g['canEdit'])<p class="s-warn">{{ t('review.guide.inSeason') }}</p>@endif

@if ($needAck)
  <p class="s-warn">{{ t('review.guide.mustAck') }}</p>
  <form method="post" action="{{ href('Y-10') }}/onay">@csrf<x-primary-button>{{ t('review.guide.ack') }}</x-primary-button></form>
@endif
@if ($g['isEditor'] && $g['acknowledged'] && $g['version'] > 0)<p class="s-small">{{ t('review.guide.acked') }}</p>@endif

<form method="get" action="{{ href('Y-10') }}" class="rv-filters" role="search">
  <x-field name="q" :label="t('review.guide.searchLabel')" :value="$g['q']" maxlength="100"/>
  <x-text-link submit>{{ t('review.guide.searchSubmit') }}</x-text-link>
</form>

@if (! $g['entries'])<p class="s-text">{{ t('review.guide.none') }}</p>@endif
@foreach ($sections as $sec)
  @php($list = array_filter($g['entries'], fn ($e) => $e['section'] === $sec))
  @if ($list)
    <section class="s-section">
      <h2 class="s-heading">{{ t('review.guide.section_'.$sec) }}</h2>
      @foreach ($list as $e)
        <article class="rv-finding" id="{{ $e['code'] }}">
          <h3 class="rv-h3">{{ $e['code'] }} · {{ $e['title'] }}</h3>
          <p class="s-text">{{ $e['body'] }}</p>
          @if ($e['examples'])
            <span class="s-small">{{ t('review.guide.examples') }}</span>
            <ul class="rv-plain">@foreach ($e['examples'] as $x)<li><blockquote class="rv-quote">{{ $x }}</blockquote></li>@endforeach</ul>
          @endif
          <span class="s-small">{{ t('review.guide.effective', ['date' => $date($e['effectiveFrom'])]) }}</span>
        </article>
      @endforeach
    </section>
  @endif
@endforeach

<section class="s-section">
  <h2 class="s-heading">{{ t('review.guide.historyTitle') }}</h2>
  <ul class="rv-plain">
    @foreach ($g['history'] as $h)
      <li class="s-small">{{ t('review.guide.historyLine', ['code' => $h['code'], 'title' => $h['title'], 'v' => $h['version'], 'date' => $date($h['effectiveFrom'])]) }}</li>
    @endforeach
  </ul>
</section>

@if ($g['canEdit'])
  <section class="s-section">
    <details class="rv-details" @if(session('qlm_form') === 'guide') open @endif>
      <summary>{{ t('review.guide.editTitle') }}</summary>
      <x-form :action="href('Y-10')" name="guide" :submit="t('review.guide.save')" :submit-as-link="$needAck">
        <x-field name="code" :label="t('review.guide.code').' *'" maxlength="20"/>
        <x-field type="select" name="section" :label="t('review.guide.section')" :options="collect($sections)->mapWithKeys(fn ($x) => [$x => t('review.guide.section_'.$x)])->all()"/>
        <x-field name="title" :label="t('review.guide.titleField').' *'" maxlength="200"/>
        <x-field type="textarea" name="body" :label="t('review.guide.body').' *'" maxlength="8000" rows="6"/>
        <x-field type="textarea" name="examples" :label="t('review.guide.examplesField')" rows="3"/>
        <x-check name="explanatory" :label="t('review.guide.explanatory')"/>
      </x-form>
    </details>
  </section>
@endif
@endsection
