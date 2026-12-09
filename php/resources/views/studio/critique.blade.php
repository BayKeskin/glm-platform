{{-- S-18 Eleştirmen masası (G4). Sonucu açıklanmış, tamamlanmış eser hakkında yazı; editör denetiminden geçer ve rumuzla
     imzalı yayımlanır. Taslak ya da düzeltme bekleyen yazı düzenlenir; denetime giden ve yayımlanan değişmez. --}}
@php
  $p = 'faz3.critique.';
  $kind = fn ($s) => match ($s) { 'published' => 'green', 'rejected' => 'yellow', 'removed' => 'red', default => 'secondary' };
@endphp
@extends('layouts.app', ['title' => t($p.'metaTitle'), 'styles' => ['studio', 'admin'], 'noindex' => true])
@section('content')
@include('studio.crumbs', ['items' => [[t($p.'toStudio'), href('S-01')]]])
<h1 class="s-title">{{ t($p.'title') }}</h1>
<p class="s-lede">{{ t($p.'lede') }}</p>
<x-form-error name="page"/>
<section class="s-section">
  <h2 class="s-heading">{{ t($p.'new') }}</h2>
  @if (! $d['eligible'])
    <p class="s-text">{{ t($p.'noEligible') }}</p>
  @else
    <x-form :action="href('S-18')" name="create" :submit="t($p.'create')">
      <x-field name="workId" type="select" :label="t($p.'work')" :options="collect($d['eligible'])->mapWithKeys(fn ($w) => [$w['workId'] => $w['title'].' ('.$w['penName'].')'])->all()"/>
      <x-field name="title" :label="t($p.'titleField')" required maxlength="200"/>
      <x-field name="body" type="textarea" :label="t($p.'body')" :help="t($p.'bodyHelp')" required minlength="100" maxlength="20000" rows="12"/>
    </x-form>
  @endif
</section>
<section class="s-section">
  <h2 class="s-heading">{{ t($p.'mine') }}</h2>
  @if (! $d['mine'])<p class="s-text">{{ t($p.'none') }}</p>@endif
  <ul class="ad-plain">
    @foreach ($d['mine'] as $c)
      <li class="ad-item">
        <span class="s-text"><strong>{{ $c['title'] }}</strong> · {{ $c['workTitle'] }}
          <x-status-label :kind="$kind($c['status'])">{{ t($p.'status_'.$c['status']) }}</x-status-label></span>
        @if ($c['reviewNote'])<span class="s-small">{{ t($p.'note', ['note' => $c['reviewNote']]) }}</span>@endif
        @if ($c['replyBody'])<span class="s-small">{{ t($p.'reply', ['text' => $c['replyBody']]) }}</span>@endif
        @if (in_array($c['status'], ['draft', 'rejected'], true))
          <x-form :action="href('S-18').'/duzenle'" :name="'edit-'.$c['id']" :submit="t($p.'save')" submit-as-link>
            <input type="hidden" name="id" value="{{ $c['id'] }}">
            <x-field name="title" :label="t($p.'titleField')" :value="$c['title']" required maxlength="200"/>
            <x-field name="body" type="textarea" :label="t($p.'body')" :value="$c['body']" required minlength="100" maxlength="20000" rows="12"/>
          </x-form>
          @if ($c['status'] === 'draft')<x-post-link :action="href('S-18').'/gonder'" :fields="['id' => $c['id']]">{{ t($p.'submit') }}</x-post-link>@endif
        @endif
      </li>
    @endforeach
  </ul>
</section>
@endsection
