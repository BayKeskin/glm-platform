{{-- H-04 Yaş engeli. Doğum tarihi saklanmaz; aynı cihazdan kısa süre içinde yeniden denemede kayıt doğrudan buraya gelir
     (qlm_age_block çerezi). Ekranın asıl eylemi okumaya devam etmektir. --}}
@extends('layouts.app', ['title' => t('guardian.age.title'), 'mainClass' => 'r-page'])
@section('content')
<x-kicker>{{ t('guardian.age.kicker') }}</x-kicker>
<h1 class="r-title">{{ t('guardian.age.title') }}</h1>
<p class="r-body">{{ t('guardian.age.body') }}</p>
<h2 class="r-section-title">{{ t('guardian.age.pathTitle') }}</h2>
<p class="r-body">{{ t('guardian.age.path') }}</p>
<h2 class="r-section-title">{{ t('guardian.age.showTitle') }}</h2>
<p class="r-body">{{ t('guardian.age.show') }}</p>
<div class="r-actions">
  <x-primary-button :href="href('O-01')">{{ t('guardian.age.read') }}</x-primary-button>
  <x-text-link :href="href('H-02')">{{ t('guardian.age.guardian') }}</x-text-link>
</div>
@endsection
