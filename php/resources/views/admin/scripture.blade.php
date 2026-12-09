{{-- K-19 Ayet ve hadis kaynakları: ilmî ekip ekler, ikinci kişi doğrular; düzeltme yeni sürümdür. --}}
@php
  $base = href('K-19');
  $filters = [[t('admin.scripture.all'), []], [t('admin.scripture.kind_quran'), ['tur' => 'quran']], [t('admin.scripture.kind_hadith'), ['tur' => 'hadith']],
    [t('admin.scripture.status_unverified'), ['durum' => 'unverified']], [t('admin.scripture.status_unusable'), ['durum' => 'unusable']]];
@endphp
@extends('layouts.app', ['title' => t('admin.scripture.metaTitle'), 'mainClass' => 's-wide', 'styles' => ['studio', 'review', 'admin'], 'noindex' => true])
@section('content')
@include('admin.crumbs', ['title' => t('admin.scripture.title')])
@if (! $d['canEdit'])<p class="s-small">{{ t('admin.scripture.readOnly') }}</p>@endif
<nav class="ad-row" aria-label="{{ t('admin.scripture.listTitle') }}">
  @foreach ($filters as [$label, $q])<x-text-link :href="href('K-19', [], $q)">{{ $label }}</x-text-link>@endforeach
</nav>
@if ($d['suggestions'])
  <section class="s-section">
    <h2 class="s-heading">{{ t('admin.scripture.suggestionsTitle') }}</h2>
    <ul class="ad-plain">
      @foreach ($d['suggestions'] as $g)
        <li class="ad-item">
          <span class="s-text">{{ t('admin.scripture.suggestionLine', ['ref' => $g['citedRef'], 'who' => $g['suggestedBy']]) }}</span>
          <blockquote class="s-quote">{{ $g['quotedText'] }}</blockquote>
          @if ($d['canEdit'])
            <x-form :action="$base.'/oneri'" :name="'sg-'.$g['id']" :submit="t('admin.scripture.accept')" submit-as-link>
              <input type="hidden" name="suggestionId" value="{{ $g['id'] }}"><input type="hidden" name="decision" value="accept">
              <x-field name="translationSource" :label="t('admin.scripture.translation').' *'" maxlength="120"/>
            </x-form>
            <x-post-link :action="$base.'/oneri'" :fields="['suggestionId' => $g['id'], 'decision' => 'reject']">{{ t('admin.scripture.reject') }}</x-post-link>
          @endif
        </li>
      @endforeach
    </ul>
  </section>
@endif
<section class="s-section">
  <h2 class="s-heading">{{ t('admin.scripture.listTitle') }}</h2>
  @if (! $d['items'])<p class="s-text">{{ t('admin.scripture.none') }}</p>@endif
  <ul class="ad-plain">
    @foreach ($d['items'] as $x)
      <li class="ad-item">
        <span class="s-text">{{ t('admin.scripture.kind_'.$x['kind']) }} · {{ $x['refLabel'] }} · {{ $x['languageCode'] }}
          @if ($x['unusableReason'])<x-status-label kind="red">{{ t('admin.scripture.status_unusable') }}</x-status-label>
          @elseif ($x['verified'])<x-status-label kind="green">{{ t('admin.scripture.status_verified') }}</x-status-label>
          @else<x-status-label kind="yellow">{{ t('admin.scripture.status_unverified') }}</x-status-label>@endif</span>
        <span class="s-small">{{ $x['content'] }} — {{ $x['translationSource'] }}@if ($x['authenticity']) · {{ $x['authenticity'] }}@endif @if ($x['unusableReason']) · {{ $x['unusableReason'] }}@endif @if ($x['verifiedBy']) · {{ t('admin.scripture.verifiedBy', ['who' => $x['verifiedBy']]) }}@endif · {{ t('admin.scripture.version', ['n' => $x['version']]) }}</span>
        @if ($d['canEdit'])
          <div class="ad-row">
            @if (! $x['verified'] && ! $x['unusableReason'])<x-post-link :action="$base.'/dogrula'" :fields="['sourceId' => $x['id']]">{{ t('admin.scripture.verify') }}</x-post-link>@endif
            <details class="rv-details" @if(session('qlm_form') === 'src-'.$x['id']) open @endif>
              <summary>{{ t('admin.scripture.edit') }}</summary>
              @include('admin.scripture-form', ['x' => $x, 'form' => 'src-'.$x['id']])
            </details>
          </div>
        @endif
      </li>
    @endforeach
  </ul>
</section>
@if ($d['canEdit'])
  <section class="s-section">
    <details class="rv-details" @if(session('qlm_form') === 'src-new') open @endif>
      <summary>{{ t('admin.scripture.addTitle') }}</summary>
      @include('admin.scripture-form', ['x' => null, 'form' => 'src-new'])
    </details>
  </section>
@endif
@endsection
