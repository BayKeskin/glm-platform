{{-- S-20 Ortak eser davetleri: bekleyen davetler ve ortak yazarı olunan eserler. Kabul, gösterilen payla yapılır; pay bu
     arada değiştiyse kabul reddedilir ve güncel pay yeniden onaylanır. --}}
@php
  $p = 'coauthorInvites.';
  $pct = fn ($bp) => rtrim(rtrim(number_format($bp / 100, 2, ',', ''), '0'), ',');
  $date = fn ($d) => \App\Support\Fmt::dateTime($d, 'd MMMM y');
@endphp
@extends('layouts.app', ['title' => t($p.'metaTitle'), 'styles' => ['studio', 'admin'], 'noindex' => true])
@section('content')
@include('studio.crumbs', ['items' => [[t($p.'toStudio'), href('S-01')]]])
<h1 class="s-title">{{ t($p.'title') }}</h1>
<x-form-error name="page"/>
@if (! $d['invitations'])<p class="s-text">{{ t($p.'none') }}</p>@endif
<ul class="ad-plain">
  @foreach ($d['invitations'] as $i)
    <li class="ad-item">
      <span class="s-text">{{ t($p.'invitation', ['lead' => $i['leadPenName'], 'title' => $i['workTitle']]) }}</span>
      <span class="s-small">{{ t($p.'detail', ['role' => t($p.'role_'.$i['role']), 'share' => $pct($i['shareBp']), 'at' => $date($i['invitedAt'])]) }}</span>
      <x-form :action="href('S-20').'/kabul'" :name="'accept-'.$i['workId']" :submit="t($p.'accept')" submit-as-link>
        <input type="hidden" name="workId" value="{{ $i['workId'] }}"><input type="hidden" name="shareBp" value="{{ $i['shareBp'] }}">
        <x-check name="consent" :label="t($p.'consent').' *'"/>
      </x-form>
      <x-confirm-action :action="href('S-20').'/ret'" :label="t($p.'decline')" :consequence="t($p.'declineConsequence')" :confirm="t($p.'declineConfirm')" :cancel="t($p.'cancel')">
        <input type="hidden" name="workId" value="{{ $i['workId'] }}">
      </x-confirm-action>
    </li>
  @endforeach
</ul>
<section class="s-section">
  <h2 class="s-heading">{{ t($p.'mine') }}</h2>
  @if (! $d['works'])<p class="s-text">{{ t($p.'noWorks') }}</p>@endif
  <ul class="ad-plain">
    @foreach ($d['works'] as $w)
      <li class="ad-item">
        <span class="s-text"><x-text-link :href="href('S-19', ['workId' => $w['workId']])">{{ $w['workTitle'] }}</x-text-link></span>
        <span class="s-small">{{ t($p.'row', ['role' => t($p.'role_'.$w['role']), 'share' => $pct($w['shareBp'])]) }} · {{ $w['locked'] ? t($p.'lockedRow') : t($p.'openRow') }}</span>
        @unless ($w['locked'])
          <x-confirm-action :action="href('S-20').'/ayril'" :label="t($p.'leave')" :consequence="t($p.'leaveConsequence')" :confirm="t($p.'leaveConfirm')" :cancel="t($p.'cancel')">
            <input type="hidden" name="workId" value="{{ $w['workId'] }}">
          </x-confirm-action>
        @endunless
      </li>
    @endforeach
  </ul>
</section>
@endsection
