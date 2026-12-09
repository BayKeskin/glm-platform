{{-- H-14 Verilerim ve hesap silme. Kopya ve düzeltme isteği tek formdur; silme, sonucunu yazan ayrı bir adımdır
     (?islem=sil). Veli, çocuğu adına buraya ?cocuk=<bağ> ile gelir (A5). --}}
@php
  $date = fn ($v) => \App\Support\Fmt::dateTime($v, 'd MMMM y');
  $here = href('H-14', [], ['cocuk' => $child]);
  $resultKind = ['open' => 'yellow', 'in_progress' => 'yellow', 'completed' => 'green', 'rejected' => 'red', 'withdrawn' => 'secondary'];
@endphp
@extends('layouts.app', ['title' => t('guardian.data.title'), 'mainClass' => 'r-page', 'noindex' => true])
@section('content')
@if ($erase)
  <x-kicker>{{ t('guardian.data.kicker') }}</x-kicker>
  <h1 class="r-title">{{ t('guardian.data.eraseTitle') }}</h1>
  <p class="r-body">{{ t('guardian.data.eraseConsequence', ['days' => $d['waitDays']]) }}</p>
  @if ($d['notices']['competingWork'])<p class="r-body">{{ t('guardian.data.noticeCompeting') }}</p>@endif
  <p class="r-body">{{ t('guardian.data.noticeAnthology') }}</p>
  @if ($d['notices']['openCase'])<p class="r-body">{{ t('guardian.data.noticeCase') }}</p>@endif
  <x-form :action="href('H-14')" name="erase" :submit="t('guardian.data.eraseSend')" submit-as-link>
    <input type="hidden" name="kind" value="erase">
    @if ($child)<input type="hidden" name="cocuk" value="{{ $child }}">@endif
    <x-group name="worksChoice" :legend="t('guardian.data.worksChoice')">
      <x-check type="radio" name="worksChoice" value="keep_pen_name" :label="t('guardian.data.keepWorks')" :checked="true"/>
      <x-check type="radio" name="worksChoice" value="remove" :label="t('guardian.data.removeWorks')"/>
    </x-group>
    <x-field name="password" type="password" :label="t('guardian.data.password')" autocomplete="current-password" required/>
    <x-slot:secondary><x-text-link :href="$here">{{ t('guardian.data.cancel') }}</x-text-link></x-slot:secondary>
  </x-form>
@else
  <x-kicker>{{ $d['forChild'] ? t('guardian.data.kickerChild', ['child' => $d['forChild']]) : t('guardian.data.kicker') }}</x-kicker>
  <h1 class="r-title">{{ t('guardian.data.title') }}</h1>
  @if ($requested)<p class="r-body" role="status">{{ t('guardian.data.requested') }}</p>@endif

  <h2 class="r-section-title">{{ t('guardian.data.holdTitle') }}</h2>
  <ul class="r-plain">@foreach ($d['holdings'] as $h)<li class="r-row">{{ t('guardian.data.hold.'.$h) }}</li>@endforeach</ul>

  <h2 class="r-section-title">{{ t('guardian.data.consentsTitle') }}</h2>
  @if (! $d['consents'])
    <p class="r-small">{{ t('guardian.data.noConsents') }}</p>
  @else
    <ul class="r-plain">
      @foreach ($d['consents'] as $c)
        <li class="r-card">
          <span class="r-card-title">{{ $c['title'] }}</span>
          <span class="r-small">{{ t('guardian.data.consentMeta', ['version' => $c['version'], 'date' => $date($c['grantedAt'])]) }}</span>
          @if ($c['revocable'])
            <x-confirm-action :action="href('H-14').'/onay-geri-al'" :label="t('guardian.data.revoke')" :consequence="t('guardian.data.revokeConsequence')" :confirm="t('guardian.data.revokeConfirm')" :cancel="t('guardian.data.cancel')">
              <input type="hidden" name="id" value="{{ $c['id'] }}">
            </x-confirm-action>
          @endif
        </li>
      @endforeach
    </ul>
  @endif
  @if ($d['forChild'] || $d['erasureByGuardianOnly'])<p class="r-small">{{ t('guardian.data.childConsentNote') }}</p>@endif

  <h2 class="r-section-title">{{ t('guardian.data.requestsTitle') }}</h2>
  @if (! $d['requests'])
    <p class="r-small">{{ t('guardian.data.noRequests') }}</p>
  @else
    <ul class="r-plain">
      @foreach ($d['requests'] as $r)
        <li class="r-card">
          <span class="r-card-title">{{ t('guardian.data.kind.'.$r['kind']) }} <x-status-label :kind="$resultKind[$r['status']] ?? 'secondary'">{{ t('guardian.data.status.'.$r['status']) }}</x-status-label></span>
          <span class="r-small">{{ t('guardian.data.requestMeta', ['date' => $date($r['requestedAt']), 'due' => $date($r['dueAt'])]) }}</span>
          @if ($r['canWithdraw'])
            <form method="post" action="{{ href('H-14') }}/vazgec">
              @csrf
              <input type="hidden" name="id" value="{{ $r['id'] }}">
              @if ($child)<input type="hidden" name="cocuk" value="{{ $child }}">@endif
              <x-text-link submit>{{ t('guardian.data.withdraw') }}</x-text-link>
            </form>
          @endif
        </li>
      @endforeach
    </ul>
  @endif
  <x-rule/>

  <h2 class="r-section-title">{{ t('guardian.data.newTitle') }}</h2>
  <x-form :action="href('H-14')" name="data" :submit="t('guardian.data.send')">
    @if ($child)<input type="hidden" name="cocuk" value="{{ $child }}">@endif
    <x-group name="kind" :legend="t('guardian.data.kindLegend')">
      <x-check type="radio" name="kind" value="export" :label="t('guardian.data.kind.export')" :checked="true"/>
      <x-check type="radio" name="kind" value="rectify" :label="t('guardian.data.kind.rectify')"/>
    </x-group>
    <x-field name="detail" :label="t('guardian.data.detail')" :help="t('guardian.data.detailHelp')" maxlength="2000"/>
    <x-field name="password" type="password" :label="t('guardian.data.password')" :help="t('guardian.data.passwordHelp')" autocomplete="current-password" required/>
  </x-form>
  @if ($d['erasureByGuardianOnly'])
    <p class="r-small">{{ t('guardian.data.eraseByGuardian') }}</p>
  @else
    <p><x-text-link :href="href('H-14', [], ['cocuk' => $child, 'islem' => 'sil'])">{{ t('guardian.data.eraseStart') }}</x-text-link></p>
  @endif
  @if ($d['forChild'])<p><x-text-link :href="href('V-01')">{{ t('guardian.data.backToPanel') }}</x-text-link></p>@endif
@endif
@endsection
