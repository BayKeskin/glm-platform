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
@include('admin.crumbs', ['title' => t($p.'title')])
@include('admin.picker', ['code' => 'K-10', 'seasons' => $seasons, 'selected' => $sezon])
@if (! $d)<p class="s-text">{{ t($p.'noSeason') }}</p>@endif
@foreach ($d['categories'] ?? [] as $c)
  @php($k = $c['computed'])
  @php($announced = $k && $k['announcedAt'])
  <section class="s-section">
    <h2 class="s-heading">@include('judging.cat', ['c' => $c, 'withSection' => true])</h2>
    @if (! $c['ready'])<p class="jd-warn">{{ t($p.'notReady') }}</p>@endif
    @if ($c['holds'])<p class="jd-warn">{{ t($p.'holds', ['list' => collect($c['holds'])->map(fn ($h) => t($p.'hold_'.$h['kind'], ['n' => $h['count']]))->implode(', ')]) }}</p>@endif
    @if ($k)
      <dl class="jd-numbers">
        <dt>{{ t($p.'revision') }}</dt><dd>{{ t($p.'revisionLine', ['n' => $k['revision'], 'at' => $at($k['computedAt'])]) }}</dd>
        <dt>{{ t($p.'coordinatorApproval') }}</dt><dd>{{ $k['coordinatorApproval'] ? t($p.'approvedBy', ['by' => $k['coordinatorApproval']['by'], 'at' => $at($k['coordinatorApproval']['at'])]) : t($p.'waiting') }}</dd>
        <dt>{{ t($p.'dataApproval') }}</dt><dd>{{ $k['dataApproval'] ? t($p.'approvedBy', ['by' => $k['dataApproval']['by'], 'at' => $at($k['dataApproval']['at'])]) : t($p.'waiting') }}</dd>
        <dt>{{ t($p.'announcement') }}</dt><dd>{{ $k['announcedAt'] ? t($p.'announcedAt', ['at' => $at($k['announcedAt'])]) : ($k['announceAt'] ? t($p.'scheduled', ['at' => $at($k['announceAt'])]) : t($p.'notAnnounced')) }}</dd>
        @if ($k['noAward'])<dt>{{ t($p.'noAwardTitle') }}</dt><dd>{{ t($p.'noAward') }}</dd>@endif
        @if ($k['updateNote'])<dt>{{ t($p.'updateNoteTitle') }}</dt><dd>{{ $k['updateNote'] }}</dd>@endif
      </dl>
    @endif
    @if ($c['rows'])
      <div class="jd-scroll">
        <table class="s-table">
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
    <div class="ad-stack">
      @if ($d['isCoordinator'] && $c['ready'])
        <x-confirm-link :action="$base.'/hesapla'" :label="$k ? t($p.'recompute') : t($p.'compute')" :consequence="$announced ? t($p.'recomputeConsequence') : t($p.'computeConsequence')" :confirm="t($p.'computeConfirm')" :cancel="t($p.'cancel')">
          <input type="hidden" name="sezon" value="{{ $sezon }}"><input type="hidden" name="categoryId" value="{{ $c['categoryId'] }}">
          @if ($announced)<x-field name="note" :label="t($p.'updateNote')" required minlength="5" maxlength="500"/>@endif
        </x-confirm-link>
      @endif
      @if ($k && ! $announced && ! $k['announceAt'])
        <div class="ad-row">
          @if ($d['isCoordinator'] && ! $k['coordinatorApproval'])
            <x-post-link :action="$base.'/onay'" :fields="['categoryId' => $c['categoryId'], 'sezon' => $sezon, 'as' => 'coordinator', 'revision' => $k['revision']]">{{ t($p.'approveCoordinator') }}</x-post-link>
          @endif
          @if ($d['isDataOfficer'] && ! $k['dataApproval'])
            <x-post-link :action="$base.'/onay'" :fields="['categoryId' => $c['categoryId'], 'sezon' => $sezon, 'as' => 'data_officer', 'revision' => $k['revision']]">{{ t($p.'approveData') }}</x-post-link>
          @endif
        </div>
      @endif
      @if ($d['isCoordinator'] && $k && $k['coordinatorApproval'] && $k['dataApproval'] && ! $k['announceAt'])
        <x-form :action="$base.'/ilan'" :name="'announce-'.$c['categoryId']" :submit="t($p.'announce')" submit-as-link>
          <input type="hidden" name="sezon" value="{{ $sezon }}"><input type="hidden" name="categoryId" value="{{ $c['categoryId'] }}">
          <x-field name="announceAt" type="datetime-local" :label="t($p.'announceAt').' *'" :help="t($p.'announceHelp')"/>
        </x-form>
      @endif
    </div>
    @if ($c['appeals'])
      <h3 class="s-heading">{{ t($p.'appealsTitle') }}</h3>
      <ul class="ad-plain">
        @foreach ($c['appeals'] as $a)
          @php($open = in_array($a['status'], ['submitted', 'under_review'], true))
          <li class="ad-item">
            <span>{{ t($p.'appealLine', ['title' => $a['workTitle'], 'at' => $at($a['submittedAt'])]) }} <x-status-label :kind="$open ? 'yellow' : 'secondary'">{{ t($p.'appeal_'.$a['status']) }}</x-status-label></span>
            <span class="s-small">{{ $a['grounds'] }}</span>
            @if ($d['isCoordinator'] && $open)
              <x-form :action="$base.'/itiraz'" :name="'appeal-'.$a['appealId']" :submit="t($p.'appealSave')" submit-as-link>
                <input type="hidden" name="sezon" value="{{ $sezon }}"><input type="hidden" name="appealId" value="{{ $a['appealId'] }}">
                <x-field name="result" type="select" :label="t($p.'appealResult')" :options="['upheld' => t($p.'appeal_upheld'), 'overturned' => t($p.'appeal_overturned')]"/>
                <x-field name="note" :label="t($p.'appealNote')" required minlength="10" maxlength="2000"/>
              </x-form>
            @endif
          </li>
        @endforeach
      </ul>
    @endif
  </section>
@endforeach
<p class="s-small">{{ t($p.'note') }}</p>
@endsection
