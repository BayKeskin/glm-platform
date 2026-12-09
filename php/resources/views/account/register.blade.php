{{-- H-02 Kayıt: temel bilgiler. --}}
@extends('layouts.app', ['title' => t('account.register.title'), 'mainClass' => 'r-page'])
@php
  $months = [];
  for ($i = 1; $i <= 12; $i++) { $months[$i] = \App\Support\Fmt::day(sprintf('2000-%02d-15', $i), 'MMMM'); }
@endphp
@section('content')
<x-kicker>{{ t('account.register.kicker') }}</x-kicker>
<h1 class="r-title">{{ t('account.register.title') }}</h1>
<p class="r-small">{{ t('account.register.why') }}</p>
<x-form :action="href('H-02')" :submit="t('account.register.next')">
  <x-field name="day" :label="t('account.register.day')" inputmode="numeric" maxlength="2" autocomplete="bday-day" required />
  <x-field name="month" type="select" :label="t('account.register.month')" :options="$months" />
  <x-field name="year" :label="t('account.register.year')" inputmode="numeric" maxlength="4" autocomplete="bday-year" required />
  @if (count($channels) > 1)
    <x-group name="channel" :legend="t('account.register.channel')">
      @foreach ($channels as $i => $c)
        <x-check type="radio" name="channel" :value="$c" :label="t('account.register.channel_'.$c)" :checked="$i === 0" />
      @endforeach
    </x-group>
  @endif
  <x-field name="address" :label="count($channels) > 1 ? t('account.register.addressBoth') : t('account.register.email')" autocomplete="email" required />
  <x-field name="password" type="password" :label="t('account.register.password')" autocomplete="new-password" :help="t('account.register.passwordHelp')" required />
  <x-slot:secondary><x-text-link :href="href('H-10')">{{ t('account.register.haveAccount') }}</x-text-link></x-slot:secondary>
</x-form>
<p class="r-small">{{ t('account.register.sameMessage') }}</p>
@endsection
