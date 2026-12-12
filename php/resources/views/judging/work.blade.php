{{-- J-03 Eser okuma ve puanlama. Metin kör: yalnızca kod ve eserin kendi başlığı; yazar, rumuz, okur puanı ve yorumlar yoktur.
     Kaynak doğrulaması yalnızca sayı olarak. Puan gönderilince kilitlenir. Ağırlıklı toplam kayıtlı değerlerden hesaplanır. --}}
@php
  $p = 'judging.work.';
  $sp = 'judging.score.';
  $v = $w['values'] ?? [];
  $final = $w['stage'] === 'final';
  $ro = $w['readOnly'];
  $cols = array_keys(\App\Modules\Judging\Results::COLS);
  $entered = count(array_filter($cols, fn ($c) => is_numeric($v[$c] ?? null)));
  $total = \App\Modules\Judging\Results::weightedTotal(array_map(fn ($x) => is_numeric($x) ? (float) $x : null, $v), $w['weights']);
  $num = fn ($n) => \App\Support\Fmt::number($n, 3);
  $action = href('J-03', ['blindCode' => $w['blindCode']]);
  $noteUrl = $action.'/not'.($final ? '?asama=final' : '');
  $short = fn ($x) => mb_strlen($x) > 90 ? mb_substr($x, 0, 90).'…' : $x;
@endphp
@extends('layouts.app', ['title' => t($p.'metaTitle', ['code' => $w['blindCode']]), 'mainClass' => 'ed-desk', 'styles' => ['studio', 'judging', 'notes'], 'scripts' => ['notes'], 'noindex' => true])
@section('content')
@include('panel.crumbs', ['items' => [[$final ? t($p.'toFinal') : t($p.'toWorks'), $final ? href('J-05') : href('J-02')]]])
<p class="s-small">{{ t($p.'meta', ['code' => $w['blindCode'], 'category' => trim(view('judging.cat', ['c' => $w])->render())]) }}@if ($w['closesAt']) · {{ t($p.'closes', ['at' => \App\Support\Fmt::dateTime($w['closesAt'], 'd MMMM')]) }}@endif</p>
<h1 class="s-title">{{ $w['title'] }}</h1>
@if ($saved)<p class="s-warn" role="status">{{ t($p.'saved') }}</p>@endif
@if ($w['state'] === 'submitted' && $w['submittedAt'])<p><x-status-label kind="green">{{ t($p.'submitted', ['at' => \App\Support\Fmt::dateTime($w['submittedAt'], 'd MMMM')]) }}</x-status-label></p>@endif
@if ($w['state'] === 'recusal_pending')<p><x-status-label kind="yellow">{{ t($p.'recusalPending') }}</x-status-label></p>@endif
<div class="ed-layout ed-layout-wide-left" data-anno-root data-anno-mode="range" @unless ($ro) data-anno-url="{{ $noteUrl }}" @endunless
  data-l-saving="{{ t('notes.saving') }}" data-l-error="{{ t('notes.saveError') }}" data-l-quote="{{ t('notes.quote', ['text' => '{text}']) }}"
  data-l-kick="{{ t('notes.judgeNote') }}" data-l-remove="{{ t('notes.remove') }}">
  <aside class="ed-left jd-aside">
    <x-form :action="$action" name="score" :submit="$ro ? null : t($sp.'submit')">
      @if ($final)<input type="hidden" name="asama" value="final">@endif
      <fieldset class="jd-fieldset" @disabled($ro)>
        <legend class="jd-legend">{{ t($sp.'title') }}</legend>
        @foreach ($cols as $c)
          <x-field :name="$c" type="number" :label="t($sp.'c_'.$c).' * · '.t($sp.'weight', ['pct' => round($w['weights'][$c] * 100)])" :value="$v[$c] ?? null" :help="t($sp.'h_'.$c)" min="0" max="100" step="0.5" inputmode="decimal"/>
        @endforeach
        <p class="jd-total">{{ $entered === count($cols) ? t($sp.'total', ['total' => $num($total)]) : t($sp.'totalPartial', ['total' => $num($total), 'n' => $entered]) }}</p>
        <x-check name="seriousAccuracyError" :label="t($sp.'accuracyError')" :checked="! empty($v['seriousAccuracyError'])"/>
        <p class="jd-warn">{{ t($sp.'accuracyWarning') }}</p>
        <x-field name="accuracyErrorNote" type="textarea" :label="t($sp.'accuracyNote')" :value="$v['accuracyErrorNote'] ?? null" rows="3" maxlength="2000"/>
        <x-field name="rationale" type="textarea" :label="t($sp.'rationale').' *'" :value="$v['rationale'] ?? null" :help="t($sp.'rationaleHelp', ['n' => \App\Modules\Judging\Results::RATIONALE_MIN])" rows="4" maxlength="2000"/>
        <x-check name="shareWithAuthor" :label="t($sp.'share')" :checked="! empty($v['shareWithAuthor'])"/>
        @if ($final)<x-field name="committeeNote" type="textarea" :label="t($sp.'committeeNote')" :value="$v['committeeNote'] ?? null" rows="3" maxlength="2000"/>@endif
      </fieldset>
      <x-slot:secondary>@unless ($ro)<x-text-link submit name="intent" value="draft">{{ t($sp.'draft') }}</x-text-link>@endunless</x-slot:secondary>
    </x-form>
    <p class="s-small">{{ t($sp.'lockNote') }}</p>
    @if (! $final && $w['state'] !== 'recusal_pending' && ! $ro)
      <p class="s-small"><x-text-link :href="href('J-04', ['blindCode' => $w['blindCode']])">{{ t($p.'recuse') }}</x-text-link></p>
    @endif
  </aside>
  <div class="ed-center">
    <div class="ed-sheet" data-anno-edge>
      <article class="ed-page jd-text" data-anno-text>
    @foreach ($w['parts'] as $part)
      <section>
        @if (count($w['parts']) > 1)<h2 class="jd-part-title">{{ $part['title'] ? t($p.'part', ['n' => $part['partNo'], 'title' => $part['title']]) : t($p.'partNo', ['n' => $part['partNo']]) }}</h2>@endif
        <x-prose :doc="$part['body']" dir="ltr" />
      </section>
    @endforeach
    <section class="s-section">
      <h2 class="s-heading">{{ t($p.'citationsTitle') }}</h2>
      <p class="s-text">{{ $w['citations']['total'] === 0 ? t($p.'noCitations') : t($p.'citations', $w['citations']) }}</p>
    </section>
  </article>
    </div>
  </div>
  <aside class="ed-notes nt-list" data-anno-list aria-label="{{ t('notes.label') }}">
    @unless ($ro)<p class="nt-hint" data-anno-empty>{{ t('notes.hint') }}</p>@endunless
    @foreach ($w['notes'] as $n)
      <div class="nt-note nt-blue" data-anno data-anno-kind="jd" data-id="{{ $n['id'] }}" data-start="{{ $n['start'] }}" data-end="{{ $n['end'] }}" data-excerpt="{{ $n['excerpt'] }}" tabindex="-1">
        <span class="nt-kick">{{ t('notes.judgeNote') }}</span>
        <span class="nt-saved" data-anno-saved aria-live="polite"></span>
        <p class="nt-quote">{{ t('notes.quote', ['text' => $short($n['excerpt'])]) }}</p>
        @if ($ro)
          <p class="nt-body">{{ $n['note'] }}</p>
        @else
          <label class="sr-only" for="nt-{{ $n['id'] }}">{{ t('notes.noteField') }}</label>
          <textarea id="nt-{{ $n['id'] }}" class="nt-input" data-anno-input maxlength="1000" placeholder="{{ t('notes.placeholder') }}">{{ $n['note'] }}</textarea>
          <div class="nt-actions"><button type="button" class="q-text-link" data-anno-remove>{{ t('notes.remove') }}</button></div>
        @endif
      </div>
    @endforeach
    @unless ($ro)
      <template data-anno-template>
        <div class="nt-note nt-blue" data-anno data-anno-kind="jd" tabindex="-1">
          <span class="nt-kick">{{ t('notes.newNote') }}</span>
          <span class="nt-saved" data-anno-saved aria-live="polite"></span>
          <p class="nt-quote" data-anno-quote></p>
          <textarea class="nt-input" data-anno-input maxlength="1000" aria-label="{{ t('notes.noteField') }}" placeholder="{{ t('notes.placeholder') }}"></textarea>
          <div class="nt-actions"><button type="button" class="q-text-link" data-anno-remove>{{ t('notes.cancel') }}</button></div>
        </div>
      </template>
    @endunless
    <p class="nt-hint">{{ t('notes.judgePrivate') }}</p>
  </aside>
  <svg class="nt-wires" data-anno-wires aria-hidden="true" focusable="false"></svg>
</div>
@endsection
