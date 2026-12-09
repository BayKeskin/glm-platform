{{-- V-05 Küçük Kalemler gönderimi (B9). Doğrulanmış öğretmen öğrencisinin, onaylı veli kendi çocuğunun yazısını gönderir.
     Öğretmen gönderiminde veli onayı bağlantıyla istenir; inceleme pedagog editördedir. --}}
@php
  $p = 'faz2.submit.';
  $roles = array_values(array_filter([$d['teacher'] ? ['teacher', t($p.'asTeacher')] : null, $d['guardian'] ? ['guardian', t($p.'asGuardian')] : null]));
  $kind = fn ($s) => match ($s) { 'published' => 'green', 'changes_requested', 'awaiting_guardian' => 'yellow', 'in_review', 'withdrawn' => 'secondary', default => 'red' };
@endphp
@extends('layouts.app', ['title' => t($p.'title'), 'mainClass' => 's-wide', 'styles' => ['studio'], 'noindex' => true])
@section('content')
<h1 class="s-title">{{ t($p.'title') }}</h1>
<x-form-error name="page"/>
@if ($sent)<p role="status" class="s-small">{{ t($p.'sent') }}</p>@endif
@if (! $d['adult'])
  <p class="s-warn">{{ t($p.'minor') }}</p>
@elseif (! $d['teacher'])
  <p class="s-small">{{ t($p.'notTeacher') }} <x-text-link :href="href('V-04')">{{ t($p.'toTeacher') }}</x-text-link></p>
@endif
@if ($d['adult'] && ! $d['guardian'])<p class="s-small">{{ t($p.'notGuardian') }}</p>@endif

@if ($d['entries'])
  <section class="s-section">
    <h2 class="s-heading">{{ t($p.'entriesTitle') }}</h2>
    <ul class="s-list">
      @foreach ($d['entries'] as $e)
        <li class="s-item">
          <span class="s-text">{{ $e['title'] }} <x-status-label :kind="$kind($e['status'])">{{ t($p.'status_'.$e['status']) }}</x-status-label></span>
          <span class="s-small">{{ t($p.'entryLine', ['name' => $e['childPenName'], 'age' => $e['childAge'], 'date' => \App\Support\Fmt::dateTime($e['createdAt'], 'd MMMM')]) }}</span>
          @if ($e['note'])<span class="s-small">{{ $e['note'] }}</span>@endif
          @if (! in_array($e['status'], ['withdrawn', 'guardian_declined', 'rejected'], true))
            <x-confirm-action :action="href('V-05').'/kaldir'" :label="t($p.'withdraw')" :consequence="t($p.'withdrawConsequence')" :confirm="t($p.'withdrawConfirm')" :cancel="t($p.'cancel')">
              <input type="hidden" name="workId" value="{{ $e['workId'] }}">
            </x-confirm-action>
          @endif
          @if ($e['status'] === 'changes_requested')
            <x-form :action="href('V-05').'/duzelt'" :name="'re-'.$e['workId']" :submit="t($p.'resubmit')" submit-as-link>
              <input type="hidden" name="workId" value="{{ $e['workId'] }}">
              <x-field name="text" type="textarea" :label="t($p.'text')" :value="$e['text']" rows="8"/>
            </x-form>
          @endif
        </li>
      @endforeach
    </ul>
  </section>
@endif

@if ($roles)
  <section class="s-section">
    <h2 class="s-heading">{{ t($p.'formTitle') }}</h2>
    <p class="s-small">{{ t($p.'formNote', ['max' => $d['maxAge']]) }}</p>
    <x-form :action="href('V-05')" name="submit" :submit="t($p.'submit')">
      <x-group name="as" :legend="t($p.'as').' *'">
        @foreach ($roles as $i => [$v, $l])<x-check type="radio" name="as" :value="$v" :label="$l" :checked="$i === 0"/>@endforeach
      </x-group>
      <x-field name="childPenName" :label="t($p.'childPenName').' *'" :help="t($p.'childPenNameHelp')"/>
      <x-field name="childAge" type="number" :label="t($p.'childAge').' *'" min="3" :max="$d['maxAge']"/>
      <x-field name="title" :label="t($p.'workTitle').' *'"/>
      <x-field name="genre" type="select" :label="t($p.'genre').' *'" :options="collect($d['genres'])->mapWithKeys(fn ($g) => [$g => t('genreNoun.'.$g)])->all()"/>
      <x-field name="text" type="textarea" :label="t($p.'text').' *'" rows="12"/>
      <x-field name="guardianContact" :label="t($p.'guardianContact')" :help="t($p.'guardianHelp')"/>
      <x-check name="ownWork" :label="t($p.'ownWork').' *'"/>
    </x-form>
  </section>
@endif
@endsection
