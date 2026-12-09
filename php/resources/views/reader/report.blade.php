{{-- O-09 Şikâyet formu. ?tur=part|comment|work|profile&id=<kimlik>. Giriş gerekir. --}}
@php
  use App\Support\Fmt;
  use App\Modules\Review\ReportService;
  $reasons = collect(ReportService::REASONS)->mapWithKeys(fn ($r) => [$r => t('report.reason_'.$r)])->all();
@endphp
@extends('layouts.app', ['title' => t('report.title'), 'mainClass' => 'r-page', 'noindex' => true])
@section('content')
<x-kicker>{{ t('report.kicker') }}</x-kicker>
<h1 class="r-cover">{{ t('report.title') }}</h1>
<blockquote class="r-quote"><p class="r-body"><strong>{{ $ctx['title'] }}</strong>@if ($ctx['excerpt']): “{{ $ctx['excerpt'] }}”@endif</p></blockquote>
@if ($ctx['previous'])
  <p class="r-body">{{ t('report.previous', ['status' => t('report.status_'.$ctx['previous']['status']), 'date' => Fmt::day($ctx['previous']['createdAt'], 'd MMMM')]) }}</p>
  <div><x-text-link :href="$ctx['returnHref']">{{ t('report.back') }}</x-text-link></div>
@else
  <p class="r-small">{{ t('report.intro') }}</p>
  <x-form :action="href('O-09')" :submit="t('report.send')">
    <input type="hidden" name="subjectType" value="{{ $type }}">
    <input type="hidden" name="subjectId" value="{{ $id }}">
    <x-field name="reason" type="select" :label="t('report.reason').' *'" :options="$reasons" required />
    <x-field name="source" :label="t('report.source')" :help="t('report.sourceHelp')" maxlength="500" />
    <x-field name="detail" type="textarea" :label="t('report.detail')" maxlength="2000" rows="4" />
    <x-slot:secondary><x-text-link :href="$ctx['returnHref']">{{ t('report.cancel') }}</x-text-link></x-slot:secondary>
  </x-form>
  <p class="r-small"><x-text-link :href="href('O-01')">{{ t('report.home') }}</x-text-link></p>
@endif
@endsection
