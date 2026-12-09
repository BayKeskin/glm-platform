{{-- J-05 Final kurul ekranı. Kısa listedeki eserler kodla; ön tur ortalaması ve kendi puanınız. Diğer üyelerin puanları ancak
     kendi puanınızı verdikten sonra görünür. Tutanak bütün üyelerin onayıyla kesinleşir; "ödül verilmesin" oybirliği ister. --}}
@php
  $p = 'judging.final.';
  $num = fn ($n) => $n === null ? '—' : \App\Support\Fmt::number($n, 3);
@endphp
@extends('layouts.app', ['title' => t($p.'metaTitle'), 'mainClass' => 's-wide', 'styles' => ['studio', 'judging', 'admin'], 'noindex' => true])
@section('content')
@include('panel.crumbs', ['items' => [[t($p.'toWorks'), href('J-02')]]])
<h1 class="s-title">{{ t($p.'title') }}</h1>
<x-form-error name="page"/>
@if (! $rounds)<p class="s-text">{{ t($p.'empty') }}</p>@endif
@foreach ($rounds as $r)
  @php($mineDone = collect($r['items'])->every(fn ($i) => $i['mine'] !== null))
  <section class="s-section">
    <h2 class="s-heading">@include('judging.cat', ['c' => $r])</h2>
    <p class="s-small"><x-status-label :kind="$r['status'] === 'locked' ? 'green' : 'secondary'">{{ t($p.'status_'.$r['status']) }}</x-status-label></p>
    @if ($r['waitingPedagogue'])<p class="jd-warn">{{ t($p.'waitingPedagogue') }}</p>@endif
    <div class="jd-scroll">
      <table class="s-table">
        <thead><tr><th scope="col">{{ t($p.'code') }}</th><th scope="col">{{ t($p.'prelim') }}</th><th scope="col">{{ t($p.'mine') }}</th><th scope="col">{{ t($p.'others') }}</th></tr></thead>
        <tbody>
          @foreach ($r['items'] as $i)
            <tr>
              <td><x-text-link :href="href('J-03', ['blindCode' => $i['blindCode']], ['asama' => 'final'])">{{ $i['blindCode'] }}</x-text-link></td>
              <td>{{ $num($i['prelimAvg']) }}</td>
              <td>{{ $i['mine'] === null ? t($p.'notYet') : $num($i['mine']) }}</td>
              <td>{{ $i['others'] === null ? t($p.'hidden') : (implode(', ', array_map($num, $i['others'])) ?: '—') }}@if ($i['bigGap']) <x-status-label kind="yellow">{{ t($p.'bigGap', ['pts' => $num($r['divergence'])]) }}</x-status-label>@endif</td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
    <p class="s-text">{{ t($p.'approvals', ['members' => $r['members'], 'approvals' => $r['approvals']]) }}@if ($r['noAwardVotes'] > 0) {{ t($p.'noAwardVotes', ['n' => $r['noAwardVotes']]) }}@endif</p>
    @if ($r['approvedByMe'])
      <p class="s-small">{{ t($p.'approvedByMe') }}</p>
    @elseif (! $r['readOnly'] && $r['status'] !== 'locked')
      @if (! $mineDone)
        <p class="s-small">{{ t($p.'scoreFirst') }}</p>
      @else
        <div class="s-actions">
          <x-confirm-link :action="href('J-05')" :label="t($p.'approve')" :consequence="t($p.'approveConsequence')" :confirm="t($p.'approveConfirm')" :cancel="t($p.'cancel')">
            <input type="hidden" name="roundId" value="{{ $r['roundId'] }}"><input type="hidden" name="_form" value="page">
          </x-confirm-link>
          <x-confirm-link :action="href('J-05')" :label="t($p.'noAward')" :consequence="t($p.'noAwardConsequence')" :confirm="t($p.'noAwardConfirm')" :cancel="t($p.'cancel')">
            <input type="hidden" name="roundId" value="{{ $r['roundId'] }}"><input type="hidden" name="noAward" value="on"><input type="hidden" name="_form" value="page">
          </x-confirm-link>
        </div>
      @endif
    @endif
  </section>
@endforeach
<p class="s-small">{{ t($p.'note') }}</p>
@endsection
