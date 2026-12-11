{{-- K-07 Dil ve bölge yönetimi (F4). Dil önce arayüze, sonra içeriğe açılır; her açılış ölçütleri ister. Bölge kuralları
     hukuk incelemesi tarihi girilmeden açılmaz; açık bölge değiştirilmez. --}}
@php
  $p = 'faz2.languages.';
  $base = href('K-07');
  $recordable = \App\Modules\Admin\LanguagesService::CHECKS;
@endphp
@extends('layouts.app', ['title' => t($p.'title'), 'mainClass' => 's-wide', 'styles' => ['studio', 'admin'], 'noindex' => true])
@section('content')
@include('admin.crumbs', ['title' => t($p.'title')])
<x-form-error name="page"/>
<section class="s-section">
  <h2 class="s-heading">{{ t($p.'languagesTitle') }}</h2>
  <ul class="ad-plain">
    @foreach ($d['languages'] as $l)
      @php($list = ! $l['uiEnabled'] ? $l['uiChecks'] : (! $l['contentEnabled'] ? $l['contentChecks'] : []))
      <li class="ad-item">
        <span class="s-text">{{ $l['name'] }} ({{ $l['code'] }}, {{ $l['direction'] }})
          <x-status-label :kind="$l['contentEnabled'] ? 'green' : ($l['uiEnabled'] ? 'yellow' : 'secondary')">{{ $l['contentEnabled'] ? t($p.'content') : ($l['uiEnabled'] ? t($p.'uiOnly') : t($p.'closed')) }}</x-status-label></span>
        @if ($l['lowEditors'])<span class="s-warn">{{ t($p.'lowEditors') }}</span>@endif
        @foreach ($list as $c)
          <span class="s-small"><x-status-label :kind="$c['met'] ? 'green' : 'secondary'">{{ $c['met'] ? t($p.'met') : t($p.'notMet') }}</x-status-label>
            {{ t($p.'check_'.$c['key'], ['value' => $c['value'] ?? 0]) }}
            @if (! $c['met'] && in_array($c['key'], $recordable, true))
              <x-post-link :action="$base.'/olcut'" :fields="['code' => $l['code'], 'check' => $c['key']]">{{ t($p.'record') }}</x-post-link>
            @endif
          </span>
        @endforeach
        @if ($list && collect($list)->every(fn ($c) => $c['met']))
          <x-post-link :action="$base.'/ac'" :fields="['code' => $l['code'], 'target' => $l['uiEnabled'] ? 'content' : 'ui']">{{ $l['uiEnabled'] ? t($p.'openContent') : t($p.'openUi') }}</x-post-link>
        @endif
      </li>
    @endforeach
  </ul>
  <h3 class="s-heading">{{ t($p.'addLanguage') }}</h3>
  <x-form :action="$base.'/dil'" name="language" :submit="t($p.'saveLanguage')" submit-as-link>
    <x-field name="code" :label="t($p.'code').' *'" :help="t($p.'codeHelp')" maxlength="12"/>
    <x-field name="name" :label="t($p.'name').' *'" maxlength="60"/>
    <x-field name="direction" type="select" :label="t($p.'direction')" :options="['ltr' => t($p.'ltr'), 'rtl' => t($p.'rtl')]"/>
    <x-field name="searchConfig" :label="t($p.'searchConfig')" :help="t($p.'searchHelp')" maxlength="60"/>
    <x-field name="wordCountMode" type="select" :label="t($p.'wordCount')" :options="['space' => t($p.'wc_space'), 'segmenter' => t($p.'wc_segmenter')]"/>
  </x-form>
</section>
<section class="s-section">
  <h2 class="s-heading">{{ t($p.'regionsTitle') }}</h2>
  <ul class="ad-plain">
    @foreach ($d['regions'] as $r)
      <li class="ad-item">
        <span class="s-text">{{ $r['name'] }} ({{ $r['code'] }}) <x-status-label :kind="$r['isOpen'] ? 'green' : 'secondary'">{{ $r['isOpen'] ? t($p.'regionOpen') : t($p.'regionClosed') }}</x-status-label></span>
        <span class="s-small">{{ t($p.'regionLine', ['tz' => $r['timezone'], 'lang' => $r['defaultLanguage'], 'min' => $r['minAccountAge'], 'guardian' => $r['guardianUntilAge'],
          'pen' => $r['penNameRequiredUntilAge'], 'vote' => $r['fullVoteMinAge'], 'residency' => $r['dataResidency']]) }}</span>
        <span class="s-small">{{ $r['legalReviewedAt'] ? t($p.'legalOn', ['at' => \App\Support\Fmt::dateTime($r['legalReviewedAt'], 'd MMMM y')]) : t($p.'legalMissing') }}</span>
        @if (! $r['isOpen'] && $r['legalReviewedAt'])
          <x-post-link :action="$base.'/bolge-ac'" :fields="['code' => $r['code']]">{{ t($p.'openRegion') }}</x-post-link>
        @endif
        @if (! $r['isOpen'])
          <x-text-link :href="href('K-07', [], ['bolge' => $r['code']]).'#f-region-code'">{{ t($p.'editRegion') }}</x-text-link>
        @endif
      </li>
    @endforeach
  </ul>
  <h3 class="s-heading">{{ t($p.'addRegion') }}</h3>
  @php($e = $edit)
  <x-form :action="$base.'/bolge'" name="region" :submit="t($p.'saveRegion')" submit-as-link>
    <x-field name="code" id="f-region-code" :label="t($p.'regionCode').' *'" maxlength="2" :value="$e['code'] ?? null"/>
    <x-field name="name" :label="t($p.'name').' *'" maxlength="80" :value="$e['name'] ?? null"/>
    <x-field name="timezone" :label="t($p.'timezone').' *'" :value="$e['timezone'] ?? 'Europe/Istanbul'" maxlength="60"/>
    <x-field name="defaultLanguage" :label="t($p.'defaultLanguage')" :value="$e['defaultLanguage'] ?? 'tr'" maxlength="10"/>
    <x-field name="minAccountAge" type="number" :label="t($p.'minAccountAge').' *'" :value="$e['minAccountAge'] ?? 13" min="6" max="21"/>
    <x-field name="guardianUntilAge" type="number" :label="t($p.'guardianUntilAge').' *'" :value="$e['guardianUntilAge'] ?? 18" min="6" max="21"/>
    <x-field name="penNameRequiredUntilAge" type="number" :label="t($p.'penNameUntil').' *'" :value="$e['penNameRequiredUntilAge'] ?? 18" min="6" max="21"/>
    <x-field name="fullVoteMinAge" type="number" :label="t($p.'fullVoteAge').' *'" :value="$e['fullVoteMinAge'] ?? 16" min="6" max="21"/>
    <x-group name="channels" :legend="t($p.'channels').' *'">
      <x-check name="channels[]" value="email" :label="t($p.'ch_email')" :checked="$e ? in_array('email', $e['channels'], true) : true"/>
      <x-check name="channels[]" value="phone" :label="t($p.'ch_phone')" :checked="$e && in_array('phone', $e['channels'], true)"/>
    </x-group>
    <x-field name="dataResidency" :label="t($p.'residency').' *'" maxlength="40" :value="$e['dataResidency'] ?? null"/>
    <x-field name="legalReviewedAt" type="date" :label="t($p.'legalReviewedAt')" :value="($e['legalReviewedAt'] ?? null)?->format('Y-m-d')"/>
  </x-form>
</section>
@endsection
