{{-- H-17 Bağlı uygulamalar: Tefrika hesabıyla girilen uygulamalar. Bağlantıyı kaldırınca uygulamanın jetonları düşer;
     Tefrika hesabı etkilenmez. --}}
@php
  $p = 'identity.connections.';
  $date = fn ($d) => \App\Support\Fmt::dateTime($d, 'd MMMM y');
@endphp
@extends('layouts.app', ['title' => t($p.'metaTitle'), 'styles' => ['studio', 'admin'], 'noindex' => true])
@section('content')
@include('studio.crumbs', ['items' => [[t($p.'toSettings'), href('H-12')]]])
<h1 class="s-title">{{ t($p.'title') }}</h1>
<p class="s-lede">{{ t($p.'lede') }}</p>
<x-form-error name="page"/>
@if (! $rows)
  <p class="s-text">{{ t($p.'none') }}</p>
@else
  <ul class="ad-plain">
    @foreach ($rows as $c)
      <li class="ad-item">
        <span class="s-text"><strong>{{ $c['name'] }}</strong></span>
        <span class="s-small">{{ t($p.'colScopes') }}: {{ implode(', ', array_map(fn ($s) => t('identity.scope.'.$s), $c['scopes'])) }}</span>
        <span class="s-small">{{ t($p.'colAt') }}: {{ $date($c['grantedAt']) }}</span>
        <x-confirm-action :action="href('H-17').'/kaldir'" :label="t($p.'revoke')" :consequence="t($p.'revokeConsequence', ['app' => $c['name']])" :confirm="t($p.'revokeConfirm')" :cancel="t($p.'cancel')">
          <input type="hidden" name="clientId" value="{{ $c['clientId'] }}">
        </x-confirm-action>
      </li>
    @endforeach
  </ul>
@endif
@endsection
