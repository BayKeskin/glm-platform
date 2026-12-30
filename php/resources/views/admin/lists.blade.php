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
@extends('layouts.app', ['title' => t('admin.lists.metaTitle'), 'mainClass' => 's-wide', 'styles' => ['studio', 'admin'], 'noindex' => true])
@section('content')
<x-admin-head :title="t('admin.lists.title')" :saved="$saved">{{ t('admin.lists.noManual') }}</x-admin-head>
<form method="GET" action="{{ $base }}" class="yn-filter is-short">
  <x-field name="tarih" type="date" :label="t('admin.lists.date')" :value="$a['date']"/>
  <button type="submit" class="q-outline">{{ t('admin.lists.show') }}</button>
</form>
@if (($a['run']['status'] ?? null) === 'failed')
  <x-notice kind="warn" :title="t('admin.lists.runFailed', ['n' => $a['run']['attempts']])">{{ $a['run']['error'] }}</x-notice>
  @if ($canEdit && $statDate)<div class="yn-acts"><x-act :action="$base.'/yeniden-uret'" :fields="['statDate' => $statDate, 'date' => $a['date']]">{{ t('admin.lists.rerun') }}</x-act></div>@endif
@endif
<x-card :title="t('admin.lists.flagsTitle')">
  @if (! $open)<p class="yn-soft">{{ t('admin.lists.noFlags') }}</p>@else<ul class="yn-rows">@foreach ($open as $x)@include('admin.flag')@endforeach</ul>@endif
  @if ($done)
    <details class="yn-more"><summary>{{ t('admin.lists.doneFlags', ['n' => count($done)]) }}</summary>
      <ul class="yn-rows">@foreach ($done as $x)@include('admin.flag')@endforeach</ul></details>
  @endif
</x-card>
<p class="yn-sum">{{ t('admin.lists.dayLine', ['date' => \App\Support\Fmt::dateTime($a['date'], 'd MMMM y')]) }}@if ($a['formulaVersion'] !== null) · {{ t('admin.lists.formula', ['v' => $a['formulaVersion']]) }}@endif</p>
@if (! $a['lists'])<p class="yn-soft">{{ t('admin.lists.noLists') }}</p>@endif
@foreach ($a['lists'] as $l)
  @php($title = t('review.genre.'.$l['genre']).' · '.t('review.level.'.$l['level']).' · '.t('admin.lists.kind_'.$l['kind']).($l['revision'] > 1 ? ' · '.t('admin.lists.revision', ['n' => $l['revision']]) : ''))
  <x-card :title="$title">
    @if ($canEdit)<x-slot:actions><x-act :action="$base.'/yeniden-hesap'" :fields="['listId' => $l['id'], 'date' => $a['date']]" small>{{ t('admin.lists.recompute') }}</x-act></x-slot:actions> @endif
    @if ($l['correctionReason'])<p class="yn-soft">{{ t('admin.lists.corrected', ['reason' => $l['correctionReason']]) }}</p>@endif
    @if (! $l['entries'])
      <p class="yn-soft">{{ t('admin.lists.emptyList') }}</p>
    @else
      <div class="yn-frame">
      <table class="yn-table">
        <thead><tr><th scope="col">{{ t('admin.lists.rank') }}</th><th scope="col">{{ t('admin.lists.work') }}</th><th scope="col">{{ t('admin.lists.total') }}</th>
          <th scope="col">{{ t('admin.lists.read') }}</th><th scope="col">{{ t('admin.lists.vote') }}</th><th scope="col">{{ t('admin.lists.continuation') }}</th>
          <th scope="col">{{ t('admin.lists.consistency') }}</th><th scope="col">{{ t('admin.lists.inputs') }}</th></tr></thead>
        <tbody>
          @foreach ($l['entries'] as $e)
            <tr><td>{{ $e['rank'] }}</td><td>{{ $e['title'] }} ({{ $e['penName'] }})</td><td>{{ $num($e['score']) }}</td><td>{{ $num($e['read']) }}</td>
              <td>{{ $num($e['vote']) }}</td><td>{{ $num($e['continuation']) }}</td><td>{{ $num($e['consistency']) }}</td>
              <td class="yn-soft">{{ collect(['reads', 'voteCount', 'missedDays'])->filter(fn ($k) => array_key_exists($k, $e['inputs']))->map(fn ($k) => $k.': '.json_encode($e['inputs'][$k]))->implode(' · ') }}</td></tr>
          @endforeach
        </tbody>
      </table>
      </div>
    @endif
    @if ($l['recompute'])
      <x-notice :kind="$l['recompute']['differs'] ? 'info' : 'ok'">{{ $l['recompute']['differs'] ? t('admin.lists.recomputeDiffers') : t('admin.lists.recomputeSame') }}
        @if ($l['recompute']['differs'])<ol>@foreach ($l['recompute']['entries'] as $e)<li>{{ $e['title'] }}</li>@endforeach</ol>@endif</x-notice>
      @if ($l['recompute']['differs'] && $canEdit)
        <div class="yn-acts">
          <x-window :window="'w-rec-'.$l['id']" :title="t('admin.lists.correctionTitle')" :sub="$title" :label="t('admin.lists.publishCorrection')">
            <x-form :action="$base.'/duzeltme'" :name="'rec-'.$l['id']" :submit="t('admin.lists.publishCorrection')">
              <input type="hidden" name="recomputeId" value="{{ $l['recompute']['id'] }}"><input type="hidden" name="date" value="{{ $a['date'] }}">
              <x-field name="reason" type="textarea" :label="t('admin.lists.correctionReason').' *'" rows="2" maxlength="500"/>
            </x-form>
          </x-window>
        </div>
      @endif
    @endif
  </x-card>
@endforeach
<x-card :title="t('admin.lists.excludeTitle')">
  @if ($canEdit)
    <x-slot:actions>
      <x-window window="w-exclude" :title="t('admin.lists.excludeTitle')" :label="t('admin.lists.excludeButton')" small>
        <x-form :action="$base.'/gun-cikar'" name="exclude" :submit="t('admin.lists.exclude')">
          <input type="hidden" name="date" value="{{ $a['date'] }}">
          <x-field name="excludeDate" type="date" :label="t('admin.lists.excludeDate').' *'"/>
          <x-field name="reason" type="textarea" :label="t('admin.lists.excludeReason').' *'" :help="t('admin.reasonHelp')" rows="2" maxlength="500"/>
        </x-form>
      </x-window>
    </x-slot:actions>
  @endif
  @if ($a['excludedDays'])
    <ul class="yn-rows">@foreach ($a['excludedDays'] as $x)<li><div class="yn-row-main"><span class="yn-row-title">{{ $x['date'] }}</span><span class="yn-soft">{{ $x['reason'] }}</span></div></li>@endforeach</ul>
  @else<p class="yn-soft">{{ t('admin.lists.excludeNone') }}</p>@endif
</x-card>
@endsection
