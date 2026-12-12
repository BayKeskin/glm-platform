{{--
  S-04 Bölüm editörü (tuval: Editor.dc.html). Üç sütun: solda eserin bölümleri ve "Bölüm ekle"; ortada beyaz kâğıt
  (kitap dizgisi: ilk satır girintili paragraflar, aralarında küçük boşluk); sağda editör notları, işaretli yerin
  yanında renkli not kâğıdı olarak ve ince bir çizgiyle bağlı. Kaydet, Önizle, Zamanla, Gönder üst çubuğun altındaki
  ikinci satırdadır ve formu `form="e-form"` ile gönderir.
  Betiksiz: kâğıdın yerinde düz yazı alanı açılır (boş satır paragraf, *** sahne geçişi, *söz* italik, ## ara başlık).
  editor.js: kâğıdı düz metinden kurar, Enter yeni paragraf açar, her değişikliği düz metne çevirip gizli alana yazar,
  cihazda saklar ve 1,5 sn duraktan sonra sunucuya kaydeder. notes.js notları işaretli yere bağlar.
--}}
@php
  use App\Support\DocText;
  $doc = DocText::toDoc($e['text'], $e['mode']);
  $words = DocText::words($doc);
  $lines = DocText::lines($doc);
  $L = $e['limits'];
  $over = ($L['maxWords'] !== null && $words > $L['maxWords']) || ($L['maxLines'] !== null && $e['mode'] === 'poetry' && $lines > $L['maxLines']);
  $belowList = $L['listMinWords'] !== null && $words > 0 && $words < $L['listMinWords'];
  $when = fn ($d) => \App\Support\Fmt::dateTime($d, 'd MMMM HH:mm');
  $ids = ['workId' => $e['workId'], 'partNo' => $e['partNo']];
  $self = href('S-04', $ids);
  $ro = $e['readOnly'];
  $paper = $e['mode'] === 'prose' && ! $preview;
  $canSend = ! $ro && ! $over && $words > 0;
  $parts = $e['parts'];
  $isNew = ! collect($parts)->contains('partNo', $e['partNo']);
  $statusText = $e['status'] ? mb_strtolower(t('studio.partStatus.'.$e['status'])) : t('studio.editor.statusNew');
  $short = fn ($s) => mb_strlen($s) > 90 ? mb_substr($s, 0, 90).'…' : $s;
@endphp
@extends('layouts.app', ['title' => t('studio.editor.metaTitle'), 'mainClass' => 'ed-desk', 'styles' => ['studio', 'notes'],
  'scripts' => ['editor', 'notes'], 'noindex' => true])

@section('subbar')
<x-subbar class="ed-bar">
  <div class="ed-bar-where">
    <a class="ed-bar-work" href="{{ href('S-03', ['workId' => $e['workId']]) }}">{{ $e['workTitle'] }}</a>
    <span class="ed-bar-small">{{ t('studio.editor.statusLine', ['no' => $e['partNo'], 'status' => $statusText]) }}</span>
  </div>
  <div class="ed-bar-actions">
    <span class="ed-saved" data-state aria-live="polite">{{ $e['savedAt'] ? t('studio.editor.savedAt', ['time' => $when($e['savedAt'])]) : t('studio.editor.notSaved') }}</span>
    @if (! $ro)
      <button type="submit" form="e-form" name="go" value="save" class="q-text-link">{{ t('studio.work.save') }}</button>
      @if ($preview)
        <a class="q-text-link" href="{{ $self }}">{{ t('studio.editor.edit') }}</a>
      @else
        <button type="submit" form="e-form" name="go" value="preview" class="q-text-link">{{ t('studio.editor.preview') }}</button>
      @endif
      @if ($canSend)
        <button type="submit" form="e-form" name="go" value="schedule" class="q-text-link">{{ t('studio.editor.schedule') }}</button>
        <button type="submit" form="e-form" name="go" value="send" class="ed-send">{{ t('studio.editor.send') }}</button>
      @else
        <span class="ed-bar-small">{{ t('studio.editor.sendClosed') }}</span>
      @endif
    @else
      <a class="q-text-link" href="{{ $preview ? $self : href('S-04', $ids, ['onizleme' => '1']) }}">{{ $preview ? t('studio.editor.edit') : t('studio.editor.preview') }}</a>
      <a class="q-text-link" href="{{ href('S-03', ['workId' => $e['workId']]) }}">{{ t('studio.editor.toWork') }}</a>
    @endif
  </div>
</x-subbar>
@endsection

@section('content')
<div class="ed-layout" data-anno-root data-anno-mode="excerpt">

  <nav class="ed-left" aria-label="{{ t('studio.editor.partsTitle') }}">
    <h2 class="ed-label">{{ t('studio.editor.partsTitle') }}</h2>
    <ul class="ed-parts">
      @foreach ($parts as $p)
        <li><a class="ed-part" href="{{ href('S-04', ['workId' => $e['workId'], 'partNo' => $p['partNo']]) }}" @if ($p['partNo'] === $e['partNo']) aria-current="page" @endif>
          <span class="ed-part-name">{{ $p['title'] ? t('studio.editor.partLine', ['no' => $p['partNo'], 'title' => $p['title']]) : t('studio.editor.partUntitled', ['no' => $p['partNo']]) }}</span>
          <span class="ed-part-status">{{ mb_strtolower(t('studio.partStatus.'.$p['status'])) }}</span></a></li>
      @endforeach
      @if ($isNew)
        <li><span class="ed-part" aria-current="page"><span class="ed-part-name">{{ t('studio.editor.partUntitled', ['no' => $e['partNo']]) }}</span>
          <span class="ed-part-status">{{ t('studio.editor.statusNew') }}</span></span></li>
      @endif
    </ul>
    @if ($e['addPartNo'])
      <a class="ed-add" href="{{ href('S-04', ['workId' => $e['workId'], 'partNo' => $e['addPartNo']]) }}">{{ t('studio.editor.addPart') }}</a>
    @endif

    <div class="ed-tools s-side">
      @if ($e['side']['previousEnd'])
        <details open><summary>{{ t('studio.editor.previousEnd', ['no' => $e['partNo'] - 1]) }}</summary>
          <blockquote class="ed-prev">{{ $e['side']['previousEnd'] }}</blockquote></details>
      @endif
      @if ($e['side']['theme'])
        <details><summary>{{ t('studio.editor.theme') }}</summary>
          <p class="s-heading">{{ $e['side']['theme']->title }}</p><p class="s-small">{{ $e['side']['theme']->body }}</p></details>
      @endif
      @if ($e['side']['guide'])
        <details><summary>{{ t('studio.editor.guide') }}</summary>
          @foreach ($e['side']['guide'] as $g)<div><p class="s-heading">{{ $g->title }}</p><p class="s-small">{{ $g->body }}</p></div>@endforeach
        </details>
      @endif
      @if (! $ro && $e['mode'] === 'prose')
        {{-- Ayet ve hadis: kaynakta arama ile seçilir; bulunmazsa elle yazılır ve "doğrulanmadı" olarak editöre gider. --}}
        <details @if ($hits !== null) open @endif><summary>{{ t('studio.editor.scripture') }}</summary>
          <form method="get" action="{{ $self }}" class="f-form">
            <x-field name="kaynak" :label="t('studio.editor.scriptureSearch')" :value="$scriptureQ" />
            <x-text-link submit>{{ t('studio.editor.scriptureFind') }}</x-text-link>
          </form>
          @if ($hits !== null && ! $hits)<p class="s-small">{{ t('studio.editor.scriptureNone') }}</p>@endif
          @foreach ($hits ?? [] as $h)
            @php
              $clean = fn ($v) => trim(preg_replace('/\s+/u', ' ', preg_replace('/[|{}]/u', ' ', $v)));
              $token = '{'.'{alıntı:'.$h['id'].'|'.$clean($h['ref']).'|'.$clean($h['text']).'}'.'}';
            @endphp
            <div>
              <p class="s-small"><strong>{{ $h['ref'] }}</strong> · {{ $h['text'] }}</p>
              <button type="button" class="q-text-link" data-insert="{{ $token }}">{{ t('studio.editor.scriptureAdd') }}</button>
            </div>
          @endforeach
          <p class="s-small">{{ t('studio.editor.scriptureManual') }}</p>
          <div data-manual-cite>
            <x-field name="cite_ref" :label="t('studio.editor.scriptureRef')" />
            <x-field name="cite_text" type="textarea" :label="t('studio.editor.scriptureText')" rows="3" />
            <button type="button" class="q-text-link" data-insert-manual>{{ t('studio.editor.scriptureAddManual') }}</button>
          </div>
        </details>
      @endif
      <details><summary>{{ t('studio.editor.history') }}</summary>
        @if ($e['revisions'])
          <ul class="s-list">
            @foreach ($e['revisions'] as $r)
              <li class="s-item"><span class="s-item-main">{{ t('studio.editor.revision', ['no' => $r['revisionNo']]) }} · {{ $when($r['createdAt']) }} · {{ t('studio.editor.wordCount', ['n' => $r['wordCount']]) }}</span>
                <x-status-label>{{ t('studio.editor.revKind_'.$r['kind']) }}</x-status-label></li>
            @endforeach
          </ul>
        @else
          <p class="s-small">{{ t('studio.editor.noHistory') }}</p>
        @endif
      </details>
    </div>
  </nav>

  <div class="ed-center">
    @if ($e['scheduleFailed'])<p class="s-warn" role="alert">{{ t('api.submit.'.$e['scheduleFailed']) }}</p>@endif
    @if ($ro)<p class="s-warn">{{ t('studio.editor.readOnly') }}</p>@endif
    <p class="s-warn" role="status" data-editor-message hidden></p>

    {{-- Çakışma: editor.js iki sürümü burada gösterir. --}}
    <section class="s-section" data-editor-conflict hidden>
      <h2 class="s-heading">{{ t('studio.editor.conflictTitle') }}</h2>
      <p class="s-text">{{ t('studio.editor.conflictBody') }}</p>
      <div class="s-compare">
        <div><h3 class="s-heading">{{ t('studio.editor.conflictLocal') }}</h3><blockquote class="s-quote" data-conflict-local></blockquote></div>
        <div><h3 class="s-heading">{{ t('studio.editor.conflictServer') }}</h3><blockquote class="s-quote" data-conflict-server></blockquote></div>
      </div>
      <div class="s-actions">
        <button type="button" class="q-primary" data-keep="local">{{ t('studio.editor.keepLocal') }}</button>
        <button type="button" class="q-text-link" data-keep="server">{{ t('studio.editor.keepServer') }}</button>
      </div>
    </section>

    <x-form :action="$self" name="editor" id="e-form" data-editor
      data-key="qlm.taslak.{{ $e['workId'] }}.{{ $e['partNo'] }}" data-mode="{{ $e['mode'] }}"
      data-max-words="{{ $L['maxWords'] }}" data-max-lines="{{ $L['maxLines'] }}" data-list-min="{{ $L['listMinWords'] }}"
      data-l-saving="{{ t('studio.editor.saving') }}" data-l-offline="{{ t('studio.editor.offline') }}"
      data-l-error="{{ t('studio.editor.saveError') }}" data-l-restored="{{ t('studio.editor.restored') }}"
      data-l-words="{{ t('studio.editor.wordCount', ['n' => '#']) }}" data-l-lines="{{ t('studio.editor.lineCount', ['n' => '#', 'max' => $L['maxLines'] ?? 0]) }}">
      <input type="hidden" name="baseVersion" value="{{ $e['version'] }}" data-version>
      <div class="ed-sheet">
        @if ($paper && ! $ro)
          <div class="ed-toolbar" role="toolbar" aria-label="{{ t('studio.editor.toolbarLabel') }}" aria-controls="e-paper" data-toolbar hidden>
            <button type="button" class="ed-tool ed-tool-bold" data-cmd="bold" aria-pressed="false" title="{{ t('studio.editor.tbBoldKey') }}">{{ t('studio.editor.tbBold') }}</button>
            <button type="button" class="ed-tool ed-tool-italic" data-cmd="italic" aria-pressed="false" title="{{ t('studio.editor.tbItalicKey') }}">{{ t('studio.editor.tbItalic') }}</button>
            <button type="button" class="ed-tool" data-cmd="heading" aria-pressed="false">{{ t('studio.editor.tbHeading') }}</button>
            <button type="button" class="ed-tool" data-cmd="scene">{{ t('studio.editor.tbScene') }}</button>
            <button type="button" class="ed-info-btn" data-format-toggle aria-expanded="false" aria-controls="e-format-info"
              aria-label="{{ t('studio.editor.formatHelp') }}" title="{{ t('studio.editor.formatHelp') }}"><span class="ed-info-dot" aria-hidden="true">i</span></button>
          </div>
          <div id="e-format-info" class="ed-info" role="region" aria-label="{{ t('studio.editor.formatHelp') }}" data-format-info hidden>
            <p class="ed-info-title">{{ t('studio.editor.formatHelp') }}</p>
            <p class="ed-info-body">{{ t('studio.editor.formatBody') }}</p>
            <button type="button" class="ed-info-close" data-format-close aria-label="{{ t('studio.editor.formatClose') }}" title="{{ t('studio.editor.formatClose') }}">×</button>
          </div>
        @endif
        <div class="ed-page">
          <p class="ed-kick">{{ t('studio.editor.kicker', ['no' => $e['partNo']]) }}</p>
          <label for="e-title" class="sr-only">{{ t('studio.editor.titleLabel') }}</label>
          <input id="e-title" name="title" @class(['ed-title', 'sr-only' => $ro && ! $e['title']]) value="{{ old('title', $e['title']) }}" maxlength="{{ $e['titleMaxLength'] }}"
            @unless ($ro) placeholder="{{ t('studio.editor.titleLabel') }}" @endunless autocomplete="off" @readonly($ro)>
          <x-form-error name="title" />
          @if ($preview)
            <div class="ed-preview" data-anno-text aria-live="polite">
              <p class="s-small">{{ t('studio.editor.previewNote') }}</p>
              <x-prose :doc="$doc" />
            </div>
            <input type="hidden" name="text" value="{{ $e['text'] }}">
          @else
            <label for="e-text" class="sr-only">{{ t('studio.editor.textLabel') }}</label>
            @unless ($ro)<p class="s-small ed-plain-hint" data-plain-only>{{ t('studio.editor.formatPlain') }}</p>@endunless
            <textarea id="e-text" name="text" class="ed-plain" spellcheck="true" lang="tr" placeholder="{{ t('studio.editor.placeholder') }}" @readonly($ro) data-text>{{ old('text', $e['text']) }}</textarea>
            @if ($paper)
              <div id="e-paper" class="ed-paper" data-paper data-anno-text lang="tr" spellcheck="true" role="textbox" aria-multiline="true"
                aria-label="{{ t('studio.editor.paperLabel') }}" data-placeholder="{{ t('studio.editor.placeholder') }}" @if ($ro) data-readonly @endif hidden></div>
            @endif
          @endif
        </div>
      </div>

      <div class="s-status-row" aria-live="polite">
        <span><span data-count>{{ $e['mode'] === 'poetry' ? t('studio.editor.lineCount', ['n' => $lines, 'max' => $L['maxLines'] ?? 0]) : t('studio.editor.wordCount', ['n' => $words]) }}</span>@if ($L['maxWords'] !== null) · {{ t('studio.editor.limitWords', ['min' => $L['minWords'] ?? 0, 'max' => $L['maxWords']]) }}@endif</span>
        <span>{{ t('studio.editor.noAi') }}</span>
      </div>
      <p class="s-warn" data-below-list @if (! $belowList) hidden @endif>{{ t('studio.editor.belowList', ['min' => $L['listMinWords'] ?? 0]) }}</p>
      <p class="s-warn" data-over @if (! $over) hidden @endif>{{ t('studio.editor.over') }}</p>
      <p class="s-warn" data-offline hidden>{{ t('studio.editor.offlineNote') }}</p>
    </x-form>

    @if ($e['canDelete'] && ! $ro)
      <x-confirm-action :action="$self.'/sil'" :label="t('studio.editor.delete')" :consequence="t('studio.editor.deleteConfirm', ['no' => $e['partNo']])" :confirm="t('studio.editor.deleteYes')" :cancel="t('studio.editor.deleteNo')" />
    @endif
  </div>

  <aside class="ed-notes nt-list" data-anno-list aria-label="{{ t('studio.editor.notesLabel') }}">
    @if ($e['editorNote'])
      <div class="nt-note nt-yellow">
        <span class="nt-kick">{{ t('studio.editor.noteEditorGeneral') }}</span>
        <p class="nt-body">{{ $e['editorNote'] }}</p>
      </div>
    @endif
    @foreach ($e['passages'] as $p)
      <div class="nt-note nt-yellow" data-anno data-anno-kind="ed" data-excerpt="{{ $p['excerpt'] }}" tabindex="0">
        <span class="nt-kick">{{ t('studio.editor.noteEditor') }}</span>
        <p class="nt-quote">{{ t('notes.quote', ['text' => $short($p['excerpt'])]) }}</p>
        <p class="nt-body">{{ $p['note'] }}</p>
      </div>
    @endforeach
    @if (! $e['editorNote'] && ! $e['passages'])
      <p class="s-small ed-notes-empty">{{ t('studio.editor.notesNone') }}</p>
    @endif
  </aside>
  <svg class="nt-wires" data-anno-wires aria-hidden="true" focusable="false"></svg>
</div>
@endsection
