{{-- O-18 Küçük Kalemler (B9). Öğretmen ya da velinin gönderdiği, pedagog editörün onayladığı çocuk yazıları. Yalnızca
     çocuğun rumuzu ve yaşı görünür; oy, yorum ve liste yoktur. --}}
@php($sel = $d['selected'])
@extends('layouts.app', ['title' => $sel['title'] ?? t('faz2.littlePens.title')])
@section('content')
<x-kicker>{{ t('faz2.littlePens.kicker') }}</x-kicker>
@if ($sel)
  <h1 class="r-title">{{ $sel['title'] }}</h1>
  <p class="r-small">{{ t('faz2.littlePens.byline', ['name' => $sel['penName'], 'age' => $sel['age'], 'genre' => t('genreNoun.'.$sel['genre'])]) }}</p>
  <x-prose :doc="$sel['body']" dir="ltr"/>
  <x-rule/>
  <p class="r-inline"><x-text-link :href="href('O-18')">{{ t('faz2.littlePens.back') }}</x-text-link></p>
@else
  <h1 class="r-title">{{ t('faz2.littlePens.title') }}</h1>
  <p class="r-lede">{{ t('faz2.littlePens.lede') }}</p>
  @if (! $d['items'])
    <p class="r-body">{{ t('faz2.littlePens.empty') }}</p>
  @else
    <ul class="r-plain">
      @foreach ($d['items'] as $i)
        <li class="r-row"><x-text-link :href="href('O-18', [], ['eser' => $i['workId']])">{{ $i['title'] }}</x-text-link>
          <span class="r-small">{{ t('faz2.littlePens.byline', ['name' => $i['penName'], 'age' => $i['age'], 'genre' => t('genreNoun.'.$i['genre'])]) }}</span></li>
      @endforeach
    </ul>
  @endif
  <x-rule/>
  <p class="r-small">{{ t('faz2.littlePens.howTo') }} <x-text-link :href="href('V-05')">{{ t('faz2.littlePens.submit') }}</x-text-link></p>
@endif
@endsection
