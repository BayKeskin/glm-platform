{{--
  Y-02 İnceleme ekranı: sol metin ve işaretler, sağ tarama raporu; altta eser bilgisi ve yazarın geçmişi.
  Metin, işaret sınırlarından parçalara bölünür; her parça başlangıç konumunu (karakter) data-start ile taşır.
  review.js: seçimi konuma çevirip pasaj formunu doldurur, metnin sonu görülünce "okundu" bildirir.
  Betiksiz: metnin altındaki "Sonuna geldim" bağlantısı aynı bildirimi yapar.
--}}
@php
  $date = fn ($x) => \App\Support\Fmt::dateTime($x, 'd MMMM HH:mm');
  $flagKind = fn ($f) => in_array($f, ['green', 'yellow', 'red'], true) ? $f : 'secondary';
  $findings = $d['report']['findings'] ?? [];
  $aiParts = array_filter([$d['ai']['spellcheck'] ? t('review.inspect.ai_spellcheck') : null,
      $d['ai']['ideation'] ? t('review.inspect.ai_ideation') : null, $d['ai']['other'] ? t('review.inspect.ai_other') : null]);
  $segments = [];
  if ($d['text'] !== null) {
      $len = mb_strlen($d['text']);
      $marks = [];
      foreach ($findings as $f) {
          if (isset($f['start'], $f['end'])) { $marks[] = ['s' => (int) $f['start'], 'e' => (int) $f['end'], 'sev' => $f['severity'] ?? null]; }
      }
      foreach ($d['passages'] as $p) { $marks[] = ['s' => $p['start'], 'e' => $p['end'], 'passage' => true]; }
      $cuts = [0 => true, $len => true];
      foreach ($marks as $m) { $cuts[max(0, min($len, $m['s']))] = true; $cuts[max(0, min($len, $m['e']))] = true; }
      $pts = array_keys($cuts); sort($pts);
      for ($i = 0; $i < count($pts) - 1; $i++) {
          [$a, $b] = [$pts[$i], $pts[$i + 1]];
          $on = array_filter($marks, fn ($m) => $m['s'] <= $a && $m['e'] >= $b);
          $sev = collect($on)->pluck('sev')->filter()->first();
          $segments[] = ['start' => $a, 'text' => mb_substr($d['text'], $a, $b - $a), 'sev' => $sev,
              'passage' => collect($on)->contains(fn ($m) => ! empty($m['passage']))];
      }
  }
  $base = href('Y-02', ['submissionId' => $d['submissionId']]);
@endphp
@extends('layouts.app', ['title' => t('review.inspect.metaTitle'), 'mainClass' => 'ed-desk', 'styles' => ['studio', 'review', 'notes'], 'scripts' => $d['mine'] ? ['review', 'notes'] : ['notes'], 'noindex' => true])
@section('content')
@include('panel.crumbs', ['items' => [[t('review.inspect.toQueue'), href('Y-01')], [t('review.inspect.toGuide'), href('Y-10')]]])
<x-kicker>{{ t('review.inspect.kicker', ['kind' => t('review.kind.'.$d['kind']), 'no' => $d['partNo']]) }}</x-kicker>
<h1 class="s-title">{{ $d['workTitle'] }}</h1>
<p class="s-small">{{ t('review.inspect.by', ['pen' => $d['penName']]) }} · {{ t('review.inspect.meta', ['genre' => t('review.genre.'.$d['genre']), 'level' => t('review.level.'.$d['level']), 'words' => \App\Support\Fmt::number($d['words']), 'lang' => t('review.language.'.$d['language'])]) }}</p>
<x-form-error name="page"/>

@if (! $d['mine'] && $d['status'] === 'queued_review')
  <form method="post" action="{{ $base }}/al">@csrf<input type="hidden" name="_form" value="page"><x-text-link submit>{{ t('review.inspect.take') }}</x-text-link></form>
@endif
@if ($d['lock'])
  <p class="{{ $d['lock']['warn'] ? 's-warn' : 's-small' }}" @if($d['lock']['warn']) role="alert" @endif>{{ t($d['lock']['warn'] ? 'review.inspect.lockWarn' : 'review.inspect.lock', ['min' => $d['lock']['minutesLeft']]) }}</p>
@endif

@php($annotate = $d['mine'] && $d['text'] !== null)
<div class="ed-layout" data-anno-root data-anno-mode="range" @if ($annotate) data-anno-url="{{ $base }}/pasaj" @endif
  data-l-saving="{{ t('notes.saving') }}" data-l-error="{{ t('notes.saveError') }}" data-l-quote="{{ t('notes.quote', ['text' => '{text}']) }}"
  data-l-kick="{{ t('notes.editorNote') }}" data-l-remove="{{ t('notes.remove') }}">
  <aside class="ed-left rv-column" aria-label="{{ t('review.inspect.reportTitle') }}">
    <h2 class="ed-label">{{ t('review.inspect.reportTitle') }}</h2>
    @if ($r = $d['report'])
      <p class="s-text">{{ t('review.inspect.flagLine') }}: <x-status-label :kind="$flagKind($r['flag'])">{{ t('review.flag.'.$r['flag']) }}</x-status-label></p>
      @if ($r['flag'] === 'unscanned')<p class="s-warn">{{ t('review.inspect.unscannedWarn') }}</p>@endif
      @if ($r['note'])<p class="s-text">{{ $r['note'] }}</p>@endif
      @if ($r['suggestedLevel'])<p class="s-small">{{ t('review.inspect.suggested', ['level' => t('review.level.'.$r['suggestedLevel'])]) }}</p>@endif
      @if ($r['aiLikelihood'] !== null)<p class="s-small">{{ t('review.inspect.onlyFlag', ['pct' => (int) round($r['aiLikelihood'] * 100)]) }}</p>@endif
      @if (! $findings)
        <p class="s-small">{{ t('review.inspect.noFindings') }}</p>
      @else
        <ul class="rv-plain">
          @foreach ($findings as $x)
            <li class="rv-finding">
              <span><strong>{{ t('review.category.'.$x['category']) }}</strong> · {{ t('review.severity.'.$x['severity']) }}</span>
              <span class="s-small">{{ $x['explanation'] ?? '' }}</span>
              @if (! empty($x['match']))
                <div class="rv-pair">
                  <blockquote class="rv-quote"><span class="s-small">{{ t('review.inspect.similarThis') }}</span><br>{{ $x['excerpt'] ?? '' }}</blockquote>
                  <blockquote class="rv-quote"><span class="s-small">{{ t('review.inspect.similarOther', ['title' => $x['match']['title'] ?? '']) }}</span><br>{{ $x['match']['excerpt'] ?? '' }}</blockquote>
                </div>
              @elseif (! empty($x['excerpt']))
                <blockquote class="rv-quote">{{ $x['excerpt'] }}</blockquote>
              @endif
            </li>
          @endforeach
        </ul>
      @endif
      @if ($r['scripture'])
        <h3 class="rv-h3">{{ t('review.inspect.scriptureTitle') }}</h3>
        <ul class="rv-plain">
          @foreach ($r['scripture'] as $c)
            <li class="rv-finding">
              <span class="s-small">{{ $c['ref'] ?? '' }}</span>
              <blockquote class="rv-quote">{{ $c['quoted'] }}</blockquote>
              <x-status-label :kind="$c['status'] === 'matched' ? 'green' : 'yellow'">{{ t('review.inspect.scripture_'.$c['status']) }}</x-status-label>
            </li>
          @endforeach
        </ul>
      @endif
    @else
      <p class="s-warn">{{ t('review.inspect.noReport') }}</p>
    @endif
  </aside>

  <div class="ed-center">
    <div class="ed-sheet" data-anno-edge>
      <div class="ed-page">
        <p class="ed-kick">{{ t('review.inspect.kicker', ['kind' => t('review.kind.'.$d['kind']), 'no' => $d['partNo']]) }}</p>
        <h2 class="ed-title">{{ $d['partTitle'] ?: $d['workTitle'] }}</h2>
        @if ($d['kind'] === 'typo_fix')
          <p class="s-small">{{ t('review.inspect.typoOnly') }}</p>
          @if ($d['diff'])@include('panel.diff', ['ops' => $d['diff']])@endif
        @else
          <div class="rv-body" data-review-text data-anno-text tabindex="0" role="document" aria-label="{{ t('review.inspect.textTitle') }}">@foreach ($segments as $g)<span data-start="{{ $g['start'] }}" @if($g['sev']) data-sev="{{ $g['sev'] }}" @endif @class(['rv-mark' => $g['sev'], 'rv-passage' => $g['passage']])>{{ $g['text'] }}</span>@endforeach</div>
        @endif
        <div class="rv-sentinel" data-read-end aria-hidden="true"></div>
      </div>
    </div>

    @if ($d['mine'])
      <div id="karar">
        @if ($d['readEnded'])
          <x-primary-button :href="href('Y-03', ['submissionId' => $d['submissionId']])">{{ t('review.inspect.decide') }}</x-primary-button>
        @else
          <form method="post" action="{{ $base }}/okundu" data-read-end-form>
            @csrf
            <input type="hidden" name="_form" value="page">
            <p class="s-small" role="status">{{ t('review.inspect.readMore') }}</p>
            <x-text-link submit>{{ t('review.inspect.readDone') }}</x-text-link>
          </form>
          <x-primary-button :href="href('Y-03', ['submissionId' => $d['submissionId']])" data-decide hidden>{{ t('review.inspect.decide') }}</x-primary-button>
        @endif
      </div>
    @endif
  </div>

  <aside class="ed-notes nt-list" data-anno-list aria-label="{{ t('notes.label') }}">
    @if ($annotate)<p class="nt-hint" data-anno-empty>{{ t('review.inspect.markHint') }}</p>@endif
    @foreach ($d['passages'] as $p)
      <div class="nt-note nt-yellow" data-anno data-anno-kind="ed" data-id="{{ $p['id'] }}" data-start="{{ $p['start'] }}" data-end="{{ $p['end'] }}" data-excerpt="{{ $p['excerpt'] }}" tabindex="-1">
        <span class="nt-kick">{{ t('notes.editorNote') }}</span>
        <span class="nt-saved" data-anno-saved aria-live="polite"></span>
        <p class="nt-quote">{{ t('notes.quote', ['text' => mb_strlen($p['excerpt']) > 90 ? mb_substr($p['excerpt'], 0, 90).'…' : $p['excerpt']]) }}</p>
        @if ($annotate)
          <label class="sr-only" for="nt-{{ $p['id'] }}">{{ t('notes.noteField') }}</label>
          <textarea id="nt-{{ $p['id'] }}" class="nt-input" data-anno-input maxlength="1000" placeholder="{{ t('notes.placeholder') }}">{{ $p['note'] }}</textarea>
          <form method="post" action="{{ $base }}/pasaj" class="nt-actions">@csrf<input type="hidden" name="_form" value="page"><input type="hidden" name="remove" value="{{ $p['id'] }}"><button type="submit" class="q-text-link" data-anno-remove>{{ t('notes.remove') }}</button></form>
        @elseif ($p['note'])
          <p class="nt-body">{{ $p['note'] }}</p>
        @endif
      </div>
    @endforeach
    @if ($annotate)
      <template data-anno-template>
        <div class="nt-note nt-yellow" data-anno data-anno-kind="ed" tabindex="-1">
          <span class="nt-kick">{{ t('notes.newNote') }}</span>
          <span class="nt-saved" data-anno-saved aria-live="polite"></span>
          <p class="nt-quote" data-anno-quote></p>
          <textarea class="nt-input" data-anno-input maxlength="1000" aria-label="{{ t('notes.noteField') }}" placeholder="{{ t('notes.placeholder') }}"></textarea>
          <div class="nt-actions"><button type="button" class="q-text-link" data-anno-remove>{{ t('notes.cancel') }}</button></div>
        </div>
      </template>
      <p class="nt-hint">{{ t('notes.editorShared') }}</p>
    @endif
  </aside>
  <svg class="nt-wires" data-anno-wires aria-hidden="true" focusable="false"></svg>
</div>

@if ($d['kind'] === 'resubmission' && $d['diff'])
  <section class="s-section">
    <h2 class="s-heading">{{ t('review.inspect.diffTitle') }}</h2>
    <p class="s-small">{{ t('review.inspect.diffHint') }}</p>
    @include('panel.diff', ['ops' => $d['diff']])
  </section>
@endif

@if ($d['synopsisNew'])
  <section class="s-section">
    <h2 class="s-heading">{{ t('review.inspect.synopsisTitle') }}</h2>
    <p class="s-small">{{ t('review.inspect.synopsisHint') }}</p>
    <p class="s-text">{{ $d['workTitle'] }}</p>
    <p class="s-text">{{ $d['synopsis'] ?? t('review.inspect.synopsisEmpty') }}</p>
  </section>
@endif

<section class="s-section">
  <h2 class="s-heading">{{ t('review.inspect.infoTitle') }}</h2>
  <p class="s-text">{{ t('review.inspect.aiTitle') }}: {{ $d['ai']['none'] ? t('review.inspect.ai_none') : implode(', ', $aiParts) }}@if ($d['ai']['detail']) — {{ $d['ai']['detail'] }}@endif</p>
  <h3 class="rv-h3">{{ t('review.inspect.previousTitle') }}</h3>
  @if (! $d['previousParts'])
    <p class="s-small">{{ t('review.inspect.noPrevious') }}</p>
  @else
    <ul class="rv-plain">@foreach ($d['previousParts'] as $p)<li class="s-small">{{ $p['partNo'] }}. {{ $p['title'] ?? '' }} · {{ t('studio.partStatus.'.$p['status']) }}</li>@endforeach</ul>
  @endif
  <h3 class="rv-h3">{{ t('review.inspect.historyTitle') }}</h3>
  @if (! $d['authorHistory'])
    <p class="s-small">{{ t('review.inspect.noHistory') }}</p>
  @else
    <ul class="rv-plain">@foreach ($d['authorHistory'] as $h)<li class="s-small">{{ $h['workTitle'] }}, {{ $h['partNo'] }}. · {{ t('review.outcome.'.$h['outcome']) }} · {{ $date($h['decidedAt']) }}</li>@endforeach</ul>
  @endif
</section>

@if ($d['mine'])
  <section class="s-section">
    <h2 class="s-heading">{{ t('review.inspect.actionsTitle') }}</h2>
    @if ($d['score']['canScore'])
      <details id="puan" class="rv-details" @if($d['score']['required'] || session('qlm_form') === 'score') open @endif>
        <summary>{{ t('review.inspect.score') }}@if ($d['score']['required']) · {{ t('review.inspect.scoreRequired') }}@endif @if ($d['score']['total'] !== null) · {{ t('review.inspect.scoreDone', ['n' => number_format($d['score']['total'] * 5, 1, ',', '')]) }}@endif</summary>
        <p class="s-small">{{ t('review.inspect.scoreHelp') }}</p>
        <x-form :action="$base.'/puan'" name="score" :submit="t('review.inspect.scoreSubmit')" submit-as-link>
          @foreach (array_keys(\App\Modules\Review\ReviewService::SCORE_CRITERIA) as $c)
            <x-scale :name="$c" :legend="t('review.inspect.crit_'.$c).($c === 'theme_fit' ? '' : ' *')" :low="t('vote.low')" :high="t('vote.high')" :value="$d['score']['values'][$c] ?? null" />
          @endforeach
          <x-field type="textarea" name="note" :label="t('review.inspect.scoreNote').' *'" maxlength="1000" rows="3" :value="$d['score']['values']['note'] ?? ''"/>
        </x-form>
      </details>
    @endif
    <details class="rv-details" @if(session('qlm_form') === 'handoff') open @endif>
      <summary>{{ t('review.inspect.handoff') }}</summary>
      <x-form :action="$base.'/devret'" name="handoff" :submit="t('review.inspect.handoffSubmit')" submit-as-link>
        <x-field type="textarea" name="reason" :label="t('review.inspect.handoffReason').' *'" maxlength="500" rows="2"/>
      </x-form>
    </details>
    <details class="rv-details" @if(session('qlm_form') === 'safeguarding') open @endif>
      <summary>{{ t('review.inspect.safeguarding') }}</summary>
      <x-form :action="$base.'/koruma'" name="safeguarding" :submit="t('review.inspect.sgSubmit')" submit-as-link>
        <x-field type="select" name="concern" :label="t('review.inspect.concern')" :options="collect(['abuse', 'self_harm', 'bullying', 'grooming', 'other'])->mapWithKeys(fn ($c) => [$c => t('review.inspect.concern_'.$c)])->all()"/>
        <x-field type="select" name="severity" :label="t('review.inspect.severity')" :options="collect(['low', 'medium', 'high', 'urgent'])->mapWithKeys(fn ($c) => [$c => t('review.inspect.sev_'.$c)])->all()"/>
        <x-field type="textarea" name="note" :label="t('review.inspect.sgNote').' *'" maxlength="1000" rows="3"/>
      </x-form>
    </details>
  </section>
@endif
@if (! $d['mine'] && $d['status'] === 'in_review')<p class="s-warn">{{ t('review.inspect.notYours') }}</p>@endif
@endsection
