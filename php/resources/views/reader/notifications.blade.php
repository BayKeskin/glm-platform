{{-- O-13 Bildirimler. Bir bildirime dokunmak onu okundu sayar ve ilgili ekrana götürür. Sayı cümle içinde. --}}
@php
  use App\Support\Fmt;
  use App\Support\Msg;
  $text = fn ($kind, $params) => Msg::has('notifications.kind_'.$kind) ? t('notifications.kind_'.$kind, $params) : t('notifications.kind_other');
@endphp
@extends('layouts.app', ['title' => t('notifications.title'), 'mainClass' => 'r-page', 'styles' => ['engagement'], 'noindex' => true])
@section('content')
<x-kicker>{{ t('notifications.kicker') }}</x-kicker>
<h1 class="r-title">{{ t('notifications.title') }}</h1>
<p class="r-small">{{ $n['unread'] > 0 ? t('notifications.unread', ['count' => $n['unread']]) : t('notifications.allRead') }}</p>
<div class="r-actions">
  @if ($n['unread'] > 0)
    <form method="post" action="{{ href('O-13') }}/okundu">@csrf<x-text-link submit>{{ t('notifications.readAll') }}</x-text-link></form>
  @endif
  <x-text-link :href="href('H-13')">{{ t('notifications.settings') }}</x-text-link>
</div>
@if (! $n['items'])
  <p class="r-body">{{ t('notifications.empty') }}</p>
@else
  <ul class="r-plain">
    @foreach ($n['items'] as $i)
      <li class="r-row">
        <a href="{{ href('O-13') }}/{{ $i['id'] }}" class="r-row-link">
          <span class="{{ $i['read'] ? 'e-text' : 'r-row-title' }}">{{ $text($i['kind'], $i['params']) }}</span>
          <span class="r-small">{{ Fmt::relative($i['createdAt']) }}@unless ($i['read']) · @endunless</span>
          @unless ($i['read'])<x-status-label kind="accent">{{ t('notifications.unreadMark') }}</x-status-label>@endunless
        </a>
      </li>
    @endforeach
  </ul>
@endif
@endsection
