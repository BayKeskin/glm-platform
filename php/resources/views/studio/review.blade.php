{{--
  S-06 Denetim durumu ve editör notu. Editörün kimliği ve yapay zekâ raporunun ham hâli gösterilmez.
  Tek asıl eylem duruma göre değişir: düzeltme istendiyse "Düzelt ve yeniden gönder".
--}}
@php
  $stages = ['sent', 'screening', 'review', 'decided'];
  $cur = array_search($v['stage'], $stages, true);
  $d = $v['decision'];
  $date = fn ($x) => \App\Support\Fmt::dateTime($x, 'd MMMM HH:mm');
  $kind = ! $d ? 'secondary' : match ($d['outcome']) { 'publish', 'change_level' => 'green', 'request_changes' => 'yellow', 'reject' => 'red', default => 'secondary' };
  $typoOpen = $v['typoFixUntil'] && $v['typoFixUntil'] > \App\Support\Clock::now();
  $ids = ['workId' => $v['workId'], 'partNo' => $v['partNo']];
@endphp
@extends('layouts.app', ['title' => t('studio.review.metaTitle'), 'mainClass' => 's-page', 'styles' => ['studio', 'review'], 'noindex' => true])
@section('content')
@include('studio.crumbs', ['items' => [[t('studio.review.toWork'), href('S-03', ['workId' => $v['workId']])]]])
<x-kicker>{{ t('studio.review.kicker', ['no' => $v['partNo']]) }}</x-kicker>
<h1 class="s-title">{{ $v['workTitle'] }}</h1>

<ol class="rv-stage" aria-label="{{ t('studio.review.metaTitle') }}">
  @foreach ($stages as $i => $k)
    <li @if($i === $cur) aria-current="step" @endif data-done="{{ $i < $cur ? 'true' : 'false' }}">{{ t('studio.review.stage_'.$k) }}</li>
  @endforeach
</ol>

<p class="s-small">{{ t('studio.review.submittedAt', ['date' => $date($v['submittedAt'])]) }}</p>
@if (! $d && $v['estimatedAt'] && ! $v['overdue'])<p class="s-small">{{ t('studio.review.estimate', ['date' => $date($v['estimatedAt'])]) }}</p>@endif
@if ($v['atBoard'])<p class="s-warn">{{ t('studio.review.atBoard') }}</p>@endif
@if ($v['overdue'])<p class="s-warn">{{ t('studio.review.overdue') }}</p>@endif

@if ($d && $d['outcome'] !== 'escalate')
  <section class="s-section">
    <p class="s-text"><x-status-label :kind="$kind">{{ t('review.outcome.'.$d['outcome']) }}</x-status-label> {{ t('studio.review.decided', ['outcome' => t('review.outcome.'.$d['outcome']), 'date' => $date($d['decidedAt'])]) }}</p>
    @if ($d['newLevel'])<p class="s-text">{{ t('studio.review.newLevel', ['level' => t('review.level.'.$d['newLevel'])]) }}</p>@endif
    @if ($d['publishedAt'])<p class="s-text">{{ t('studio.review.published', ['date' => $date($d['publishedAt'])]) }}</p>@endif
    @if ($d['note'])
      <h2 class="s-heading">{{ $d['outcome'] === 'change_level' ? t('studio.review.levelReason') : t('studio.review.noteTitle') }}</h2>
      <blockquote class="rv-quote">{{ $d['note'] }}</blockquote>
    @endif
    @if ($d['guide'])<p class="s-small">{{ t('studio.review.guideTitle') }}: {{ $d['guide']['code'] }} · {{ $d['guide']['title'] }}</p>@endif
    @if ($v['passages'])
      <h2 class="s-heading">{{ t('studio.review.passagesTitle') }}</h2>
      <ul class="rv-plain">
        @foreach ($v['passages'] as $p)
          <li class="rv-finding"><blockquote class="rv-quote">{{ $p['excerpt'] }}</blockquote>@if ($p['note'])<span class="s-small">{{ $p['note'] }}</span>@endif</li>
        @endforeach
      </ul>
    @endif
  </section>
@endif
@if ($typoOpen)<p class="s-small">{{ t('studio.review.typoWindow', ['date' => $date($v['typoFixUntil'])]) }}</p>@endif
@if ($v['appealUntil'])<p class="s-small">{{ t('studio.review.appeal', ['date' => $date($v['appealUntil'])]) }}</p>@endif

@if ($v['canResubmit'])
  <div><x-primary-button :href="href('S-04', $ids)">{{ t('studio.review.resubmit') }}</x-primary-button></div>
@endif
<div class="s-actions">
  @if ($typoOpen)<x-text-link :href="href('S-07', $ids)">{{ t('studio.review.typoFix') }}</x-text-link>@endif
  @if ($v['appealUntil'] && $d)<x-text-link :href="href('S-11', ['decisionId' => $d['decisionId']])">{{ t('studio.review.appealLink') }}</x-text-link>@endif
  @if ($v['canWithdraw'])
    <x-confirm-action :action="href('S-06', $ids).'/geri-al'" :label="t('studio.review.withdraw')" :consequence="t('studio.review.withdrawWarn')" :confirm="t('studio.review.withdrawConfirm')" :cancel="t('studio.review.withdrawCancel')"/>
  @endif
</div>
@if (! $v['canWithdraw'] && $v['stage'] === 'review' && ! $v['atBoard'])<p class="s-small">{{ t('studio.review.tooLate') }}</p>@endif
@endsection
