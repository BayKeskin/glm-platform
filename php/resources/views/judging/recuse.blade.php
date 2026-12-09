{{-- J-04 Çekilme. Puan verilmediyse eser hemen başka hakeme geçer; verildiyse koordinatör onayı beklenir. Neden yalnızca
     koordinatöre gider. --}}
@php
  $p = 'judging.recuse.';
  $code = $w['blindCode'];
  $back = href('J-03', ['blindCode' => $code]);
  $base = href('J-04', ['blindCode' => $code]);
@endphp
@extends('layouts.app', ['title' => t($p.'metaTitle'), 'styles' => ['studio', 'judging'], 'noindex' => true])
@section('content')
@include('panel.crumbs', ['items' => [[t($p.'toWork', ['code' => $code]), $back]]])
<h1 class="s-title">{{ t($p.'title', ['code' => $code]) }}</h1>
<p class="s-lede">{{ $w['state'] === 'submitted' ? t($p.'ledeSubmitted') : t($p.'lede') }}</p>
<x-form :action="$base" name="recuse" :submit="t($p.'submit')">
  <x-field name="reason" type="select" :label="t($p.'reason').' *'" :options="collect(\App\Modules\Judging\JudgeService::RECUSAL_REASONS)->mapWithKeys(fn ($r) => [$r => t($p.'reason_'.$r)])->all()"/>
  <x-field name="note" type="textarea" :label="t($p.'note')" :help="t($p.'noteHelp')" rows="3" maxlength="1000"/>
  <x-slot:secondary><x-text-link :href="$back">{{ t($p.'cancel') }}</x-text-link></x-slot:secondary>
</x-form>
@endsection
