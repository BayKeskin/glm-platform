{{-- S-08 Bölüm takvimi: yayımlanan, denetimdeki, zamanlanmış ve boş günler; ara hakkı ve üç gün kuralı. --}}
@php
  use App\Support\Fmt;
  $day = fn ($d) => Fmt::day($d, 'd MMMM');
  $when = fn ($d) => Fmt::dateTime($d, 'd MMMM HH:mm');
  $cad = $c['cadence'];
  $regular = ! $cad ? null : ($cad['delisted'] ? 'red'
      : ($cad['overBreak'] || ($cad['daysLeft'] !== null && $cad['daysLeft'] <= 1 && ($cad['daysSinceLast'] ?? 0) > 0) ? 'yellow' : 'green'));
  // Pazartesi başlangıçlı haftalar; ilk haftanın boşluğu data-offset ile.
  $weeks = [];
  if ($c['days']) {
      $pad = ((int) (new DateTimeImmutable($c['days'][0]['date'].'T00:00:00Z'))->format('N')) - 1;
      $i = 0;
      while ($i < count($c['days'])) {
          $take = $i === 0 ? 7 - $pad : 7;
          $weeks[] = ['offset' => $i === 0 ? $pad : 0, 'days' => array_slice($c['days'], $i, $take)];
          $i += $take;
      }
  }
  $tz = new DateTimeZone($c['timezone']);
@endphp
@extends('layouts.app', ['title' => t('studio.calendar.metaTitle'), 'mainClass' => 's-wide', 'styles' => ['studio'], 'noindex' => true])
@section('content')
@include('studio.crumbs', ['items' => [[$c['title'], href('S-03', ['workId' => $c['workId']])]]])
<x-kicker>{{ t('studio.calendar.kicker') }}</x-kicker>
<h1 class="s-title">{{ $c['title'] }}</h1>

@if (! $c['days'])
  <p class="s-text">{{ t('studio.calendar.noPeriod') }}</p>
@else
  <p class="s-lede">{{ t('studio.calendar.period', ['from' => $day($c['startsOn']), 'to' => $day($c['endsOn'])]) }}@if (($c['season']['phase'] ?? null) === 'writing' && $c['season']['daysLeft'] !== null) {{ t('studio.calendar.daysLeft', ['n' => $c['season']['daysLeft']]) }}@endif</p>
  @if ($regular)<p class="s-actions"><x-status-label :kind="$regular">{{ t('studio.calendar.regular_'.$regular) }}</x-status-label></p>@endif
  @if ($cad)
    <section class="s-section">
      <h2 class="s-heading">{{ t('studio.calendar.weekTitle') }}</h2>
      <p class="s-text">{{ t('studio.calendar.weekLine', ['from' => $day($c['weekStart']), 'to' => $day($c['weekEnd']), 'used' => $cad['breakUsed'], 'limit' => $cad['breakLimit']]) }}</p>
      <p class="s-text">{{ $cad['delisted'] ? t('studio.calendar.threeDay_delisted') : t('studio.calendar.threeDay_left', ['n' => $cad['daysLeft'] ?? 0]) }}</p>
      @if ($cad['overBreak'])<p class="s-warn">{{ t('studio.calendar.overBreak') }}</p>@endif
      @if ($cad['pace'] === 'alternate')<p class="s-small">{{ t('studio.calendar.paceAlt') }}</p>@endif
    </section>
  @endif
  @if ($c['delistReason'])<p class="s-warn">{{ t('studio.calendar.delist_'.$c['delistReason']) }}</p>@endif

  <ul class="s-weeks" aria-label="{{ t('studio.calendar.gridLabel') }}">
    @foreach ($weeks as $wk)
      <li><ol class="s-week">
        @foreach ($wk['days'] as $j => $d)
          <li class="{{ $d['today'] ? 's-day-today' : 's-day' }}" @if ($j === 0 && $wk['offset']) data-offset="{{ $wk['offset'] }}" @endif>
            <span class="s-day-no">{{ (int) substr($d['date'], 8) }}</span>
            <span class="s-day-label">{{ t('studio.calendar.day_'.$d['kind'], ['no' => $d['partNo'] ?? 0]) }}@if ($d['missed']) · {{ t('studio.calendar.day_missed') }}@endif @if ($d['today']) · {{ t('studio.calendar.day_today') }}@endif</span>
          </li>
        @endforeach
      </ol></li>
    @endforeach
  </ul>

  @if ($c['excluded'])
    <section class="s-section">
      <h2 class="s-heading">{{ t('studio.calendar.excludedTitle') }}</h2>
      <ul class="s-list">
        @foreach ($c['excluded'] as $x)<li class="s-item"><span class="s-item-main">{{ $day($x['date']) }}: {{ $x['reason'] }}</span></li>@endforeach
      </ul>
    </section>
  @endif

  @if ($c['scheduled'])
    <section class="s-section">
      <h2 class="s-heading">{{ t('studio.calendar.scheduledTitle') }}</h2>
      @foreach ($c['scheduled'] as $p)
        @php($base = href('S-04', ['workId' => $c['workId'], 'partNo' => $p['partNo']]))
        <div class="s-section">
          <p class="s-text">{{ t('studio.calendar.scheduledLine', ['no' => $p['partNo'], 'date' => $when($p['scheduledFor'])]) }}</p>
          <x-form :action="$base.'/zamanla'" :submit="t('studio.calendar.reschedule')" submit-as-link :name="'schedule-'.$p['partNo']">
            <x-field name="scheduledFor" type="datetime-local" :label="t('studio.calendar.newTime', ['zone' => $c['timezone']])" :value="$p['scheduledFor']->setTimezone($tz)->format('Y-m-d\TH:i')" />
          </x-form>
          <x-form :action="$base.'/zamanlama-iptal'" :submit="t('studio.calendar.cancelSchedule')" submit-as-link :name="'cancel-'.$p['partNo']" />
        </div>
      @endforeach
    </section>
  @endif
@endif

@if ($c['nextPartNo'] !== null)
  <div class="s-actions"><x-primary-button :href="href('S-04', ['workId' => $c['workId'], 'partNo' => $c['nextPartNo']])">{{ t('studio.calendar.writeEmpty', ['no' => $c['nextPartNo']]) }}</x-primary-button></div>
@endif
@endsection
