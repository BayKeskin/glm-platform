{{-- Y-04 Kurul dosyaları: açık dosyalar (acil olanlar önce) ve karara bağlananların arşivi. Çekilen üyeye dosya görünmez. --}}
@php
  $date = fn ($x) => \App\Support\Fmt::dateTime($x, 'd MMMM');
  $reasons = ['religious_dispute', 'borderline', 'repeat_violation', 'appeal', 'second_review_mismatch', 'other'];
  $crumbs = $isEditor ? [[t('panel.board.toQueue'), href('Y-01')]] : [];
@endphp
@extends('layouts.app', ['title' => t('panel.board.metaTitle'), 'mainClass' => 's-wide', 'styles' => ['studio', 'review'], 'noindex' => true])
@section('content')
@include('panel.crumbs', ['items' => $crumbs])
<h1 class="s-title">{{ t('panel.board.title') }}</h1>
@if ($decided)<p class="s-warn" role="status">{{ t('panel.board.decided') }}</p>@endif
@if (! $list['canVote'])<p class="s-small">{{ t('panel.board.readOnly') }}</p>@endif
<x-form-error name="page"/>
<form method="get" action="{{ href('Y-04') }}" class="rv-filters">
  <x-field type="select" name="neden" :label="t('panel.board.filterReason')" :value="$q['reason']"
    :options="['' => t('panel.board.all')] + collect($reasons)->mapWithKeys(fn ($r) => [$r => t('panel.board.reason_'.$r)])->all()"/>
  <x-field type="select" name="durum" :label="t('panel.board.filterStatus')" :value="$q['status']"
    :options="['' => t('panel.board.all'), 'open' => t('panel.board.status_open'), 'decided' => t('panel.board.status_decided')]"/>
  <x-text-link submit>{{ t('panel.board.filter') }}</x-text-link>
</form>
@foreach (['open' => 'openTitle', 'archive' => 'archiveTitle'] as $group => $heading)
  <section class="s-section">
    <h2 class="s-heading">{{ t('panel.board.'.$heading) }}</h2>
    @if (! $list[$group])
      <p class="s-text">{{ t($group === 'open' ? 'panel.board.empty' : 'panel.board.emptyArchive') }}</p>
    @else
      <ul class="s-list">
        @foreach ($list[$group] as $c)
          <li class="s-item">
            <span class="s-item-main">
              <x-text-link :href="href('Y-05', ['caseId' => $c['caseId']])">{{ $c['subject'] }}</x-text-link><br>
              <span class="s-small">{{ t('panel.board.kind_'.$c['kind']) }} · {{ t('panel.board.reason_'.$c['reason']) }} · {{ t('panel.board.opened', ['date' => $date($c['openedAt'])]) }}@if ($c['dueAt']) · {{ t('panel.board.due', ['date' => $date($c['dueAt'])]) }}@endif</span>
            </span>
            @if ($c['urgent'])<x-status-label kind="red">{{ t('panel.board.urgent') }}</x-status-label>@endif
            @if ($c['status'] === 'open')
              <span class="s-small">{{ t('panel.board.votes', ['cast' => $c['votesCast'], 'needed' => $c['votesNeeded']]) }}</span>
              @if ($list['canVote'])
                <x-status-label :kind="$c['mineVoted'] ? 'green' : 'yellow'">{{ t($c['mineVoted'] ? 'panel.board.mineVoted' : 'panel.board.mineWaiting') }}</x-status-label>
              @endif
            @else
              <span class="s-small">{{ $c['outcome'] ? t('panel.board.outcome_'.$c['outcome']) : t('panel.board.closedNoOutcome') }}@if ($c['decidedAt']) · {{ $date($c['decidedAt']) }}@endif</span>
            @endif
          </li>
        @endforeach
      </ul>
    @endif
  </section>
@endforeach
@endsection
