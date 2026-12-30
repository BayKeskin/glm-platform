{{-- K-07 Dil ve bölge yönetimi (F4). Karar (Hocam, 2026-12-11; tuval K-07, K-07D, K-07B, K-07S): diller ve bölgeler
     tabloda listelenir; ekleme ve düzenleme formları listenin üstünde açılan pencerededir (?dil=, ?bolge=); silme önce
     sonucu yazan bir pencere açar (?sil-dil=, ?sil-bolge=), kullanımdaki kayıt silinmez ve neye bağlı olduğu söylenir.
     Varsayılan dil yalnızca arayüzü açık dillerden seçilir. Dil önce arayüze, sonra içeriğe açılır; açılış şartları dil
     penceresindedir. Bölge hukuk incelemesi tarihi girilmeden açılmaz; açık bölge değiştirilmez ve silinmez. --}}
@php
  $LS = \App\Modules\Admin\LanguagesService::class;
  $p = 'faz2.languages.';
  $base = href('K-07');
  $recordable = $LS::CHECKS;
  $byCode = collect($d['languages'])->keyBy('code');
  $defaultName = $byCode[$d['defaultLanguage']]['name'] ?? $d['defaultLanguage'];
  $kind = $modal['kind'] ?? null;
  $item = $modal['item'] ?? null;
  $closedNoLegal = collect($d['regions'])->filter(fn ($r) => ! $r['isOpen'] && ! $r['legalReviewedAt'])->values()->all();
  $onOff = fn (bool $on) => $on ? t($p.'on') : t($p.'off');
@endphp
@extends('layouts.app', ['title' => t($p.'title'), 'mainClass' => 's-wide', 'styles' => ['studio', 'admin'], 'noindex' => true])
@section('content')
<x-admin-head :title="t($p.'title')">
  <x-slot:action><a href="{{ href('K-07', [], ['dil' => 'yeni']) }}" class="{{ $kind ? 'q-outline' : 'q-primary' }}">{{ t($p.'addLanguageButton') }}</a></x-slot:action>
</x-admin-head>
@if (session('k07_notice'))<x-notice kind="ok">{{ session('k07_notice') }}</x-notice>@endif

<x-card :title="t($p.'languagesTitle')">
  <p class="yn-soft">{{ t($p.'defaultLine', ['name' => $defaultName]) }}</p>
  <div class="yn-frame">
    <table class="yn-table is-stack">
      <thead><tr>
        <th scope="col">{{ t($p.'colLanguage') }}</th><th scope="col">{{ t($p.'colCode') }}</th><th scope="col">{{ t($p.'colDirection') }}</th>
        <th scope="col">{{ t($p.'colUi') }}</th><th scope="col">{{ t($p.'colContent') }}</th><th scope="col">{{ t($p.'colUsage') }}</th>
        <th scope="col"><span class="sr-only">{{ t($p.'colActions') }}</span></th>
      </tr></thead>
      <tbody>
      @foreach ($d['languages'] as $l)
        <tr>
          <td><span dir="{{ $l['direction'] }}" lang="{{ $l['code'] }}">{{ $l['name'] }}</span>
            @if ($l['isDefault']) <x-status-label kind="accent">{{ t($p.'isDefault') }}</x-status-label>@endif</td>
          <td data-label="{{ t($p.'colCode') }}">{{ $l['code'] }}</td>
          <td data-label="{{ t($p.'colDirection') }}">{{ t($p.'dir_'.$l['direction']) }}</td>
          <td data-label="{{ t($p.'colUi') }}"><x-status-label :kind="$l['uiEnabled'] ? 'green' : 'secondary'">{{ $onOff($l['uiEnabled']) }}</x-status-label></td>
          <td data-label="{{ t($p.'colContent') }}"><x-status-label :kind="$l['contentEnabled'] ? 'green' : 'secondary'">{{ $onOff($l['contentEnabled']) }}</x-status-label></td>
          <td data-label="{{ t($p.'colUsage') }}">{{ $LS::usageText($l['usage']) }}</td>
          <td class="is-acts"><div class="yn-acts">
            @if (! $l['isDefault'] && $l['uiEnabled'])
              <x-act :action="$base.'/varsayilan'" :fields="['code' => $l['code']]" small>{{ t($p.'makeDefault') }}</x-act>
            @endif
            <a class="q-outline iyn-soft" href="{{ href('K-07', [], ['dil' => $l['code']]) }}">{{ t($p.'edit') }}</a>
            @if (! $l['isDefault'])
              <a class="q-outline iyn-soft is-danger" href="{{ href('K-07', [], ['sil-dil' => $l['code']]) }}">{{ t($p.'delete') }}</a>
            @endif
          </div></td>
        </tr>
      @endforeach
      </tbody>
    </table>
  </div>
  @foreach ($d['languages'] as $l)
    @if ($l['lowEditors'])<x-notice kind="warn"><x-gap tag="span" :label="false" :fix="\App\Support\Gap::fix('low_editors')">{{ t($p.'lowEditorsOf', ['name' => $l['name']]) }}</x-gap></x-notice>@endif
  @endforeach
</x-card>

<x-card :title="t($p.'regionsTitle')">
  <x-slot:actions><a class="q-outline iyn-soft" href="{{ href('K-07', [], ['bolge' => 'yeni']) }}">{{ t($p.'addRegionLink') }}</a></x-slot:actions>
  @foreach ($closedNoLegal as $r)
    <x-notice kind="warn"><x-gap tag="span" :label="false" :fix="\App\Support\Gap::fix('region_closed', [], ['bolge' => $r['code']])">{{ t($p.'closedWarn', ['names' => $r['name']]) }}</x-gap></x-notice>
  @endforeach
  <div class="yn-frame">
    <table class="yn-table is-stack">
      <thead><tr>
        <th scope="col">{{ t($p.'colRegion') }}</th><th scope="col">{{ t($p.'colCode') }}</th><th scope="col">{{ t($p.'colDefaultLanguage') }}</th>
        <th scope="col">{{ t($p.'colMinAge') }}</th><th scope="col">{{ t($p.'colGuardian') }}</th><th scope="col">{{ t($p.'colVote') }}</th>
        <th scope="col">{{ t($p.'colLegal') }}</th><th scope="col">{{ t($p.'colStatus') }}</th>
        <th scope="col"><span class="sr-only">{{ t($p.'colActions') }}</span></th>
      </tr></thead>
      <tbody>
      @foreach ($d['regions'] as $r)
        <tr>
          <td>{{ $r['name'] }}</td>
          <td data-label="{{ t($p.'colCode') }}">{{ $r['code'] }}</td>
          <td data-label="{{ t($p.'colDefaultLanguage') }}">{{ $r['defaultLanguageName'] }}</td>
          <td data-label="{{ t($p.'colMinAge') }}">{{ $r['minAccountAge'] }}</td>
          <td data-label="{{ t($p.'colGuardian') }}">{{ t($p.'underAge', ['n' => $r['guardianUntilAge']]) }}</td>
          <td data-label="{{ t($p.'colVote') }}">{{ $r['fullVoteMinAge'] }}</td>
          <td data-label="{{ t($p.'colLegal') }}">{{ $r['legalReviewedAt'] ? \App\Support\Fmt::dateTime($r['legalReviewedAt'], 'd MMMM y') : t($p.'legalNone') }}</td>
          <td><x-status-label :kind="$r['isOpen'] ? 'green' : ($r['legalReviewedAt'] ? 'secondary' : 'red')">{{ $onOff($r['isOpen']) }}</x-status-label></td>
          <td class="is-acts"><div class="yn-acts">
            @if ($r['isOpen'])
              <span class="yn-soft">{{ t($p.'openLocked') }}</span>
            @else
              @if ($r['legalReviewedAt'])
                <x-act :action="$base.'/bolge-ac'" :fields="['code' => $r['code']]" small>{{ t($p.'openRegion') }}</x-act>
              @endif
              <a class="q-outline iyn-soft" href="{{ href('K-07', [], ['bolge' => $r['code']]) }}">{{ t($p.'edit') }}</a>
              <a class="q-outline iyn-soft is-danger" href="{{ href('K-07', [], ['sil-bolge' => $r['code']]) }}">{{ t($p.'delete') }}</a>
            @endif
          </div></td>
        </tr>
      @endforeach
      </tbody>
    </table>
  </div>
</x-card>

@if ($kind)
<div class="s-scrim">
<div class="s-modal yn-k07-modal" role="dialog" aria-modal="true" aria-labelledby="k07-modal-title">

@if ($kind === 'language')
  @php $l = $item; @endphp
  <x-kicker>{{ t($p.'modalLanguages') }}</x-kicker>
  <h1 class="s-title" id="k07-modal-title">{{ $l ? t($p.'editLanguage', ['name' => $l['name']]) : t($p.'newLanguage') }}</h1>
  <x-form :action="$base.'/dil'" name="language" :submit="t($p.'saveLanguage')">
    @if ($l)
      <input type="hidden" name="code" value="{{ $l['code'] }}">
      <x-field name="codeShown" id="f-language-code" :label="t($p.'code')" :value="$l['code']" :help="t($p.'codeLocked')" disabled/>
    @else
      <x-field name="code" id="f-language-code" :label="t($p.'code').' *'" :help="t($p.'codeHelp')" :placeholder="t($p.'codePlaceholder')" maxlength="12" autofocus/>
    @endif
    <x-field name="name" :label="t($p.'nameNative').' *'" :help="t($p.'nameHelp')" :placeholder="t($p.'namePlaceholder')" maxlength="60" :value="$l['name'] ?? null"/>
    <div class="f-row">
      @if ($l && $l['contentEnabled'])
        <input type="hidden" name="direction" value="{{ $l['direction'] }}">
        <x-field name="directionShown" type="select" :label="t($p.'direction')" :options="['ltr' => t($p.'ltr'), 'rtl' => t($p.'rtl')]" :value="$l['direction']" :help="t($p.'directionLockedHelp')" disabled/>
      @else
        <x-field name="direction" type="select" :label="t($p.'direction').' *'" :options="['ltr' => t($p.'ltr'), 'rtl' => t($p.'rtl')]" :value="$l['direction'] ?? 'ltr'"/>
      @endif
      <x-field name="wordCountMode" type="select" :label="t($p.'wordCount').' *'" :options="['space' => t($p.'wc_space'), 'segmenter' => t($p.'wc_segmenter')]" :value="$l['wordCountMode'] ?? 'space'"/>
    </div>
    <x-field name="searchConfig" :label="t($p.'searchConfig')" :help="t($p.'searchHelp')" :placeholder="t($p.'searchPlaceholder')" maxlength="60" :value="$l['searchConfig'] ?? null"/>
    @if ($l && $l['isDefault'])
      <p class="f-help">{{ t($p.'defaultAlready') }}</p>
    @else
      <x-check name="isDefault" value="1" :label="t($p.'makeDefaultCheck')" :disabled="! ($l['uiEnabled'] ?? false)"/>
      @if (! ($l['uiEnabled'] ?? false))<p class="f-help">{{ t($p.'defaultClosedHelp') }}</p>@endif
    @endif
    <x-slot:secondary><a class="q-outline" href="{{ $base }}">{{ t($p.'cancel') }}</a></x-slot:secondary>
  </x-form>
  @if ($l)
    @php $list = ! $l['uiEnabled'] ? $l['uiChecks'] : (! $l['contentEnabled'] ? $l['contentChecks'] : []); @endphp
    @if ($list)
      <h2 class="s-heading">{{ t($p.(! $l['uiEnabled'] ? 'checksUi' : 'checksContent')) }}</h2>
      <ul class="yn-plain yn-k07-checks">
        @foreach ($list as $c)
          <li class="yn-k07-check">
            <span class="yn-text">{{ t($p.'check_'.$c['key'], ['value' => $c['value'] ?? 0]) }}</span>
            <x-status-label :kind="$c['met'] ? 'green' : 'red'">{{ $c['met'] ? t($p.'met') : t($p.'notMet') }}</x-status-label>
            @if (! $c['met'] && in_array($c['key'], $recordable, true))
              <x-act :action="$base.'/olcut'" :fields="['code' => $l['code'], 'check' => $c['key']]" small>{{ t($p.'record') }}</x-act>
            @endif
          </li>
        @endforeach
      </ul>
      @if (collect($list)->every(fn ($c) => $c['met']))
        <x-act :action="$base.'/ac'" :fields="['code' => $l['code'], 'target' => $l['uiEnabled'] ? 'content' : 'ui']" small>{{ $l['uiEnabled'] ? t($p.'openContent') : t($p.'openUi') }}</x-act>
      @else
        <p class="yn-soft">{{ t($p.'checksPending') }}</p>
      @endif
    @else
      <x-notice kind="ok">{{ t($p.'allOpen') }}</x-notice>
    @endif
  @endif

@elseif ($kind === 'region')
  @php $e = $item; @endphp
  <x-kicker>{{ t($p.'modalRegions') }}</x-kicker>
  <h1 class="s-title" id="k07-modal-title">{{ $e ? t($p.'editRegionTitle', ['name' => $e['name']]) : t($p.'newRegion') }}</h1>
  <x-notice kind="info">{{ $e ? t($p.'regionClosedInfo') : t($p.'regionNewInfo') }}</x-notice>
  <x-form :action="$base.'/bolge'" name="region" :submit="t($p.'saveRegion')">
    <div class="f-row">
      @if ($e)
        <input type="hidden" name="code" value="{{ $e['code'] }}">
        <x-field name="codeShown" id="f-region-code" :label="t($p.'regionCode')" :value="$e['code']" :help="t($p.'regionCodeLocked')" disabled/>
      @else
        <x-field name="code" id="f-region-code" :label="t($p.'regionCode').' *'" :help="t($p.'regionCodeHelp')" :placeholder="t($p.'regionCodePlaceholder')" maxlength="2" autofocus/>
      @endif
      <x-field name="name" :label="t($p.'regionName').' *'" :placeholder="t($p.'regionNamePlaceholder')" maxlength="80" :value="$e['name'] ?? null"/>
    </div>
    <div class="f-row">
      <x-field name="timezone" type="select" :label="t($p.'timezone').' *'" :options="array_combine($timezones, $timezones)" :value="$e['timezone'] ?? 'Europe/Istanbul'"/>
      <x-field name="defaultLanguage" type="select" :label="t($p.'defaultLanguage').' *'" :help="t($p.'regionDefaultHelp')"
        :options="$byCode->mapWithKeys(fn ($x) => [$x['code'] => $x['name'].' ('.$x['code'].')'])->all()" :value="$e['defaultLanguage'] ?? $d['defaultLanguage']"/>
    </div>
    <div class="f-row">
      <x-field name="minAccountAge" type="number" :label="t($p.'minAccountAge').' *'" :value="$e['minAccountAge'] ?? 13" min="6" max="21"/>
      <x-field name="guardianUntilAge" type="number" :label="t($p.'guardianUntilAge').' *'" :value="$e['guardianUntilAge'] ?? 18" min="6" max="21"/>
      <x-field name="penNameRequiredUntilAge" type="number" :label="t($p.'penNameUntil').' *'" :value="$e['penNameRequiredUntilAge'] ?? 18" min="6" max="21"/>
      <x-field name="fullVoteMinAge" type="number" :label="t($p.'fullVoteAge').' *'" :value="$e['fullVoteMinAge'] ?? 16" min="6" max="21"/>
    </div>
    <p class="f-help">{{ t($p.'ageRule') }}</p>
    <x-group name="channels" :legend="t($p.'channels').' *'">
      <x-check name="channels[]" value="email" :label="t($p.'ch_email')" :checked="$e ? in_array('email', $e['channels'], true) : true"/>
      <x-check name="channels[]" value="phone" :label="t($p.'ch_phone')" :checked="$e && in_array('phone', $e['channels'], true)"/>
    </x-group>
    <div class="f-row">
      <x-field name="dataResidency" :label="t($p.'residency').' *'" :help="t($p.'residencyHelp')" :placeholder="t($p.'residencyPlaceholder')" maxlength="40" :value="$e['dataResidency'] ?? null"/>
      <x-field name="legalReviewedAt" type="date" :label="t($p.'legalReviewedAt')" :value="($e['legalReviewedAt'] ?? null)?->format('Y-m-d')"/>
    </div>
    <x-slot:secondary><a class="q-outline" href="{{ $base }}">{{ t($p.'cancel') }}</a></x-slot:secondary>
  </x-form>

@else
  @php
    $isLang = $kind === 'deleteLanguage';
    $blocked = $isLang ? ($item['isDefault'] ? t($p.'isDefaultBlock', ['name' => $item['name']]) : null)
                       : ($item['isOpen'] ? t($p.'isOpenBlock', ['name' => $item['name']]) : null);
    $uses = $item['usage']['total'] > 0 ? t($p.($isLang ? 'inUseLanguage' : 'inUseRegion'), ['name' => $item['name'], 'uses' => $LS::usageText($item['usage'])]) : null;
  @endphp
  @if ($blocked || $uses)
    <h1 class="s-title" id="k07-modal-title">{{ t($p.'cannotDeleteTitle', ['name' => $item['name']]) }}</h1>
    <x-notice kind="warn">{{ trim(($uses ?? '').' '.($blocked ?? '')) }}</x-notice>
    @if ($uses)<p class="yn-soft">{{ t($p.($isLang ? 'moveFirstLanguage' : 'moveFirstRegion')) }}</p>@endif
    <div class="q-actions"><a class="q-outline" href="{{ $base }}">{{ t($p.'closeModal') }}</a></div>
  @else
    <h1 class="s-title" id="k07-modal-title">{{ t($p.($isLang ? 'deleteLanguageTitle' : 'deleteRegionTitle'), ['name' => $item['name']]) }}</h1>
    <x-form-error/>
    <p class="yn-text">{{ t($p.($isLang ? 'deleteLanguageConsequence' : 'deleteRegionConsequence'), ['name' => $item['name'], 'code' => $item['code']]) }}</p>
    <form method="POST" action="{{ $base.($isLang ? '/dil-sil' : '/bolge-sil') }}" class="q-actions">
      @csrf
      <input type="hidden" name="code" value="{{ $item['code'] }}">
      <button type="submit" class="q-danger-fill">{{ t($p.($isLang ? 'confirmDeleteLanguage' : 'confirmDeleteRegion')) }}</button>
      <a class="q-outline" href="{{ $base }}">{{ t($p.'cancel') }}</a>
    </form>
  @endif
@endif

</div>
</div>
@endif
@endsection
