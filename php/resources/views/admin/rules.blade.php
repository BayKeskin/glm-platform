{{-- K-05 Kurallar ve formül: sezon kuralları, günlük liste ağırlıkları, kilit. Kilitliyse salt okunur. --}}
@php
  $ruleKeys = ['weeklyBreak', 'maxMissedDays', 'minPartWords', 'childWeeklyParts', 'childUntilAge', 'typoFixHours', 'reviewTargetHours',
    'reviewDueHours', 'participationSerial', 'participationSingle', 'consistencyBonusPct', 'judgeDivergence'];
  $formulaKeys = ['wVerifiedReads', 'wVotes', 'wContinuation', 'wConsistency', 'wEditor', 'lookbackDays', 'likeWeight'];
  $base = href('K-05');
  $prev = fn ($group, $k) => isset($data['previous'][$group][$k]) ? t('admin.rules.previous', ['v' => $data['previous'][$group][$k]]) : null;
@endphp
@extends('layouts.app', ['title' => t('admin.rules.metaTitle'), 'mainClass' => 's-wide', 'styles' => ['studio', 'admin'], 'noindex' => true])
@section('content')
@include('admin.crumbs', ['title' => t('admin.rules.title')])
@include('admin.picker', ['code' => 'K-05', 'seasons' => $page['seasons'], 'selected' => $id])
@if (! $data)
  <x-gap tag="p" class="s-text" :fix="\App\Support\Gap::fix('no_season')">{{ t('admin.noSeason') }}</x-gap>
@else
  <p class="s-text"><x-status-label :kind="$data['locked'] ? 'secondary' : 'yellow'">{{ $data['locked'] ? t('admin.rules.lockedLabel') : t('admin.rules.openLabel') }}</x-status-label>
    {{ $data['locked'] && $data['lockedAt'] ? t('admin.rules.lockedNote', ['at' => \App\Support\Fmt::dateTime($data['lockedAt'], 'd MMMM y')]) : t('admin.rules.openNote') }}</p>
  <x-form :action="$base.'/kaydet'" name="rules" :submit="$data['canEdit'] ? t('admin.rules.save') : null">
    <input type="hidden" name="seasonId" value="{{ $id }}">
    <h2 class="s-heading">{{ t('admin.rules.rulesTitle') }}</h2>
    <div class="ad-grid">
      @foreach ($ruleKeys as $k)
        <x-field :name="'rules['.$k.']'" type="number" :label="t('admin.rules.rule_'.$k).' *'" :value="$data['rules'][$k] ?? ''" :help="$prev('rules', $k)" :disabled="! $data['canEdit']"/>
      @endforeach
    </div>
    <h2 class="s-heading">{{ t('admin.rules.formulaTitle') }}</h2>
    <p class="s-small">{{ t('admin.rules.formulaHelp') }}</p>
    <div class="ad-grid">
      @foreach ($formulaKeys as $k)
        <x-field :name="'formula['.$k.']'" type="number" step="any" :label="t('admin.rules.formula_'.$k).' *'" :value="$data['formula'][$k] ?? ''" :help="$prev('formula', $k)" :disabled="! $data['canEdit']"/>
      @endforeach
    </div>
  </x-form>
  @if (! $data['locked'] && $data['canEdit'])
    <section class="s-section">
      <x-confirm-action :action="$base.'/kilit'" :label="t('admin.rules.lock')" :consequence="t('admin.rules.lockConsequence')" :confirm="t('admin.rules.lockConfirm')" :cancel="t('admin.cancel')">
        <input type="hidden" name="seasonId" value="{{ $id }}">
      </x-confirm-action>
    </section>
  @endif
  <section class="s-section">
    <x-text-link :href="href('K-05', [], ['sezon' => $id, 'onizle' => 1])">{{ t('admin.rules.preview') }}</x-text-link>
    @if ($preview)
      <ul class="ad-plain">@foreach ($preview as $l)<li class="s-text">{{ $l }}</li>@endforeach</ul>
    @endif
  </section>
@endif
@endsection
