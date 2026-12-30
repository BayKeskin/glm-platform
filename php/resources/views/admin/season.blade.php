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
<x-admin-head :title="t('admin.season.title')" :saved="$saved">
  @if ($page['canEdit'])
    <x-slot:action>
      <x-window window="w-new" :title="t('admin.season.newTitle')" :label="t('admin.season.newTitle')" :kind="$sel ? 'sec' : 'pri'">
        <x-form :action="$base.'/yeni'" name="new" :submit="t('admin.season.newSubmit')">
          <div class="f-row">
            <x-field name="year" id="f-new-year" type="number" :label="t('admin.season.year').' *'" :value="$nextYear" :min="$minYear" :max="$maxYear" step="1" :help="$yearHelp"/>
            <x-field name="appealDays" id="f-new-appealDays" type="number" :label="t('admin.season.appealDays').' *'" value="7" min="1" max="60" step="1" :help="t('admin.season.appealDaysHelp')"/>
          </div>
          <x-field name="name_tr" id="f-new-name" :label="t('admin.season.name').' *'"/>
          @foreach ($dates as $k)<x-field :name="$k" :id="'f-new-'.$k" type="datetime-local" :label="t('admin.season.date_'.$k).' *'"/>@endforeach
        </x-form>
      </x-window>
    </x-slot:action>
  @endif
</x-admin-head>
@include('admin.picker', ['code' => 'K-02', 'seasons' => $page['seasons'], 'selected' => $sel['id'] ?? null])
@if ($sel)
  @php($next = $sel['nextStatus'] ? t('admin.status.'.$sel['nextStatus']) : null)
  <x-card :title="t('admin.season.seasonTitle', ['year' => $sel['year']])">
    <x-slot:status><x-status-label kind="secondary">{{ t('admin.status.'.$sel['status']) }}</x-status-label></x-slot:status>
    @if ($page['canEdit'] && $next && ! $sel['blockers'])
      <x-slot:actions>
        @if ($sel['status'] === 'draft')
          <x-act :action="$base.'/duyur'" :fields="['seasonId' => $sel['id']]" kind="pri">{{ t('admin.season.announce') }}</x-act>
        @else
          <x-act-confirm window="w-advance" :action="$base.'/gecis'" kind="sec" :label="t('admin.season.advance', ['to' => $next])"
            :consequence="t('admin.season.advanceConsequence', ['to' => $next])" :confirm="t('admin.season.advanceConfirm')">
            <input type="hidden" name="seasonId" value="{{ $sel['id'] }}"><input type="hidden" name="from" value="{{ $sel['status'] }}">
          </x-act-confirm>
        @endif
      </x-slot:actions>
    @endif
    <p class="yn-soft">{{ $sel['rulesLocked'] ? t('admin.season.locked') : t('admin.season.unlocked') }}</p>
    <h3 class="yn-legend">{{ t('admin.season.blockersTitle') }}</h3>
    @if ($next === null)
      <p class="yn-text">{{ t('admin.season.last') }}</p>
    @elseif (! $sel['blockers'])
      <p class="yn-text">{{ t('admin.season.ready', ['to' => $next]) }}</p>
    @else
      <p class="yn-text">{{ t('admin.season.blocked', ['to' => $next]) }}</p>
      <ul class="yn-plain">
        @foreach ($sel['blockerFixes'] as $b)<x-gap class="yn-text" :fix="$b['fix']" data-gap="{{ $b['fix']['key'] }}">{{ $b['text'] }}</x-gap>@endforeach
      </ul>
    @endif
  </x-card>

  <x-card :title="t('admin.season.datesTitle')" id="donem">
    @if ($page['canEdit'])
      <x-slot:actions>
        <x-window window="w-edit" :title="t('admin.season.editWindow')" :sub="t('admin.season.seasonTitle', ['year' => $sel['year']])" :label="t('admin.edit')" small>
          <x-form :action="$base.'/kaydet'" name="season" :submit="t('admin.season.save')">
            <input type="hidden" name="seasonId" value="{{ $sel['id'] }}">
            <x-field name="name_tr" :label="t('admin.season.name').' *'" :value="$sel['name']['tr'] ?? ''"/>
            <div class="f-row">
              @if ($editable)
                <x-field name="year" type="number" :label="t('admin.season.year').' *'" :value="$sel['year']" :min="min($minYear, $sel['year'])" :max="$maxYear" step="1" :help="$yearHelp"/>
              @else
                <input type="hidden" name="year" value="{{ $sel['year'] }}">
              @endif
              <x-field name="appealDays" type="number" :label="t('admin.season.appealDays').' *'" :value="$sel['appealDays']" min="1" max="60" step="1" :help="t('admin.season.appealDaysHelp')"/>
            </div>
            @foreach ($dates as $k)
              @if ($editable)<x-field :name="$k" type="datetime-local" :label="t('admin.season.date_'.$k).' *'" :value="$local($sel['dates'][$k])"/>
              @else<input type="hidden" name="{{ $k }}" value="{{ $local($sel['dates'][$k]) }}">@endif
            @endforeach
            @if (! $editable)<p class="yn-soft">{{ t('admin.season.datesLocked') }}</p>@endif
          </x-form>
        </x-window>
        @if (! $editable && $sel['status'] !== 'archived')
          <x-window window="w-extend" :title="t('admin.season.extendTitle')" :sub="t('admin.season.seasonTitle', ['year' => $sel['year']])" :label="t('admin.season.extendButton')" small>
            <x-form :action="$base.'/uzatma'" name="extend" :submit="t('admin.season.extendSubmit')">
              <input type="hidden" name="seasonId" value="{{ $sel['id'] }}">
              <p class="yn-soft">{{ t('admin.season.extendHelp') }}</p>
              <x-field name="field" type="select" :label="t('admin.season.extField').' *'" :options="collect($extFields)->mapWithKeys(fn ($x) => [$x => t('admin.season.ext_'.$x)])->all()"/>
              <x-field name="newValue" type="datetime-local" :label="t('admin.season.extNew').' *'"/>
              <x-field name="reason" type="textarea" :label="t('admin.season.extReason').' *'" rows="3" maxlength="500"/>
            </x-form>
          </x-window>
        @endif
      </x-slot:actions>
    @endif
    @if (! $editable)<p class="yn-soft">{{ t('admin.season.datesLocked') }}</p>@endif
    <dl class="yn-kv">
      <div><dt>{{ t('admin.season.name') }}</dt><dd>{{ $sel['name']['tr'] ?? '—' }}</dd></div>
      @foreach ($dates as $k)<div><dt>{{ t('admin.season.date_'.$k) }}</dt><dd>{{ $sel['dates'][$k] ? $when($sel['dates'][$k]) : t('admin.season.dateNone') }}</dd></div>@endforeach
      <div><dt>{{ t('admin.season.appealLabel') }}</dt><dd>{{ t('admin.season.days', ['n' => $sel['appealDays']]) }}</dd></div>
    </dl>
  </x-card>

  @if ($sel['extensions'])
    <x-card :title="t('admin.season.extTitle')">
      <ul class="yn-rows">
        @foreach ($sel['extensions'] as $e)
          <li>
            <div class="yn-row-main">
              <span class="yn-row-title">{{ t('admin.season.extLine', ['field' => t('admin.season.ext_'.$e['field']), 'from' => $when($e['oldValue']), 'to' => $when($e['newValue']), 'who' => $e['proposedBy']]) }}
                <x-status-label :kind="$e['status'] === 'approved' ? 'green' : 'yellow'">{{ t('admin.season.extStatus_'.$e['status']) }}</x-status-label></span>
              <span class="yn-soft">{{ $e['reason'] }}</span>
            </div>
            @if ($e['canApprove'])<x-act :action="$base.'/uzatma-onay'" :fields="['extensionId' => $e['id']]" small>{{ t('admin.season.extApprove') }}</x-act>@endif
          </li>
        @endforeach
      </ul>
    </x-card>
  @endif
@else
  <p class="yn-soft">{{ t('admin.season.noSeason') }}</p>
@endif

<x-card :title="t('admin.season.programTitle')">
  @if ($page['canEdit'])
    <x-slot:actions>
      <x-window window="w-program" :title="t('admin.season.programEdit')" :label="t('admin.edit')" small>
        <x-form :action="$base.'/program'" name="program" :submit="t('admin.season.programSave')">
          <x-field name="name_tr" id="f-program-name" :label="t('admin.season.programName').' *'" :value="$p['name']['tr'] ?? ''"/>
          <x-field name="organizer" :label="t('admin.season.organizer').' *'" :value="$p['organizer']"/>
          <x-field name="regionCode" :label="t('admin.season.region')" :value="$p['regionCode'] ?? ''" maxlength="2"/>
          <x-field name="defaultLanguage" :label="t('admin.season.defaultLanguage').' *'" :value="$p['defaultLanguage']"/>
          <x-field name="timezone" :label="t('admin.season.timezone').' *'" :value="$p['timezone']"/>
        </x-form>
      </x-window>
    </x-slot:actions>
  @endif
  <dl class="yn-kv">
    <div><dt>{{ t('admin.season.programName') }}</dt><dd>{{ $p['name']['tr'] ?? '—' }}</dd></div>
    <div><dt>{{ t('admin.season.programShort') }}</dt><dd>{{ $p['slug'] }}</dd></div>
    <div><dt>{{ t('admin.season.organizer') }}</dt><dd>{{ $p['organizer'] }}</dd></div>
    <div><dt>{{ t('admin.season.region') }}</dt><dd>{{ $p['regionCode'] ?? '—' }}</dd></div>
    <div><dt>{{ t('admin.season.defaultLanguage') }}</dt><dd>{{ $p['defaultLanguage'] }}</dd></div>
    <div><dt>{{ t('admin.season.timezone') }}</dt><dd>{{ $p['timezone'] }}</dd></div>
  </dl>
</x-card>
@if ($sel && $page['canEdit'] && $sel['canCancel'])
  <x-card :title="t('admin.season.dangerTitle')">
    <x-slot:actions>
      <x-act-confirm window="w-cancel" :action="$base.'/iptal'" :label="t('admin.season.cancel')" :sub="t('admin.season.seasonTitle', ['year' => $sel['year']])" :consequence="t('admin.season.cancelConsequence')" :confirm="t('admin.season.cancelConfirm')" small>
        <input type="hidden" name="seasonId" value="{{ $sel['id'] }}">
        <x-field name="reason" :label="t('admin.season.cancelReason').' *'" :help="t('admin.reasonHelp')" maxlength="500"/>
      </x-act-confirm>
    </x-slot:actions>
    <p class="yn-soft">{{ t('admin.season.cancelConsequence') }}</p>
  </x-card>
@endif
@endsection
