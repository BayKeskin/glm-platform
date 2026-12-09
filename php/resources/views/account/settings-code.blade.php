{{-- H-12 durum: yeni adrese giden kodu girme. --}}
@extends('layouts.app', ['title' => t('account.settings.verifyTitle'), 'mainClass' => 'r-page'])
@section('content')
<x-kicker>{{ t('account.settings.kicker') }}</x-kicker>
<h1 class="r-title">{{ t('account.settings.verifyTitle') }}</h1>
<x-form :action="href('H-12').'/adres/kod'" :submit="t('account.settings.verify')">
  <x-field name="code" :label="t('account.settings.code')" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required />
  <x-slot:secondary><x-text-link :href="href('H-12')">{{ t('account.settings.cancel') }}</x-text-link></x-slot:secondary>
</x-form>
@endsection
