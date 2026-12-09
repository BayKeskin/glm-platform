{{-- V-03 Onaylar. Bekleyen talepler ve verilmiş onaylar. Her talep için onay ve ret ikincil eylemdir; ekranda vurgu
     renkli düğme yoktur. Süresi geçen talep listeden düşer ve "yanıtsız" sayılır (izin yok). --}}
@php($date = fn ($v) => \App\Support\Fmt::dateTime($v, 'd MMMM y'))
@extends('layouts.app', ['title' => t('guardian.approvals.title'), 'mainClass' => 'r-page', 'noindex' => true])
@section('content')
<x-kicker>{{ t('guardian.approvals.kicker') }} · <x-text-link :href="href('V-01')">{{ t('guardian.approvals.panel') }}</x-text-link></x-kicker>
<h1 class="r-title">{{ t('guardian.approvals.title') }}</h1>
<x-form-error/>

<h2 class="r-section-title">{{ t('guardian.approvals.pendingTitle') }}</h2>
@if (! $a['requests'])
  <p class="r-small">{{ t('guardian.approvals.noPending') }}</p>
@else
  <ul class="r-plain">
    @foreach ($a['requests'] as $r)
      <li class="r-card">
        <span class="r-card-title">{{ $r['title'] }}</span>
        <span class="r-small">{{ t('guardian.approvals.forChild', ['child' => $r['childPenName']]) }}@if ($r['dueAt']) · {{ t('guardian.approvals.due', ['date' => $date($r['dueAt'])]) }}@endif</span>
        @if ($r['detail'])<span class="r-small">{{ $r['detail'] }}</span>@endif
        <div class="r-inline">
          <form method="post" action="{{ href('V-03') }}/karar" class="f-form">
            @csrf
            <input type="hidden" name="requestId" value="{{ $r['id'] }}">
            <input type="hidden" name="decision" value="approve">
            @if ($r['kind'] === 'public_name')
              <x-field name="announceName" :label="t('guardian.approvals.announceName')" :help="t('guardian.approvals.announceHelp')" :value="$r['announceName']" maxlength="120"/>
            @endif
            <x-text-link submit>{{ t('guardian.approvals.approve') }}</x-text-link>
          </form>
          <form method="post" action="{{ href('V-03') }}/karar">
            @csrf
            <input type="hidden" name="requestId" value="{{ $r['id'] }}">
            <input type="hidden" name="decision" value="reject">
            <x-text-link submit>{{ t('guardian.approvals.reject') }}</x-text-link>
          </form>
        </div>
      </li>
    @endforeach
  </ul>
@endif
<p class="r-small">{{ t('guardian.approvals.defaultNote') }}</p>
<x-rule/>

<h2 class="r-section-title">{{ t('guardian.approvals.givenTitle') }}</h2>
@if (! $a['given'])
  <p class="r-small">{{ t('guardian.approvals.noGiven') }}</p>
@else
  <ul class="r-plain">
    @foreach ($a['given'] as $g)
      <li class="r-card">
        <span class="r-card-title">{{ $g['title'] }}</span>
        <span class="r-small">{{ t('guardian.approvals.givenMeta', ['child' => $g['childPenName'], 'date' => $date($g['grantedAt'])]) }}</span>
        <x-confirm-action :action="href('V-03').'/geri-al'" :label="t('guardian.approvals.revoke')"
          :consequence="t($g['type'] === 'link' ? 'guardian.approvals.revokeLinkConsequence' : 'guardian.approvals.revokeConsequence', ['child' => $g['childPenName']])"
          :confirm="t('guardian.approvals.revokeConfirm')" :cancel="t('guardian.approvals.cancel')">
          <input type="hidden" name="type" value="{{ $g['type'] }}">
          <input type="hidden" name="id" value="{{ $g['id'] }}">
          @if ($g['type'] === 'link')
            <fieldset class="r-confirm">
              <legend class="r-small">{{ t('guardian.approvals.worksChoice') }}</legend>
              <x-check type="radio" name="works" value="keep" :label="t('guardian.approvals.keepWorks')" :checked="true"/>
              <x-check type="radio" name="works" value="remove" :label="t('guardian.approvals.removeWorks')"/>
            </fieldset>
          @endif
        </x-confirm-action>
      </li>
    @endforeach
  </ul>
@endif
@endsection
