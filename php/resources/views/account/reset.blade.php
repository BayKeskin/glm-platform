{{-- H-11 Şifre sıfırlama: önce bağlantı istenir; bağlantıdan gelince yeni şifre. --}}
@extends('layouts.app', ['title' => t('account.reset.title'), 'mainClass' => 'r-page'])
@section('content')
<h1 class="r-title">{{ t('account.reset.title') }}</h1>
@if ($confirm)
  <x-form :action="href('H-11').'/yeni'" :submit="t('account.reset.save')">
    <x-field name="password" type="password" :label="t('account.reset.newPassword')" autocomplete="new-password" :help="t('account.reset.passwordHelp')" required />
    <x-field name="password2" type="password" :label="t('account.reset.newPassword2')" autocomplete="new-password" required />
  </x-form>
@else
  <p class="r-small">{{ t('account.reset.lede') }}</p>
  <x-form :action="href('H-11')" :submit="t('account.reset.send')">
    <x-field name="identifier" :label="t('account.reset.identifier')" autocomplete="username" required />
    <x-slot:secondary><x-text-link :href="href('H-10')">{{ t('account.reset.back') }}</x-text-link></x-slot:secondary>
  </x-form>
@endif
@endsection
