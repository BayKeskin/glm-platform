{{-- J-01 Çıkar çatışması beyanı. Tanınan katılımcılar rumuzla aranır ve nedeniyle yazılır; "başka çatışmam yok" ve gizlilik
     taahhüdü zorunludur. İmzalanmadan atama görünmez. Beyan sezon içinde yenilenebilir (çatışma eklenir). --}}
@php
  $p = 'judging.declaration.';
  $pct = fn ($n) => '%'.round($n * 100);
  $reasons = collect(\App\Modules\Judging\DeclarationService::REASONS)->mapWithKeys(fn ($r) => [$r => t($p.'reason_'.$r)])->all();
@endphp
@extends('layouts.app', ['title' => t($p.'metaTitle'), 'styles' => ['studio', 'judging'], 'noindex' => true])
@section('content')
@if ($d['signedAt'])@include('panel.crumbs', ['items' => [[t($p.'toWorks'), href('J-02')]]])@endif
<h1 class="s-title">{{ t($p.'title') }}</h1>
<p class="s-lede">{{ t($p.'lede') }}</p>
@if ($d['signedAt'])<p class="s-warn">{{ t($p.'signed', ['at' => \App\Support\Fmt::dateTime($d['signedAt'], 'd MMMM y')]) }}</p>@endif
<section class="s-section">
  <h2 class="s-heading">{{ t($p.'ethicsTitle') }}</h2>
  <p class="s-text">{{ t($p.'ethics') }}</p>
</section>
<section class="s-section">
  <h2 class="s-heading">{{ t($p.'criteriaTitle') }}</h2>
  <p class="s-text">{{ t($p.'criteria', collect($d['weights'])->map($pct)->all()) }}</p>
</section>
<section class="s-section">
  <h2 class="s-heading">{{ t($p.'knownTitle') }}</h2>
  @if ($d['conflicts'])
    <ul class="s-list">
      @foreach ($d['conflicts'] as $c)<li class="s-item"><span class="s-item-main">{{ $c['penName'] }}</span> <span class="s-small">{{ t($p.'reason_'.$c['reason']) }}</span></li>@endforeach
    </ul>
  @endif
  <form method="GET" action="{{ href('J-01') }}" class="s-actions">
    <x-field name="q" :label="t($p.'search')" :value="$q" minlength="2" maxlength="60"/>
    <x-text-link submit>{{ t($p.'searchGo') }}</x-text-link>
  </form>
  @if (mb_strlen($q) >= 2)<p class="s-small">{{ $found ? t($p.'found', ['names' => implode(', ', $found)]) : t($p.'notFound') }}</p>@endif
</section>
<x-form :action="href('J-01')" name="sign" :submit="t($p.'sign')">
  @for ($i = 0; $i < 5; $i++)
    <div class="s-actions">
      <x-field :name="'pen_'.$i" :label="t($p.'penName', ['n' => $i + 1])" :value="$i === 0 && count($found) === 1 ? $found[0] : null" maxlength="60"/>
      <x-field :name="'reason_'.$i" type="select" :label="t($p.'reason')" :options="$reasons"/>
    </div>
  @endfor
  <x-check name="noOtherConflict" :label="t($p.'noOther').' *'"/>
  <x-check name="confidentiality" :label="t($p.'confidential').' *'"/>
</x-form>
<p class="s-small">{{ t($p.'note') }}</p>
@endsection
