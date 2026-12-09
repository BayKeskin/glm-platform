{{-- V-01 Veli paneli: bağlı çocuklar, son etkinlik ve bekleyen talepler. Çocuk yalnızca rumuzuyla görünür. --}}
@extends('layouts.app', ['title' => t('guardian.panel.title'), 'mainClass' => 'r-page', 'noindex' => true])
@section('content')
<x-kicker>{{ t('guardian.panel.kicker') }}</x-kicker>
<h1 class="r-title">{{ t('guardian.panel.title') }}</h1>
@if (! $p['children'])
  <p class="r-body">{{ t('guardian.panel.empty') }}</p>
@else
  <p class="r-lede">{{ $p['pendingRequests'] ? t('guardian.panel.pending', ['count' => $p['pendingRequests']]) : t('guardian.panel.noPending') }} <x-text-link :href="href('V-03')">{{ t('guardian.panel.approvals') }}</x-text-link></p>
  <ul class="r-plain">
    @foreach ($p['children'] as $c)
      <li class="r-card">
        <span class="r-card-title">{{ $c['penName'] }} <x-status-label :kind="match ($c['status']) { 'active' => 'green', 'suspended' => 'red', default => 'yellow' }">{{ t('guardian.panel.status.'.$c['status']) }}</x-status-label></span>
        <span class="r-small">{{ t('guardian.panel.age', ['group' => $c['ageGroup']]) }}</span>
        <span class="r-small">{{ $c['lastActiveOn'] ? t('guardian.panel.activity', ['date' => \App\Support\Fmt::day($c['lastActiveOn'], 'd MMMM'), 'minutes' => $c['minutesLast7Days'], 'parts' => $c['partsReadLast7Days']]) : t('guardian.panel.noActivity') }}</span>
        <span class="r-inline">
          <x-text-link :href="href('V-02', ['childId' => $c['linkId']])">{{ t('guardian.panel.open') }}</x-text-link>
          <x-text-link :href="href('H-14', [], ['cocuk' => $c['linkId']])">{{ t('guardian.panel.data') }}</x-text-link>
        </span>
      </li>
    @endforeach
  </ul>
@endif
<x-rule/>
<p class="r-small">{{ t('guardian.panel.note') }}</p>
@endsection
