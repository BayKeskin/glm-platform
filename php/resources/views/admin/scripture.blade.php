{{-- K-19 Ayet ve hadis kaynakları: ilmî ekip ekler, ikinci kişi doğrular; düzeltme yeni sürümdür. Ekleme ve düzenleme pencerede. --}}
@php
  $p = 'admin.scripture.';
  $base = href('K-19');
  $kind = request()->query('tur');
  $status = request()->query('durum');
@endphp
@extends('layouts.app', ['title' => t($p.'metaTitle'), 'mainClass' => 's-wide', 'styles' => ['studio', 'admin'], 'noindex' => true])
@section('content')
<x-admin-head :title="t($p.'title')" :saved="$saved">
  @if ($d['canEdit'])
    <x-slot:action>
      <x-window window="w-new" :title="t($p.'addTitle')" :label="t($p.'addTitle')" kind="pri">@include('admin.scripture-form', ['x' => null, 'form' => 'src-new'])</x-window>
    </x-slot:action>
  @endif
  {{ t($p.'readOnly') }}
</x-admin-head>
@if ($d['suggestions'])
  <x-card :title="t($p.'suggestionsTitle')">
    <ul class="yn-rows">
      @foreach ($d['suggestions'] as $g)
        <li>
          <div class="yn-row-main">
            <span class="yn-row-title">{{ t($p.'suggestionLine', ['ref' => $g['citedRef'], 'who' => $g['suggestedBy']]) }}</span>
            <span class="yn-soft">{{ $g['quotedText'] }}</span>
          </div>
          @if ($d['canEdit'])
            <div class="yn-acts">
              <x-window :window="'w-sg-'.$g['id']" :title="t($p.'accept')" :sub="$g['citedRef']" :label="t($p.'accept')" small>
                <x-form :action="$base.'/oneri'" :name="'sg-'.$g['id']" :submit="t($p.'accept')">
                  <input type="hidden" name="suggestionId" value="{{ $g['id'] }}"><input type="hidden" name="decision" value="accept">
                  <p class="yn-soft">{{ $g['quotedText'] }}</p>
                  <x-field name="translationSource" :label="t($p.'translation').' *'" maxlength="120"/>
                </x-form>
              </x-window>
              <x-act :action="$base.'/oneri'" :fields="['suggestionId' => $g['id'], 'decision' => 'reject']" kind="dan" small>{{ t($p.'reject') }}</x-act>
            </div>
          @endif
        </li>
      @endforeach
    </ul>
  </x-card>
@endif
<form method="GET" action="{{ $base }}" class="yn-filter is-short">
  <x-field name="tur" type="select" :label="t($p.'kind')" :value="$kind" :options="['' => t($p.'all'), 'quran' => t($p.'kind_quran'), 'hadith' => t($p.'kind_hadith')]"/>
  <x-field name="durum" type="select" :label="t($p.'statusLabel')" :value="$status" :options="['' => t($p.'all'), 'unverified' => t($p.'status_unverified'), 'unusable' => t($p.'status_unusable')]"/>
  <button type="submit" class="q-outline">{{ t($p.'filter') }}</button>
</form>
<p class="yn-sum">{{ t($p.'sum', ['n' => count($d['items'])]) }}</p>
@if ($d['items'])
  <x-card>
    <ul class="yn-rows">
      @foreach ($d['items'] as $x)
        <li>
          <div class="yn-row-main">
            <span class="yn-row-title">{{ t($p.'kind_'.$x['kind']) }} · {{ $x['refLabel'] }} · {{ $x['languageCode'] }}
              @if ($x['unusableReason'])<x-status-label kind="red">{{ t($p.'status_unusable') }}</x-status-label>
              @elseif ($x['verified'])<x-status-label kind="green">{{ t($p.'status_verified') }}</x-status-label>
              @else<x-status-label kind="yellow">{{ t($p.'status_unverified') }}</x-status-label>@endif</span>
            <span class="yn-text">{{ $x['content'] }}</span>
            <span class="yn-soft">{{ $x['translationSource'] }}@if ($x['authenticity']) · {{ $x['authenticity'] }}@endif @if ($x['unusableReason']) · {{ $x['unusableReason'] }}@endif @if ($x['verifiedBy']) · {{ t($p.'verifiedBy', ['who' => $x['verifiedBy']]) }}@endif · {{ t($p.'version', ['n' => $x['version']]) }}</span>
          </div>
          @if ($d['canEdit'])
            <div class="yn-acts">
              @if (! $x['verified'] && ! $x['unusableReason'])<x-act :action="$base.'/dogrula'" :fields="['sourceId' => $x['id']]" small>{{ t($p.'verify') }}</x-act>@endif
              <x-window :window="'w-src-'.$x['id']" :title="t($p.'editTitle')" :sub="$x['refLabel']" :label="t($p.'edit')" small>@include('admin.scripture-form', ['form' => 'src-'.$x['id']])</x-window>
            </div>
          @endif
        </li>
      @endforeach
    </ul>
  </x-card>
@endif
@endsection
