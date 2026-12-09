{{-- S-12 Yazarlar Bölümü ve terfi başvurusu (B10, B11). Ölçütler sezon kurallarından gelir; karar başvuru kurulunundur
     (Y-13). Yenileme, önceki yıl kuralları ihlal etmeyen yazar için tek adımdır. --}}
@php
  $p = 'faz2.apply.';
  $date = fn ($d) => \App\Support\Fmt::dateTime($d, 'd MMMM y');
  $targets = array_values(array_filter($d['crafts'], fn ($c) => $c['target'] && $c['target'] !== 'candidate'));
  $canApply = $d['adult'] && ! $d['openApplicationId'] && ! $d['seasonLimitReached'] && $targets;
@endphp
@extends('layouts.app', ['title' => t($p.'title'), 'styles' => ['studio', 'admin'], 'noindex' => true])
@section('content')
@include('studio.crumbs', ['items' => [[t($p.'toStudio'), href('S-01')]]])
<h1 class="s-title">{{ t($p.'title') }}</h1>
@if ($sent)<p class="s-small" role="status">{{ t($p.'sent') }}</p>@endif
<x-form-error name="page"/>
@unless ($d['adult'])<p class="s-warn">{{ t($p.'minor') }}</p>@endunless
<section class="s-section">
  <h2 class="s-heading">{{ t($p.'craftsTitle') }}</h2>
  <ul class="ad-plain">
    @foreach ($d['crafts'] as $c)
      <li class="ad-item">
        <span class="s-text">{{ $c['name'] }}: {{ $c['rankTitle'] ?? t($p.'noRank') }}@if ($c['validUntil']) {{ t($p.'validUntil', ['at' => $date($c['validUntil'])]) }}@endif</span>
        @if ($c['target'])<span class="s-small">{{ t($p.'nextStep', ['target' => t($p.'rank_'.$c['target'])]) }}</span>@endif
        @foreach ($c['criteria'] as $k)
          <span class="s-small"><x-status-label :kind="$k['met'] ? 'green' : 'secondary'">{{ $k['met'] ? t($p.'met') : t($p.'notMet') }}</x-status-label>
            {{ t($p.'criterion_'.$k['key'], ['value' => $k['value'], 'required' => $k['required']]) }}</span>
        @endforeach
        @if ($c['renewalOffered'])<span class="s-small">{{ t($p.'renewalOffered') }}</span>@endif
      </li>
    @endforeach
  </ul>
</section>
@if ($canApply)
  <section class="s-section">
    <h2 class="s-heading">{{ t($p.'formTitle') }}</h2>
    <p class="s-small">{{ t($p.'formNote') }}</p>
    <x-form :action="href('S-12')" name="apply" :submit="t($p.'submit')">
      <x-field name="craftTarget" type="select" :label="t($p.'craft').' *'"
        :options="collect($targets)->mapWithKeys(fn ($c) => [$c['code'].':'.$c['target'] => $c['name'].': '.t($p.'rank_'.$c['target'])])->all()"/>
      @if (collect($targets)->contains('renewalOffered', true))<x-check name="renewal" :label="t($p.'renewal')"/>@endif
      <x-field name="resume" type="textarea" :label="t($p.'resume')" :help="t($p.'resumeHelp')" rows="6"/>
      <x-field name="publications" type="textarea" :label="t($p.'publications')" :help="t($p.'publicationsHelp')" rows="4"/>
      <x-field name="sample" type="textarea" :label="t($p.'sample')" :help="t($p.'sampleHelp')" rows="10"/>
      <x-check name="truth" :label="t($p.'truth').' *'"/>
      <x-form-error name="truth"/>
    </x-form>
  </section>
@endif
@if ($d['seasonLimitReached'])<p class="s-small">{{ t($p.'limit') }}</p>@endif
@if ($d['history'])
  <section class="s-section">
    <h2 class="s-heading">{{ t($p.'historyTitle') }}</h2>
    <ul class="ad-plain">
      @foreach ($d['history'] as $h)
        <li class="ad-item">
          <span class="s-text">{{ $h['craftName'] }}: {{ t($p.'rank_'.$h['targetRank']) }}@if ($h['renewal']) · {{ t($p.'renewalShort') }}@endif
            <x-status-label :kind="match ($h['status']) { 'approved' => 'green', 'rejected' => 'red', 'withdrawn' => 'secondary', default => 'yellow' }">{{ t($p.'status_'.$h['status']) }}</x-status-label></span>
          <span class="s-small">{{ t($p.'sentOn', ['at' => $date($h['createdAt'])]) }}@if ($h['decidedAt']) {{ t($p.'decidedOn', ['at' => $date($h['decidedAt'])]) }}@endif</span>
          @if ($h['note'])<span class="s-small">{{ $h['note'] }}</span>@endif
          @if (in_array($h['status'], ['submitted', 'under_review'], true))
            <x-post-link :action="href('S-12').'/geri-cek'" :fields="['id' => $h['id']]">{{ t($p.'withdraw') }}</x-post-link>
          @endif
        </li>
      @endforeach
    </ul>
  </section>
@endif
@endsection
