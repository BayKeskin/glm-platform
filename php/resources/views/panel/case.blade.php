{{-- Y-05 Kurul dosya ayrıntısı: dosyanın içeriği, rehber ve benzer kararlar, oylar. Diğer üyelerin görüşü oy verince
     görünür; oy verdikten sonra çekilinmez; çoğunluk oluşunca oy veren üye kararı kesinleştirir. --}}
@php
  $when = fn ($x) => \App\Support\Fmt::dateTime($x, 'd MMMM HH:mm');
  $choice = fn ($x) => t('panel.board.outcome_'.$x);
  $needsNote = $c['leading'] && in_array($c['leading'], ['request_changes', 'reject', 'overturned', 'remove'], true);
  $base = href('Y-05', ['caseId' => $c['caseId']]);
@endphp
@extends('layouts.app', ['title' => t('panel.case.metaTitle'), 'mainClass' => 's-page', 'styles' => ['studio', 'review'], 'noindex' => true])
@section('content')
@include('panel.crumbs', ['items' => [[t('panel.case.back'), href('Y-04')]]])
<x-kicker>{{ t('panel.board.kind_'.$c['kind']) }} · {{ t('panel.board.reason_'.$c['reason']) }}</x-kicker>
<h1 class="s-title">{{ $c['subject'] }}</h1>
<p class="s-actions">
  @if ($c['urgent'])<x-status-label kind="red">{{ t('panel.board.urgent') }}</x-status-label>@endif
  <x-status-label :kind="$c['status'] === 'open' ? 'yellow' : 'green'">{{ t('panel.board.status_'.$c['status']) }}</x-status-label>
  @if ($c['penName'])<span class="s-small">{{ $c['penName'] }}</span>@endif
  @if ($c['dueAt'] && $c['status'] === 'open')<span class="s-small">{{ t('panel.board.due', ['date' => $when($c['dueAt'])]) }}</span>@endif
</p>
@if ($saved === 'oy')<p class="s-small" role="status">{{ t('panel.case.voteSaved') }}</p>@endif
@if ($c['status'] === 'decided' && $c['outcome'])<p class="s-warn">{{ t('panel.case.decidedAs', ['outcome' => $choice($c['outcome'])]) }}</p>@endif
<x-form-error name="page"/>

@if ($e = $c['editor'])
  <section class="s-section">
    <h2 class="s-heading">{{ t('panel.case.editorTitle') }}</h2>
    <p class="s-text">{{ t('panel.case.editorOutcome', ['outcome' => t('panel.board.editorOutcome_'.$e['outcome']), 'date' => $when($e['decidedAt'])]) }}</p>
    @if ($e['reasonCode'])<p class="s-small">{{ t('panel.case.guideCode', ['code' => $e['reasonCode']]) }}</p>@endif
    @if ($e['noteToAuthor'])<p class="s-text">{{ $e['noteToAuthor'] }}</p>@endif
    @if ($e['boardNote'])<p class="s-small">{{ t('panel.case.boardNote', ['note' => $e['boardNote']]) }}</p>@endif
  </section>
@endif
@if ($a = $c['appeal'])
  <section class="s-section">
    <h2 class="s-heading">{{ t('panel.case.appealTitle') }}</h2>
    <p class="s-text">{{ $a['grounds'] }}</p>
    @if ($a['extra'])<p class="s-small">{{ $a['extra'] }}</p>@endif
  </section>
@endif
@if ($c['reports'])
  <section class="s-section">
    <h2 class="s-heading">{{ t('panel.case.reportsTitle', ['n' => count($c['reports'])]) }}</h2>
    <ul class="s-list">
      @foreach ($c['reports'] as $r)
        <li class="s-item"><span class="s-item-main">{{ \App\Support\Msg::has('panel.reports.reason_'.$r['reason']) ? t('panel.reports.reason_'.$r['reason']) : $r['reason'] }}@if ($r['detail']): {{ $r['detail'] }}@endif</span></li>
      @endforeach
    </ul>
  </section>
@endif
@include('panel.case-parts', ['report' => $c['report'], 'text' => $c['text'], 'withReport' => $c['kind'] !== 'content' || $c['report']])

<section class="s-section">
  <h2 class="s-heading">{{ t('panel.case.guideTitle') }}</h2>
  <p class="s-small">{{ $c['guide'] ? collect($c['guide'])->map(fn ($g) => $g['code'].' · '.$g['title'])->join('; ') : t('panel.case.noGuide') }}</p>
  @if ($c['similar'])
    <h3 class="s-small">{{ t('panel.case.similarTitle') }}</h3>
    <ul class="s-list">
      @foreach ($c['similar'] as $x)
        <li class="s-item">
          <span class="s-item-main"><x-text-link :href="href('Y-05', ['caseId' => $x['caseId']])">{{ $x['subject'] }}</x-text-link></span>
          <span class="s-small">{{ $x['outcome'] ? $choice($x['outcome']) : '' }}@if ($x['decidedAt']) · {{ $when($x['decidedAt']) }}@endif</span>
        </li>
      @endforeach
    </ul>
  @endif
</section>

<section class="s-section">
  <h2 class="s-heading">{{ t('panel.case.tallyTitle') }}</h2>
  <p class="s-text">{{ t('panel.case.quorum', ['eligible' => $c['eligible'], 'needed' => $c['needed']]) }}</p>
  @if ($c['tally'])<p class="s-small">{{ collect($c['tally'])->map(fn ($x) => $choice($x['choice']).': '.$x['count'])->join(' · ') }}</p>@endif
  @if ($c['tiebreak'])<p class="s-warn">{{ t('panel.case.tiebreak_'.$c['tiebreak'], ['outcome' => $c['leading'] ? $choice($c['leading']) : '']) }}</p>@endif
  @if ($c['opinions'] === null)
    <p class="s-small">{{ t('panel.case.opinionsHidden') }}</p>
  @else
    <ul class="s-list">
      @foreach ($c['opinions'] as $o)
        <li class="s-item"><span class="s-item-main">
          <strong>{{ $o['member'] }}</strong>@if ($o['recused']) · {{ t('panel.case.recused') }}@elseif ($o['vote']) · {{ $choice($o['vote']) }}@endif
          @if ($o['opinion'])<br>{{ $o['opinion'] }}@endif
          @if ($o['guideExample'])<br><span class="s-small">{{ t('panel.case.guideSuggested') }}@if ($o['guideText']): {{ $o['guideText'] }}@endif</span>@endif
          @if ($o['sanctionProposal'])<br><span class="s-small">{{ t('panel.case.sanctionProposal', ['text' => $o['sanctionProposal']]) }}</span>@endif
        </span></li>
      @endforeach
    </ul>
  @endif
</section>

@if ($c['canVote'])
  <section class="s-section">
    <h2 class="s-heading">{{ t('panel.case.voteTitle') }}</h2>
    <x-form :action="$base.'/oy'" name="vote" :submit="t('panel.case.voteSubmit')">
      <x-group name="vote" :legend="t('panel.case.vote').' *'">
        @foreach ($c['options'] as $o)<x-check type="radio" name="vote" :value="$o" :label="$choice($o)"/>@endforeach
      </x-group>
      <x-field type="textarea" name="opinion" :label="t('panel.case.opinion').' *'" maxlength="2000" rows="4"/>
      <x-check name="guideExample" :label="t('panel.case.guideExample')"/>
      <x-field type="textarea" name="guideText" :label="t('panel.case.guideText')" maxlength="4000"/>
      @if ($c['kind'] === 'content')<x-field type="textarea" name="sanctionProposal" :label="t('panel.case.sanctionLabel')" maxlength="1000"/>@endif
    </x-form>
    <x-form :action="$base.'/cekil'" name="recuse" :submit="t('panel.case.recuseSubmit')" submit-as-link>
      <x-field type="textarea" name="reason" :label="t('panel.case.recuseReason').' *'" maxlength="500" :help="t('panel.case.recuseHelp')"/>
    </x-form>
  </section>
@endif

@if ($c['canFinalize'] && $c['leading'])
  <section class="s-section">
    <h2 class="s-heading">{{ t('panel.case.finalizeTitle') }}</h2>
    <p class="s-text">{{ t('panel.case.finalizeLead', ['outcome' => $choice($c['leading'])]) }}</p>
    <p class="s-small">{{ t('panel.case.finalizeWarning') }}</p>
    <x-form :action="$base.'/kesinlestir'" name="finalize" :submit="t('panel.case.finalizeSubmit')">
      @if ($c['kind'] === 'submission')
        <x-field type="select" name="reasonCode" :label="t('panel.case.guideCodeLabel')"
          :options="['' => t('panel.case.pick')] + collect($c['guide'])->mapWithKeys(fn ($g) => [$g['code'] => $g['code'].' · '.$g['title']])->all()"/>
      @endif
      @if ($needsNote)<x-field type="textarea" name="noteToAuthor" :label="t('panel.case.noteToAuthor').' *'" maxlength="2000" rows="4"/>@endif
    </x-form>
  </section>
@endif
@endsection
