{{-- S-05 Gönderim onayı: özet, hak durumu, şimdi gönder ya da zamanla. Zaman programın saat diliminde girilir. --}}
@php
  $tz = new DateTimeZone($c['timezone']);
  $when = fn ($d) => \App\Support\Fmt::dateTime($d, 'd MMMM HH:mm', null);
  $local = fn ($d) => $d->setTimezone($tz)->format('Y-m-d\TH:i');
  // İlk önerilen zamanlama: sonraki hak günü ya da yarın, sabah 09.00.
  $base = ($c['nextAvailableAt'] ?? $c['earliest'])->setTimezone($tz);
  $suggest = ($c['nextAvailableAt'] ? $base : $base->modify('+1 day'))->format('Y-m-d').'T09:00';
  $ids = ['workId' => $c['workId'], 'partNo' => $c['partNo']];
  $back = href('S-04', $ids);
  $schedule = $preferSchedule || $c['scheduledFor'];
@endphp
@extends('layouts.app', ['title' => t('studio.submit.metaTitle'), 'mainClass' => 's-page', 'styles' => ['studio'], 'noindex' => true])
@section('content')
@include('studio.crumbs', ['items' => [[t('studio.submit.toEditor'), $back]]])
<x-kicker>{{ t('studio.submit.kicker', ['no' => $c['partNo']]) }}</x-kicker>
<h1 class="s-title">{{ $c['workTitle'] }}</h1>

<section class="s-section">
  <p class="s-text">{{ t('studio.submit.summary', ['no' => $c['partNo'], 'words' => \App\Support\Fmt::number($c['words'])]) }}
    {{ $c['serial'] ? ($c['countsToList'] ? t('studio.submit.countsToList') : t('studio.submit.notCounted', ['min' => $c['listMinWords'] ?? 0])) : t('studio.submit.singleCounts') }}</p>
  <p class="s-small">{{ t('studio.submit.reviewTime', ['target' => $c['review']['targetHours'], 'due' => $c['review']['dueHours']]) }}</p>
  <p class="s-small">{{ t('studio.submit.rights', ['today' => $c['sentToday'] ? 'sent' : 'free']) }}</p>
  @if ($c['week']['limit'] !== null)<p class="s-small">{{ t('studio.submit.weekRights', ['used' => $c['week']['used'], 'limit' => $c['week']['limit']]) }}</p>@endif
</section>

<p class="s-warn">{{ t('studio.submit.reminder', ['hours' => $c['typoFixHours']]) }}</p>

@if ($c['blocker'])
  @php($gapFix = match ($c['blocker']) {
    'previous_rejected' => \App\Support\Gap::fix('previous_rejected', ['workId' => $c['workId'], 'partNo' => $c['partNo'] - 1]),
    'suspended' => \App\Support\Gap::fix('account_suspended'), 'banned' => \App\Support\Gap::fix('submission_banned'), default => null })
  <x-gap tag="p" class="s-warn" role="alert" :label="false" :fix="$gapFix">{{ t('studio.submit.blocker_'.$c['blocker']) }}@if ($c['nextAvailableAt']) {{ t('studio.submit.nextRight', ['date' => $when($c['nextAvailableAt'])]) }}@endif</x-gap>
  <div class="s-actions">
    <x-text-link :href="$back">{{ t('studio.submit.backToEditor') }}</x-text-link>
    <x-text-link :href="href('S-03', ['workId' => $c['workId']])">{{ t('studio.submit.toWork') }}</x-text-link>
  </div>
@else
  <x-form :action="href('S-05', $ids)" :submit="$c['scheduleOnly'] ? t('studio.submit.scheduleSubmit') : t('studio.submit.send')" name="submit">
    @if ($c['scheduleOnly'])
      <p class="s-warn">{{ t('studio.submit.scheduleOnly') }}</p>
      <input type="hidden" name="mode" value="schedule">
    @else
      <x-group name="mode" :legend="t('studio.submit.modeNow').' / '.t('studio.submit.modeSchedule')">
        <x-check type="radio" name="mode" value="now" :label="t('studio.submit.modeNow')" :checked="! $schedule" />
        <x-check type="radio" name="mode" value="schedule" :label="t('studio.submit.modeSchedule')" :checked="(bool) $schedule" />
      </x-group>
    @endif
    <x-field name="scheduledFor" type="datetime-local" :label="t('studio.submit.when', ['zone' => $c['timezone']])"
      :value="$c['scheduledFor'] ? $local($c['scheduledFor']) : $suggest"
      :help="$c['latest'] ? t('studio.submit.latest', ['date' => $when($c['latest'])]) : null" />
    @if ($c['serial'] && ! $c['finalRequired'])
      <x-check name="isFinal" :label="t('studio.submit.isFinal')" :checked="$c['isFinal']" />
      <x-check name="confirmFinal" :label="t('studio.submit.confirmFinal')" />
    @elseif ($c['serial'])
      <p class="s-warn">{{ t('studio.submit.finalRequired') }}</p>
      <input type="hidden" name="isFinal" value="on">
      <x-check name="confirmFinal" :label="t('studio.submit.confirmFinal')" />
    @endif
    <x-check name="authorConfirmed" :label="t('studio.submit.authorConfirmed').' *'" />
    <x-slot:secondary><x-text-link :href="$back">{{ t('studio.submit.cancel') }}</x-text-link></x-slot:secondary>
  </x-form>
@endif
@endsection
