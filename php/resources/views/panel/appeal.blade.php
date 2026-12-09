{{-- Y-06 İtiraz inceleme: itiraz edilen karar, yazarın gerekçesi, metin ve rapor; sonuç ya da kurula aktarma.
     İtiraz, kararı veren editöre hiç gelmez (serviste 403). --}}
@php
  $when = fn ($x) => \App\Support\Fmt::dateTime($x, 'd MMMM HH:mm');
  $base = href('Y-06', ['appealId' => $a['appealId']]);
@endphp
@extends('layouts.app', ['title' => t('panel.appeal.metaTitle'), 'mainClass' => 's-page', 'styles' => ['studio', 'review'], 'noindex' => true])
@section('content')
@include('panel.crumbs', ['items' => [[t('panel.appeal.back'), href('Y-01')]]])
<x-kicker>{{ t('panel.appeal.kind_'.$a['subjectType']) }}</x-kicker>
<h1 class="s-title">{{ $a['title'] }}</h1>
<p class="s-actions">
  <x-status-label :kind="$a['closed'] ? 'green' : 'yellow'">{{ t('panel.appeal.status_'.$a['status']) }}</x-status-label>
  @if ($a['penName'])<span class="s-small">{{ $a['penName'] }}</span>@endif
  <span class="s-small">{{ t('panel.appeal.submitted', ['date' => $when($a['submittedAt'])]) }}</span>
</p>
<x-form-error name="page"/>

<section class="s-section">
  <h2 class="s-heading">{{ t('panel.appeal.decisionTitle') }}</h2>
  <p class="s-text">
    {{ $a['subjectType'] === 'sanction'
        ? t('panel.appeal.sanctionIs', ['kind' => t('admin.sanctions.kind_'.$a['decision']['outcome'])])
        : t('panel.appeal.decisionIs', ['outcome' => t('panel.board.editorOutcome_'.$a['decision']['outcome']), 'date' => $when($a['decision']['decidedAt'])]) }}
    @if ($a['decision']['byBoard']) {{ t('panel.appeal.byBoard') }}@endif
  </p>
  @if ($a['decision']['reasonCode'])<p class="s-small">{{ t('panel.appeal.guideCode', ['code' => $a['decision']['reasonCode']]) }}</p>@endif
  @if ($a['decision']['note'])<p class="s-text">{{ $a['decision']['note'] }}</p>@endif
</section>

<section class="s-section">
  <h2 class="s-heading">{{ t('panel.appeal.groundsTitle') }}</h2>
  <p class="s-text">{{ $a['grounds'] }}</p>
  @if ($a['extra'])<p class="s-small">{{ $a['extra'] }}</p>@endif
</section>

@include('panel.case-parts', ['report' => $a['report'], 'text' => $a['text'], 'withReport' => (bool) $a['report']])

@if ($a['result'])<p class="s-warn">{{ t('panel.appeal.resultIs', ['note' => $a['result']['note'], 'date' => $when($a['result']['decidedAt'])]) }}</p>@endif
@if ($a['atBoard'])<p class="s-small">{{ t('panel.appeal.escalateHelp') }}</p>@endif

@if (! $a['closed'] && ! $a['atBoard'])
  <section class="s-section">
    <h2 class="s-heading">{{ t('panel.appeal.resultTitle') }}</h2>
    <x-form :action="$base.'/sonuc'" name="result" :submit="t('panel.appeal.save')">
      <x-group name="result" :legend="t('panel.appeal.result').' *'">
        @foreach (['upheld', 'overturned', 'partially_overturned'] as $r)<x-check type="radio" name="result" :value="$r" :label="t('panel.appeal.result_'.$r)"/>@endforeach
      </x-group>
      <p class="s-small">{{ t('panel.appeal.effects') }}</p>
      <x-field type="textarea" name="reason" :label="t('panel.appeal.reason').' *'" maxlength="2000" rows="4"/>
    </x-form>
    @if ($a['canEscalate'])
      <x-form :action="$base.'/kurul'" name="escalate" :submit="t('panel.appeal.escalate')" submit-as-link>
        <p class="s-small">{{ t('panel.appeal.escalateHelp') }}</p>
      </x-form>
    @endif
  </section>
@endif
@endsection
