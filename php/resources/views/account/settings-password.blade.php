{{-- H-12 durum: şifre değiştirme. --}}
@extends('layouts.app', ['title' => t('account.settings.changePassword'), 'mainClass' => 'r-page'])
@section('content')
<x-kicker>{{ t('account.settings.kicker') }}</x-kicker>
<h1 class="r-title">{{ t('account.settings.changePassword') }}</h1>
<x-form :action="href('H-12').'/sifre'" :submit="t('account.settings.savePassword')">
  <x-field name="current" type="password" :label="t('account.settings.currentPassword')" autocomplete="current-password" required />
  <x-field name="next" type="password" :label="t('account.settings.newPassword')" autocomplete="new-password" :help="t('account.settings.passwordHelp')" required />
  <x-field name="next2" type="password" :label="t('account.settings.newPassword2')" autocomplete="new-password" required />
  <x-slot:secondary><x-text-link :href="href('H-12')">{{ t('account.settings.cancel') }}</x-text-link></x-slot:secondary>
</x-form>
@endsection
