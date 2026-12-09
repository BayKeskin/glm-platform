{{-- Y-14 Eleştiri denetimi. Editör ya da koordinatör yayımlar ya da gerekçeyle düzeltme ister; kendi yazısı kuyrukta görünmez. --}}
@php
  $p = 'faz3.critiqueQueue.';
  $date = fn ($d) => $d ? \App\Support\Fmt::dateTime($d, 'd MMMM y HH:mm') : '';
@endphp
@extends('layouts.app', ['title' => t($p.'metaTitle'), 'mainClass' => 's-wide', 'styles' => ['studio', 'review', 'admin'], 'noindex' => true])
@section('content')
@include('panel.crumbs', ['items' => [[t($p.'back'), href('Y-01')]]])
<h1 class="s-title">{{ t($p.'title') }}</h1>
<x-form-error name="page"/>
@if (! $d['items'])<p class="s-text">{{ t($p.'empty') }}</p>@endif
@foreach ($d['items'] as $c)
  <article class="s-section">
    <h2 class="s-heading">{{ $c['title'] }} · {{ $c['workTitle'] }}</h2>
    <p class="s-small">{{ t($p.'by', ['critic' => $c['critic'], 'at' => $date($c['submittedAt'])]) }}</p>
    @foreach (preg_split('/\n{2,}/', $c['body']) as $para)<p class="s-text">{{ $para }}</p>@endforeach
    <x-form :action="href('Y-14')" :name="'decide-'.$c['id']" :submit="t($p.'save')" submit-as-link>
      <input type="hidden" name="id" value="{{ $c['id'] }}">
      <x-group name="decision" :legend="t($p.'decision')">
        <x-check type="radio" name="decision" value="publish" :label="t($p.'publish')"/>
        <x-check type="radio" name="decision" value="reject" :label="t($p.'reject')"/>
      </x-group>
      <x-field name="note" type="textarea" :label="t($p.'note')" :help="t($p.'noteHelp')" maxlength="2000" rows="3"/>
    </x-form>
  </article>
@endforeach
@endsection
