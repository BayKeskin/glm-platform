{{-- K-18 Atölye yönetimi (F9). Yürütücü mentor ya da Usta olur. Çocukların katılabildiği atölye kayıt yüklenmeden
     tamamlanmaz; kayıt yalnızca kayıtlılara görünür. İptal kayıtlılara bildirilir. --}}
@php
  $p = 'faz2.workshopsAdmin.';
  $base = href('K-18');
  $when = fn ($d) => \App\Support\Fmt::dateTime($d, 'd MMMM HH:mm');
@endphp
@extends('layouts.app', ['title' => t($p.'title'), 'mainClass' => 's-wide', 'styles' => ['studio', 'admin'], 'noindex' => true])
@section('content')
@include('admin.crumbs', ['title' => t($p.'title')])
<ul class="ad-plain">
  @foreach ($d['items'] as $w)
    <li class="ad-item">
      <span class="s-text">{{ $w['title'] }} <x-status-label :kind="match ($w['status']) { 'completed' => 'green', 'cancelled' => 'red', default => 'secondary' }">{{ t($p.'status_'.$w['status']) }}</x-status-label></span>
      <span class="s-small">{{ t($p.'line', ['host' => $w['host'], 'when' => $when($w['startsAt']), 'registered' => $w['registered'], 'waitlisted' => $w['waitlisted'], 'capacity' => $w['capacity'] ?? 0]) }}@if ($w['childAllowed']) · {{ t($p.'children') }}@endif</span>
      @if ($w['recordingUrl'])<span class="s-small"><x-text-link :href="$w['recordingUrl']">{{ t($p.'recording') }}</x-text-link></span>@endif
      @if ($w['status'] === 'scheduled')
        @if ($w['attendees'])
          <ul class="ad-plain">
            @foreach ($w['attendees'] as $a)
              <li class="ad-row">
                <span class="s-small">{{ $a['penName'] }}@if ($a['attended'] !== null) · {{ $a['attended'] ? t($p.'attended') : t($p.'absent') }}@endif</span>
                <x-post-link :action="$base.'/katilim'" :fields="['id' => $w['id'], 'accountId' => $a['accountId'], 'attended' => 'yes']">{{ t($p.'markAttended') }}</x-post-link>
                <x-post-link :action="$base.'/katilim'" :fields="['id' => $w['id'], 'accountId' => $a['accountId'], 'attended' => 'no']">{{ t($p.'markAbsent') }}</x-post-link>
              </li>
            @endforeach
          </ul>
        @endif
        <x-form :action="$base.'/kayit'" :name="'recording-'.$w['id']" :submit="t($p.'saveRecording')" submit-as-link>
          <input type="hidden" name="id" value="{{ $w['id'] }}">
          <x-field name="url" :label="t($p.'recordingUrl')" :value="$w['recordingUrl']" :help="$w['childAllowed'] ? t($p.'recordingRequired') : null" maxlength="500"/>
        </x-form>
        <span class="ad-row">
          <x-post-link :action="$base.'/tamamla'" :fields="['id' => $w['id']]">{{ t($p.'complete') }}</x-post-link>
          <x-confirm-action :action="$base.'/iptal'" :label="t($p.'cancel')" :consequence="t($p.'cancelConsequence', ['count' => $w['registered'] + $w['waitlisted']])" :confirm="t($p.'cancelConfirm')" :cancel="t('admin.cancel')">
            <input type="hidden" name="id" value="{{ $w['id'] }}">
            <x-field name="reason" :label="t($p.'reason')" minlength="5" maxlength="500" required/>
          </x-confirm-action>
        </span>
      @endif
    </li>
  @endforeach
</ul>
<section class="s-section">
  <h2 class="s-heading">{{ t($p.'newTitle') }}</h2>
  @if (! $d['hosts'])
    <x-gap tag="p" class="s-text" :fix="\App\Support\Gap::fix('mentor_role')">{{ t($p.'noHosts') }}</x-gap>
  @else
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
  @endif
</section>
@endsection
