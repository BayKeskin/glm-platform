{{-- Y-09 İkinci inceleme (C8). Kaldırma kararlarının tamamı ve haftalık örneklem ikinci editöre gider. İlk editörün
     kararı, ikinci editör kendi kararını kaydedene kadar gösterilmez; uyuşmazlık kurula gider. --}}
@php
  $p = 'faz2.second.';
  $c = $d['current'];
@endphp
@extends('layouts.app', ['title' => t($p.'title'), 'mainClass' => 's-wide', 'styles' => ['studio', 'admin'], 'noindex' => true])
@section('content')
@include('panel.crumbs', ['items' => [[t('review.queue.title'), href('Y-01')]]])
<h1 class="s-title">{{ t($p.'title') }}</h1>
<x-form-error name="page"/>
@if ($sampled !== null)<p class="s-small" role="status">{{ t('faz2.second.sampled', ['count' => (int) $sampled]) }}</p>@endif
<p class="s-small">{{ t($p.'lede') }}</p>
@if ($c)
  <section class="s-section">
    <h2 class="s-heading">{{ t($p.'partTitle', ['title' => $c['workTitle'], 'no' => $c['partNo']]) }}</h2>
    <x-prose :doc="$c['text']" dir="ltr"/>
    @if ($c['result'])
      <div class="ad-stack">
        <p class="s-text">{{ t($p.'mine', ['outcome' => t($p.'outcome_'.$c['result']['mine'])]) }}
          {{ t($p.'first', ['outcome' => \App\Support\Msg::has('faz2.second.outcome_'.$c['result']['first']) ? t($p.'outcome_'.$c['result']['first']) : $c['result']['first']]) }}
          <x-status-label :kind="$c['result']['agrees'] ? 'green' : 'yellow'">{{ $c['result']['agrees'] ? t($p.'agrees') : t($p.'disagrees') }}</x-status-label></p>
        @if ($c['result']['firstNote'])<p class="s-small">{{ $c['result']['firstNote'] }}</p>@endif
        @if ($c['result']['boardCaseOpened'])<p class="s-small">{{ t($p.'boardOpened') }}</p>@endif
      </div>
    @else
      <x-form :action="href('Y-09')" name="second" :submit="t($p.'save')">
        <input type="hidden" name="id" value="{{ $c['id'] }}">
        <x-group name="outcome" :legend="t($p.'outcome').' *'">
          @foreach (\App\Modules\Review\SecondReviewService::OUTCOMES as $o)
            <x-check type="radio" name="outcome" :value="$o" :label="t($p.'outcome_'.$o)"/>
          @endforeach
        </x-group>
        <x-field name="note" type="textarea" :label="t($p.'note')" rows="3" maxlength="2000"/>
      </x-form>
    @endif
    <p class="s-small"><x-text-link :href="href('Y-09')">{{ t($p.'back') }}</x-text-link></p>
  </section>
@else
  <section class="s-section">
    @if (! $d['items'])
      <p class="s-text">{{ t($p.'empty') }}</p>
    @else
      <ul class="ad-plain">
        @foreach ($d['items'] as $i)
          <li class="ad-item">
            <x-text-link :href="href('Y-09', [], ['id' => $i['id']])">{{ t($p.'partTitle', ['title' => $i['workTitle'], 'no' => $i['partNo']]) }}</x-text-link>
            <span class="s-small">{{ t($p.'origin_'.$i['origin']) }} · {{ \App\Support\Fmt::dateTime($i['sampledAt'], 'd MMMM') }}@if ($i['mine']) · {{ t($p.'assignedToMe') }}@endif</span>
          </li>
        @endforeach
      </ul>
    @endif
  </section>
@endif
@if ($d['editors'] !== null)
  <section class="s-section">
    <h2 class="s-heading">{{ t($p.'editorsTitle') }}</h2>
    <ul class="ad-plain">
      @foreach ($d['editors'] as $e)
        <li class="s-small">{{ t($p.'editorLine', ['who' => $e['penName'], 'reviewed' => $e['reviewed'], 'off' => $e['disagreements']]) }}</li>
      @endforeach
    </ul>
    <x-post-link :action="href('Y-09').'/orneklem'">{{ t($p.'sample') }}</x-post-link>
  </section>
@endif
@endsection
