{{-- H-12 Hesap ayarları. Şifre ve adres değişikliği ekranın ayrı durumlarıdır (kendi tek düğmeleriyle). --}}
@extends('layouts.app', ['title' => t('account.settings.title'), 'mainClass' => 'r-page'])
@php
  use App\Support\Fmt;
  $lock = $acc['penNameLock'];
  $lockText = $lock ? ($lock['reason'] === 'season' ? t('account.settings.lockSeason')
    : t('account.settings.lockYearly', ['date' => Fmt::day($lock['until'], 'd MMMM y')])) : null;
  $zones = collect(\DateTimeZone::listIdentifiers())->mapWithKeys(fn ($z) => [$z => str_replace('_', ' ', $z)])->all();
@endphp
@section('content')
<x-kicker>{{ t('account.settings.kicker') }}</x-kicker>
<h1 class="r-title">{{ t('account.settings.title') }}</h1>
@if (in_array($saved, ['sifre', 'adres'], true))<p class="r-note">{{ t('account.settings.saved_'.($saved === 'sifre' ? 'password' : 'contact')) }}</p>@endif
<p class="r-small">
  <x-text-link :href="href('H-13')">{{ t('account.settings.notifications') }}</x-text-link> ·
  <x-text-link :href="href('H-14')">{{ t('account.settings.myData') }}</x-text-link> ·
  <x-text-link :href="href('H-17')">{{ t('account.settings.connections') }}</x-text-link>
</p>
<x-form :action="href('H-12')" :submit="t('account.settings.save')">
  <h2 class="r-small">{{ t('account.settings.appearance') }}</h2>
  @if ($lock)
    <input type="hidden" name="penName" value="{{ $acc['penName'] }}">
    <x-field name="penNameShown" :label="t('account.settings.penName')" :value="$acc['penName']" disabled :help="$lockText" />
  @else
    <x-field name="penName" :label="t('account.settings.penName')" :value="$acc['penName']" maxlength="24" required />
  @endif
  <x-suggestions :label="t('account.settings.suggestions')" for="penName" />
  @unless ($acc['isMinor'])
    <x-check name="showRealName" :label="t('account.settings.showName')" :checked="$acc['showRealName']" />
    <x-field name="realName" :label="t('account.settings.realName')" :value="$acc['realName']" maxlength="120" autocomplete="name" />
  @endunless
  <h2 class="r-small">{{ t('account.settings.contact') }}</h2>
  <dl class="r-small">
    <dt>{{ t('account.settings.email') }}</dt>
    <dd>{{ $acc['email'] ?? t('account.settings.none') }} · <x-text-link :href="href('H-12', [], ['degistir' => 'adres'])">{{ t('account.settings.change') }}</x-text-link></dd>
    <dt>{{ t('account.settings.phone') }}</dt>
    <dd>{{ $acc['phone'] ?? t('account.settings.none') }}</dd>
    <dt>{{ t('account.settings.password') }}</dt>
    <dd>{{ $acc['passwordChangedAt'] ? t('account.settings.passwordChanged', ['date' => Fmt::relative($acc['passwordChangedAt'])]) : t('account.settings.passwordNever') }}
      · <x-text-link :href="href('H-12', [], ['degistir' => 'sifre'])">{{ t('account.settings.change') }}</x-text-link></dd>
    <dt>{{ t('account.settings.birth') }}</dt>
    <dd>{{ t('account.settings.birthReadonly', ['date' => Fmt::day($acc['birthDate'], 'd MMMM y')]) }}</dd>
  </dl>
  <h2 class="r-small">{{ t('account.settings.region') }}</h2>
  <x-field name="uiLanguage" type="select" :label="t('account.settings.uiLanguage')" :value="$acc['uiLanguage']"
    :options="collect($data['languages'])->pluck('name', 'code')->all()" />
  <x-field name="regionCode" type="select" :label="t('account.settings.country')" :value="$acc['regionCode']"
    :options="collect($data['regions'])->filter(fn ($r) => $r['isOpen'] || $r['code'] === $acc['regionCode'])->pluck('name', 'code')->all()" />
  <x-field name="timezone" type="select" :label="t('account.settings.timezone')" :value="$acc['timezone']" :options="$zones" />
  @include('account.partials.profile-fields', ['langLegend' => t('account.settings.contentLanguages'), 'genreLegend' => t('account.settings.interests')])
  @if ($acc['crafts'])
    <h2 class="r-small">{{ t('account.settings.ranks') }}</h2>
    <p class="r-body">{{ collect($acc['crafts'])->map(fn ($c) => $c['name'].': '.$c['rank'])->join(' · ') }}</p>
  @endif
  <h2 class="r-small">{{ t('account.settings.linked') }}</h2>
  <p class="r-body">{{ $acc['linked'] ? collect($acc['linked'])->map(fn ($l) => t('account.settings.linked_'.$l['relation'], ['label' => $l['label']]))->join(' · ') : t('account.settings.noLinked') }}</p>
</x-form>
<x-rule />
<h2 class="r-small">{{ t('account.settings.devices') }}</h2>
<table class="f-table">
  <thead><tr>
    <th scope="col">{{ t('account.settings.device') }}</th>
    <th scope="col">{{ t('account.settings.lastSeen') }}</th>
    <th scope="col"><span class="sr-only">{{ t('account.settings.actions') }}</span></th>
  </tr></thead>
  <tbody>
    @foreach ($acc['sessions'] as $x)
      <tr>
        <td>{{ $x['current'] ? t('account.settings.thisBrowser', ['label' => $x['label']]) : $x['label'] }}</td>
        <td>{{ Fmt::relative($x['lastSeenAt']) }}</td>
        <td>
          @unless ($x['current'])
            <form method="post" action="{{ href('H-12') }}/oturum">@csrf<input type="hidden" name="id" value="{{ $x['id'] }}"><x-text-link submit>{{ t('account.settings.revoke') }}</x-text-link></form>
          @endunless
        </td>
      </tr>
    @endforeach
  </tbody>
</table>
@endsection
