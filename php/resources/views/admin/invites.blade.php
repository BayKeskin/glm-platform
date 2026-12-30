{{-- K-21 Ekibe davet (Hocam, 2026-12-11): roller sayfasından ayrıldı. Gönderilen davetler ve yeni davet formu; rol tanımlı
     rollerden seçilir, Üstad ve koordinatör rolünü yalnızca koordinatör verir. --}}
@php
  $date = fn ($x) => \App\Support\Fmt::dateTime($x, 'd MMMM y');
  $roleNames = collect($d['definitions'])->mapWithKeys(fn ($x) => [$x['code'] => $x['name']])->all();
  $roleName = fn ($c) => $roleNames[$c] ?? $c;
  $roleOptions = collect($roleNames)->reject(fn ($n, $c) => in_array($c, \App\Modules\Admin\RolesService::COORDINATOR_ONLY, true) && ! $d['canGrantUstad'])
    ->reject(fn ($n, $c) => $c === \App\Modules\Admin\RolesService::SUPERADMIN && ! $d['canGrantSuper'])->all();
  $base = href('K-21');
@endphp
@extends('layouts.app', ['title' => t('admin.invites.metaTitle'), 'mainClass' => 's-wide', 'styles' => ['studio', 'admin'], 'scripts' => ['tags'], 'noindex' => true])
@section('content')
<x-admin-head :title="t('admin.invites.title')" :saved="$saved">
  <x-slot:action>
    <x-window window="w-new" :title="t('admin.invites.newTitle')" :label="t('admin.invites.newTitle')" kind="pri">
      <x-form :action="$base.'/gonder'" name="invite" :submit="t('admin.invites.send')">
        <x-field name="email" type="email" :label="t('admin.invites.email').' *'" maxlength="191" autocomplete="off"/>
        <x-field name="role" type="select" :label="t('admin.invites.role')" :help="t('admin.invites.roleHelp')" :options="['' => t('admin.invites.roleNone')] + $roleOptions"/>
        <x-field name="languageCode" :label="t('admin.invites.language')" :help="t('admin.invites.languageHelp')" value="tr" maxlength="8"/>
        @include('admin.specialties-field', ['tags' => $d['tags'], 'help' => t('admin.invites.specialtiesHelp')])
        <x-check name="seasonScoped" :label="t('admin.invites.seasonScoped')" :checked="true"/>
        <x-field name="note" :label="t('admin.invites.note')" :help="t('admin.invites.noteHelp')" maxlength="200"/>
      </x-form>
    </x-window>
  </x-slot:action>
  {{ $invites['inviteOnly'] ? t('admin.invites.modeInvite', ['days' => $invites['days']]) : t('admin.invites.modeOpen') }}
</x-admin-head>
@include('admin.handover', ['help' => t('admin.invites.handoverHelp')])
<p class="yn-sum">{{ t('admin.invites.sum', ['n' => count($invites['items']), 'open' => collect($invites['items'])->where('state', 'open')->count()]) }}</p>
@if ($invites['items'])
  <div class="yn-frame">
    <table class="yn-table is-stack">
      <thead><tr><th scope="col">{{ t('admin.invites.colPerson') }}</th><th scope="col">{{ t('admin.invites.colRole') }}</th><th scope="col">{{ t('admin.invites.colState') }}</th><th scope="col">{{ t('admin.invites.colDates') }}</th><th></th></tr></thead>
      <tbody>
        @foreach ($invites['items'] as $i)
          <tr>
            <td><strong>{{ $i['email'] }}</strong>@if ($i['note'])<br><span class="yn-soft">{{ $i['note'] }}</span>@endif</td>
            <td>
              @if ($i['role'])
                {{ $i['roleLanguage'] ? t('admin.invites.roleLineLang', ['role' => $roleName($i['role']), 'language' => $i['roleLanguage']]) : t('admin.invites.roleLine', ['role' => $roleName($i['role'])]) }}@if ($i['roleSpecialties']) · {{ implode(', ', \App\Modules\Admin\RoleCatalog::tagNames($i['roleSpecialties'], $d['tags'])) }}@endif
                <br>@if ($i['roleGranted'])<span class="yn-soft">{{ t('admin.invites.roleGranted') }}</span>
                @elseif ($i['roleError'])<span class="yn-soft">{{ t('admin.invites.roleFailed', ['reason' => $i['roleError']]) }}</span>
                @elseif ($i['state'] === 'open' || $i['state'] === 'used')<span class="yn-soft">{{ t('admin.invites.roleWaiting') }}</span>@endif
              @else<span class="yn-soft">{{ t('admin.invites.roleNone') }}</span>@endif
            </td>
            <td><x-status-label :kind="$i['state'] === 'used' ? 'green' : ($i['state'] === 'open' ? 'yellow' : 'secondary')">{{ t('admin.invites.state_'.$i['state']) }}</x-status-label>
              @if ($i['needsPassword'])<br><span class="yn-soft">{{ t('admin.invites.noPassword', ['pen' => $i['usedPenName'] ?? '—']) }}</span>@endif</td>
            <td class="yn-soft">{{ t('admin.invites.line', ['by' => $i['by'] ?? '—', 'at' => $date($i['createdAt']), 'until' => $date($i['expiresAt'])]) }}</td>
            <td @class(['is-acts', 'is-empty' => $i['state'] !== 'open' && ! $i['needsPassword']])>
              <div class="yn-acts">
                @if ($i['needsPassword'])<x-act :action="$base.'/sifre-baglantisi'" :fields="['inviteId' => $i['id']]" small>{{ t('admin.invites.newLink') }}</x-act>@endif
                @if ($i['state'] === 'open')
                  <x-window :window="'w-direct-'.$i['id']" :title="t('admin.invites.directSubmit')" :sub="$i['email']" :label="t('admin.invites.directButton')" small>
                    <x-form :action="$base.'/hesap-ac'" :name="'direct-'.$i['id']" :submit="t('admin.invites.directSubmit')">
                      <input type="hidden" name="inviteId" value="{{ $i['id'] }}">
                      <p class="yn-soft">{{ t('admin.invites.directHelp') }}</p>
                      <x-field name="penName" :id="'f-pen-'.$i['id']" :label="t('admin.invites.directPen').' *'" maxlength="60" autocomplete="off"/>
                      <x-field name="birthDate" type="date" :id="'f-birth-'.$i['id']" :label="t('admin.invites.directBirth').' *'"/>
                    </x-form>
                  </x-window>
                  <x-act-confirm :window="'w-revoke-'.$i['id']" :action="$base.'/geri-al'" :label="t('admin.invites.revoke')" :sub="$i['email']" :consequence="t('admin.invites.revokeConsequence', ['email' => $i['email']])" :confirm="t('admin.invites.revokeConfirm')" small>
                    <input type="hidden" name="inviteId" value="{{ $i['id'] }}">
                  </x-act-confirm>
                @endif
              </div>
            </td>
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>
@endif
@endsection
