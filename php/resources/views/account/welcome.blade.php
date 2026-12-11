{{-- H-01 Karşılama ve dil seçimi. --}}
@extends('layouts.app', ['title' => t('account.welcome.title'), 'mainClass' => 'r-page'])
@section('content')
<x-kicker>{{ t('account.welcome.kicker', ['year' => \App\Support\Clock::now()->format('Y')]) }}</x-kicker>
<h1 class="r-cover">{{ t('account.welcome.title') }}</h1>
<p class="r-lede">{{ $data['themeTitle'] ? t('account.welcome.ledeTheme', ['theme' => $data['themeTitle']]) : t('account.welcome.lede') }}</p>
<x-rule />
<x-form :action="href('H-01')" name="welcome" :submit="t('account.welcome.create')">
  <x-field name="language" type="select" :label="t('account.welcome.language')" :help="t('account.welcome.languageHelp')" :value="$lang"
    :options="collect($data['languages'])->pluck('name', 'code')->all()" />
  <x-field name="country" type="select" :label="t('account.welcome.country')" :help="t('account.welcome.countryHelp')" :value="$country"
    :options="collect($data['regions'])->pluck('name', 'code')->all()" />
  <x-slot:secondary>
    <x-text-link :href="href('H-10')">{{ t('account.welcome.login') }}</x-text-link>
    <x-text-link :href="href('O-01')">{{ t('account.welcome.browse') }}</x-text-link>
  </x-slot:secondary>
</x-form>
<section class="r-section">
  <h2 class="r-small">{{ t('account.welcome.closedTitle') }}</h2>
  <p class="r-small">{{ $openNames !== '' ? t('account.welcome.closedBody', ['open' => $openNames]) : t('account.welcome.closedBodyNone') }}</p>
  <x-form :action="href('H-01').'/bekleme-listesi'" name="waitlist">
    <x-field name="email" type="email" :label="t('account.welcome.email')" autocomplete="email" />
    <x-slot:secondary><x-text-link submit>{{ t('account.welcome.notify') }}</x-text-link></x-slot:secondary>
  </x-form>
</section>
@endsection
