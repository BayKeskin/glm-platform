{{--
  S-02 Eser başlatma sihirbazı. Karar (Hocam, 2026-12-10): stüdyonun üstünde açılan bir pencere (modal); her adım ayrı
  ekrandır, "İleri" ile sonrakine geçilir, son adım seçimlerin özeti ve onaydır. Adımlara bölmeyi js/wizard.js yapar;
  betik yoksa yedi karar ve onay tek formda alt alta görünür. Seçeneğin kapalı olup olmadığı açık kategorilerden gelir;
  asıl denetim sunucudadır (StudioService::create). ?talep= ile gelinirse bekleme listesindeki talep formu doldurur.
--}}
@php
  $nc = $o['accountNoncompeting'] || ! $o['season'];
  $open = fn ($k, $v) => $nc || collect($o['openCategories'])->contains($k, $v);
  $serialAny = collect($o['genres'])->contains('serial', true);
  $total = 8;
  $legend = fn ($n, $q) => t('studio.wizard.stepOf', ['n' => $n, 'total' => $total]).' · '.t('studio.wizard.'.$q);
@endphp
@extends('layouts.app', ['title' => t('studio.wizard.metaTitle'), 'mainClass' => 's-page', 'styles' => ['studio'], 'scripts' => ['wizard'], 'noindex' => true])
@section('content')
<div class="s-scrim">
<div class="s-modal" role="dialog" aria-modal="true" aria-labelledby="s-wiz-title">
<x-kicker>{{ t('studio.wizard.kicker') }}</x-kicker>
<h1 class="s-title" id="s-wiz-title">{{ t('studio.wizard.title') }}</h1>
@if ($requestId)<p class="s-small" role="status">{{ t('studio.wizard.fromRequest') }}</p>@endif
@if (! $o['season'])<p class="s-warn">{{ t('studio.wizard.noSeason') }}</p>@endif
@if (($o['season']['phase'] ?? null) === 'not_open')<p class="s-warn">{{ t('studio.wizard.notOpen') }}</p>@endif
@if ($o['accountNoncompeting'])<p class="s-warn">{{ t('studio.wizard.nc_account') }}</p>@endif

<x-form :action="href('S-02')" :submit="t('studio.wizard.confirmCreate')" name="wizard" data-wizard
  :data-msg-next="t('studio.wizard.next')" :data-msg-pick="t('studio.wizard.pickRequired')" :data-msg-fill="t('studio.wizard.fillRequired')"
  :data-msg-check="t('studio.wizard.checkRequired')" :data-msg-none="t('studio.wizard.summaryNone')">
  @if ($requestId)<input type="hidden" name="requestId" value="{{ $requestId }}">@endif
  {{-- 1. Bölüm --}}
  <x-group name="section" :legend="$legend(1, 'q_section')" data-step data-pick="section" :data-name="t('studio.wizard.stepName_section')">
    <p class="s-text">{{ t('studio.wizard.d_section') }}</p>
    @foreach ($o['sections'] as $sec)
      <div class="s-choice">
        <x-check type="radio" name="section" :value="$sec['code']" :label="t('section.'.$sec['code'])" :disabled="! $sec['open']" :checked="$sec['code'] === 'everyone' && $sec['open']" />
        <p class="s-choice-note">{{ $sec['reason'] ? t('studio.wizard.section_'.$sec['reason']) : t('studio.wizard.sectionDesc_'.$sec['code']) }}</p>
        @if ($sec['reason'] === 'no_acceptance')<span class="s-choice-note"><x-text-link :href="href('S-12')">{{ t('studio.wizard.apply') }}</x-text-link></span>@endif
      </div>
    @endforeach
  </x-group>

  {{-- 2. Tür --}}
  <x-group name="genre" :legend="$legend(2, 'q_genre')" data-step data-pick="genre" :data-name="t('studio.wizard.stepName_genre')">
    <p class="s-text">{{ t('studio.wizard.d_genre') }}</p>
    @foreach ($o['genres'] as $g)
      @php
        $closed = ! $open('genre', $g['code']);
        $rule = $g['serial'] ? t('studio.wizard.genreRule_serial', ['min' => $g['minPartWords'] ?? 0])
          : ($g['maxLines'] ? t('studio.wizard.genreRule_poem', ['lines' => $g['maxLines'], 'pieces' => $g['maxPieces'] ?? 0])
          : t('studio.wizard.genreRule_words', ['min' => $g['minWords'] ?? 0, 'max' => $g['maxWords'] ?? 0]));
      @endphp
      <div class="s-choice">
        <x-check type="radio" name="genre" :value="$g['code']" :label="t('studio.genre.'.$g['code'])" :disabled="$closed" :data-serial="$g['serial'] ? '1' : '0'" />
        <p class="s-choice-note">{{ $closed ? t('studio.wizard.closedYear') : $rule }}</p>
      </div>
    @endforeach
  </x-group>

  {{-- 3. Düzey --}}
  <x-group name="level" :legend="$legend(3, 'q_level')" data-step data-pick="level" :data-name="t('studio.wizard.stepName_level')">
    <p class="s-text">{{ t('studio.wizard.d_level') }}</p>
    @foreach ($o['levels'] as $l)
      @php($closed = ! $open('level', $l['code']))
      <div class="s-choice">
        <x-check type="radio" name="level" :value="$l['code']" :label="t('level.'.$l['code'])" :disabled="! $l['allowed'] || $closed" />
        <p class="s-choice-note">{{ ! $l['allowed'] ? t('studio.wizard.levelAge') : ($closed ? t('studio.wizard.closedYear') : ($l['contentRules'] ?? t('studio.wizard.levelRule_'.$l['code']))) }}</p>
      </div>
    @endforeach
  </x-group>

  {{-- 4. Dil --}}
  <x-group name="language" :legend="$legend(4, 'q_language')" data-step data-pick="language" :data-name="t('studio.wizard.stepName_language')">
    <p class="s-text">{{ t('studio.wizard.d_language') }}</p>
    @php($firstOpen = collect($o['languages'])->first(fn ($l) => $open('language', $l['code']))['code'] ?? null)
    @foreach ($o['languages'] as $l)
      @php($closed = ! $open('language', $l['code']))
      <div class="s-choice">
        <x-check type="radio" name="language" :value="$l['code']" :label="$l['name']" :disabled="$closed" :checked="$l['code'] === $firstOpen" />
        @if ($closed)<p class="s-choice-note">{{ t('studio.wizard.closedYear') }}</p>@endif
      </div>
    @endforeach
  </x-group>

  {{-- 5. Ad, tanıtım, bölüm sayısı, sıklık --}}
  <fieldset class="f-group" data-step data-name="{{ t('studio.wizard.stepName_details') }}">
    <legend class="f-label">{{ $legend(5, 'q_details') }}</legend>
    <x-group name="path" :legend="t('studio.wizard.path')">
      <div class="s-choice"><x-check type="radio" name="path" value="theme" :label="t('studio.wizard.path_theme')" checked /><p class="s-choice-note">{{ t('studio.wizard.path_themeNote') }}</p></div>
      <div class="s-choice"><x-check type="radio" name="path" value="free" :label="t('studio.wizard.path_free')" /><p class="s-choice-note">{{ t('studio.wizard.path_freeNote') }}</p></div>
    </x-group>
    <x-field name="title" :label="t('studio.wizard.titleField').' *'" :maxlength="$o['titleMaxLength']" :placeholder="t('studio.wizard.ph_title')" data-required :help="t('studio.wizard.titleCount', ['n' => 0, 'max' => $o['titleMaxLength']])" />
    <x-field name="synopsis" type="textarea" :label="t('studio.wizard.synopsis').' *'" rows="4" :placeholder="t('studio.wizard.ph_synopsis')" data-required :help="t('studio.wizard.wordCount', ['n' => 0, 'max' => $o['descriptionMaxWords']])" />
    @if ($serialAny)
      <div class="s-wiz-serial" data-serial-only>
      <x-field name="estimatedParts" type="number" :label="t('studio.wizard.estimatedParts').' *'" min="1" max="60" inputmode="numeric" :placeholder="t('studio.wizard.ph_estimatedParts')" data-required :help="t('studio.wizard.genreRule_serial', ['min' => collect($o['genres'])->firstWhere('serial', true)['minPartWords'] ?? 0])" />
      @if ($o['paceChoice'])
        <x-group name="pace" :legend="t('studio.wizard.pace')">
          <div class="s-choice"><x-check type="radio" name="pace" value="daily" :label="t('studio.wizard.pace_daily')" checked /><p class="s-choice-note">{{ t('studio.wizard.pace_dailyNote') }}</p></div>
          <div class="s-choice"><x-check type="radio" name="pace" value="alternate" :label="t('studio.wizard.pace_alternate')" /><p class="s-choice-note">{{ t('studio.wizard.pace_alternateNote') }}</p></div>
        </x-group>
      @endif
      @if ($o['weeklyLimit'] !== null)<p class="s-small">{{ t('studio.wizard.weeklyLimit', ['n' => $o['weeklyLimit']]) }}</p>@endif
      </div>
    @endif
  </fieldset>

  {{-- 6. Beyanlar --}}
  <x-group name="aiGenerated" :legend="$legend(6, 'q_declarations')" data-step :data-name="t('studio.wizard.stepName_declarations')">
    <p class="s-text">{{ t('studio.wizard.d_ai') }}</p>
    @foreach (['aiSpellcheck', 'aiIdeation', 'aiOther', 'aiGenerated'] as $k)
      <x-check :name="$k" :label="t('studio.wizard.ai_'.$k)" />
    @endforeach
    <x-field name="aiDetail" type="textarea" :label="t('studio.wizard.aiDetail')" rows="3" maxlength="1000" :placeholder="t('studio.wizard.ph_aiDetail')" />
    <p class="f-label">{{ t('studio.wizard.award') }}</p>
    <div class="s-choice"><x-check type="radio" name="priorAward" value="no" :label="t('studio.wizard.award_no')" checked /></div>
    <div class="s-choice"><x-check type="radio" name="priorAward" value="yes" :label="t('studio.wizard.award_yes')" /><p class="s-choice-note">{{ t('studio.wizard.award_yesNote') }}</p></div>
    <x-check name="originalConfirmed" :label="t('studio.wizard.original').' *'" data-required />
    @if ($err = (session('qlm_fields') ?? [])['originalConfirmed'] ?? null)<p class="f-error">{{ $err }}</p>@endif
  </x-group>

  {{-- 7. İzinler --}}
  <x-group name="noncompeting" :legend="$legend(7, 'q_permissions')" data-step :data-name="t('studio.wizard.stepName_permissions')">
    <p class="s-text">{{ t('studio.wizard.d_permissions') }}</p>
    <x-check name="licenseConsent" :label="t('studio.wizard.license').' *'" data-required />
    @if ($err = (session('qlm_fields') ?? [])['licenseConsent'] ?? null)<p class="f-error">{{ $err }}</p>@endif
    <x-check name="rulesConsent" :label="t('studio.wizard.rules').' *'" data-required />
    @if ($err = (session('qlm_fields') ?? [])['rulesConsent'] ?? null)<p class="f-error">{{ $err }}</p>@endif
    <x-check name="questionReuse" :label="t('studio.wizard.questionReuse')" />
    @if ($nc)
      <input type="hidden" name="noncompeting" value="on">
      <p class="s-warn">{{ $o['accountNoncompeting'] ? t('studio.wizard.nc_account') : t('studio.wizard.nc_outOfProgram') }}</p>
    @else
      @if ($o['limits']['serialFull'] || $o['limits']['singleFull'])<p class="s-warn">{{ t('studio.wizard.nc_limit') }}</p>@endif
      <p class="s-small">{{ t('studio.wizard.award_yesNote') }}</p>
      <x-check name="noncompeting" :label="t('studio.wizard.nc_choose')" />
    @endif
  </x-group>

  {{-- 8. Onay: özeti js/wizard.js doldurur --}}
  <fieldset class="f-group s-wiz-confirm" data-step data-confirm>
    <legend class="f-label">{{ $legend(8, 'q_confirm') }}</legend>
    <p class="s-text">{{ t('studio.wizard.d_confirm') }}</p>
    <dl class="s-wiz-summary" data-summary></dl>
  </fieldset>
  <p class="f-error" role="alert" data-step-error hidden></p>
  <x-slot:secondary>
    <x-text-link data-back hidden>{{ t('studio.wizard.back') }}</x-text-link>
    <x-text-link :href="href('S-01')">{{ t('studio.wizard.cancel') }}</x-text-link>
  </x-slot:secondary>
</x-form>
</div>
</div>
@endsection
