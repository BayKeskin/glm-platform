{{--
  Y-03 Karar formu. Metnin sonu okunmadıysa form yerine uyarı çıkar; kayıt sunucuda da reddedilir.
  Betiksiz bütün alanlar görünür ve sunucu seçilen karara göre zorunluları denetler; review.js seçilen karara
  ait olmayan alanları gizler ve hazır kalıbı not alanına yazar.
--}}
@php
  $back = href('Y-02', ['submissionId' => $c['submissionId']]);
  $pick = ['' => t('review.decide.pick')];
  $old = old('outcome');
@endphp
@extends('layouts.app', ['title' => t('review.decide.metaTitle'), 'mainClass' => 's-page', 'styles' => ['studio', 'review'], 'scripts' => ['review'], 'noindex' => true])
@section('content')
@include('panel.crumbs', ['items' => [[t('review.decide.back'), $back]]])
<x-kicker>{{ t('review.decide.kicker', ['no' => $c['partNo']]) }}</x-kicker>
<h1 class="s-title">{{ $c['workTitle'] }}</h1>
@if (! $c['readEnded'])
  <p class="s-warn" role="alert">{{ t('review.decide.readFirst') }}</p>
@else
  <p class="s-small">{{ t('review.decide.intro') }}</p>
  <x-form :action="href('Y-03', ['submissionId' => $c['submissionId']])" name="decide" :submit="t('review.decide.submit')" data-decision-form>
    <x-group name="outcome" :legend="t('review.decide.decision')">
      @foreach ($c['outcomes'] as $o)
        <span class="rv-cell">
          <x-check type="radio" name="outcome" :value="$o" :label="t('review.outcome.'.$o)"/>
          <span class="s-small">{{ t('review.decide.outcomeHint_'.$o) }}</span>
        </span>
      @endforeach
    </x-group>

    <div class="rv-column" data-for="reject">
      <p class="s-small">{{ $c['willEscalate'] ? t('review.decide.willEscalate', ['n' => $c['rejectsInSeason'] + 1]) : t('review.decide.rejects', ['n' => $c['rejectsInSeason']]) }}</p>
    </div>
    @if ($c['changeRequests'] > 0)
      <div class="rv-column" data-for="request_changes"><p class="s-small">{{ t('review.decide.changeCount', ['n' => $c['changeRequests']]) }}</p></div>
    @endif
    @if (in_array('request_changes', $c['outcomes'], true) || in_array('reject', $c['outcomes'], true))
      <div class="rv-column" data-for="request_changes reject">
        <x-field type="select" name="reasonCode" :label="t('review.decide.guideCode').' *'" :options="$pick + collect($c['guide'])->mapWithKeys(fn ($g) => [$g['code'] => $g['code'].' · '.$g['title']])->all()"/>
        <div class="rv-templates">
          <span class="s-small">{{ t('review.decide.templates') }}</span>
          <x-text-link data-template="{{ t('review.decide.tpl_changes') }}" data-for="request_changes">{{ t('review.decide.tpl_changes') }}</x-text-link>
          <x-text-link data-template="{{ t('review.decide.tpl_reject') }}" data-for="reject">{{ t('review.decide.tpl_reject') }}</x-text-link>
        </div>
        <x-field type="textarea" name="noteToAuthor" :label="t('review.decide.noteToAuthor').' *'" rows="5" maxlength="2000" data-note/>
      </div>
    @endif
    @if (in_array('change_level', $c['outcomes'], true))
      <div class="rv-column" data-for="change_level">
        <x-field type="select" name="newLevel" :label="t('review.decide.newLevel').' *'" :options="$pick + collect($c['levels'])->reject(fn ($l) => $l['code'] === $c['level'])->mapWithKeys(fn ($l) => [$l['code'] => t('review.level.'.$l['code']).($l['open'] ? '' : ' '.t('review.decide.levelClosed'))])->all()"/>
        <x-field type="textarea" name="levelReason" :label="t('review.decide.levelReason').' *'" maxlength="1000"/>
      </div>
    @endif
    @if (in_array('escalate', $c['outcomes'], true))
      <div class="rv-column" data-for="escalate">
        <x-field type="select" name="escalateReason" :label="t('review.decide.escalateReason').' *'" :options="$pick + collect(['religious_dispute', 'borderline', 'repeat_violation', 'other'])->mapWithKeys(fn ($x) => [$x => t('review.decide.er_'.$x)])->all()"/>
        <x-check name="urgent" :label="t('review.decide.urgent')"/>
        <x-field type="textarea" name="boardNote" :label="t('review.decide.boardNote').' *'" maxlength="2000"/>
      </div>
    @endif
    <x-field type="textarea" name="internalNote" :label="t('review.decide.internalNote')" maxlength="2000" rows="2"/>
    <x-slot:secondary><x-text-link :href="$back">{{ t('review.decide.cancel') }}</x-text-link></x-slot:secondary>
  </x-form>
@endif
@endsection
