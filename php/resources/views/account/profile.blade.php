{{-- H-08 Profil kurulumu. 18 yaş altında gerçek ad alanı hiç gösterilmez. --}}
@extends('layouts.app', ['title' => t('account.profile.title'), 'mainClass' => 'r-page'])
@section('content')
<x-kicker>{{ t($acc['isMinor'] ? 'account.profile.kickerTeen' : 'account.profile.kicker') }}</x-kicker>
<h1 class="r-title">{{ t('account.profile.title') }}</h1>
<p class="r-small">{{ t($acc['isMinor'] ? 'account.profile.publicMinor' : 'account.profile.public') }}</p>
<x-form :action="href('H-08')" :submit="t('account.profile.next')">
  <x-field name="penName" :label="t('account.profile.penName')" :value="$acc['penName']" :help="t('account.profile.penNameHelp')" maxlength="24" autocomplete="nickname" required />
  <x-suggestions :label="t('account.profile.suggestions')" for="penName" />
  @include('account.partials.profile-fields', ['langLegend' => t('account.profile.languages'), 'genreLegend' => t('account.profile.interests')])
  @unless ($acc['isMinor'])
    <x-check name="showRealName" :label="t('account.profile.showName')" :checked="$acc['showRealName']" />
    <x-field name="realName" :label="t('account.profile.realName')" :help="t('account.profile.realNameHelp')" :value="$acc['realName']" maxlength="120" autocomplete="name" />
  @endunless
</x-form>
@endsection
