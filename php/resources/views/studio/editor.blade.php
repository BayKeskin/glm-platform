{{--
  S-04 Bölüm editörü. Düz yazı alanı (biçim: boş satır paragraf, *** sahne geçişi, *söz* italik, ## ara başlık).
  Betiksiz de çalışır: "Kaydet", "Önizle", "Gönder" formu kaydedip yönlendirir. editor.js varsa her değişiklik cihazda
  saklanır ve 1,5 saniyelik duraktan sonra sunucuya kaydedilir; iki cihaz çakışırsa (draft_conflict) sayfa iki sürümü
  gösterir. Gönderilmiş bölüm salt okunur açılır.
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
@endphp
@extends('layouts.app', ['title' => t('studio.editor.metaTitle'), 'mainClass' => 's-wide', 'styles' => ['studio'], 'scripts' => $ro ? [] : ['editor'], 'noindex' => true])
@section('content')
@include('studio.crumbs', ['items' => [[$e['workTitle'], href('S-03', ['workId' => $e['workId']])], [t('studio.editor.calendar'), href('S-08', ['workId' => $e['workId']])]]])
<x-kicker>{{ t('studio.editor.kicker', ['no' => $e['partNo']]) }}</x-kicker>
<h1 class="s-title">{{ $e['workTitle'] }}</h1>

<div class="s-editor">
  <div class="s-canvas">
    @if ($e['editorNote'])
      <section class="s-section">
        <h2 class="s-heading">{{ t('studio.editor.editorNote') }}</h2>
        <blockquote class="s-quote">{{ $e['editorNote'] }}</blockquote>
      </section>
    @endif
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

    <x-form :action="$self" name="editor" data-editor
      data-key="qlm.taslak.{{ $e['workId'] }}.{{ $e['partNo'] }}" data-mode="{{ $e['mode'] }}"
      data-max-words="{{ $L['maxWords'] }}" data-max-lines="{{ $L['maxLines'] }}" data-list-min="{{ $L['listMinWords'] }}"
      data-l-saving="{{ t('studio.editor.saving') }}" data-l-offline="{{ t('studio.editor.offline') }}"
      data-l-error="{{ t('studio.editor.saveError') }}" data-l-restored="{{ t('studio.editor.restored') }}"
      data-l-words="{{ t('studio.editor.wordCount', ['n' => '#']) }}" data-l-lines="{{ t('studio.editor.lineCount', ['n' => '#', 'max' => $L['maxLines'] ?? 0]) }}">
      <input type="hidden" name="baseVersion" value="{{ $e['version'] }}" data-version>
      <x-field name="title" :label="t('studio.editor.titleLabel')" :value="$e['title']" :maxlength="$e['titleMaxLength']" :readonly="$ro" />
      @if ($preview)
        <div class="s-canvas" aria-live="polite">
          <p class="s-small">{{ t('studio.editor.previewNote') }}</p>
          @if (trim((string) $e['title']) !== '')<h2 class="s-heading">{{ $e['title'] }}</h2>@endif
          <x-prose :doc="$doc" />
          <input type="hidden" name="text" value="{{ $e['text'] }}">
        </div>
      @else
        <label for="e-text" class="sr-only">{{ t('studio.editor.textLabel') }}</label>
        <textarea id="e-text" name="text" class="s-area" spellcheck="true" lang="tr" placeholder="{{ t('studio.editor.placeholder') }}" @readonly($ro) data-text>{{ old('text', $e['text']) }}</textarea>
      @endif

      <div class="s-status-row" aria-live="polite">
        <span><span data-count>{{ $e['mode'] === 'poetry' ? t('studio.editor.lineCount', ['n' => $lines, 'max' => $L['maxLines'] ?? 0]) : t('studio.editor.wordCount', ['n' => $words]) }}</span>@if ($L['maxWords'] !== null) · {{ t('studio.editor.limitWords', ['min' => $L['minWords'] ?? 0, 'max' => $L['maxWords']]) }}@endif</span>
        <span data-state>{{ $e['savedAt'] ? t('studio.editor.savedAt', ['time' => $when($e['savedAt'])]) : t('studio.editor.notSaved') }}</span>
      </div>
      <p class="s-warn" data-below-list @if (! $belowList) hidden @endif>{{ t('studio.editor.belowList', ['min' => $L['listMinWords'] ?? 0]) }}</p>
      <p class="s-warn" data-over @if (! $over) hidden @endif>{{ t('studio.editor.over') }}</p>
      <p class="s-warn" data-offline hidden>{{ t('studio.editor.offlineNote') }}</p>
      <p class="s-small">{{ t('studio.editor.noAi') }}</p>

      <x-slot:secondary>
        @if (! $ro)
          @if ($over || $words === 0)
            <span class="s-small">{{ t('studio.editor.sendClosed') }}</span>
          @else
            <x-primary-button name="go" value="send">{{ t('studio.editor.send') }}</x-primary-button>
            <x-text-link submit name="go" value="schedule">{{ t('studio.editor.schedule') }}</x-text-link>
          @endif
          <x-text-link submit name="go" value="save">{{ t('studio.work.save') }}</x-text-link>
          @if ($preview)
            <x-text-link :href="$self">{{ t('studio.editor.edit') }}</x-text-link>
          @else
            <x-text-link submit name="go" value="preview">{{ t('studio.editor.preview') }}</x-text-link>
          @endif
        @else
          <x-text-link :href="href('S-03', ['workId' => $e['workId']])">{{ t('studio.editor.toWork') }}</x-text-link>
          <x-text-link :href="$preview ? $self : href('S-04', $ids, ['onizleme' => '1'])">{{ $preview ? t('studio.editor.edit') : t('studio.editor.preview') }}</x-text-link>
        @endif
      </x-slot:secondary>
    </x-form>

    @if ($e['canDelete'] && ! $ro)
      <x-confirm-action :action="$self.'/sil'" :label="t('studio.editor.delete')" :consequence="t('studio.editor.deleteConfirm', ['no' => $e['partNo']])" :confirm="t('studio.editor.deleteYes')" :cancel="t('studio.editor.deleteNo')" />
    @endif
  </div>

  <aside class="s-side" aria-label="{{ t('studio.editor.sideLabel') }}">
    @if ($e['side']['theme'])
      <details><summary>{{ t('studio.editor.theme') }}</summary>
        <p class="s-heading">{{ $e['side']['theme']->title }}</p><p class="s-small">{{ $e['side']['theme']->body }}</p></details>
    @endif
    @if ($e['side']['guide'])
      <details><summary>{{ t('studio.editor.guide') }}</summary>
        @foreach ($e['side']['guide'] as $g)<div><p class="s-heading">{{ $g->title }}</p><p class="s-small">{{ $g->body }}</p></div>@endforeach
      </details>
    @endif
    @if ($e['side']['previousEnd'])
      <details><summary>{{ t('studio.editor.previousEnd', ['no' => $e['partNo'] - 1]) }}</summary>
        <blockquote class="s-quote">{{ $e['side']['previousEnd'] }}</blockquote></details>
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
    <details><summary>{{ t('studio.editor.formatHelp') }}</summary><p class="s-small">{{ t('studio.editor.formatBody') }}</p></details>
  </aside>
</div>
@endsection
