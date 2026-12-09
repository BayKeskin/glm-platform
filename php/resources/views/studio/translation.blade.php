{{-- S-16 Çeviri yönetimi (G1). Asıl yazar izin verir ve hedef dilleri seçer; çevirmen dalında basamağı olan üstlenir.
     Çeviri ayrı bir eser olarak bölüm bölüm denetimden geçer; yarışmaya ve listelere girmez. --}}
@php
  $p = 'faz3.translation.';
  $date = fn ($d) => \App\Support\Fmt::dateTime($d, 'd MMMM y');
  $o = $d['owner'];
  $tr = $d['translator'];
  $kind = fn ($s) => match ($s) { 'active' => 'green', 'open' => 'yellow', 'lapsed', 'revoked' => 'red', default => 'secondary' };
@endphp
@extends('layouts.app', ['title' => t($p.'metaTitle'), 'styles' => ['studio', 'admin'], 'noindex' => true])
@section('content')
@include('studio.crumbs', ['items' => [[t($p.'toStudio'), href('S-01')], ...($o ? [[t($p.'toWork'), href('S-03', ['workId' => $d['workId']])]] : [])]])
<h1 class="s-title">{{ t($p.'title') }}</h1>
<p class="s-lede">{{ t($p.'lede') }}</p>
<x-form-error name="page"/>
@if ($o)
  <section class="s-section">
    <h2 class="s-heading">{{ t($p.'translations') }}</h2>
    @if (! $o['rows'])
      <p class="s-text">{{ t($p.'none') }}</p>
    @else
      <table class="s-table">
        <thead><tr><th>{{ t($p.'colLanguage') }}</th><th>{{ t($p.'colTranslator') }}</th><th>{{ t($p.'colStatus') }}</th><th>{{ t($p.'colPublished') }}</th></tr></thead>
        <tbody>
          @foreach ($o['rows'] as $row)
            <tr>
              <td>{{ $row['languageName'] }}</td>
              <td>{{ $row['translatorPenName'] ?? '—' }}@if ($row['machine']) {{ t($p.'machine') }}@endif</td>
              <td><x-status-label :kind="$kind($row['status'])">{{ t($p.'status_'.$row['status']) }}</x-status-label>@if ($row['endedAt'] && $row['status'] === 'lapsed') <span class="s-small">{{ t($p.'lapsedOn', ['at' => $date($row['endedAt'])]) }}</span>@endif</td>
              <td>{{ t($p.'parts', ['done' => $row['publishedParts'], 'all' => $row['originalParts']]) }}</td>
            </tr>
          @endforeach
        </tbody>
      </table>
    @endif
    <p class="s-small">{{ t($p.'lapsedNote', ['days' => $d['lapseDays']]) }}</p>
  </section>
  <section class="s-section">
    <h2 class="s-heading">{{ t($p.'permission') }}</h2>
    <p class="s-text">{{ $o['granted'] ? t($p.'granted') : ($o['revokedAt'] ? t($p.'revoked', ['at' => $date($o['revokedAt'])]) : t($p.'notGranted')) }}</p>
    <x-form :action="href('S-16', ['workId' => $d['workId']]).'/izin'" name="grant" :submit="t($o['granted'] ? $p.'update' : $p.'grant')">
      <x-group name="languages" :legend="t($p.'targets')">
        @foreach ($o['options'] as $l)
          <x-check name="languages[]" :value="$l['code']" :label="$l['name']" :checked="in_array($l['code'], $o['languages'], true)"/>
        @endforeach
      </x-group>
      @if ($o['closed'])<p class="s-small">{{ t($p.'closed', ['names' => implode(', ', array_column($o['closed'], 'name'))]) }}</p>@endif
      <x-check name="allowMachine" :label="t($p.'machineAllow')" :checked="$o['allowMachine']"/>
      <x-check name="consent" :label="t($p.'consent').' *'"/>
      <x-form-error name="consent"/>
    </x-form>
    @if ($o['granted'])
      <x-confirm-action :action="href('S-16', ['workId' => $d['workId']]).'/izni-geri-al'" :label="t($p.'revoke')" :consequence="t($p.'revokeConsequence')" :confirm="t($p.'revokeConfirm')">
        <x-field name="onRevoke" type="select" :label="t($p.'onRevoke')" :options="['keep' => t($p.'keep'), 'remove' => t($p.'remove')]"/>
      </x-confirm-action>
    @endif
  </section>
@else
  <section class="s-section">
    <h2 class="s-heading">{{ t($p.'translatorView') }}</h2>
    @if (! $tr['eligible'])
      <p class="s-text">{{ t($p.'notEligible') }}</p>
    @elseif (! $tr['open'])
      <p class="s-text">{{ t($p.'noOpen') }}</p>
    @else
      <h3 class="s-heading">{{ t($p.'open') }}</h3>
      <ul class="ad-plain">
        @foreach ($tr['open'] as $x)
          <li class="ad-item">
            <span class="s-text">{{ t($p.'openRow', ['title' => $x['title'], 'pen' => $x['penName'], 'target' => $x['targetName']]) }}</span>
            <x-form :action="href('S-16', ['workId' => $x['workId']]).'/ustlen'" :name="'claim-'.$x['workId'].'-'.$x['targetLanguage']" :submit="t($p.'claim')" submit-as-link>
              <input type="hidden" name="workId" value="{{ $x['workId'] }}"><input type="hidden" name="language" value="{{ $x['targetLanguage'] }}">
              <x-field name="title" :label="t($p.'translatedTitle')" required maxlength="200"/>
              @if ($x['machineAllowed'])<x-check name="machine" :label="t($p.'machineClaim')"/>@endif
              <x-check name="accept" :label="t($p.'accept').' *'"/>
            </x-form>
          </li>
        @endforeach
      </ul>
    @endif
    @if ($tr['mine'])
      <ul class="ad-plain">
        @foreach ($tr['mine'] as $m)
          <li class="ad-item">
            <span class="s-text">{{ $m['workTitle'] }} · {{ $m['languageName'] }}@if ($m['machine']) {{ t($p.'machine') }}@endif
              <x-status-label :kind="$kind($m['status'])">{{ t($p.'status_'.$m['status']) }}</x-status-label></span>
            @if ($m['status'] === 'active')
              <span class="s-small">{{ t($p.'lapsesAt', ['at' => $date($m['lapsesAt'])]) }}</span>
              <x-text-link :href="href('S-03', ['workId' => $m['translationWorkId']])">{{ t($p.'write') }}</x-text-link>
              <x-confirm-action :action="href('S-16', ['workId' => $d['workId']]).'/birak'" :label="t($p.'release')" :consequence="t($p.'releaseConsequence')" :confirm="t($p.'releaseConfirm')">
                <input type="hidden" name="claimId" value="{{ $m['claimId'] }}">
              </x-confirm-action>
            @endif
          </li>
        @endforeach
      </ul>
    @endif
  </section>
@endif
@endsection
