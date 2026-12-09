{{-- O-12 Yazar profili. 18 yaş altında yalnızca rumuz ve eserler (özgeçmiş görünümde boştur; şehir, okul, fotoğraf
     hiçbir yanıtta yoktur). Mesaj gönderme düğmesi hiçbir profilde yoktur. --}}
@php($path = href('O-12', ['penName' => $a['penName']]))
@extends('layouts.app', ['title' => t('author.metaTitle', ['pen' => $a['penName']]), 'mainClass' => 'r-page', 'styles' => ['engagement']])
@section('content')
<x-kicker>{{ t('author.kicker') }}</x-kicker>
<h1 class="r-cover">{{ $a['penName'] }}</h1>
@if ($a['titles'])
  <div class="r-options">@foreach ($a['titles'] as $x)<x-status-label>{{ $x['rank'] === 'producer' ? t('author.tefrikaWriter') : $x['title'] }}</x-status-label>@endforeach</div>
@endif
@if ($a['bio'])<p class="r-lede">{{ $a['bio'] }}</p>@endif
<section class="r-section">
  <h2 class="r-section-title">{{ t('author.works') }}</h2>
  @if (! $a['items'])
    <p class="r-body">{{ t('author.noWorks') }}</p>
  @else
    <ul class="r-plain">
      @foreach ($a['items'] as $w)
        <li class="r-card">
          <a href="{{ href('O-05', ['workId' => $w['workId']]) }}" class="r-card-title">{{ $w['title'] }}</a>
          <div class="r-small">{{ implode(' · ', array_filter([t('corner.'.$w['corner']), $w['levelName'], t('status.'.$w['status']), t('author.parts', ['count' => $w['parts']]), $w['top10Days'] > 0 ? t('author.top10', ['days' => $w['top10Days']]) : null])) }}</div>
        </li>
      @endforeach
    </ul>
  @endif
</section>
<section class="r-section">
  <h2 class="r-section-title">{{ t('author.awards') }}</h2>
  @if (! $a['awards'])
    <p class="e-muted">{{ t('author.noAwards') }}</p>
  @else
    <ul class="r-plain">@foreach ($a['awards'] as $x)<li class="r-row">{{ $x['title'] }}</li>@endforeach</ul>
  @endif
</section>
@if ($viewer && ! $a['isSelf'])
  <div class="r-actions">
    <x-text-link :href="href('O-09', [], ['tur' => 'profile', 'id' => $a['accountId']])">{{ t('author.report') }}</x-text-link>
    <form method="post" action="{{ $path }}/gizle">@csrf<input type="hidden" name="on" value="{{ $a['hidden'] ? '0' : '1' }}"><x-text-link submit>{{ t($a['hidden'] ? 'author.show' : 'author.hide') }}</x-text-link></form>
  </div>
@endif
@endsection
