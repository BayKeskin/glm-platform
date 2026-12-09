{{-- H-13 Bildirim ayarları: her tür için kanal, sessiz saatler, günlük üst sınır. --}}
@extends('layouts.app', ['title' => t('account.notifications.title'), 'mainClass' => 'r-wide'])
@php($channels = ['inApp' => t('account.notifications.inApp'), 'push' => t('account.notifications.push'), 'email' => t('account.notifications.email')])
@section('content')
<x-kicker>{{ t('account.notifications.kicker') }} · <x-text-link :href="href('H-12')">{{ t('account.notifications.settings') }}</x-text-link></x-kicker>
<h1 class="r-title">{{ t('account.notifications.title') }}</h1>
<p class="r-small">{{ t('account.notifications.lede') }}</p>
<x-form :action="href('H-13')" :submit="t('account.notifications.save')">
  <table class="f-table">
    <thead><tr>
      <th scope="col">{{ t('account.notifications.kind') }}</th>
      @foreach ($channels as $label)<th scope="col">{{ $label }}</th>@endforeach
    </tr></thead>
    <tbody>
      @foreach ($cur['kinds'] as $k)
        <tr>
          <th scope="row">{{ t('account.notifications.kind_'.$k['kind']) }}</th>
          @foreach ($channels as $c => $label)
            @php($lockedCell = $k['locked'] && $c === 'inApp')
            <td>
              <x-check :name="'k['.$k['kind'].']['.$c.']'" :label="t('account.notifications.kind_'.$k['kind']).': '.$label" hide-label :checked="$k[$c]" :disabled="$lockedCell" />
              @if ($lockedCell)<span class="r-small">{{ t('account.notifications.locked') }}</span>@endif
            </td>
          @endforeach
        </tr>
      @endforeach
    </tbody>
  </table>
  <h2 class="r-small">{{ t('account.notifications.quiet') }}</h2>
  <div class="f-row">
    @if ($cur['quietLockedByGuardian'])
      <p class="r-small">{{ t('account.notifications.childNote') }}</p>
    @else
      <x-field name="quietFrom" type="time" :label="t('account.notifications.from')" :value="$cur['quietFrom']" />
      <x-field name="quietTo" type="time" :label="t('account.notifications.to')" :value="$cur['quietTo']" />
    @endif
    <x-field name="limit" type="number" min="0" max="50" :label="t('account.notifications.limit')" :value="$cur['dailyPushLimit']" />
  </div>
  @unless ($cur['quietLockedByGuardian'])<p class="r-small">{{ t('account.notifications.childNote') }}</p>@endunless
</x-form>
@endsection
