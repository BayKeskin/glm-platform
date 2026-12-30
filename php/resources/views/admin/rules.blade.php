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
<x-admin-head :title="t('admin.rules.title')" :saved="$saved">
  @if ($data)
    <x-slot:status><x-status-label :kind="$data['locked'] ? 'secondary' : 'yellow'">{{ $data['locked'] ? t('admin.rules.lockedLabel') : t('admin.rules.openLabel') }}</x-status-label></x-slot:status>
    {{ $data['locked'] && $data['lockedAt'] ? t('admin.rules.lockedNote', ['at' => \App\Support\Fmt::dateTime($data['lockedAt'], 'd MMMM y')]) : t('admin.rules.openNote') }}
  @endif
</x-admin-head>
@include('admin.picker', ['code' => 'K-05', 'seasons' => $page['seasons'], 'selected' => $id])
@if (! $data)
  <x-gap tag="p" class="yn-text" :fix="\App\Support\Gap::fix('no_season')">{{ t('admin.noSeason') }}</x-gap>
@else
  <x-card :title="t('admin.rules.rulesTitle')">
    @if ($data['canEdit'])
      <x-slot:actions>
        <x-window window="w-rules" :title="t('admin.rules.rulesEdit')" :label="t('admin.edit')" small wide>
          <x-form :action="$base.'/kaydet'" name="rules" :submit="t('admin.rules.saveRules')">
            <input type="hidden" name="seasonId" value="{{ $id }}">
            @foreach ($formulaKeys as $k)<input type="hidden" name="formula[{{ $k }}]" value="{{ $data['formula'][$k] ?? '' }}">@endforeach
            <div class="yn-two">
              @foreach ($ruleKeys as $k)
                <x-field :name="'rules['.$k.']'" type="number" :label="t('admin.rules.rule_'.$k).' *'" :value="$data['rules'][$k] ?? ''" :help="$prev('rules', $k)"/>
              @endforeach
            </div>
          </x-form>
        </x-window>
      </x-slot:actions>
    @endif
    <dl class="yn-kv is-split">
      @foreach ($ruleKeys as $k)<div><dt>{{ t('admin.rules.rule_'.$k) }}</dt><dd>{{ is_numeric($data['rules'][$k] ?? null) ? \App\Support\Fmt::number($data['rules'][$k] + 0, 2) : '—' }}</dd></div>@endforeach
    </dl>
  </x-card>
  <x-card :title="t('admin.rules.formulaTitle')">
    @if ($data['canEdit'])
      <x-slot:actions>
        <x-window window="w-formula" :title="t('admin.rules.formulaEdit')" :label="t('admin.edit')" small wide>
          <x-form :action="$base.'/kaydet'" name="formula" :submit="t('admin.rules.saveFormula')">
            <input type="hidden" name="seasonId" value="{{ $id }}">
            @foreach ($ruleKeys as $k)<input type="hidden" name="rules[{{ $k }}]" value="{{ $data['rules'][$k] ?? '' }}">@endforeach
            <div class="yn-two">
              @foreach ($formulaKeys as $k)
                <x-field :name="'formula['.$k.']'" type="number" step="any" :label="t('admin.rules.formula_'.$k).' *'" :value="$data['formula'][$k] ?? ''" :help="$prev('formula', $k)"/>
              @endforeach
            </div>
          </x-form>
        </x-window>
      </x-slot:actions>
    @endif
    <p class="yn-soft">{{ t('admin.rules.formulaHelp') }}</p>
    <dl class="yn-kv is-split">
      @foreach ($formulaKeys as $k)<div><dt>{{ t('admin.rules.formula_'.$k) }}</dt><dd>{{ is_numeric($data['formula'][$k] ?? null) ? \App\Support\Fmt::number($data['formula'][$k] + 0, 2) : '—' }}</dd></div>@endforeach
    </dl>
  </x-card>
  <x-card :title="t('admin.rules.previewTitle')" id="etki">
    @unless ($preview)<x-slot:actions><a class="q-outline is-small" href="{{ href('K-05', [], ['sezon' => $id, 'onizle' => 1]) }}#etki">{{ t('admin.rules.preview') }}</a></x-slot:actions> @endunless
    @if ($preview)<ul class="yn-rows">@foreach ($preview as $l)<li>{{ $l }}</li>@endforeach</ul>
    @else<p class="yn-soft">{{ t('admin.rules.previewIntro') }}</p>@endif
  </x-card>
  @if (! $data['locked'] && $data['canEdit'])
    <x-card :title="t('admin.rules.lockTitle')">
      <x-slot:actions>
        <x-act-confirm window="w-lock" :action="$base.'/kilit'" :label="t('admin.rules.lock')" :consequence="t('admin.rules.lockConsequence')" :confirm="t('admin.rules.lockConfirm')" small>
          <input type="hidden" name="seasonId" value="{{ $id }}">
        </x-act-confirm>
      </x-slot:actions>
      <p class="yn-soft">{{ t('admin.rules.lockConsequence') }}</p>
    </x-card>
  @endif
@endif
@endsection
