{{-- K-22 Kullanıcılar, tek hesap. Kart yalnızca okunur; her bölümün işlemi kendi penceresinde. Kendi hesabı yalnızca görüntülenir. --}}
@php
  $p = 'admin.users.';
  $day = fn ($x) => \App\Support\Fmt::dateTime($x, 'd MMMM y');
  $base = href('K-22');
  $kind = ['active' => 'green', 'suspended' => 'red', 'closed' => 'secondary'];
  $name = $u['penName'] ?? t($p.'noPen');
  $can = ! $u['self'] && ! $u['closed'];
  $me = ['accountId' => $u['id']];
@endphp
@extends('layouts.app', ['title' => $name, 'mainClass' => 's-wide', 'styles' => ['studio', 'admin'], 'scripts' => ['tags'], 'noindex' => true])
@section('content')
<x-admin-head :title="$name" :saved="$saved" :trail="[[t($p.'title'), $base]]">
  <x-slot:status><x-status-label :kind="$kind[$u['status']] ?? 'yellow'">{{ t($p.'status_'.$u['status']) }}</x-status-label></x-slot:status>
  {{ t($p.'since', ['at' => $day($u['createdAt'])]) }} {{ $u['lastLoginAt'] ? t($p.'lastSeen', ['at' => $day($u['lastLoginAt'])]) : t($p.'neverSeen') }}
</x-admin-head>
@include('admin.handover', ['help' => t($p.'handoverHelp')])
@if ($u['suspension'])
  <x-notice>{{ $u['suspension']['endsAt'] ? t($p.'suspendedUntil', ['at' => $day($u['suspension']['endsAt'])]) : t($p.'suspendedOpen') }}
    {{ t($p.'suspendedReason', ['reason' => $u['suspension']['reason']]) }} @if ($can){{ t($p.'suspendedLift') }}@endif</x-notice>
@elseif ($u['status'] === 'pending_guardian')<x-notice>{{ t($p.'guardianNote') }}</x-notice>
@elseif ($u['status'] === 'pending_verification')<x-notice>{{ t($p.'verifyNote') }}</x-notice>@endif
@if ($u['closed'])<x-notice>{{ t($p.'closedNote') }}</x-notice>@endif
@if ($u['self'])<x-notice>{{ t($p.'selfNote') }} <x-text-link :href="href('H-12')">{{ t('ui.settings') }}</x-text-link></x-notice>@endif
<div @class(['yn-cols' => $can, 'yn-col' => ! $can])>
  <div class="yn-col">
    <x-card :title="t($p.'editTitle')">
      @if ($can)
        <x-slot:actions>
          <x-window window="w-edit" :title="t($p.'editWindow')" :sub="$name" :label="t('admin.edit')" small>
            <x-form :action="$base.'/kaydet'" name="edit" :submit="t($p.'save')">
              <input type="hidden" name="accountId" value="{{ $u['id'] }}">
              <x-field name="penName" :label="t($p.'penName').' *'" :value="$u['penName']" :help="t($p.'penHelp')" maxlength="60" autocomplete="off"/>
              <x-field name="email" type="email" :label="t($p.'email').($u['phone'] ? '' : ' *')" :value="$u['email']" :data-original="$u['email']" maxlength="191" autocomplete="off"/>
              <x-notice data-when-changed="email" hidden>{{ t($p.'emailChanges') }}</x-notice>
              <x-field name="birthDate" type="date" :label="t($p.'birthDate').' *'" :value="$u['birthDate']" :help="t($p.'birthHelp')"/>
              <x-field name="reason" :label="t($p.'reason').' *'" :help="t($p.'reasonHelp')" maxlength="500"/>
            </x-form>
          </x-window>
        </x-slot:actions>
      @endif
      <dl class="yn-kv">
        <div><dt>{{ t($p.'penName') }}</dt><dd>{{ $name }}</dd></div>
        <div><dt>{{ t($p.'email') }}</dt><dd>{{ $u['email'] ?? t($p.'none') }}</dd></div>
        @if ($u['phone'])<div><dt>{{ t($p.'phoneLabel') }}</dt><dd>{{ $u['phone'] }}</dd></div>@endif
        <div><dt>{{ t($p.'birthDate') }}</dt><dd>{{ $day(\App\Support\Clock::parse($u['birthDate'].' 12:00:00')) }} ({{ t($p.'age', ['age' => $u['age']]) }})</dd></div>
      </dl>
    </x-card>
    <x-card :title="t($p.'roles')">
      @if ($can && $u['status'] === 'active')
        <x-slot:actions>
          <x-window window="w-grant" :title="t($p.'grantTitle')" :sub="t($p.'grantSub', ['who' => $name])" :label="t($p.'grantTitle')" small>
            <x-form :action="$base.'/rol-ver'" name="grant" :submit="t('admin.roles.grant')">
              <input type="hidden" name="accountId" value="{{ $u['id'] }}">
              <x-field name="role" type="select" :label="t('admin.roles.role').' *'" :help="t($p.'superHelp')" :options="['' => t('admin.roles.rolePick')] + $u['roleNames']"/>
              <x-field name="languageCode" :label="t('admin.roles.language')" :help="t('admin.roles.languageHelp')" maxlength="8"/>
              @include('admin.specialties-field', ['tags' => $u['tags'], 'name' => 'specialties'])
              <x-check name="seasonScoped" :label="t('admin.roles.seasonScoped')"/>
              <x-check name="moveWorksOutOfContest" :label="t('admin.roles.moveWorks')"/>
            </x-form>
          </x-window>
        </x-slot:actions>
      @endif
      @if ($u['roles'])
        <ul class="yn-rows">
          @foreach ($u['roles'] as $x)
            <li>
              <div class="yn-row-main">
                <span class="yn-row-title">{{ $x['name'] }}</span>
                <span class="yn-soft">{{ implode(' · ', array_filter([$x['language'] ? t($p.'roleLanguage', ['v' => $x['language']]) : null, $x['seasonYear'] ? t($p.'roleSeason', ['v' => $x['seasonYear']]) : null,
                  $x['specialties'] ? t($p.'roleTags', ['v' => implode(', ', $x['specialties'])]) : null, t('admin.roles.since', ['at' => $day($x['since'])])])) }}</span>
              </div>
              @if ($can)
                <x-window :window="'w-role-'.$x['id']" :title="t($p.'roleEdit')" :sub="$name.', '.$x['name']" :label="t('admin.edit')" small>
                  <x-form :action="$base.'/rol-uzmanlik'" :name="'spec-'.$x['id']" :submit="t($p.'specialtiesSave')">
                    <input type="hidden" name="accountId" value="{{ $u['id'] }}"><input type="hidden" name="roleId" value="{{ $x['id'] }}">
                    @include('admin.specialties-field', ['tags' => $u['tags'], 'name' => 'spec['.$x['id'].']', 'id' => 'f-spec-'.$x['id'], 'value' => implode(', ', $x['specialties'])])
                    <x-slot:aside>
                      <x-act-confirm :window="'w-revoke-'.$x['id']" :action="$base.'/rol-kaldir'" :label="t('admin.roles.revoke')" :sub="$name.', '.$x['name']" :consequence="t('admin.roles.revokeConsequence', ['who' => $name])" :confirm="t('admin.roles.revokeConfirm')">
                        <input type="hidden" name="accountId" value="{{ $u['id'] }}"><input type="hidden" name="roleId" value="{{ $x['id'] }}">
                        <x-field name="reason" :label="t($p.'reason').' *'" :help="t($p.'reasonHelp')" maxlength="500"/>
                      </x-act-confirm>
                    </x-slot:aside>
                  </x-form>
                </x-window>
              @endif
            </li>
          @endforeach
        </ul>
      @else
        <p class="yn-soft">{{ t($p.'noRoles') }}</p>
      @endif
    </x-card>
  </div>
  @if ($can)
    <div class="yn-col">
      @if ($u['penName'] && in_array($u['status'], ['active', 'suspended'], true))
        <x-card :title="t($p.'passwordTitle')">
          <p class="yn-soft">@unless ($u['hasPassword']){{ t($p.'passwordNone') }} @endunless{{ t($p.'passwordIntro') }}</p>
          <div class="yn-acts"><x-act :action="$base.'/sifre-baglantisi'" :fields="$me">{{ t($p.'passwordLink') }}</x-act></div>
        </x-card>
      @endif
      <x-card :title="t($p.'dangerTitle')">
        <p class="yn-soft">{{ $u['super'] ? t($p.'superNote') : t($p.'dangerIntro') }}</p>
        @unless ($u['super'])
          <div class="yn-acts">
            @if ($u['suspension'])
              <x-act-confirm window="w-unsuspend" :action="$base.'/aski-kaldir'" kind="sec" :label="t($p.'unsuspend')" :sub="$name" :consequence="t($p.'unsuspendConsequence', ['who' => $name])" :confirm="t($p.'unsuspendConfirm')">
                <input type="hidden" name="accountId" value="{{ $u['id'] }}">
                <x-field name="reason" :label="t($p.'reason').' *'" :help="t($p.'reasonHelp')" maxlength="500"/>
              </x-act-confirm>
            @elseif ($u['penName'] && in_array($u['status'], ['active', 'pending_guardian'], true))
              <x-act-confirm window="w-suspend" :action="$base.'/askiya-al'" :label="t($p.'suspend')" :sub="$name" :consequence="t($p.'suspendConsequence', ['who' => $name])" :confirm="t($p.'suspendConfirm')">
                <input type="hidden" name="accountId" value="{{ $u['id'] }}">
                <x-field name="days" type="number" :label="t($p.'days')" :help="t($p.'daysHelp')" min="1" max="3650"/>
                <x-field name="reason" :label="t($p.'reason').' *'" :help="t($p.'suspendReasonHelp')" maxlength="500"/>
              </x-act-confirm>
            @endif
            <x-act-confirm window="w-delete" :action="$base.'/sil'" :label="t($p.'delete')" :sub="$name" :consequence="t($p.'deleteConsequence', ['who' => $name])" :confirm="t($p.'deleteConfirm')">
              <input type="hidden" name="accountId" value="{{ $u['id'] }}">
              @if ($u['children'])<x-notice kind="warn">{{ t($p.'deleteChildren', ['n' => $u['children']]) }}</x-notice>@endif
              <x-field name="works" type="select" :label="t($p.'deleteWorks', ['n' => $u['works']]).' *'" :options="['remove' => t($p.'works_remove'), 'keep' => t($p.'works_keep')]"/>
              <x-field name="reason" :label="t($p.'reason').' *'" :help="t($p.'deleteReasonHelp')" maxlength="500"/>
              <x-field name="confirmText" :label="t($p.'deletePhrase', ['phrase' => $u['confirmPhrase']]).' *'" maxlength="191" autocomplete="off"/>
            </x-act-confirm>
          </div>
        @endunless
      </x-card>
    </div>
  @endif
</div>
@endsection
