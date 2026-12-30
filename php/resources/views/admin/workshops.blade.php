{{-- K-18 Atölye yönetimi (F9). Yürütücü mentor ya da Usta olur. Çocukların katılabildiği atölye kayıt yüklenmeden
     tamamlanmaz; kayıt yalnızca kayıtlılara görünür. İptal kayıtlılara bildirilir. --}}
@php
  $p = 'faz2.workshopsAdmin.';
  $base = href('K-18');
  $when = fn ($d) => \App\Support\Fmt::dateTime($d, 'd MMMM HH:mm');
@endphp
@extends('layouts.app', ['title' => t($p.'title'), 'mainClass' => 's-wide', 'styles' => ['studio', 'admin'], 'noindex' => true])
@section('content')
<x-admin-head :title="t($p.'title')" :saved="$saved ?? null">
  @if ($d['hosts'])
    <x-slot:action>
      <x-window window="w-new" :title="t($p.'newTitle')" :label="t($p.'newTitle')" kind="pri">
        <x-form :action="$base" name="create" :submit="t($p.'create')">
          <x-field name="title" :label="t($p.'name').' *'" maxlength="140"/>
          <x-field name="description" type="textarea" :label="t($p.'description')" rows="3" maxlength="2000"/>
          <x-field name="hostId" type="select" :label="t($p.'host').' *'" :options="collect($d['hosts'])->mapWithKeys(fn ($h) => [$h['accountId'] => $h['penName']])->all()"/>
          <x-field name="startsAt" type="datetime-local" :label="t($p.'startsAt').' *'"/>
          <x-field name="durationMinutes" type="number" :label="t($p.'duration')" value="60" min="15" max="480"/>
          <x-field name="language" type="select" :label="t($p.'language')" value="tr" :options="collect($d['languages'])->mapWithKeys(fn ($l) => [$l['code'] => $l['name']])->all()"/>
          <x-field name="genre" type="select" :label="t($p.'genre')" :options="['' => t($p.'anyGenre'), ...collect(\App\Support\Taxonomy::GENRES)->mapWithKeys(fn ($g) => [$g => t('genreNoun.'.$g)])->all()]"/>
          <x-field name="minAge" type="number" :label="t($p.'minAge').' *'" value="14" min="10" max="99"/>
          <x-field name="maxAge" type="number" :label="t($p.'maxAge')" min="10" max="99"/>
          <x-field name="capacity" type="number" :label="t($p.'capacity')" min="1"/>
          <x-field name="joinUrl" :label="t($p.'joinUrl').' *'" :help="t($p.'joinHelp')" maxlength="500"/>
        </x-form>
      </x-window>
    </x-slot:action>
  @endif
  {{ t($p.'sum', ['n' => count($d['items'])]) }}
</x-admin-head>
@if (! $d['hosts'])<x-notice><x-gap tag="span" :label="false" :fix="\App\Support\Gap::fix('mentor_role')">{{ t($p.'noHosts') }}</x-gap></x-notice>@endif
@foreach ($d['items'] as $w)
  <x-card :title="$w['title']">
    <x-slot:status><x-status-label :kind="match ($w['status']) { 'completed' => 'green', 'cancelled' => 'red', default => 'secondary' }">{{ t($p.'status_'.$w['status']) }}</x-status-label></x-slot:status>
    <p class="yn-soft">{{ t($p.'line', ['host' => $w['host'], 'when' => $when($w['startsAt']), 'registered' => $w['registered'], 'waitlisted' => $w['waitlisted'], 'capacity' => $w['capacity'] ?? 0]) }}@if ($w['childAllowed']) · {{ t($p.'children') }}@endif
      @if ($w['recordingUrl']) · <x-text-link :href="$w['recordingUrl']">{{ t($p.'recording') }}</x-text-link>@endif</p>
    @if ($w['status'] === 'scheduled')
      @if ($w['childAllowed'] && ! $w['recordingUrl'])<p class="yn-soft">{{ t($p.'recordingRequired') }}</p>@endif
      @if ($w['attendees'])
        <h3 class="yn-legend">{{ t($p.'attendees') }}</h3>
        <ul class="yn-rows">
          @foreach ($w['attendees'] as $a)
            <li>
              <div class="yn-row-main"><span class="yn-row-title">{{ $a['penName'] }} @if ($a['attended'] !== null)<x-status-label :kind="$a['attended'] ? 'green' : 'secondary'">{{ $a['attended'] ? t($p.'attended') : t($p.'absent') }}</x-status-label>@endif</span></div>
              <div class="yn-acts">
                @if ($a['attended'] !== true)<x-act :action="$base.'/katilim'" :fields="['id' => $w['id'], 'accountId' => $a['accountId'], 'attended' => 'yes']" small>{{ t($p.'markAttended') }}</x-act>@endif
                @if ($a['attended'] !== false)<x-act :action="$base.'/katilim'" :fields="['id' => $w['id'], 'accountId' => $a['accountId'], 'attended' => 'no']" small>{{ t($p.'markAbsent') }}</x-act>@endif
              </div>
            </li>
          @endforeach
        </ul>
      @endif
      <div class="yn-acts">
        <x-window :window="'w-recording-'.$w['id']" :title="t($p.'recording')" :sub="$w['title']" :label="$w['recordingUrl'] ? t($p.'recordingEdit') : t($p.'recordingButton')" small>
          <x-form :action="$base.'/kayit'" :name="'recording-'.$w['id']" :submit="t($p.'saveRecording')">
            <input type="hidden" name="id" value="{{ $w['id'] }}">
            <x-field name="url" :label="t($p.'recordingUrl').' *'" :value="$w['recordingUrl']" maxlength="500"/>
          </x-form>
        </x-window>
        <x-act :action="$base.'/tamamla'" :fields="['id' => $w['id']]" small>{{ t($p.'complete') }}</x-act>
        <x-act-confirm :window="'w-cancel-'.$w['id']" :action="$base.'/iptal'" :label="t($p.'cancel')" :sub="$w['title']" :consequence="t($p.'cancelConsequence', ['count' => $w['registered'] + $w['waitlisted']])" :confirm="t($p.'cancelConfirm')" small>
          <input type="hidden" name="id" value="{{ $w['id'] }}">
          <x-field name="reason" :label="t($p.'reason').' *'" minlength="5" maxlength="500" required/>
        </x-act-confirm>
      </div>
    @endif
  </x-card>
@endforeach
@endsection
