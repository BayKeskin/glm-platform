{{-- V-02 Çocuk etkinliği. Veli yalnızca gönderilmiş metinleri, yorumları, okuma süresini ve yaptırımları görür; süre
     sınırı, sessiz saat ve yorum iznini ayarlar; hesabı dondurabilir. Kullanıcılar arası mesaj yoktur. --}}
@php
  $p = 'faz2.child.';
  $date = fn ($d) => \App\Support\Fmt::dateTime($d, 'd MMMM');
  $label = fn ($ns, $k) => \App\Support\Msg::has($p.$ns.$k) ? t($p.$ns.$k) : $k;
  $action = href('V-02', ['childId' => $d['linkId']]);
@endphp
@extends('layouts.app', ['title' => t($p.'title'), 'mainClass' => 'r-page', 'noindex' => true])
@section('content')
<x-kicker>{{ t($p.'kicker', ['group' => $d['ageGroup']]) }} · <x-text-link :href="href('V-01')">{{ t($p.'toPanel') }}</x-text-link></x-kicker>
<h1 class="r-title">{{ $d['penName'] }} @if ($d['frozen'])<x-status-label kind="red">{{ t($p.'frozen') }}</x-status-label>@endif</h1>
<x-form-error name="page"/>
@if ($saved)<p role="status" class="r-small">{{ t($p.'saved') }}</p>@endif
<p class="r-lede">{{ t($p.'reading', ['week' => $d['reading']['minutesLast7Days'], 'month' => $d['reading']['minutesLast30Days'], 'days' => $d['reading']['daysLast30']]) }}</p>

<section class="r-section">
  <h2 class="r-section-title">{{ t($p.'works') }}</h2>
  @if (! $d['works'])
    <p class="r-small">{{ t($p.'noWorks') }}</p>
  @else
    <ul class="r-plain">
      @foreach ($d['works'] as $w)
        <li class="r-card"><span class="r-card-title">{{ $w['title'] }}</span>
          @foreach ($w['parts'] as $part)<span class="r-small">{{ t($p.'part', ['no' => $part['partNo'], 'status' => $label('partStatus_', $part['status'])]) }}@if ($part['editorNote']) · {{ $part['editorNote'] }}@endif</span>@endforeach
        </li>
      @endforeach
    </ul>
  @endif
</section>

<section class="r-section">
  <h2 class="r-section-title">{{ t($p.'comments') }}</h2>
  @if (! $d['commentsReceived'] && ! $d['commentsWritten'])
    <p class="r-small">{{ t($p.'noComments') }}</p>
  @else
    <ul class="r-plain">
      @foreach ($d['commentsReceived'] as $c)<li class="r-row"><span class="r-small">{{ t($p.'received', ['work' => $c['workTitle'], 'date' => $date($c['createdAt'])]) }}</span> {{ $c['body'] }}</li>@endforeach
      @foreach ($d['commentsWritten'] as $c)<li class="r-row"><span class="r-small">{{ t($p.'written', ['work' => $c['workTitle'], 'date' => $date($c['createdAt']), 'status' => $label('commentStatus_', $c['status'])]) }}</span> {{ $c['body'] }}</li>@endforeach
    </ul>
  @endif
</section>

@if ($d['workshops'])
  <section class="r-section">
    <h2 class="r-section-title">{{ t($p.'workshops') }}</h2>
    <ul class="r-plain">@foreach ($d['workshops'] as $w)<li class="r-small">{{ t($p.'workshop', ['title' => $w['title'], 'date' => $date($w['startsAt'])]) }}</li>@endforeach</ul>
  </section>
@endif

@if ($d['sanctions'])
  <section class="r-section">
    <h2 class="r-section-title">{{ t($p.'sanctions') }}</h2>
    <ul class="r-plain">@foreach ($d['sanctions'] as $x)<li class="r-small">{{ t($p.'sanction', ['from' => $date($x['startsAt']), 'hasEnd' => $x['endsAt'] ? 'yes' : 'no', 'to' => $x['endsAt'] ? $date($x['endsAt']) : '']) }} {{ $x['note'] }}</li>@endforeach</ul>
  </section>
@endif

<x-rule/>
<section class="r-section">
  <h2 class="r-section-title">{{ t($p.'settings') }}</h2>
  <x-form :action="$action.'/ayarlar'" name="settings" :submit="t($p.'save')">
    <x-field name="dailyMinutes" type="number" :label="t($p.'dailyMinutes')" :value="$d['settings']['dailyMinutes']" :help="$d['settings']['regionDailyMinutes'] ? t($p.'dailyHelp', ['minutes' => $d['settings']['regionDailyMinutes']]) : null" min="10" max="600"/>
    <x-field name="quietFrom" type="time" :label="t($p.'quietFrom')" :value="$d['settings']['quietFrom']"/>
    <x-field name="quietTo" type="time" :label="t($p.'quietTo')" :value="$d['settings']['quietTo']"/>
    <x-check name="commentsAllowed" :label="t($p.'commentsAllowed')" :checked="$d['settings']['commentsAllowed']"/>
  </x-form>
</section>
<section class="r-section">
  <x-confirm-action :action="$action.'/dondur'" :label="$d['frozen'] ? t($p.'unfreeze') : t($p.'freeze')" :consequence="$d['frozen'] ? t($p.'unfreezeConsequence') : t($p.'freezeConsequence')" :confirm="$d['frozen'] ? t($p.'unfreezeConfirm') : t($p.'freezeConfirm')" :cancel="t('admin.cancel')">
    <input type="hidden" name="frozen" value="{{ $d['frozen'] ? 'no' : 'yes' }}">
  </x-confirm-action>
</section>
@endsection
