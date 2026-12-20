{{-- S-07 Yazım düzeltmesi: yayımlanmış metin, kalan süre ve fark görünümü ("Farkı gör" sunucuda hesaplar). --}}
@php
  $back = href('S-06', ['workId' => $v['workId'], 'partNo' => $v['partNo']]);
  $date = fn ($x) => \App\Support\Fmt::dateTime($x, 'd MMMM HH:mm');
@endphp
@extends('layouts.app', ['title' => t('studio.typo.metaTitle'), 'mainClass' => 's-page', 'styles' => ['studio', 'review'], 'noindex' => true])
@section('content')
@include('studio.crumbs', ['items' => [[t('studio.typo.toReview'), $back]]])
<x-kicker>{{ t('studio.typo.kicker', ['no' => $v['partNo']]) }}</x-kicker>
<h1 class="s-title">{{ $v['workTitle'] }}</h1>
<p class="s-text">{{ t('studio.typo.rule', ['pct' => $v['maxChangePct']]) }}</p>
@if ($v['until'] && ! $v['blocker'])<p class="s-small">{{ t('studio.typo.until', ['date' => $date($v['until'])]) }}</p>@endif
@if ($v['rejectedNote'])<p class="s-warn">{{ t('studio.typo.rejected') }} {{ t('studio.typo.rejectedNote') }} {{ $v['rejectedNote'] }}</p>@endif

@if ($v['blocker'])
  <x-gap tag="p" class="s-warn" role="alert" :label="false" :fix="$v['blocker'] === 'not_published' ? \App\Support\Gap::fix('not_published', ['workId' => $v['workId'], 'partNo' => $v['partNo']]) : null">{{ t('studio.typo.blocker_'.$v['blocker']) }}</x-gap>
  @if ($v['blocker'] === 'pending')<p class="s-small">{{ t('studio.typo.pendingNote') }}</p>@endif
  <div><x-text-link :href="$back">{{ t('studio.typo.cancel') }}</x-text-link></div>
@else
  <x-form :action="href('S-07', ['workId' => $v['workId'], 'partNo' => $v['partNo']])" name="typo" :submit="t('studio.typo.send')">
    <x-field type="textarea" name="text" :label="t('studio.typo.textLabel')" :value="$text ?? $v['publishedText']" rows="18"/>
    @if ($preview)
      <h2 class="rv-h3">{{ t('studio.typo.diffTitle') }}</h2>
      <p class="s-small">{{ t('studio.typo.diffHint') }}</p>
      @if ($preview['any'])
        @include('panel.diff', ['ops' => $preview['ops']])
        <p class="s-small">{{ t('studio.typo.stats', ['n' => $preview['changed'], 'pct' => $preview['pct']]) }}</p>
        @if ($preview['pct'] > $v['maxChangePct'])<p class="s-warn" role="alert">{{ t('studio.typo.over') }}</p>@endif
      @else
        <p class="s-small">{{ t('studio.typo.noChange') }}</p>
      @endif
    @endif
    <x-slot:secondary>
      <x-text-link submit name="onizle" value="1">{{ t('studio.typo.preview') }}</x-text-link>
      <x-text-link :href="$back">{{ t('studio.typo.cancel') }}</x-text-link>
    </x-slot:secondary>
  </x-form>
@endif
@endsection
