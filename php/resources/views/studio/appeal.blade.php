{{-- S-11 İtiraz formu: karar ya da yaptırım, dayanağı, kalan süre. İtiraz ilk kararı vermemiş kişilerce incelenir;
     gönderilen itiraz geri çekilebilir, o zaman karar kesinleşir. --}}
@php
  $when = fn ($x) => \App\Support\Fmt::dateTime($x, 'd MMMM y');
  $base = href('S-11', ['decisionId' => $a['subjectId']]);
  $back = $a['subjectType'] === 'work_result' && $a['workId'] && config('screens.S-13')
      ? [t('studio.appeal.toResult'), href('S-13', ['workId' => $a['workId']])]
      : ($a['workId'] && $a['partNo'] ? [t('studio.appeal.toPart'), href('S-06', ['workId' => $a['workId'], 'partNo' => $a['partNo']])]
          : [t('studio.appeal.toStudio'), href('S-01')]);
  $msg = fn ($k, $raw) => \App\Support\Msg::has($k) ? t($k) : $raw;
@endphp
@extends('layouts.app', ['title' => t('studio.appeal.metaTitle'), 'mainClass' => 's-page', 'styles' => ['studio'], 'noindex' => true])
@section('content')
@include('studio.crumbs', ['items' => [$back]])
<h1 class="s-title">{{ t('studio.appeal.title') }}</h1>
<section class="s-section">
  <h2 class="s-heading">{{ $a['title'] ?: t('studio.appeal.kind_'.$a['subjectType']) }}</h2>
  <p class="s-text">{{ $msg('studio.appeal.outcome_'.$a['outcome'], $a['outcome']) }} · {{ $when($a['decidedAt']) }}</p>
  @if ($a['reasonTitle'])<p class="s-small">{{ t('studio.appeal.guide', ['title' => $a['reasonTitle']]) }}</p>@endif
  @if ($a['note'])<p class="s-text">{{ $a['note'] }}</p>@endif
  <p class="s-small">{{ t('studio.appeal.reviewer') }}</p>
</section>

@if ($a['state'] === 'open')
  <p class="s-warn">{{ t('studio.appeal.daysLeft', ['n' => $a['daysLeft'], 'date' => $when($a['deadlineAt'])]) }}</p>
  <x-form :action="$base" name="file" :submit="t('studio.appeal.submit')">
    <x-field type="textarea" name="grounds" :label="t('studio.appeal.grounds').' *'" maxlength="4000" rows="6"
      :help="t('studio.appeal.groundsHelp', ['min' => \App\Modules\Works\AppealService::MIN])"/>
    <x-field type="textarea" name="extra" :label="t('studio.appeal.extra')" maxlength="4000" rows="3"/>
  </x-form>
@endif
@if ($a['state'] === 'closed_late')<p class="s-warn">{{ t('studio.appeal.closedLate', ['date' => $when($a['deadlineAt'])]) }}</p>@endif
@if ($a['state'] === 'not_appealable')<p class="s-warn">{{ t('studio.appeal.notAppealable') }}</p>@endif
@if ($a['state'] === 'withdrawn')<p class="s-warn">{{ t('studio.appeal.withdrawn') }}</p>@endif
@if ($f = $a['filed'])
  <section class="s-section">
    <h2 class="s-heading">{{ t('studio.appeal.filedTitle') }}</h2>
    <p class="s-small">{{ t('studio.appeal.filedAt', ['date' => $when($f['submittedAt'])]) }}</p>
    <p class="s-text">{{ $f['grounds'] }}</p>
    @if ($f['extra'])<p class="s-small">{{ $f['extra'] }}</p>@endif
    @if ($a['state'] === 'filed')
      <p class="s-actions"><x-status-label kind="yellow">{{ t('studio.appeal.inReview') }}</x-status-label></p>
      <x-form :action="$base.'/geri-cek'" name="withdraw" :submit="t('studio.appeal.withdraw')" submit-as-link>
        <p class="s-small">{{ t('studio.appeal.withdrawHelp') }}</p>
      </x-form>
    @endif
    @if ($a['state'] === 'resolved' && $f['resultStatus'])
      <p class="s-actions"><x-status-label :kind="$f['resultStatus'] === 'upheld' ? 'red' : 'green'">{{ $msg('studio.appeal.result_'.$f['resultStatus'], $f['resultStatus']) }}</x-status-label></p>
      @if ($f['resultNote'])<p class="s-text">{{ $f['resultNote'] }}</p>@endif
    @endif
  </section>
@endif
@endsection
