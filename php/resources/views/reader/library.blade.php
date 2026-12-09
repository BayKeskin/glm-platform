{{-- O-11 Kitaplığım: beş sekme, sekme adres satırında (?sekme=takip). Giriş gerekir. --}}
@php($items = $lib[$tab])
@extends('layouts.app', ['title' => t('library.title'), 'mainClass' => 'r-wide', 'styles' => ['engagement'], 'noindex' => true])
@section('content')
<x-kicker>{{ t('library.kicker') }}</x-kicker>
<h1 class="r-title">{{ t('library.title') }}</h1>
<nav aria-label="{{ t('library.tabs') }}" class="e-tabs">
  @foreach ($tabs as $x => $slug)
    <a href="{{ href('O-11', [], ['sekme' => $slug]) }}" class="{{ $x === $tab ? 'r-option-on' : 'r-option' }}" @if($x === $tab) aria-current="page" @endif>{{ t('library.tab_'.$x) }}</a>
  @endforeach
</nav>
@if (! $items)
  <section class="r-section">
    <p class="r-body">{{ t('library.empty_'.$tab) }}</p>
    @if ($tab !== 'downloads')<div><x-text-link :href="href('O-01')">{{ t('library.toHome') }}</x-text-link></div>@endif
  </section>
@else
  <ul class="r-plain">
    @foreach ($items as $it)
      <li class="r-card">
        @if ($it['available'] && $it['title'])
          <a href="{{ $tab === 'continue' && $it['partNo'] ? href('O-06', ['workId' => $it['workId'], 'partNo' => $it['partNo']]) : href('O-05', ['workId' => $it['workId']]) }}" class="r-card-title">{{ $it['title'] }}</a>
          <div class="r-small">{{ implode(' · ', array_filter([$it['corner'] ? t('corner.'.$it['corner']) : null, $it['levelName'], $it['penName']])) }}@if ($tab === 'continue' && $it['partNo']) · {{ t('library.continueAt', ['no' => $it['partNo']]) }}@endif</div>
          @if ($tab === 'voted' && $it['vote'])
            <div class="r-small">{{ $it['vote']['like'] ? t('library.voteLike') : t('library.voteScores', ['theme' => $it['vote']['theme'] ?? 0, 'thought' => $it['vote']['thought'] ?? 0, 'recommend' => $it['vote']['recommend'] ?? 0]) }}</div>
          @endif
        @else
          <div class="e-gray"><x-status-label>{{ t('library.unavailable') }}</x-status-label></div>
        @endif
        @if ($tab === 'following' || $tab === 'list')
          <form method="post" action="{{ href('O-05', ['workId' => $it['workId']]).($tab === 'following' ? '/takip' : '/liste') }}">@csrf
            <input type="hidden" name="on" value="0"><input type="hidden" name="back" value="{{ href('O-11', [], ['sekme' => $tabs[$tab]]) }}">
            <x-text-link submit>{{ t($tab === 'following' ? 'library.unfollow' : 'library.removeFromList') }}</x-text-link>
          </form>
        @endif
      </li>
    @endforeach
  </ul>
@endif
@endsection
