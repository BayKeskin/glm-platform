{{-- O-06 Bölüm okuma. Üst çubuk yoktur (tuval tutarsızlığı 1, docs/kararlar.md); ince ilerleme çizgisi ve "Yazı" ayarları.
     Bölüm sonunda oy (O-07, #oy) ve yorumlar (O-08, #yorumlar); ikisi de okuma sunucuca doğrulanana dek kapalıdır.
     Okuma ilerlemesi (D2) reading.js ile bildirilir; yazar kendi eserinde bildirmez. --}}
@php
  use App\Support\Fmt;
  $groups = ['font' => ['serif', 'sans'], 'size' => ['s', 'm', 'l'], 'line' => ['s', 'm', 'l'], 'theme' => ['light', 'dark', 'sepia']];
  $workHref = href('O-05', ['workId' => $part['workId']]);
  $done = $part['nextPartNo'] === null && ($part['isFinal'] || $part['workStatus'] === 'completed');
  // Ekranın tek asıl eylemi: oy formu açıkken "Oyu gönder", değilse "Sonraki bölüm".
  $votePrimary = $vote['gate'] === 'open' && ! $vote['mine'];
  $report = isset($viewer) && $viewer && ! $part['isAuthor'];
  $track = isset($viewer) && $viewer && ! $part['isAuthor'];
@endphp
@extends('layouts.app', ['title' => t('partPage.metaTitle', ['work' => $part['workTitle'], 'no' => $part['partNo']]), 'styles' => ['reading', 'engagement'], 'scripts' => ['reading'], 'mainClass' => 'rd-main'])
@section('content')
<div class="rd-shell" data-font="serif" data-size="m" data-line="m" @if ($track) data-progress="{{ url('bolum/'.$part['partId'].'/ilerleme') }}" data-verified="{{ $comments['gate'] === 'needs_read' ? '0' : '1' }}" @endif>
  <progress class="rd-progress" value="0" max="100" aria-label="{{ t('partPage.progress') }}"></progress>
  <div class="rd-bar">
    <button type="button" class="rd-settings-button" aria-expanded="false" aria-controls="reading-settings" hidden>{{ t('partPage.settings') }}</button>
  </div>
  <section id="reading-settings" class="rd-panel" aria-label="{{ t('partPage.settingsTitle') }}" hidden>
    @foreach ($groups as $key => $values)
      <fieldset class="rd-group">
        <legend class="rd-legend">{{ t('partPage.'.$key) }}</legend>
        <div class="rd-choices">
          @foreach ($values as $v)
            <button type="button" class="rd-choice" data-pref="{{ $key }}" data-value="{{ $v }}" aria-pressed="false">{{ t('partPage.'.$key.'_'.$v) }}</button>
          @endforeach
        </div>
      </fieldset>
    @endforeach
  </section>
  <div class="rd-content">
    <article id="okuma-metni">
      <header class="rd-head">
        <x-kicker>{{ t('partPage.kicker', ['corner' => t('corner.'.$part['corner']), 'level' => $part['levelName']]) }}</x-kicker>
        <h1>{{ $part['workTitle'] }}</h1>
        <h2>{{ t('partPage.partNo', ['no' => $part['partNo']]) }}@if ($part['partTitle']): {{ $part['partTitle'] }}@endif</h2>
        <div class="r-small">{{ t('partPage.byline', ['pen' => $part['penName'], 'date' => Fmt::day($part['publishedAt'], 'd MMMM y'), 'minutes' => $part['readingMinutes']]) }}</div>
      </header>
      <x-prose :doc="$part['body']" dir="ltr" />
      @foreach ($media as $m)
        <figure class="rd-figure">
          @if ($m['kind'] === 'image')
            <img src="/medya/{{ $m['id'] }}" alt="{{ $m['altText'] }}" @if ($m['width']) width="{{ $m['width'] }}" @endif @if ($m['height']) height="{{ $m['height'] }}" @endif class="rd-figure-img" loading="lazy">
          @else
            <p><x-text-link :href="$m['externalUrl'] ?? '/medya/'.$m['id']" rel="noopener noreferrer nofollow">{{ t('partPage.openVideo') }}</x-text-link> · {{ $m['altText'] }}</p>
          @endif
          @if ($m['caption'])<figcaption class="rd-caption">{{ $m['caption'] }}</figcaption>@endif
        </figure>
      @endforeach
    </article>
    @include('reader.partials.vote', ['vote' => $vote, 'partId' => $part['partId'], 'workId' => $part['workId'], 'partNo' => $part['partNo']])
    @include('reader.partials.comments', ['page' => $comments, 'partId' => $part['partId'], 'workId' => $part['workId'], 'partNo' => $part['partNo'], 'viewerId' => $viewer?->accountId])
    <footer class="rd-foot">
      @if ($part['nextPartNo'] && $votePrimary)
        <x-text-link :href="href('O-06', ['workId' => $part['workId'], 'partNo' => $part['nextPartNo']])">{{ t('partPage.next') }}</x-text-link>
      @elseif ($part['nextPartNo'])
        <x-primary-button :href="href('O-06', ['workId' => $part['workId'], 'partNo' => $part['nextPartNo']])">{{ t('partPage.next') }}</x-primary-button>
      @else
        <p class="rd-finished">{{ t($done ? 'partPage.finished' : 'partPage.noNext') }}</p>
      @endif
      @if ($part['previousPartNo'])<x-text-link :href="href('O-06', ['workId' => $part['workId'], 'partNo' => $part['previousPartNo']])">{{ t('partPage.previous') }}</x-text-link>@endif
      <x-text-link :href="$workHref">{{ t('partPage.toWork') }}</x-text-link>
      @if ($report)<x-text-link :href="href('O-09', [], ['tur' => 'part', 'id' => $part['partId']])">{{ t('partPage.report') }}</x-text-link>@endif
    </footer>
  </div>
</div>
@endsection
