{{-- J-02 Atanan eserler. Yalnızca kod, tür, düzey, uzunluk ve durum: yazar adı, rumuz, okur puanı, liste geçmişi ve yorumlar
     hiçbir yerde yoktur. Beyan imzalanmadan bu ekrana gelinmez (J-01'e gider). --}}
@php
  $p = 'judging.home.';
  $kind = ['not_started' => 'secondary', 'in_progress' => 'yellow', 'submitted' => 'green', 'recusal_pending' => 'yellow'];
@endphp
@extends('layouts.app', ['title' => t($p.'metaTitle'), 'mainClass' => 's-wide', 'styles' => ['studio', 'judging'], 'noindex' => true])
@section('content')
@include('panel.crumbs', ['items' => [[t($p.'toFinal'), href('J-05')], [t($p.'toDeclaration'), href('J-01')]]])
<h1 class="s-title">{{ t($p.'title') }}</h1>
@if (! $d['rounds'])<p class="s-text">{{ t($p.'empty') }}</p>@endif
@foreach ($d['rounds'] as $r)
  <section class="s-section">
    <h2 class="s-heading">{{ t($p.'roundTitle', ['category' => trim(view('judging.cat', ['c' => $r])->render()), 'stage' => t($p.'stage_'.$r['stage'])]) }}</h2>
    <p class="s-small">{{ $r['closesAt'] ? t($p.'closes', ['at' => \App\Support\Fmt::dateTime($r['closesAt'], 'd MMMM')]) : t($p.'noClose') }}@if ($r['readOnly']) · {{ t($p.'readOnly') }}@endif</p>
    <p class="s-text">{{ t($p.'progress', ['total' => $r['total'], 'submitted' => $r['submitted'], 'inProgress' => $r['inProgress']]) }}</p>
    <table class="s-table">
      <thead><tr><th scope="col">{{ t($p.'code') }}</th><th scope="col">{{ t($p.'category') }}</th><th scope="col">{{ t($p.'length') }}</th><th scope="col">{{ t($p.'state') }}</th></tr></thead>
      <tbody>
        @foreach ($r['items'] as $i)
          <tr>
            <td><x-text-link :href="href('J-03', ['blindCode' => $i['blindCode']])">{{ $i['blindCode'] }}</x-text-link></td>
            <td>@include('judging.cat', ['c' => $r])</td>
            <td>{{ t($p.'size', ['parts' => $i['parts'], 'words' => $i['words']]) }}</td>
            <td><x-status-label :kind="$kind[$i['state']]">{{ t($p.'state_'.$i['state']) }}</x-status-label></td>
          </tr>
        @endforeach
      </tbody>
    </table>
  </section>
@endforeach
<p class="s-small">{{ t($p.'blindNote') }}</p>
@endsection
