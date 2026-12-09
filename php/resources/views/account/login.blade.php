{{-- H-10 Giriş. Yeni cihazda ve görevli hesaplarda ikinci adım: kayıtlı adrese gelen kod. --}}
@extends('layouts.app', ['title' => t('account.login.title'), 'mainClass' => 'r-page'])
@section('content')
<h1 class="r-cover">{{ t('account.login.title') }}</h1>
@if ($renewed)<p class="r-note">{{ t('account.login.passwordRenewed') }}</p>@endif
@if ($codeStep)
  <p class="r-body">{{ t('account.login.reason_'.$reason) }}</p>
  @include('account.partials.code', ['submit' => t('account.login.confirm'), 'back' => href('H-10'), 'backLabel' => t('account.login.back'), 'resend' => t('account.login.resend')])
@else
  <x-form :action="href('H-10')" :submit="t('account.login.submit')">
    <x-field name="identifier" :label="t('account.login.identifier')" autocomplete="username" required />
    <x-field name="password" type="password" :label="t('account.login.password')" autocomplete="current-password" required />
    <x-slot:secondary>
      <x-text-link :href="href('H-11')">{{ t('account.login.forgot') }}</x-text-link>
      <x-text-link :href="href('H-01')">{{ t('account.login.create') }}</x-text-link>
    </x-slot:secondary>
  </x-form>
  <x-rule />
  <p class="r-small">{{ t('account.login.newDevice') }}</p>
@endif
@endsection
