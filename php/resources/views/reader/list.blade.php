{{-- O-04 Liste sayfası. Köşe, düzey, bölüm ve liste türü adres parametrelerindedir. --}}
@php
  use App\Support\Fmt;
  $c = $p['category'];
  $day = fn ($d, $long = false) => Fmt::day($d, $long ? 'd MMMM y' : 'd MMMM');
  $url = fn ($d) => href('O-04', ['date' => $d], ['corner' => $q['corner'], 'level' => $q['level'], 'section' => $q['section'], 'kind' => $q['kind']]);
  $title = $q['kind'] === 'top10' && $c['childLayout'] ? t('listPage.kind_top3') : t('listPage.kind_'.$q['kind']);
  $f = $p['formula'];
@endphp
@extends('layouts.app', ['title' => t('listPage.metaTitle', ['title' => t('listPage.kind_'.$q['kind']), 'corner' => t('corner.'.$q['corner'])]), 'mainClass' => 'r-page'])
@section('content')
<x-kicker>{{ t('listPage.kicker', ['corner' => t('corner.'.$q['corner']), 'level' => $c['levelName']]) }}</x-kicker>
<h1 class="r-title">{{ $title }}</h1>
<div class="r-date-nav">
  @if ($p['previousDate'])<a href="{{ $url($p['previousDate']) }}" class="r-option">{{ t('listPage.previous', ['date' => $day($p['previousDate'])]) }}</a>@else<span></span>@endif
  <span class="r-row-title">{{ t('listPage.issue', ['date' => $day($p['date'] ?? $date, true)]) }}</span>
  @if ($p['nextDate'])<a href="{{ $url($p['nextDate']) }}" class="r-option">{{ t('listPage.next', ['date' => $day($p['nextDate'])]) }}</a>@else<span></span>@endif
</div>
@if ($p['date'] && $p['date'] !== $date)<p class="r-note">{{ t('listPage.fallback', ['requested' => $day($date), 'date' => $day($p['date'])]) }}</p>@endif
@if (! $p['entries'])
  <p class="r-body">{{ t('listPage.none') }}</p>
@else
  <ol class="r-plain">
    @foreach ($p['entries'] as $e)
      <li class="r-row">
        <a href="{{ href('O-05', ['workId' => $e['workId']]) }}" class="r-row-link">
          @unless ($c['childLayout'])<span class="r-rank">{{ $e['rank'] }}</span>@endunless
          <span class="r-row-title">{{ $e['title'] }}</span>
          <span class="r-small">{{ t('home.partShort', ['pen' => $e['penName'], 'part' => $e['partNo']]) }}</span>
        </a>
      </li>
    @endforeach
  </ol>
@endif
@if ($q['kind'] === 'top10' && $f)
  <section class="r-section">
    <h2 class="r-section-title">{{ t('listPage.howTitle') }}</h2>
    <p class="r-body">{{ t('listPage.howBody', ['reads' => $f['verifiedReads'], 'votes' => $f['votes'], 'continuation' => $f['continuation'],
      'consistency' => $f['consistency'], 'editor' => $f['editor'], 'days' => $f['lookbackDays']]) }}</p>
  </section>
@endif
@endsection
