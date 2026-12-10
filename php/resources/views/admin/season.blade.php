{{-- K-02 Program ve sezon kurulumu: program, sezonlar, dönem çizelgesi, geçiş eksikleri, süre uzatma. --}}
@php
  $p = $page['program'];
  $sel = $page['selected'];
  $tz = new DateTimeZone($p['timezone']);
  $local = fn ($d) => $d ? $d->setTimezone($tz)->format('Y-m-d\TH:i') : '';
  $when = fn ($d) => \App\Support\Fmt::dateTime($d);
  $dates = ['writingStartsAt', 'writingEndsAt', 'completionEndsAt', 'readingEndsAt', 'judgingEndsAt', 'resultsAt'];
  $extFields = ['writing_ends_at', 'completion_ends_at', 'reading_ends_at', 'judging_ends_at', 'results_at'];
  $editable = $page['canEdit'] && $sel && in_array($sel['status'], ['draft', 'announced'], true);
  $base = href('K-02');
  // Yıl alanı: bu yıldan geriye gidilmez; oklar birer yıl ilerler. Yeni sezon için ilk boş yıl önerilir.
  $minYear = $page['minYear'];
  $maxYear = $page['maxYear'];
  $taken = array_column($page['seasons'], 'year');
  $nextYear = collect(range($minYear, $maxYear))->first(fn ($y) => ! in_array($y, $taken, true)) ?? $minYear;
  $yearHelp = t('admin.season.yearHelp', ['min' => $minYear]);
@endphp
@extends('layouts.app', ['title' => t('admin.season.metaTitle'), 'mainClass' => 's-wide', 'styles' => ['studio', 'admin'], 'noindex' => true])
@section('content')
@include('admin.crumbs', ['title' => t('admin.season.title')])
@include('admin.picker', ['code' => 'K-02', 'seasons' => $page['seasons'], 'selected' => $sel['id'] ?? null])
@if ($sel)
  <section class="s-section">
    <h2 class="s-heading">{{ t('admin.season.seasonTitle', ['year' => $sel['year']]) }}</h2>
    <p class="s-text"><x-status-label kind="secondary">{{ t('admin.status.'.$sel['status']) }}</x-status-label> {{ $sel['rulesLocked'] ? t('admin.season.locked') : t('admin.season.unlocked') }}</p>
    <h3 class="s-heading">{{ t('admin.season.blockersTitle') }}</h3>
    @if ($sel['nextStatus'] === null)
      <p class="s-text">{{ t('admin.season.last') }}</p>
    @elseif (! $sel['blockers'])
      <p class="s-text">{{ t('admin.season.ready', ['to' => t('admin.status.'.$sel['nextStatus'])]) }}</p>
    @else
      <p class="s-text">{{ t('admin.season.blocked', ['to' => t('admin.status.'.$sel['nextStatus'])]) }}</p>
      <ul class="ad-plain">
        @foreach ($sel['blockers'] as $b)<li class="s-text"><x-status-label kind="yellow">{{ t('admin.season.missing') }}</x-status-label> {{ t('admin.season.blocker_'.$b) }}</li>@endforeach
      </ul>
    @endif
    @if ($page['canEdit'] && $sel['nextStatus'] && ! $sel['blockers'])
      <div class="ad-row">
        @if ($sel['status'] === 'draft')
          <form method="POST" action="{{ $base }}/duyur">@csrf<input type="hidden" name="seasonId" value="{{ $sel['id'] }}"><x-primary-button type="submit">{{ t('admin.season.announce') }}</x-primary-button></form>
        @else
          <x-confirm-link :action="$base.'/gecis'" :label="t('admin.season.advance', ['to' => t('admin.status.'.$sel['nextStatus'])])"
            :consequence="t('admin.season.advanceConsequence', ['to' => t('admin.status.'.$sel['nextStatus'])])" :confirm="t('admin.season.advanceConfirm')">
            <input type="hidden" name="seasonId" value="{{ $sel['id'] }}"><input type="hidden" name="from" value="{{ $sel['status'] }}">
          </x-confirm-link>
        @endif
      </div>
    @endif
  </section>

  <section class="s-section">
    <h2 class="s-heading">{{ t('admin.season.datesTitle') }}</h2>
    @if (! $editable)<p class="s-small">{{ t('admin.season.datesLocked') }}</p>@endif
    <x-form :action="$base.'/kaydet'" name="season" :submit="$page['canEdit'] ? t('admin.season.save') : null">
      <input type="hidden" name="seasonId" value="{{ $sel['id'] }}">
      <x-field name="name_tr" :label="t('admin.season.name').' *'" :value="$sel['name']['tr'] ?? ''" :disabled="! $page['canEdit']"/>
      @if (! $editable)<input type="hidden" name="year" value="{{ $sel['year'] }}">@endif
      <x-field name="year" type="number" :label="t('admin.season.year').' *'" :value="$sel['year']" :disabled="! $editable"
        :min="min($minYear, $sel['year'])" :max="$maxYear" step="1" :help="$editable ? $yearHelp : null"/>
      <x-field name="appealDays" type="number" :label="t('admin.season.appealDays').' *'" :value="$sel['appealDays']" :disabled="! $page['canEdit']"
        min="1" max="60" step="1" :help="$page['canEdit'] ? t('admin.season.appealDaysHelp') : null"/>
      @foreach ($dates as $k)
        @if (! $editable)<input type="hidden" name="{{ $k }}" value="{{ $local($sel['dates'][$k]) }}">@endif
        <x-field :name="$k" type="datetime-local" :label="t('admin.season.date_'.$k).' *'" :value="$local($sel['dates'][$k])" :disabled="! $editable"/>
      @endforeach
    </x-form>
  </section>

  @if ($sel['extensions'])
    <section class="s-section">
      <h2 class="s-heading">{{ t('admin.season.extTitle') }}</h2>
      <ul class="ad-plain">
        @foreach ($sel['extensions'] as $e)
          <li class="ad-item">
            <span class="s-text">{{ t('admin.season.extLine', ['field' => t('admin.season.ext_'.$e['field']), 'from' => $when($e['oldValue']), 'to' => $when($e['newValue']), 'who' => $e['proposedBy']]) }}
              <x-status-label :kind="$e['status'] === 'approved' ? 'green' : 'yellow'">{{ t('admin.season.extStatus_'.$e['status']) }}</x-status-label></span>
            <span class="s-small">{{ $e['reason'] }}</span>
            @if ($e['canApprove'])<x-post-link :action="$base.'/uzatma-onay'" :fields="['extensionId' => $e['id']]">{{ t('admin.season.extApprove') }}</x-post-link>@endif
          </li>
        @endforeach
      </ul>
    </section>
  @endif

  @if ($page['canEdit'] && ! $editable && $sel['status'] !== 'archived')
    <section class="s-section">
      <h2 class="s-heading">{{ t('admin.season.extendTitle') }}</h2>
      <p class="s-small">{{ t('admin.season.extendHelp') }}</p>
      <x-form :action="$base.'/uzatma'" name="extend" :submit="t('admin.season.extendSubmit')" submit-as-link>
        <input type="hidden" name="seasonId" value="{{ $sel['id'] }}">
        <x-field name="field" type="select" :label="t('admin.season.extField')" :options="collect($extFields)->mapWithKeys(fn ($x) => [$x => t('admin.season.ext_'.$x)])->all()"/>
        <x-field name="newValue" type="datetime-local" :label="t('admin.season.extNew').' *'"/>
        <x-field name="reason" type="textarea" :label="t('admin.season.extReason').' *'" rows="3" maxlength="500"/>
      </x-form>
    </section>
  @endif

  @if ($page['canEdit'] && $sel['canCancel'])
    <section class="s-section">
      <x-confirm-action :action="$base.'/iptal'" :label="t('admin.season.cancel')" :consequence="t('admin.season.cancelConsequence')" :confirm="t('admin.season.cancelConfirm')" :cancel="t('admin.cancel')">
        <input type="hidden" name="seasonId" value="{{ $sel['id'] }}">
        <x-field name="reason" :label="t('admin.season.cancelReason').' *'" maxlength="500"/>
      </x-confirm-action>
    </section>
  @endif
@else
  <p class="s-text">{{ t('admin.season.noSeason') }}</p>
@endif

@if ($page['canEdit'])
  <section class="s-section">
    {{-- Karar (Hocam, 2026-12-10): sezon açık bir "Sezonu oluştur" düğmesiyle kurulur. Form kapalı durur; açılınca
         ekrandaki tek görünür asıl eylem odur. Hiç sezon yoksa form baştan açıktır. --}}
    <details class="rv-details" @if(session('qlm_form') === 'new' || ! $sel) open @endif>
      <summary>{{ t('admin.season.newTitle') }}</summary>
      <x-form :action="$base.'/yeni'" name="new" :submit="t('admin.season.newSubmit')">
        <x-field name="year" id="f-new-year" type="number" :label="t('admin.season.year').' *'" :value="$nextYear" :min="$minYear" :max="$maxYear" step="1" :help="$yearHelp"/>
        <x-field name="name_tr" id="f-new-name" :label="t('admin.season.name').' *'"/>
        <x-field name="appealDays" id="f-new-appealDays" type="number" :label="t('admin.season.appealDays').' *'" value="7" min="1" max="60" step="1" :help="t('admin.season.appealDaysHelp')"/>
        @foreach ($dates as $k)<x-field :name="$k" :id="'f-new-'.$k" type="datetime-local" :label="t('admin.season.date_'.$k).' *'"/>@endforeach
      </x-form>
    </details>
  </section>
@endif

<section class="s-section">
  <h2 class="s-heading">{{ t('admin.season.programTitle') }}</h2>
  <x-form :action="$base.'/program'" name="program" :submit="$page['canEdit'] ? t('admin.season.programSave') : null" submit-as-link>
    <x-field name="name_tr" id="f-program-name" :label="t('admin.season.programName').' *'" :value="$p['name']['tr'] ?? ''" :disabled="! $page['canEdit']"/>
    <x-field name="shortName" :label="t('admin.season.programShort')" :value="$p['slug']" disabled/>
    <x-field name="organizer" :label="t('admin.season.organizer').' *'" :value="$p['organizer']" :disabled="! $page['canEdit']"/>
    <x-field name="regionCode" :label="t('admin.season.region')" :value="$p['regionCode'] ?? ''" maxlength="2" :disabled="! $page['canEdit']"/>
    <x-field name="defaultLanguage" :label="t('admin.season.defaultLanguage').' *'" :value="$p['defaultLanguage']" :disabled="! $page['canEdit']"/>
    <x-field name="timezone" :label="t('admin.season.timezone').' *'" :value="$p['timezone']" :disabled="! $page['canEdit']"/>
  </x-form>
</section>
@endsection
