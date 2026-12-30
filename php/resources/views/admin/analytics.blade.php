{{-- K-16 Analiz paneli (F10). Yalnızca toplu sayılar; küçük gruplar gizlenir. Dışa aktarma ve Doğru Soru aktarımı
     denetim kaydına yazılır. --}}
@php
  $p = 'faz2.analytics.';
  $n = fn ($v) => $v === null ? t($p.'hidden') : (string) $v;
  $pct = fn ($v) => $v === null ? t($p.'hidden') : '%'.$v;
  $qs = array_filter(['from' => $d['from'], 'to' => $d['to'], 'by' => $d['by'], 'sezon' => $sezon]);
@endphp
@extends('layouts.app', ['title' => t($p.'title'), 'mainClass' => 's-wide', 'styles' => ['studio', 'admin'], 'noindex' => true])
@section('content')
<x-admin-head :title="t($p.'title')">
  <x-slot:action><a class="q-outline" href="{{ href('K-16').'/disa-aktar?'.http_build_query($qs) }}">{{ t($p.'export') }}</a></x-slot:action>
  {{ t($p.'suppression', ['min' => $d['minGroup']]) }}
</x-admin-head>
<form method="get" action="{{ href('K-16') }}" class="yn-filter">
  @if ($sezon)<input type="hidden" name="sezon" value="{{ $sezon }}">@endif
  <x-field name="from" type="date" :label="t($p.'from')" :value="$d['from']"/>
  <x-field name="to" type="date" :label="t($p.'to')" :value="$d['to']"/>
  <x-field name="by" type="select" :label="t($p.'by')" :value="$d['by']" :options="collect(array_keys(\App\Modules\Admin\AnalyticsService::BY))->mapWithKeys(fn ($b) => [$b => t($p.'by_'.$b)])->all()"/>
  <button type="submit" class="q-outline">{{ t($p.'apply') }}</button>
</form>
<x-card :title="t($p.'participation')">
  <p class="yn-text">{{ t($p.'participationLine', ['accounts' => $n($d['participation']['accounts']), 'writers' => $n($d['participation']['writers']), 'readers' => $n($d['participation']['readers'])]) }}</p>
  @if ($d['followDaysAvg'] !== null)<p class="yn-soft">{{ t($p.'follow', ['days' => $d['followDaysAvg']]) }}</p>@endif
</x-card>
<x-card :title="t($p.'breakdown')">
  <div class="yn-frame"><table class="yn-table">
    <thead><tr><th scope="col">{{ t($p.'by_'.$d['by']) }}</th><th scope="col">{{ t($p.'writers') }}</th><th scope="col">{{ t($p.'works') }}</th>
      <th scope="col">{{ t($p.'parts') }}</th><th scope="col">{{ t($p.'completion') }}</th></tr></thead>
    <tbody>
      @foreach ($d['breakdown'] as $b)
        <tr><th scope="row">{{ $b['key'] }}</th><td>{{ $n($b['writers']) }}</td><td>{{ $n($b['works']) }}</td><td>{{ $n($b['parts']) }}</td><td>{{ $pct($b['completionPct']) }}</td></tr>
      @endforeach
    </tbody>
  </table></div>
</x-card>
<x-card :title="t($p.'review')">
  <p class="yn-text">{{ t($p.'reviewLine', ['decisions' => $n($d['review']['decisions']), 'hours' => $d['review']['medianHours'] ?? 0, 'changes' => $pct($d['review']['changesPct']), 'reject' => $pct($d['review']['rejectPct'])]) }}</p>
  <p class="yn-soft">{{ t($p.'fraud', ['count' => $d['fraudAttempts']]) }}@if ($d['aiCostPerPartMicros'] !== null) {{ t($p.'aiCost', ['cost' => number_format($d['aiCostPerPartMicros'] / 1000000, 4, ',', '.')]) }}@endif</p>
</x-card>
@if ($d['topics'])
  <x-card :title="t($p.'topics')">
    <ul class="yn-rows">
      @foreach ($d['topics'] as $x)<li>{{ t($p.'topicLine', ['label' => $x['label'], 'works' => $x['works']]) }}</li>@endforeach
    </ul>
  </x-card>
@endif
<x-card :title="t($p.'questions')">
  <p class="yn-text">{{ t($p.'questionsLine', ['published' => $n($d['questions']['published']), 'licensed' => $d['questions']['licensed']]) }}</p>
  <div class="yn-acts"><x-act :action="href('K-16').'/sorular'" small>{{ t($p.'exportQuestions') }}</x-act></div>
</x-card>
@endsection
