{{-- Y-08 Şikâyet kuyruğu: aynı içeriğe gelen şikâyetler tek dosyada, çocuk güvenliği en üstte. Şikâyet edenin kimliği
     görünmez. İçerik kendiliğinden kaldırılmaz; sonucu editör yazar, şikâyet edene kısa yanıt gider. --}}
@php
  $date = fn ($x) => \App\Support\Fmt::dateTime($x, 'd MMMM');
  $open = session('qlm_form');
@endphp
@extends('layouts.app', ['title' => t('panel.reports.metaTitle'), 'mainClass' => 's-wide', 'styles' => ['studio', 'review'], 'noindex' => true])
@section('content')
@include('panel.crumbs', ['items' => [[t('panel.reports.toQueue'), href('Y-01')]]])
<h1 class="s-title">{{ t('panel.reports.title') }}</h1>
@if ($saved)<p class="s-warn" role="status">{{ t('panel.reports.saved') }}</p>@endif
<x-form-error name="page"/>
@if (! $q['items'])
  <p class="s-text">{{ t('panel.reports.empty') }}</p>
@else
  <ul class="s-list">
    @foreach ($q['items'] as $r)
      @php($form = 'r-'.$r['subjectType'].'-'.$r['subjectId'])
      <li class="s-section">
        <p class="s-actions">
          <strong>{{ $r['subject'] ?: t('panel.reports.type_'.$r['subjectType']) }}</strong>
          <x-status-label :kind="$r['priority'] === 'child_safety' ? 'red' : ($r['priority'] === 'high' ? 'yellow' : 'secondary')">{{ t('panel.reports.priority_'.$r['priority']) }}</x-status-label>
          <span class="s-small">{{ t('panel.reports.type_'.$r['subjectType']) }} · {{ \App\Support\Msg::has('panel.reports.reason_'.$r['reason']) ? t('panel.reports.reason_'.$r['reason']) : $r['reason'] }} · {{ t('panel.reports.count', ['n' => $r['count']]) }} · {{ t('panel.reports.first', ['date' => $date($r['firstAt'])]) }}</span>
        </p>
        @if ($r['priority'] === 'child_safety')<p class="s-small">{{ t('panel.reports.safeguardingCopy') }}</p>@endif
        @if ($r['excerpt'])<p class="s-text">{{ $r['excerpt'] }}</p>@endif
        @if ($r['details'])
          <ul class="s-list">@foreach ($r['details'] as $d)<li class="s-item"><span class="s-item-main">{{ $d }}</span></li>@endforeach</ul>
        @endif
        @if ($r['abuseHint'])<p class="s-warn">{{ t('panel.reports.abuse', ['n' => $r['abuseHint']['reporters'], 'dismissed' => $r['abuseHint']['dismissed']]) }}</p>@endif
        @if ($r['submissionId'])<x-text-link :href="href('Y-02', ['submissionId' => $r['submissionId']])">{{ t('panel.reports.open') }}</x-text-link>@endif
        <details class="rv-details" @if($open === $form) open @endif>
          <summary>{{ t('panel.reports.resolve') }}</summary>
          <x-form :action="href('Y-08').'/sonuc'" :name="$form" :submit="t('panel.reports.save')" submit-as-link>
            <input type="hidden" name="subjectType" value="{{ $r['subjectType'] }}">
            <input type="hidden" name="subjectId" value="{{ $r['subjectId'] }}">
            <x-group name="outcome" :legend="t('panel.reports.outcome').' *'">
              @foreach (['dismissed', 'removed', 'changes_requested', 'board', 'legal'] as $o)
                @if ($o !== 'changes_requested' || $r['subjectType'] === 'part')<x-check type="radio" name="outcome" :value="$o" :label="t('panel.reports.outcome_'.$o)"/>@endif
              @endforeach
            </x-group>
            <x-field type="textarea" name="reason" :label="t('panel.reports.reason').' *'" maxlength="2000" :help="t('panel.reports.reasonHelp')"/>
            <x-field type="textarea" name="replyToReporter" :label="t('panel.reports.replyToReporter')" maxlength="500" rows="2"/>
          </x-form>
        </details>
      </li>
    @endforeach
  </ul>
@endif
@endsection
