{{-- H-12 durum: iletişim adresini değiştirme (yeni adrese kod gider). --}}
@extends('layouts.app', ['title' => t('account.settings.changeContact'), 'mainClass' => 'r-page'])
@section('content')
<x-kicker>{{ t('account.settings.kicker') }}</x-kicker>
<h1 class="r-title">{{ t('account.settings.changeContact') }}</h1>
<p class="r-small">{{ t('account.settings.changeContactHelp') }}</p>
<x-form :action="href('H-12').'/adres'" :submit="t('account.settings.sendCode')">
  <x-group name="channel" :legend="t('account.settings.channel')">
    <x-check type="radio" name="channel" value="email" :label="t('account.settings.email')" :checked="true" />
    <x-check type="radio" name="channel" value="phone" :label="t('account.settings.phone')" />
  </x-group>
  <x-field name="address" :label="t('account.settings.newAddress')" autocomplete="email" required />
  <x-field name="password" type="password" :label="t('account.settings.currentPassword')" autocomplete="current-password" required />
  <x-slot:secondary><x-text-link :href="href('H-12')">{{ t('account.settings.cancel') }}</x-text-link></x-slot:secondary>
</x-form>
@endsection
