{{-- K-22 Kullanıcılar, tek hesap: bilgiler, roller, şifre bağlantısı, askı ve silme. Kendi hesabı yalnızca görüntülenir. --}}
@php
  $p = 'admin.users.';
  $day = fn ($x) => \App\Support\Fmt::dateTime($x, 'd MMMM y');
  $base = href('K-22');
  $kind = ['active' => 'green', 'suspended' => 'red', 'closed' => 'secondary'];
  $name = $u['penName'] ?? t($p.'noPen');
  $can = ! $u['self'] && ! $u['closed'];
@endphp
@extends('layouts.app', ['title' => $name, 'mainClass' => 's-wide', 'styles' => ['studio', 'admin'], 'scripts' => ['tags'], 'noindex' => true])
@section('content')
@include('panel.crumbs', ['items' => [[t('admin.toHome'), href('K-01')], [t($p.'title'), $base]]])
<h1 class="s-title">{{ $name }}</h1>
@if ($saved)<p class="s-warn" role="status">{{ t('admin.saved') }}</p>@endif
<x-form-error name="page"/>
@include('admin.handover', ['help' => t($p.'handoverHelp')])
<p class="s-text"><x-status-label :kind="$kind[$u['status']] ?? 'yellow'">{{ t($p.'status_'.$u['status']) }}</x-status-label>
  {{ t($p.'since', ['at' => $day($u['createdAt'])]) }} {{ $u['lastLoginAt'] ? t($p.'lastSeen', ['at' => $day($u['lastLoginAt'])]) : t($p.'neverSeen') }}
  @if ($u['phone']) {{ t($p.'phone', ['phone' => $u['phone']]) }}@endif</p>
@if ($u['suspension'])
  <p class="s-text">{{ $u['suspension']['endsAt'] ? t($p.'suspendedUntil', ['at' => $day($u['suspension']['endsAt'])]) : t($p.'suspendedOpen') }} {{ t($p.'suspendedReason', ['reason' => $u['suspension']['reason']]) }}</p>
@endif
@if ($u['closed'])<p class="s-text">{{ t($p.'closedNote') }}</p>@endif
@if ($u['self'])<p class="s-text">{{ t($p.'selfNote') }} <x-text-link :href="href('H-12')">{{ t('ui.settings') }}</x-text-link></p>@endif
@if ($can)
  <section class="s-section">
    <h2 class="s-heading">{{ t($p.'editTitle') }}</h2>
    <x-form :action="$base.'/kaydet'" name="edit" :submit="t($p.'save')">
      <input type="hidden" name="accountId" value="{{ $u['id'] }}">
      <x-field name="penName" :label="t($p.'penName').' *'" :value="$u['penName']" :help="t($p.'penHelp')" maxlength="60" autocomplete="off"/>
      <x-field name="email" type="email" :label="t($p.'email').($u['phone'] ? '' : ' *')" :value="$u['email']" :help="t($p.'emailHelp')" maxlength="191" autocomplete="off"/>
      <x-field name="birthDate" type="date" :label="t($p.'birthDate').' *'" :value="$u['birthDate']" :help="t($p.'birthHelp', ['age' => $u['age']])"/>
      <x-field name="reason" :label="t($p.'reason').' *'" :help="t($p.'reasonHelp')" maxlength="500"/>
    </x-form>
  </section>
@endif
<section class="s-section">
  <h2 class="s-heading">{{ t($p.'roles') }}</h2>
  @if ($u['roles'])
    <ul class="user-list">
      @foreach ($u['roles'] as $x)
        <li>
          <span class="s-text">{{ $x['name'] }}@if ($x['language']) · {{ $x['language'] }}@endif @if ($x['seasonYear']) · {{ $x['seasonYear'] }}@endif @if ($x['specialties']) · {{ implode(', ', $x['specialties']) }}@endif</span>
          <span class="s-small">{{ t('admin.roles.since', ['at' => $day($x['since'])]) }}</span>
          @if ($can)
            <x-form :action="$base.'/rol-uzmanlik'" :name="'spec-'.$x['id']" :submit="t($p.'specialtiesSave')" submit-as-link>
              <input type="hidden" name="accountId" value="{{ $u['id'] }}"><input type="hidden" name="roleId" value="{{ $x['id'] }}">
              @include('admin.specialties-field', ['tags' => $u['tags'], 'name' => 'spec['.$x['id'].']', 'id' => 'f-spec-'.$x['id'], 'value' => implode(', ', $x['specialties'])])
            </x-form>
            <x-confirm-action :action="$base.'/rol-kaldir'" :label="t('admin.roles.revoke')" :consequence="t('admin.roles.revokeConsequence', ['who' => $name])" :confirm="t('admin.roles.revokeConfirm')" :cancel="t('admin.cancel')">
              <input type="hidden" name="_form" value="page"><input type="hidden" name="accountId" value="{{ $u['id'] }}"><input type="hidden" name="roleId" value="{{ $x['id'] }}">
              <x-field name="reason" :id="'f-reason-'.$x['id']" :label="t($p.'reason').' *'" maxlength="500"/>
            </x-confirm-action>
          @endif
        </li>
      @endforeach
    </ul>
  @else
    <p class="s-small">{{ t($p.'noRoles') }}</p>
  @endif
  @if ($can && $u['status'] === 'active')
    <x-form :action="$base.'/rol-ver'" name="grant" :submit="t('admin.roles.grant')" submit-as-link>
      <input type="hidden" name="accountId" value="{{ $u['id'] }}">
      <x-field name="role" type="select" :label="t('admin.roles.role').' *'" :help="t($p.'superHelp')" :options="['' => t('admin.roles.rolePick')] + $u['roleNames']"/>
      <x-field name="languageCode" :label="t('admin.roles.language')" :help="t('admin.roles.languageHelp')" maxlength="8"/>
      @include('admin.specialties-field', ['tags' => $u['tags']])
      <x-check name="seasonScoped" :label="t('admin.roles.seasonScoped')"/>
      <x-check name="moveWorksOutOfContest" :label="t('admin.roles.moveWorks')"/>
    </x-form>
  @endif
</section>
@if ($can)
  @if ($u['penName'] && in_array($u['status'], ['active', 'suspended'], true))
    <section class="s-section">
      <h2 class="s-heading">{{ t($p.'passwordTitle') }}</h2>
      <p class="s-small">{{ $u['hasPassword'] ? t($p.'passwordIntro') : t($p.'passwordNone') }}</p>
      <x-post-link :action="$base.'/sifre-baglantisi'" :fields="['_form' => 'page', 'accountId' => $u['id']]">{{ t($p.'passwordLink') }}</x-post-link>
    </section>
  @endif
  <section class="s-section">
    <h2 class="s-heading">{{ t($p.'dangerTitle') }}</h2>
    @if ($u['super'])
      <p class="s-text">{{ t($p.'superNote') }}</p>
    @else
      @if ($u['suspension'])
        <x-confirm-action :action="$base.'/aski-kaldir'" :label="t($p.'unsuspend')" :consequence="t($p.'unsuspendConsequence', ['who' => $name])" :confirm="t($p.'unsuspendConfirm')" :cancel="t('admin.cancel')">
          <input type="hidden" name="_form" value="page"><input type="hidden" name="accountId" value="{{ $u['id'] }}">
          <x-field name="reason" id="f-reason-lift" :label="t($p.'reason').' *'" maxlength="500"/>
        </x-confirm-action>
      @elseif ($u['penName'] && in_array($u['status'], ['active', 'pending_guardian'], true))
        <x-confirm-action :action="$base.'/askiya-al'" :label="t($p.'suspend')" :consequence="t($p.'suspendConsequence', ['who' => $name])" :confirm="t($p.'suspendConfirm')" :cancel="t('admin.cancel')">
          <input type="hidden" name="_form" value="page"><input type="hidden" name="accountId" value="{{ $u['id'] }}">
          <x-field name="reason" id="f-reason-suspend" :label="t($p.'reason').' *'" :help="t($p.'suspendReasonHelp')" maxlength="500"/>
          <x-field name="days" type="number" :label="t($p.'days')" :help="t($p.'daysHelp')" min="1" max="3650"/>
        </x-confirm-action>
      @endif
      <x-confirm-action :action="$base.'/sil'" :label="t($p.'delete')" :consequence="t($p.'deleteConsequence', ['who' => $name])" :confirm="t($p.'deleteConfirm')" :cancel="t('admin.cancel')">
        <input type="hidden" name="_form" value="page"><input type="hidden" name="accountId" value="{{ $u['id'] }}">
        @if ($u['children'])<p class="s-text">{{ t($p.'deleteChildren', ['n' => $u['children']]) }}</p>@endif
        <x-field name="works" type="select" :label="t($p.'deleteWorks', ['n' => $u['works']]).' *'" :options="['remove' => t($p.'works_remove'), 'keep' => t($p.'works_keep')]"/>
        <x-field name="reason" id="f-reason-delete" :label="t($p.'reason').' *'" :help="t($p.'deleteReasonHelp')" maxlength="500"/>
        <x-field name="confirmText" :label="t($p.'deletePhrase', ['phrase' => $u['confirmPhrase']]).' *'" maxlength="191" autocomplete="off"/>
      </x-confirm-action>
    @endif
  </section>
@endif
@endsection
