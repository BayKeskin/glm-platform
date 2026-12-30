{{-- K-10 Sonuç hesaplama ve ilan. Hesap yalnızca kilitli hakem puanları ve okur kayıtlarından; puan elle değiştirilmez. İlan için
     koordinatör ve veri sorumlusunun (ayrı kişiler) onayı gerekir; açık dosya varsa ilan bekletilir. --}}
@php
  $p = 'admin.results.';
  $base = href('K-10');
  $at = fn ($d) => \App\Support\Fmt::dateTime($d, 'd MMMM HH:mm');
  $num = fn ($n) => $n === null ? '—' : \App\Support\Fmt::number($n, 3);
@endphp
@extends('layouts.app', ['title' => t($p.'metaTitle'), 'mainClass' => 's-wide', 'styles' => ['studio', 'admin', 'judging'], 'noindex' => true])
@section('content')
<x-admin-head :title="t($p.'title')" :saved="$saved">{{ t($p.'note') }}</x-admin-head>
@include('admin.picker', ['code' => 'K-10', 'seasons' => $seasons, 'selected' => $sezon])
@if (! $d)<p class="yn-soft">{{ t($p.'noSeason') }}</p>@endif
@foreach ($d['categories'] ?? [] as $c)
  @php($k = $c['computed'])
  @php($announced = $k && $k['announcedAt'])
  @php($title = html_entity_decode(trim(view('judging.cat', ['c' => $c, 'withSection' => true])->render()), ENT_QUOTES))
  <x-card :title="$title">
    <x-slot:actions>
      @if ($d['isCoordinator'] && $c['ready'])
        <x-act-confirm :window="'w-compute-'.$c['categoryId']" :action="$base.'/hesapla'" :kind="$announced ? 'dan' : 'sec'" :label="$k ? t($p.'recompute') : t($p.'compute')" :sub="$title" :consequence="$announced ? t($p.'recomputeConsequence') : t($p.'computeConsequence')" :confirm="$k ? t($p.'recompute') : t($p.'computeConfirm')" small>
          <input type="hidden" name="sezon" value="{{ $sezon }}"><input type="hidden" name="categoryId" value="{{ $c['categoryId'] }}">
          @if ($announced)<x-field name="note" :label="t($p.'updateNote').' *'" required minlength="5" maxlength="500"/>@endif
        </x-act-confirm>
      @endif
      @if ($k && ! $announced && ! $k['announceAt'])
        @if ($d['isCoordinator'] && ! $k['coordinatorApproval'])
          <x-act :action="$base.'/onay'" :fields="['categoryId' => $c['categoryId'], 'sezon' => $sezon, 'as' => 'coordinator', 'revision' => $k['revision']]" small>{{ t($p.'approveCoordinator') }}</x-act>
        @endif
        @if ($d['isDataOfficer'] && ! $k['dataApproval'])
          <x-act :action="$base.'/onay'" :fields="['categoryId' => $c['categoryId'], 'sezon' => $sezon, 'as' => 'data_officer', 'revision' => $k['revision']]" small>{{ t($p.'approveData') }}</x-act>
        @endif
      @endif
      @if ($d['isCoordinator'] && $k && $k['coordinatorApproval'] && $k['dataApproval'] && ! $k['announceAt'])
        <x-window :window="'w-announce-'.$c['categoryId']" :title="t($p.'announce')" :sub="$title" :label="t($p.'announce')" small>
          <x-form :action="$base.'/ilan'" :name="'announce-'.$c['categoryId']" :submit="t($p.'announce')">
            <input type="hidden" name="sezon" value="{{ $sezon }}"><input type="hidden" name="categoryId" value="{{ $c['categoryId'] }}">
            <x-field name="announceAt" type="datetime-local" :label="t($p.'announceAt').' *'" :help="t($p.'announceHelp')"/>
          </x-form>
        </x-window>
      @endif
    </x-slot:actions>
    @if (! $c['ready'])<x-notice>{{ t($p.'notReady') }}</x-notice>@endif
    @if ($c['holds'])<x-notice>{{ t($p.'holds', ['list' => collect($c['holds'])->map(fn ($h) => t($p.'hold_'.$h['kind'], ['n' => $h['count']]))->implode(', ')]) }}</x-notice>@endif
    @if ($k)
      <dl class="yn-kv">
        <div><dt>{{ t($p.'revision') }}</dt><dd>{{ t($p.'revisionLine', ['n' => $k['revision'], 'at' => $at($k['computedAt'])]) }}</dd></div>
        <div><dt>{{ t($p.'coordinatorApproval') }}</dt><dd>{{ $k['coordinatorApproval'] ? t($p.'approvedBy', ['by' => $k['coordinatorApproval']['by'], 'at' => $at($k['coordinatorApproval']['at'])]) : t($p.'waiting') }}</dd></div>
        <div><dt>{{ t($p.'dataApproval') }}</dt><dd>{{ $k['dataApproval'] ? t($p.'approvedBy', ['by' => $k['dataApproval']['by'], 'at' => $at($k['dataApproval']['at'])]) : t($p.'waiting') }}</dd></div>
        <div><dt>{{ t($p.'announcement') }}</dt><dd>{{ $k['announcedAt'] ? t($p.'announcedAt', ['at' => $at($k['announcedAt'])]) : ($k['announceAt'] ? t($p.'scheduled', ['at' => $at($k['announceAt'])]) : t($p.'notAnnounced')) }}</dd></div>
        @if ($k['noAward'])<div><dt>{{ t($p.'noAwardTitle') }}</dt><dd>{{ t($p.'noAward') }}</dd></div>@endif
        @if ($k['updateNote'])<div><dt>{{ t($p.'updateNoteTitle') }}</dt><dd>{{ $k['updateNote'] }}</dd></div>@endif
      </dl>
    @endif
    @if ($c['rows'])
      <div class="yn-frame">
        <table class="yn-table">
          <thead><tr>@foreach (['rank', 'work', 'reader', 'judge', 'bonus', 'combined', 'state'] as $h)<th scope="col">{{ t($p.$h) }}</th>@endforeach</tr></thead>
          <tbody>
            @foreach ($c['rows'] as $r)
              <tr>
                <td>{{ $r['rank'] ?? '—' }}@if ($r['tie']) {{ t($p.'tie') }}@endif</td>
                <td>{{ $r['title'] }} · {{ $r['penName'] }}</td>
                <td>{{ t($p.'readerCell', ['score' => $num($r['readerScore']), 'votes' => $r['voteCount']]) }}</td>
                <td>{{ $num($r['judgeScore']) }}</td>
                <td>{{ $num($r['bonus']) }}</td>
                <td>{{ $num($r['combined']) }}</td>
                <td>
                  @foreach ($r['awards'] as $a)<x-status-label kind="green">{{ t($p.'award_'.$a) }}</x-status-label> @endforeach
                  @if (! $r['eligible'] && $r['reason'])<x-status-label kind="secondary">{{ t($p.'reason_'.$r['reason']) }}</x-status-label>@endif
                  @if ($r['eligible'] && $r['shortlisted'] && ! $r['awards']){{ t($p.'shortlisted') }}@endif
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    @endif
    @if ($c['appeals'])
      <h3 class="yn-legend">{{ t($p.'appealsTitle') }}</h3>
      <ul class="yn-rows">
        @foreach ($c['appeals'] as $a)
          @php($open = in_array($a['status'], ['submitted', 'under_review'], true))
          <li>
            <div class="yn-row-main">
              <span class="yn-row-title">{{ t($p.'appealLine', ['title' => $a['workTitle'], 'at' => $at($a['submittedAt'])]) }} <x-status-label :kind="$open ? 'yellow' : 'secondary'">{{ t($p.'appeal_'.$a['status']) }}</x-status-label></span>
              <span class="yn-soft">{{ $a['grounds'] }}</span>
            </div>
            @if ($d['isCoordinator'] && $open)
              <x-window :window="'w-appeal-'.$a['appealId']" :title="t($p.'appealButton')" :sub="$a['workTitle']" :label="t($p.'appealButton')" small>
                <x-form :action="$base.'/itiraz'" :name="'appeal-'.$a['appealId']" :submit="t($p.'appealSave')">
                  <input type="hidden" name="sezon" value="{{ $sezon }}"><input type="hidden" name="appealId" value="{{ $a['appealId'] }}">
                  <p class="yn-soft">{{ $a['grounds'] }}</p>
                  <x-field name="result" type="select" :label="t($p.'appealResult').' *'" :options="['upheld' => t($p.'appeal_upheld'), 'overturned' => t($p.'appeal_overturned')]"/>
                  <x-field name="note" :label="t($p.'appealNote').' *'" required minlength="10" maxlength="2000"/>
                </x-form>
              </x-window>
            @endif
          </li>
        @endforeach
      </ul>
    @endif
  </x-card>
@endforeach
@endsection
