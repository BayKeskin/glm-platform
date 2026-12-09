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
@include('admin.crumbs', ['title' => t($p.'title')])
<form method="get" action="{{ href('K-16') }}" class="f-row">
  @if ($sezon)<input type="hidden" name="sezon" value="{{ $sezon }}">@endif
  <x-field name="from" type="date" :label="t($p.'from')" :value="$d['from']"/>
  <x-field name="to" type="date" :label="t($p.'to')" :value="$d['to']"/>
  <x-field name="by" type="select" :label="t($p.'by')" :value="$d['by']" :options="collect(array_keys(\App\Modules\Admin\AnalyticsService::BY))->mapWithKeys(fn ($b) => [$b => t($p.'by_'.$b)])->all()"/>
  <x-text-link submit>{{ t($p.'apply') }}</x-text-link>
</form>
<p class="s-small">{{ t($p.'suppression', ['min' => $d['minGroup']]) }}</p>
<section class="s-section">
  <h2 class="s-heading">{{ t($p.'participation') }}</h2>
  <p class="s-text">{{ t($p.'participationLine', ['accounts' => $n($d['participation']['accounts']), 'writers' => $n($d['participation']['writers']), 'readers' => $n($d['participation']['readers'])]) }}</p>
  @if ($d['followDaysAvg'] !== null)<p class="s-small">{{ t($p.'follow', ['days' => $d['followDaysAvg']]) }}</p>@endif
</section>
<section class="s-section">
  <h2 class="s-heading">{{ t($p.'breakdown') }}</h2>
  <table class="f-table">
    <thead><tr><th scope="col">{{ t($p.'by_'.$d['by']) }}</th><th scope="col">{{ t($p.'writers') }}</th><th scope="col">{{ t($p.'works') }}</th>
      <th scope="col">{{ t($p.'parts') }}</th><th scope="col">{{ t($p.'completion') }}</th></tr></thead>
    <tbody>
      @foreach ($d['breakdown'] as $b)
        <tr><th scope="row">{{ $b['key'] }}</th><td>{{ $n($b['writers']) }}</td><td>{{ $n($b['works']) }}</td><td>{{ $n($b['parts']) }}</td><td>{{ $pct($b['completionPct']) }}</td></tr>
      @endforeach
    </tbody>
  </table>
</section>
<section class="s-section">
  <h2 class="s-heading">{{ t($p.'review') }}</h2>
  <p class="s-text">{{ t($p.'reviewLine', ['decisions' => $n($d['review']['decisions']), 'hours' => $d['review']['medianHours'] ?? 0, 'changes' => $pct($d['review']['changesPct']), 'reject' => $pct($d['review']['rejectPct'])]) }}</p>
  <p class="s-small">{{ t($p.'fraud', ['count' => $d['fraudAttempts']]) }}@if ($d['aiCostPerPartMicros'] !== null) {{ t($p.'aiCost', ['cost' => number_format($d['aiCostPerPartMicros'] / 1000000, 4, ',', '.')]) }}@endif</p>
</section>
@if ($d['topics'])
  <section class="s-section">
    <h2 class="s-heading">{{ t($p.'topics') }}</h2>
    <ul class="ad-plain">
      @foreach ($d['topics'] as $x)<li class="s-small">{{ t($p.'topicLine', ['label' => $x['label'], 'works' => $x['works']]) }}</li>@endforeach
    </ul>
  </section>
@endif
<section class="s-section">
  <h2 class="s-heading">{{ t($p.'questions') }}</h2>
  <p class="s-text">{{ t($p.'questionsLine', ['published' => $n($d['questions']['published']), 'licensed' => $d['questions']['licensed']]) }}</p>
  <p class="ad-row"><x-text-link :href="href('K-16').'/disa-aktar?'.http_build_query($qs)">{{ t($p.'export') }}</x-text-link></p>
  <x-post-link :action="href('K-16').'/sorular'">{{ t($p.'exportQuestions') }}</x-post-link>
</section>
@endsection
