{{-- S-15 Eseri geri çekme: sonuçlar açıkça yazılır; onay eser adını yazmak ve şifreyle yapılır. Yarışma bittiyse eser
     hemen kalkmaz, kaldırma talebi olarak veri sorumlusuna gider. Tehlikeli eylem: asıl düğme değil, bağlantı. --}}
@php($wid = ['workId' => $c['workId']])
@extends('layouts.app', ['title' => t('studio.retire.metaTitle'), 'mainClass' => 's-page', 'styles' => ['studio'], 'noindex' => true])
@section('content')
@include('studio.crumbs', ['items' => [[t('studio.retire.back'), href('S-03', $wid)]]])
<h1 class="s-title">{{ $c['title'] }}</h1>
@if ($c['alreadyGone'])
  <p class="s-warn">{{ t('studio.retire.alreadyGone') }}</p>
@else
  <section class="s-section">
    <h2 class="s-heading">{{ t($c['requestOnly'] ? 'studio.retire.requestTitle' : 'studio.retire.consequencesTitle') }}</h2>
    <ul class="s-list">
      @foreach ($c['requestOnly'] ? ['request_1', 'request_2', 'anthology'] : ['gone_reading', 'gone_contest', 'irreversible', 'votes', 'pending', 'anthology'] as $k)
        <li class="s-item"><span class="s-item-main">{{ t('studio.retire.c_'.$k) }}</span></li>
      @endforeach
    </ul>
    @if ($c['judging'])<p class="s-warn">{{ t('studio.retire.judging') }}</p>@endif
    @if ($c['awarded'])<p class="s-warn">{{ t('studio.retire.awarded') }}</p>@endif
  </section>
  <x-form :action="href('S-15', $wid)" name="retire" :submit="t($c['requestOnly'] ? 'studio.retire.submitRequest' : 'studio.retire.submit')" submit-as-link>
    <x-field type="textarea" name="reason" :label="t('studio.retire.reason')" maxlength="1000" rows="3"/>
    <x-field name="titleConfirm" :label="t('studio.retire.titleConfirm', ['title' => $c['title']]).' *'" autocomplete="off"/>
    <x-field type="password" name="password" :label="t('studio.retire.password').' *'" autocomplete="current-password"/>
    <x-slot:secondary><x-text-link :href="href('S-03', $wid)">{{ t('studio.retire.cancel') }}</x-text-link></x-slot:secondary>
  </x-form>
@endif
@endsection
