{{-- O-17 Atölyeler (D8). Yaklaşan atölyeler ve geçmiş kayıtlar. Katılım bağlantısı ve kayıt yalnızca kayıtlıya
     görünür; dolu atölyede bekleme listesine girilir. --}}
@php
  $when = fn ($d) => \App\Support\Fmt::dateTime($d->setTimezone(new DateTimeZone('Europe/Istanbul')), 'd MMMM EEEE HH:mm');
@endphp
@extends('layouts.app', ['title' => t('faz2.workshops.title'), 'styles' => ['admin']])
@section('content')
<x-kicker>{{ t('faz2.workshops.kicker') }}</x-kicker>
<h1 class="r-title">{{ t('faz2.workshops.title') }}</h1>
<x-form-error/>
@unless ($d['signedIn'])<p class="r-lede">{{ t('faz2.workshops.guest') }} <x-text-link :href="href('H-10')">{{ t('faz2.workshops.signIn') }}</x-text-link></p>@endunless
@if ($d['child'])<p class="r-small">{{ t('faz2.workshops.childNote') }}</p>@endif
@foreach (['upcoming' => false, 'past' => true] as $key => $past)
  @if ($past)<x-rule/>@endif
  <section class="r-section">
    <h2 class="r-section-title">{{ t('faz2.workshops.'.$key) }}</h2>
    @if (! $d[$key])
      <p class="r-small">{{ t('faz2.workshops.'.($past ? 'noPast' : 'noUpcoming')) }}</p>
    @else
      <ul class="r-plain">
        @foreach ($d[$key] as $w)
          <li class="r-card">
            <span class="r-card-title">{{ $w['title'] }}
              @if ($w['status'] === 'cancelled') <x-status-label kind="red">{{ t('faz2.workshops.cancelled') }}</x-status-label>@endif
              @if ($w['mine'] === 'registered') <x-status-label kind="green">{{ t('faz2.workshops.registered') }}</x-status-label>@endif
              @if ($w['mine'] === 'waitlisted') <x-status-label kind="yellow">{{ t('faz2.workshops.waitlisted') }}</x-status-label>@endif
            </span>
            <span class="r-small">{{ t('faz2.workshops.line', ['host' => $w['host'], 'when' => $when($w['startsAt']), 'minutes' => $w['durationMinutes']]) }}@if ($w['genre']) · {{ t('genreNoun.'.$w['genre']) }}@endif @if ($w['minAge']) · {{ t('faz2.workshops.age', ['min' => $w['minAge'], 'max' => $w['maxAge'] ?? 0]) }}@endif @if ($w['capacity']) · {{ t('faz2.workshops.seats', ['registered' => $w['registered'], 'capacity' => $w['capacity']]) }}@endif</span>
            @if ($w['description'])<span class="r-small">{{ $w['description'] }}</span>@endif
            @if (! $past && $w['mine'] === 'registered' && $w['joinUrl'])<span class="r-inline"><x-text-link :href="$w['joinUrl']" rel="noopener noreferrer">{{ t('faz2.workshops.join') }}</x-text-link></span>@endif
            @if ($past && $w['recordingUrl'])<span class="r-inline"><x-text-link :href="$w['recordingUrl']" rel="noopener noreferrer">{{ t('faz2.workshops.recording') }}</x-text-link></span>@endif
            @if ($w['mine'] === 'registered')<span class="r-inline"><x-text-link :href="href('O-17').'/'.$w['id'].'/taslaklar'">{{ t('faz2.drafts.link') }}</x-text-link></span>@endif
            @if (! $past && $w['status'] === 'scheduled' && $d['signedIn'])
              <span class="r-inline">
                @if ($w['mine'])
                  <x-post-link :action="href('O-17').'/iptal'" :fields="['id' => $w['id']]">{{ t('faz2.workshops.unregister') }}</x-post-link>
                @else
                  <x-post-link :action="href('O-17').'/kayit'" :fields="['id' => $w['id']]">{{ $w['capacity'] && $w['registered'] >= $w['capacity'] ? t('faz2.workshops.waitlist') : t('faz2.workshops.register') }}</x-post-link>
                @endif
              </span>
            @endif
          </li>
        @endforeach
      </ul>
    @endif
  </section>
@endforeach
@endsection
