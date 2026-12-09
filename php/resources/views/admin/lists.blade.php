{{-- K-08 Liste denetimi ve hile incelemesi. Listeyi elle sıralamak ya da puan girmek için hiçbir işlev yoktur;
     düzeltme yalnızca aynı girdilerle yeniden hesap ve gerekçeli yayımdır. --}}
@php
  $canEdit = $a['canEdit'];
  $num = fn ($n) => $n === null ? t('admin.lists.na') : \App\Support\Fmt::number($n, 3);
  $open = array_values(array_filter($a['flags'], fn ($x) => $x['status'] === 'open'));
  $done = array_values(array_filter($a['flags'], fn ($x) => $x['status'] !== 'open'));
  $base = href('K-08');
  $statDate = $a['statDate'] ?? null;
@endphp
@extends('layouts.app', ['title' => t('admin.lists.metaTitle'), 'mainClass' => 's-wide', 'styles' => ['studio', 'review', 'admin'], 'noindex' => true])
@section('content')
@include('admin.crumbs', ['title' => t('admin.lists.title')])
<p class="s-small">{{ t('admin.lists.noManual') }}</p>
<form method="GET" action="{{ $base }}" class="ad-row">
  <x-field name="tarih" type="date" :label="t('admin.lists.date')" :value="$a['date']"/>
  <x-text-link submit>{{ t('admin.lists.show') }}</x-text-link>
</form>
<p class="s-text">{{ t('admin.lists.dayLine', ['date' => $a['date']]) }}@if ($a['formulaVersion'] !== null) · {{ t('admin.lists.formula', ['v' => $a['formulaVersion']]) }}@endif</p>
@if (($a['run']['status'] ?? null) === 'failed')
  <section class="s-section">
    <p role="alert" class="s-warn">{{ t('admin.lists.runFailed', ['n' => $a['run']['attempts']]) }}</p>
    @if ($a['run']['error'])<p class="s-small">{{ $a['run']['error'] }}</p>@endif
    @if ($canEdit && $statDate)<x-post-link :action="$base.'/yeniden-uret'" :fields="['statDate' => $statDate, 'date' => $a['date']]">{{ t('admin.lists.rerun') }}</x-post-link>@endif
  </section>
@endif
@if (! $a['lists'])
  <p class="s-text">{{ t('admin.lists.noLists') }}</p>
@endif
@foreach ($a['lists'] as $l)
  <section class="s-section">
    <h3 class="s-heading">{{ t('review.genre.'.$l['genre']) }} · {{ t('review.level.'.$l['level']) }} · {{ t('admin.lists.kind_'.$l['kind']) }}@if ($l['revision'] > 1) · {{ t('admin.lists.revision', ['n' => $l['revision']]) }}@endif</h3>
    @if ($l['correctionReason'])<p class="s-small">{{ t('admin.lists.corrected', ['reason' => $l['correctionReason']]) }}</p>@endif
    @if (! $l['entries'])
      <p class="s-small">{{ t('admin.lists.emptyList') }}</p>
    @else
      <table class="s-table">
        <thead><tr><th scope="col">{{ t('admin.lists.rank') }}</th><th scope="col">{{ t('admin.lists.work') }}</th><th scope="col">{{ t('admin.lists.total') }}</th>
          <th scope="col">{{ t('admin.lists.read') }}</th><th scope="col">{{ t('admin.lists.vote') }}</th><th scope="col">{{ t('admin.lists.continuation') }}</th>
          <th scope="col">{{ t('admin.lists.consistency') }}</th><th scope="col">{{ t('admin.lists.inputs') }}</th></tr></thead>
        <tbody>
          @foreach ($l['entries'] as $e)
            <tr><td>{{ $e['rank'] }}</td><td>{{ $e['title'] }} ({{ $e['penName'] }})</td><td>{{ $num($e['score']) }}</td><td>{{ $num($e['read']) }}</td>
              <td>{{ $num($e['vote']) }}</td><td>{{ $num($e['continuation']) }}</td><td>{{ $num($e['consistency']) }}</td>
              <td class="s-small">{{ collect(['reads', 'voteCount', 'missedDays'])->filter(fn ($k) => array_key_exists($k, $e['inputs']))->map(fn ($k) => $k.': '.json_encode($e['inputs'][$k]))->implode(' · ') }}</td></tr>
          @endforeach
        </tbody>
      </table>
    @endif
    @if ($l['recompute'])
      <div class="ad-stack">
        <p class="s-text">{{ $l['recompute']['differs'] ? t('admin.lists.recomputeDiffers') : t('admin.lists.recomputeSame') }}</p>
        @if ($l['recompute']['differs'])
          <ol>@foreach ($l['recompute']['entries'] as $e)<li>{{ $e['title'] }}</li>@endforeach</ol>
          @if ($canEdit)
            <x-form :action="$base.'/duzeltme'" :name="'rec-'.$l['id']" :submit="t('admin.lists.publishCorrection')" submit-as-link>
              <input type="hidden" name="recomputeId" value="{{ $l['recompute']['id'] }}"><input type="hidden" name="date" value="{{ $a['date'] }}">
              <x-field name="reason" type="textarea" :label="t('admin.lists.correctionReason').' *'" rows="2" maxlength="500"/>
            </x-form>
          @endif
        @endif
      </div>
    @endif
    @if ($canEdit)<x-post-link :action="$base.'/yeniden-hesap'" :fields="['listId' => $l['id'], 'date' => $a['date']]">{{ t('admin.lists.recompute') }}</x-post-link>@endif
  </section>
@endforeach
<section class="s-section">
  <h2 class="s-heading">{{ t('admin.lists.flagsTitle') }}</h2>
  @if (! $open)<p class="s-text">{{ t('admin.lists.noFlags') }}</p>@else<ul class="ad-plain">@foreach ($open as $x)@include('admin.flag')@endforeach</ul>@endif
  @if ($done)
    <details class="rv-details"><summary>{{ t('admin.lists.doneFlags', ['n' => count($done)]) }}</summary>
      <ul class="ad-plain">@foreach ($done as $x)@include('admin.flag')@endforeach</ul></details>
  @endif
</section>
<section class="s-section">
  <h2 class="s-heading">{{ t('admin.lists.excludeTitle') }}</h2>
  @if ($a['excludedDays'])
    <ul class="ad-plain">@foreach ($a['excludedDays'] as $x)<li class="s-small">{{ $x['date'] }} — {{ $x['reason'] }}</li>@endforeach</ul>
  @endif
  @if ($canEdit)
    <x-form :action="$base.'/gun-cikar'" name="exclude" :submit="t('admin.lists.exclude')" submit-as-link>
      <input type="hidden" name="date" value="{{ $a['date'] }}">
      <x-field name="excludeDate" type="date" :label="t('admin.lists.excludeDate').' *'"/>
      <x-field name="reason" type="textarea" :label="t('admin.lists.excludeReason').' *'" rows="2" maxlength="500"/>
    </x-form>
  @endif
</section>
@endsection
