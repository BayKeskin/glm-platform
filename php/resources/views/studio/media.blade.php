{{-- S-17 Medya (G2). Barındırmada zararlı yazılım taraması olmadığından dosya yükleme kapalıdır; dış video bağlantısı
     eklenir. Her öğede açıklama metni ve iki beyan zorunludur; öğe bölüme eklenir ve gönderimle birlikte denetlenir. --}}
@php
  $p = 'faz3.media.';
  $kind = fn ($s) => match ($s) { 'ready' => 'green', 'rejected', 'failed' => 'red', default => 'yellow' };
  $targets = [];
  foreach ($d['works'] as $w) {
      foreach ($w['parts'] as $pt) {
          if ($pt['editable']) { $targets[$w['workId'].':'.$pt['partNo']] = $w['title'].' · '.t($p.'partNo', ['no' => $pt['partNo']]); }
      }
  }
  $linkWorks = collect($d['works'])->filter(fn ($w) => collect($d['rules'])->firstWhere('genre', $w['genre'])['link'] ?? false);
@endphp
@extends('layouts.app', ['title' => t($p.'metaTitle'), 'styles' => ['studio', 'admin'], 'noindex' => true])
@section('content')
@include('studio.crumbs', ['items' => [[t($p.'toStudio'), href('S-01')]]])
<h1 class="s-title">{{ t($p.'title') }}</h1>
<p class="s-lede">{{ t($p.'lede') }}</p>
<x-form-error name="page"/>
<section class="s-section">
  <h2 class="s-heading">{{ t($p.'rules') }}</h2>
  @if (! $d['rules'])<p class="s-text">{{ t($p.'noRules') }}</p>@endif
  <ul class="ad-plain">
    @foreach ($d['rules'] as $r)
      <li class="ad-item">
        <span class="s-text"><strong>{{ $r['genreName'] }}</strong></span>
        @if ($r['image'])<span class="s-small">{{ t($p.'ruleImage', ['formats' => implode(', ', $r['image']['mime']), 'mb' => round($r['image']['maxBytes'] / 1e6)]) }}</span>@endif
        @if ($r['video'])<span class="s-small">{{ t($p.'ruleVideo', ['formats' => implode(', ', $r['video']['mime']), 'mb' => round($r['video']['maxBytes'] / 1e6), 'seconds' => $r['video']['maxSeconds']]) }}@if ($r['video']['afterScript']) {{ t($p.'afterScript') }}@endif</span>@endif
        @if ($r['link'])<span class="s-small">{{ t($p.'ruleLink') }}</span>@endif
        @if ($r['reviewTargetHours'] && $r['reviewLimitHours'])<span class="s-small">{{ t($p.'review', ['target' => $r['reviewTargetHours'], 'limit' => $r['reviewLimitHours']]) }}</span>@endif
      </li>
    @endforeach
  </ul>
  <p class="s-small">{{ t($p.'uploadClosed') }}</p>
</section>
<section class="s-section">
  <h2 class="s-heading">{{ t($p.'files') }}</h2>
  @if (! $d['items'])<p class="s-text">{{ t($p.'noFiles') }}</p>@endif
  <ul class="ad-plain">
    @foreach ($d['items'] as $i => $m)
      <li class="ad-item">
        <span class="s-text">{{ $m['kind'] === 'link' ? $m['externalUrl'] : ($m['fileName'] ?? t($p.'kind_'.$m['kind'])) }}
          <x-status-label :kind="$kind($m['status'])">{{ t($p.'status_'.$m['status']) }}</x-status-label></span>
        <span class="s-small">{{ t($p.'kind_'.$m['kind']) }}@if ($m['failureReason']) · {{ $m['failureReason'] }}@endif</span>
        @if ($m['altText'])<span class="s-small">{{ t($p.'altShown', ['text' => $m['altText']]) }}</span>@endif
        @foreach ($m['attachedTo'] as $a)
          <span class="s-small">{{ t($p.'attached', ['work' => $a['workTitle'], 'no' => $a['partNo']]) }}
            <x-post-link :action="href('S-17').'/cikar'" :fields="['id' => $m['id'], 'workId' => $a['workId'], 'partNo' => $a['partNo']]">{{ t($p.'detach') }}</x-post-link></span>
        @endforeach
        @if ($m['status'] === 'ready' && $targets)
          <x-form :action="href('S-17').'/ekle'" :name="'attach-'.$m['id']" :submit="t($p.'attach')" submit-as-link>
            <input type="hidden" name="id" value="{{ $m['id'] }}">
            <x-field name="target" type="select" :label="t($p.'attachTo')" :options="$targets"/>
            <x-field name="caption" :label="t($p.'caption')" maxlength="300"/>
          </x-form>
        @endif
        <span class="s-actions">
          @if ($i > 0)<x-post-link :action="href('S-17').'/sira'" :fields="['id' => $m['id'], 'dir' => 'up']">{{ t($p.'up') }}</x-post-link>@endif
          @if ($i < count($d['items']) - 1)<x-post-link :action="href('S-17').'/sira'" :fields="['id' => $m['id'], 'dir' => 'down']">{{ t($p.'down') }}</x-post-link>@endif
        </span>
        <x-confirm-action :action="href('S-17').'/kaldir'" :label="t($p.'remove')" :consequence="t($p.'removeConsequence')" :confirm="t($p.'removeConfirm')">
          <input type="hidden" name="id" value="{{ $m['id'] }}">
        </x-confirm-action>
      </li>
    @endforeach
  </ul>
</section>
<section class="s-section">
  <h2 class="s-heading">{{ t($p.'linkTitle') }}</h2>
  @if ($linkWorks->isEmpty())
    <p class="s-text">{{ t($p.'noWorks') }}</p>
  @else
    <x-form :action="href('S-17').'/baglanti'" name="link" :submit="t($p.'linkSubmit')">
      <x-field name="workId" type="select" :label="t($p.'work')" :options="$linkWorks->mapWithKeys(fn ($w) => [$w['workId'] => $w['title']])->all()"/>
      <x-field name="url" type="url" :label="t($p.'url')" :help="t($p.'urlHelp')" required maxlength="500"/>
      <x-field name="altText" :label="t($p.'alt')" :help="t($p.'altHelp')" required maxlength="500"/>
      <x-field name="durationSeconds" type="number" :label="t($p.'duration')" min="1" max="36000"/>
      <x-check name="thirdParty" :label="t($p.'thirdParty').' *'"/>
      <x-form-error name="thirdParty"/>
      <x-check name="persons" :label="t($p.'persons').' *'"/>
      <x-form-error name="persons"/>
    </x-form>
  @endif
</section>
@endsection
