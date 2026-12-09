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
@endphp
@extends('layouts.app', ['title' => t($p.'metaTitle', ['code' => $w['blindCode']]), 'mainClass' => 's-wide', 'styles' => ['studio', 'judging'], 'noindex' => true])
@section('content')
@include('panel.crumbs', ['items' => [[$final ? t($p.'toFinal') : t($p.'toWorks'), $final ? href('J-05') : href('J-02')]]])
<p class="s-small">{{ t($p.'meta', ['code' => $w['blindCode'], 'category' => trim(view('judging.cat', ['c' => $w])->render())]) }}@if ($w['closesAt']) · {{ t($p.'closes', ['at' => \App\Support\Fmt::dateTime($w['closesAt'], 'd MMMM')]) }}@endif</p>
<h1 class="s-title">{{ $w['title'] }}</h1>
@if ($saved)<p class="s-warn" role="status">{{ t($p.'saved') }}</p>@endif
@if ($w['state'] === 'submitted' && $w['submittedAt'])<p><x-status-label kind="green">{{ t($p.'submitted', ['at' => \App\Support\Fmt::dateTime($w['submittedAt'], 'd MMMM')]) }}</x-status-label></p>@endif
@if ($w['state'] === 'recusal_pending')<p><x-status-label kind="yellow">{{ t($p.'recusalPending') }}</x-status-label></p>@endif
<div class="jd-split">
  <article>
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
  <aside class="jd-aside">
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
</div>
@endsection
