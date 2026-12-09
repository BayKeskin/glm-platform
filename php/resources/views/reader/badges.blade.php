{{-- O-14 Rozetlerim (D7). Okuma günü toplam sayılır; seri, sayaç ve "kaçırma" dili yok. Rozet yalnızca bundan sonraki
     oyların ağırlığını değiştirir. --}}
@extends('layouts.app', ['title' => t('faz2.badges.title'), 'noindex' => true])
@section('content')
<x-kicker>{{ $d['seasonYear'] ? t('faz2.badges.kicker', ['year' => $d['seasonYear']]) : t('faz2.badges.kickerNone') }}</x-kicker>
<h1 class="r-title">{{ t('faz2.badges.title') }}</h1>
<p class="r-lede">{{ t('faz2.badges.days', ['days' => $d['daysRead'], 'minutes' => $d['dayMinutes']]) }}@if ($d['next'] && ! $d['child']) {{ t('faz2.badges.next', ['name' => $d['next']['name'], 'days' => $d['next']['daysLeft']]) }}@endif</p>
<ul class="r-plain">
  @foreach ($d['badges'] as $b)
    <li class="r-card">
      <span class="r-card-title">{{ $b['name'] }}
        @if ($b['earnedAt'])<x-status-label kind="green">{{ t('faz2.badges.earned') }}</x-status-label>@else<x-status-label kind="secondary">{{ t('faz2.badges.notYet') }}</x-status-label>@endif
      </span>
      <span class="r-small">{{ t('faz2.badges.rule', ['days' => $b['requiredDays'], 'weight' => \App\Support\Fmt::number($b['voteWeight'], 2)]) }}@if ($b['earnedAt']) {{ t('faz2.badges.earnedOn', ['date' => \App\Support\Fmt::dateTime($b['earnedAt'], 'd MMMM')]) }}@endif</span>
    </li>
  @endforeach
</ul>
<x-rule/>
<p class="r-small">{{ $d['weightSuspended'] ? t('faz2.badges.suspended') : t('faz2.badges.weight', ['weight' => \App\Support\Fmt::number($d['voteWeight'], 2)]) }}</p>
<p class="r-small">{{ t('faz2.badges.note') }}</p>
@endsection
