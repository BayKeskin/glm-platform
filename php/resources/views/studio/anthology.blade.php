{{-- S-14 Antoloji izni (E7). Yazar kapsamı okur, izin verir ya da vermez. 18 yaş altında yanıtı veli V-03'te verir.
     Basımdan önce izin geri alınabilir. --}}
@php
  $p = 'faz2.anthology.';
  $open = $d['status'] === 'invited' && ! $d['expired'] && ! $d['minor'];
  $action = href('S-14', ['invitationId' => $d['id']]);
@endphp
@extends('layouts.app', ['title' => t($p.'title'), 'styles' => ['studio'], 'noindex' => true])
@section('content')
@include('studio.crumbs', ['items' => [[t($p.'toStudio'), href('S-01')]]])
<h1 class="s-title">{{ $d['anthologyTitle'] }}</h1>
<x-form-error name="page"/>
<p class="s-text">{{ t($p.'work', ['title' => $d['workTitle']]) }}
  <x-status-label :kind="match ($d['status']) { 'licensed' => 'green', 'invited' => 'yellow', default => 'secondary' }">{{ t($p.'status_'.$d['status']) }}</x-status-label></p>
@if ($d['scope'])<p class="s-text">{{ $d['scope'] }}</p>@endif
@if ($d['respondBy'] && $d['status'] === 'invited')<p class="s-small">{{ t($p.'respondBy', ['at' => \App\Support\Fmt::dateTime($d['respondBy'], 'd MMMM')]) }}</p>@endif
@if ($d['minor'])
  <p class="s-text">{{ t($p.'minor') }}@if ($d['status'] === 'invited') {{ t($p.'minorWait') }}@endif</p>
@endif
@if ($open)
  <x-form :action="$action" name="respond" :submit="t($p.'submit')">
    <x-group name="consent" :legend="t($p.'consent').' *'">
      <x-check type="radio" name="consent" value="yes" :label="t($p.'consentYes')"/>
      <x-check type="radio" name="consent" value="no" :label="t($p.'consentNo')"/>
    </x-group>
    <x-group name="displayName" :legend="t($p.'displayName')">
      <x-check type="radio" name="displayName" value="pen_name" :label="t($p.'penName', ['name' => $d['penName']])" :checked="true"/>
      @if ($d['realName'])<x-check type="radio" name="displayName" value="real_name" :label="t($p.'realName', ['name' => $d['realName']])"/>@endif
    </x-group>
    <x-field name="contact" :label="t($p.'contact')" :help="t($p.'contactHelp')" maxlength="200"/>
  </x-form>
@endif
@if ($d['status'] === 'licensed')
  <p class="s-text">{{ t($p.'licensed', ['name' => $d['displayName'] ?? $d['penName']]) }}</p>
  @if (! $d['printed'] && ! $d['minor'])
    <x-confirm-action :action="$action.'/geri-al'" :label="t($p.'withdraw')" :consequence="t($p.'withdrawConsequence')" :confirm="t($p.'withdrawConfirm')" :cancel="t('admin.cancel')"/>
  @endif
@endif
@endsection
