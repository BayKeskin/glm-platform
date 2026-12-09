{{-- Çocuk mola ekranı: suçlama ve sayaç yok; ne kadar okunduğu ve yarın ne olacağı cümleyle söylenir. --}}
@extends('layouts.app', ['title' => t('guardian.break.metaTitle'), 'mainClass' => 'r-page'])
@section('content')
<x-kicker>{{ t('guardian.break.kicker') }}</x-kicker>
<h1 class="r-title">{{ t('guardian.break.title') }}</h1>
<p class="r-body">{{ t('guardian.break.body', ['minutes' => $br['limitMinutes'] ?? $br['usedMinutes']]) }}</p>
<p class="r-body">{{ t('guardian.break.tomorrow') }}</p>
<div class="r-actions"><x-primary-button :href="href('O-01')">{{ t('guardian.break.home') }}</x-primary-button></div>
@endsection
