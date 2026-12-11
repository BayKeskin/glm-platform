{{-- K-21 Ekibe davet (Hocam, 2026-12-11): roller sayfasından ayrıldı. Gönderilen davetler ve yeni davet formu; rol tanımlı
     rollerden seçilir, Üstad ve koordinatör rolünü yalnızca koordinatör verir. --}}
@php
  $date = fn ($x) => \App\Support\Fmt::dateTime($x, 'd MMMM y');
  $roleNames = collect($d['definitions'])->mapWithKeys(fn ($x) => [$x['code'] => $x['name']])->all();
  $roleName = fn ($c) => $roleNames[$c] ?? $c;
  $roleOptions = collect($roleNames)->reject(fn ($n, $c) => in_array($c, \App\Modules\Admin\RolesService::COORDINATOR_ONLY, true) && ! $d['canGrantUstad'])->all();
  $base = href('K-21');
@endphp
@extends('layouts.app', ['title' => t('admin.invites.metaTitle'), 'mainClass' => 's-wide', 'styles' => ['studio', 'admin'], 'noindex' => true])
@section('content')
@include('admin.crumbs', ['title' => t('admin.invites.title')])
<p class="s-small">{{ $invites['inviteOnly'] ? t('admin.invites.modeInvite', ['days' => $invites['days']]) : t('admin.invites.modeOpen') }}</p>
@if ($h = session('qlm_handover'))
  {{-- Elden şifre bağlantısı yalnızca bu yanıtta bir kez görünür; günlüğe ve e-postaya yazılmaz. --}}
  <x-notice kind="ok" :title="t('admin.invites.handoverTitle', ['pen' => $h['penName']])">
    <p class="s-text">{{ t('admin.invites.handoverBody', ['until' => \App\Support\Fmt::dateTime(\App\Support\Clock::parse($h['expiresAt']), 'd MMMM y HH:mm')]) }}</p>
    <div class="f-field">
      <label for="f-handover" class="f-label">{{ t('admin.invites.handoverLink') }}</label>
      <input id="f-handover" type="text" class="f-input" value="{{ $h['link'] }}" readonly aria-describedby="f-handover-h">
      <p id="f-handover-h" class="f-help">{{ t('admin.invites.handoverHelp') }}</p>
    </div>
  </x-notice>
@endif
<section class="s-section">
  <h2 class="s-heading">{{ t('admin.invites.newTitle') }}</h2>
  <x-form :action="$base.'/gonder'" name="invite" :submit="t('admin.invites.send')">
    <x-field name="email" type="email" :label="t('admin.invites.email').' *'" maxlength="191" autocomplete="off"/>
    <x-field name="note" :label="t('admin.invites.note')" :help="t('admin.invites.noteHelp')" maxlength="200"/>
    <x-field name="role" type="select" :label="t('admin.invites.role')" :help="t('admin.invites.roleHelp')"
      :options="['' => t('admin.invites.roleNone')] + $roleOptions"/>
    <x-field name="languageCode" :label="t('admin.invites.language')" :help="t('admin.invites.languageHelp')" value="tr" maxlength="8"/>
    <x-check name="seasonScoped" :label="t('admin.invites.seasonScoped')" :checked="true"/>
  </x-form>
</section>
<section class="s-section">
  <h2 class="s-heading">{{ t('admin.invites.listTitle') }}</h2>
  @if ($invites['items'])
    <ul class="ad-plain">
      @foreach ($invites['items'] as $i)
        <li class="ad-item">
          <span class="s-text">{{ $i['email'] }}@if ($i['note']) · {{ $i['note'] }}@endif</span>
          <span class="s-small">{{ t('admin.invites.line', ['by' => $i['by'] ?? '—', 'at' => $date($i['createdAt']), 'until' => $date($i['expiresAt'])]) }}
            <x-status-label :kind="$i['state'] === 'used' ? 'green' : ($i['state'] === 'open' ? 'yellow' : 'secondary')">{{ t('admin.invites.state_'.$i['state']) }}</x-status-label></span>
          @if ($i['role'])
            <span class="s-small">{{ $i['roleLanguage'] ? t('admin.invites.roleLineLang', ['role' => $roleName($i['role']), 'language' => $i['roleLanguage']]) : t('admin.invites.roleLine', ['role' => $roleName($i['role'])]) }}
              @if ($i['roleGranted'])<x-status-label kind="green">{{ t('admin.invites.roleGranted') }}</x-status-label>
              @elseif ($i['roleError'])<x-status-label kind="red">{{ t('admin.invites.roleFailed', ['reason' => $i['roleError']]) }}</x-status-label>
              @elseif ($i['state'] === 'open' || $i['state'] === 'used')<x-status-label kind="yellow">{{ t('admin.invites.roleWaiting') }}</x-status-label>@endif
            </span>
          @endif
          @if ($i['needsPassword'])
            <span class="s-small">{{ t('admin.invites.noPassword', ['pen' => $i['usedPenName'] ?? '—']) }}</span>
            <x-post-link :action="$base.'/sifre-baglantisi'" :fields="['inviteId' => $i['id']]">{{ t('admin.invites.newLink') }}</x-post-link>
          @endif
          @if ($i['state'] === 'open')
            <x-form :action="$base.'/hesap-ac'" :name="'direct-'.$i['id']" :submit="t('admin.invites.directSubmit')" :submitAsLink="true">
              <input type="hidden" name="inviteId" value="{{ $i['id'] }}">
              <p class="s-small">{{ t('admin.invites.directHelp') }}</p>
              <x-field name="penName" :id="'f-pen-'.$i['id']" :label="t('admin.invites.directPen').' *'" maxlength="60" autocomplete="off"/>
              <x-field name="birthDate" type="date" :id="'f-birth-'.$i['id']" :label="t('admin.invites.directBirth').' *'"/>
            </x-form>
            <x-confirm-action :action="$base.'/geri-al'" :label="t('admin.invites.revoke')" :consequence="t('admin.invites.revokeConsequence', ['email' => $i['email']])" :confirm="t('admin.invites.revokeConfirm')" :cancel="t('admin.cancel')">
              <input type="hidden" name="inviteId" value="{{ $i['id'] }}">
            </x-confirm-action>
          @endif
        </li>
      @endforeach
    </ul>
  @else
    <p class="s-small">{{ t('admin.invites.empty') }}</p>
  @endif
</section>
@endsection
