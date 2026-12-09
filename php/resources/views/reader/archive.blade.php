{{-- O-16 Arşiv: geçmiş sezonlar, temaları, ödülleri ve antolojileri. Herkese açık. --}}
@php($sel = $d['selected'])
@extends('layouts.app', ['title' => t('faz2.archive.title')])
@section('content')
<x-kicker>{{ t('faz2.archive.kicker') }}</x-kicker>
<h1 class="r-title">{{ t('faz2.archive.title') }}</h1>
@if (! $d['seasons'])
  <p class="r-body">{{ t('faz2.archive.empty') }}</p>
@else
  <p class="r-inline">
    @foreach ($d['seasons'] as $x)
      @if ($sel && $x['id'] === $sel['id'])<strong>{{ $x['name'] }}</strong>@else<x-text-link :href="href('O-16', [], ['sezon' => $x['id']])">{{ $x['name'] }}</x-text-link>@endif
    @endforeach
  </p>
@endif
@if ($sel)
  <x-rule/>
  <h2 class="r-section-title">{{ $sel['name'] }}</h2>
  @if ($sel['theme'])<p class="r-lede">{{ t('faz2.archive.theme', ['title' => $sel['theme']['title']]) }}@if ($sel['theme']['summary']) {{ $sel['theme']['summary'] }}@endif</p>@endif
  <section class="r-section">
    <h3 class="r-section-title">{{ t('faz2.archive.awards') }}</h3>
    @if (! $sel['awards'])
      <p class="r-small">{{ t('faz2.archive.noAwards') }}</p>
    @else
      @foreach ($sel['categories'] as $c)
        @php($list = array_filter($sel['awards'], fn ($a) => $a['categoryId'] === $c['id']))
        @if ($list)
          <p class="r-small">{{ t('genreNoun.'.$c['genre']) }} · {{ t('level.'.$c['level']) }}</p>
          <ul class="r-plain">
            @foreach ($list as $a)
              <li class="r-row">
                @if ($a['readable'])<x-text-link :href="href('O-05', ['workId' => $a['workId']])">{{ $a['workTitle'] }}</x-text-link>@else<span>{{ $a['workTitle'] }}</span>@endif
                <span class="r-small">{{ t('faz2.archive.awardLine', ['name' => $a['name'], 'kind' => t('results.kind_'.$a['kind'])]) }}</span>
              </li>
            @endforeach
          </ul>
        @endif
      @endforeach
    @endif
  </section>
  @if ($sel['anthologies'])
    <section class="r-section">
      <h3 class="r-section-title">{{ t('faz2.archive.anthologies') }}</h3>
      @foreach ($sel['anthologies'] as $b)
        <p class="r-body">{{ $b['title'] }} <span class="r-small">{{ $b['printed'] && $b['printedAt'] ? t('faz2.archive.printed', ['date' => \App\Support\Fmt::dateTime($b['printedAt'], 'MMMM y')]) : t('faz2.archive.notPrinted') }}</span></p>
        <ul class="r-plain">
          @foreach ($b['entries'] as $w)<li class="r-small">{{ t('faz2.archive.bookLine', ['title' => $w['workTitle'], 'name' => $w['name']]) }}</li>@endforeach
        </ul>
      @endforeach
    </section>
  @endif
@endif
@endsection
