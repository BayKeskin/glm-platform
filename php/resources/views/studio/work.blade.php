{{-- S-03 Eser yönetimi. Ad, tür, düzey ve bölüm ilk gönderimden sonra kilitlidir. --}}
@php
  $when = fn ($d) => $d ? \App\Support\Fmt::dateTime($d, 'd MMMM HH:mm') : '';
  $kind = fn ($s) => match ($s) { 'published' => 'green', 'changes_requested' => 'yellow', 'rejected', 'unpublished' => 'red', default => 'secondary' };
  $aiLine = $w['ai']['none'] ? t('studio.work.ai_none') : implode(', ', array_filter([
      $w['ai']['spellcheck'] ? t('studio.work.ai_spellcheck') : null, $w['ai']['ideation'] ? t('studio.work.ai_ideation') : null,
      $w['ai']['other'] ? t('studio.work.ai_other') : null]));
  $wid = ['workId' => $w['workId']];
@endphp
@extends('layouts.app', ['title' => t('studio.work.metaTitle'), 'mainClass' => 's-page', 'styles' => ['studio'], 'noindex' => true])
@section('content')
@include('studio.crumbs', ['items' => [[t('studio.work.toStudio'), href('S-01')], [t('studio.work.calendar'), href('S-08', $wid)], [t('studio.work.stats'), href('S-09', $wid)], [t('studio.work.comments'), href('S-10', [], $wid)], [t('studio.work.translations'), href('S-16', $wid)], [t('studio.work.coauthors'), href('S-19', $wid)], [t('studio.work.media'), href('S-17')], [t('studio.work.retire'), href('S-15', $wid)]]])
<x-kicker>{{ t('studio.genre.'.$w['genre']) }} · {{ t('level.'.$w['level']) }} · {{ t('section.'.$w['section']) }}</x-kicker>
<h1 class="s-title">{{ $w['title'] }}</h1>
@if ($durum === 'gonderildi')<p class="s-warn" role="status">{{ t('studio.work.sent') }}</p>@endif
@if ($durum === 'zamanlandi')<p class="s-warn" role="status">{{ t('studio.work.scheduled') }}</p>@endif
<p class="s-actions">
  <x-status-label>{{ t('studio.workStatus.'.$w['status']) }}</x-status-label>
  @if ($w['noncompeting'])<x-status-label kind="yellow">{{ t('studio.work.nc_'.($w['noncompetingReason'] ?? 'chosen')) }}</x-status-label>@endif
</p>
@if ($w['noncompeting'])<p class="s-small">{{ t('studio.work.ncNote') }}</p>@endif
@if ($w['status'] === 'incomplete')<p class="s-warn">{{ t('studio.work.incompleteNote') }}</p>@endif
@if ($w['levelChange'])<p class="s-warn">{{ t('studio.work.levelChanged', ['to' => t('level.'.$w['levelChange']['to'])]) }}@if ($w['levelChange']['reason']) {{ $w['levelChange']['reason'] }}@endif</p>@endif

<section class="s-section">
  <h2 class="s-heading">{{ t('studio.work.listTitle') }}</h2>
  <p class="s-text">{{ $w['listed'] ? t('studio.work.listed') : (($w['cadence']['delisted'] ?? false) ? t('studio.work.unlisted_three_day') : t('studio.work.unlisted_other')) }}</p>
</section>

<section class="s-section">
  <h2 class="s-heading">{{ t('studio.work.partsTitle') }}</h2>
  @if ($w['parts'])
    <table class="s-table">
      <thead><tr>
        @foreach (['no', 'title', 'status', 'time', 'words', 'reads', 'likes'] as $col)<th scope="col">{{ t('studio.work.col_'.$col) }}</th>@endforeach
      </tr></thead>
      <tbody>
        @foreach ($w['parts'] as $p)
          <tr>
            <td>{{ $p['partNo'] }}</td>
            <td><x-text-link :href="href(in_array($p['status'], ['draft', 'scheduled'], true) ? 'S-04' : 'S-06', $wid + ['partNo' => $p['partNo']])">{{ $p['title'] ?? t('studio.work.untitled', ['no' => $p['partNo']]) }}</x-text-link></td>
            <td><x-status-label :kind="$kind($p['status'])">{{ t('studio.partStatus.'.$p['status']) }}</x-status-label></td>
            <td>{{ $when($p['publishedAt'] ?? $p['scheduledFor'] ?? $p['submittedAt']) }}</td>
            <td>{{ \App\Support\Fmt::number($p['words']) }}</td>
            <td>{{ \App\Support\Fmt::number($p['reads']) }}</td>
            <td>{{ \App\Support\Fmt::number($p['likes']) }}</td>
          </tr>
        @endforeach
      </tbody>
    </table>
  @else
    <p class="s-text">{{ t('studio.work.noParts') }}</p>
  @endif
  @if ($w['canAddPart'])
    <div class="s-actions">
      <x-primary-button :href="href('S-04', $wid + ['partNo' => $w['nextPartNo']])">{{ collect($w['parts'])->contains('partNo', $w['nextPartNo']) ? t('studio.work.continuePart', ['no' => $w['nextPartNo']]) : t('studio.work.newPart') }}</x-primary-button>
    </div>
  @elseif ($w['status'] === 'completed')
    <p class="s-small">{{ t('studio.work.completedNoPart') }}</p>
  @endif
</section>

<section class="s-section">
  <h2 class="s-heading">{{ t('studio.work.infoTitle') }}</h2>
  <p class="s-small">{{ $w['locked'] ? t('studio.work.locked') : t('studio.work.unlocked') }}</p>
  <x-form :action="href('S-03', $wid)" :submit="t('studio.work.save')" submit-as-link name="work">
    <x-field name="synopsis" type="textarea" :label="t('studio.work.synopsis')" :value="$w['pendingSynopsis'] ?? $w['synopsis']" rows="4" />
    @if ($w['pendingSynopsis'] !== null)<p class="s-small">{{ t('studio.work.synopsisPending') }}</p>@endif
    @if ($w['serial'])
      <x-field name="estimatedParts" type="number" :label="t('studio.work.estimatedParts')" :value="$w['estimatedParts']" min="1" max="60" inputmode="numeric" />
    @endif
    <p class="s-small">{{ t('studio.work.aiNow', ['list' => $aiLine, 'date' => $when($w['ai']['updatedAt'])]) }}</p>
    <x-check name="aiSpellcheck" :label="t('studio.work.ai_spellcheck')" :checked="$w['ai']['spellcheck']" />
    <x-check name="aiIdeation" :label="t('studio.work.ai_ideation')" :checked="$w['ai']['ideation']" />
    <x-check name="aiOther" :label="t('studio.work.ai_other')" :checked="$w['ai']['other']" />
    <x-field name="aiDetail" type="textarea" :label="t('studio.work.aiDetail')" :value="$w['ai']['detail']" rows="2" maxlength="1000" />
    <p class="s-small">{{ t('studio.work.aiHint') }}</p>
  </x-form>
</section>

<section class="s-section">
  <h2 class="s-heading">{{ t('studio.work.licensesTitle') }}</h2>
  <ul class="s-list">
    @foreach ($w['licenses'] as $l)
      <li class="s-item"><span class="s-item-main">{{ t('studio.work.license_'.$l['kind']) }} · {{ $when($l['grantedAt']) }}</span></li>
    @endforeach
  </ul>
</section>
@endsection
