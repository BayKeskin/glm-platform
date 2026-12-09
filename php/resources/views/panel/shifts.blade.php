{{-- Y-11 Vardiya çizelgesi (F3). Haftalık sabah, öğle, akşam vardiyaları. Koordinatör atar ve yedek çağırır; editör
     kendi vardiyasını gerekçeyle devreder. Uzmansız gün ve boş hafta sonu uyarı olarak görünür. --}}
@php
  $p = 'faz2.shifts.';
  $week = $d['weekStart'];
  $add = fn ($n) => \App\Modules\Works\StudioRules::addDays($week, $n);
  $day = fn ($iso) => \App\Support\Fmt::dateTime(new \DateTimeImmutable($iso.'T12:00:00Z'), 'EEE d MMM');
  $slotLabel = fn ($x) => t($p.'slot_'.$x['slot'], ['from' => $x['from'], 'to' => $x['to']]);
@endphp
@extends('layouts.app', ['title' => t($p.'metaTitle'), 'mainClass' => 's-wide', 'styles' => ['studio', 'admin'], 'noindex' => true])
@section('content')
@include('panel.crumbs', ['items' => [[t('review.queue.title'), href('Y-01')]]])
<h1 class="s-title">{{ t($p.'title', ['from' => $day($week), 'to' => $day($add(6))]) }}</h1>
<x-form-error name="page"/>
<p class="ad-row">
  <x-text-link :href="href('Y-11', [], ['hafta' => $add(-7)])">{{ t($p.'prev') }}</x-text-link>
  <x-text-link :href="href('Y-11', [], ['hafta' => $add(7)])">{{ t($p.'next') }}</x-text-link>
</p>
@if ($d['weekendEmpty'])<p class="s-warn">{{ t($p.'weekendEmpty') }}</p>@endif
@if ($d['emptySlots'] > 0)<p class="s-small">{{ t($p.'emptySlots', ['count' => $d['emptySlots']]) }}</p>@endif
<table class="f-table">
  <thead><tr><th scope="col">{{ t($p.'day') }}</th>@foreach ($d['slots'] as $x)<th scope="col">{{ $slotLabel($x) }}</th>@endforeach</tr></thead>
  <tbody>
    @foreach ($d['days'] as $dd)
      <tr>
        <th scope="row">{{ $day($dd['date']) }}@if ($dd['noSpecialist']) <x-status-label kind="yellow">{{ t($p.'noSpecialist') }}</x-status-label>@endif</th>
        @foreach ($dd['slots'] as $x)
          <td>
            @if (! $x['shifts'])<span class="s-small">{{ t($p.'empty') }}</span>@endif
            @foreach ($x['shifts'] as $sh)
              <div class="ad-stack">
                <span>{{ $sh['penName'] }} · {{ $sh['language'] }}@if ($sh['specialties']) · {{ implode(', ', $sh['specialties']) }}@endif</span>
                @if ($sh['handoverReason'])<x-status-label kind="yellow">{{ t($p.'handover', ['reason' => $sh['handoverReason']]) }}</x-status-label>@endif
                @if ($sh['backupCalledAt'])<span class="s-small">{{ t($p.'backupCalled') }}</span>@endif
                @if ($sh['mine'] && ! $sh['handoverReason'])
                  <x-confirm-action :action="href('Y-11').'/devir'" :label="t($p.'handoverAsk')" :consequence="t($p.'handoverConsequence')" :confirm="t($p.'handoverConfirm')" :cancel="t('admin.cancel')">
                    <input type="hidden" name="id" value="{{ $sh['id'] }}">
                    <input type="hidden" name="hafta" value="{{ $week }}">
                    <x-field :name="'reason'" :label="t($p.'reason')" minlength="5" maxlength="500" required/>
                  </x-confirm-action>
                @endif
                @if ($d['canAssign'])
                  <span class="ad-row">
                    @if ($sh['handoverReason'] && ! $sh['backupCalledAt'])
                      <x-post-link :action="href('Y-11').'/yedek'" :fields="['id' => $sh['id'], 'hafta' => $week]">{{ t($p.'backup') }}</x-post-link>
                    @endif
                    <x-post-link :action="href('Y-11').'/iptal'" :fields="['id' => $sh['id'], 'hafta' => $week]">{{ t($p.'cancel') }}</x-post-link>
                  </span>
                @endif
              </div>
            @endforeach
          </td>
        @endforeach
      </tr>
    @endforeach
  </tbody>
</table>
@if ($d['canAssign'])
  <section class="s-section">
    <h2 class="s-heading">{{ t($p.'assignTitle') }}</h2>
    <x-form :action="href('Y-11').'/ata'" name="assign" :submit="t($p.'assign')">
      <input type="hidden" name="hafta" value="{{ $week }}">
      <x-field name="dateSlot" type="select" :label="t($p.'when').' *'"
        :options="collect($d['days'])->flatMap(fn ($dd) => collect($d['slots'])->mapWithKeys(fn ($x) => [$dd['date'].'|'.$x['slot'] => $day($dd['date']).', '.$slotLabel($x)]))->all()"/>
      <x-field name="accountId" type="select" :label="t($p.'editor').' *'"
        :options="collect($d['editors'])->mapWithKeys(fn ($e) => [$e['accountId'] => $e['penName'].' ('.implode(', ', $e['languages']).')'])->all()"/>
      <x-field name="language" :label="t($p.'language')" value="tr" maxlength="3"/>
    </x-form>
  </section>
@endif
@endsection
