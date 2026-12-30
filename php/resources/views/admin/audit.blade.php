{{-- K-15 Denetim kaydı: salt okunur; süzgeç, sayfalama ve CSV dışa aktarma (dışa aktarma da kayda yazılır). --}}
@php
  $p = 'admin.auditLog.';
  $at = fn ($x) => \App\Support\Fmt::dateTime($x, 'd MMM y HH:mm:ss');
  $f = $d['filters'];
  $q = fn (array $extra = []) => array_filter([...array_diff_key($f, ['sayfa' => 1]), ...$extra], fn ($v) => $v !== null && $v !== '');
  $pages = max(1, (int) ceil($d['total'] / $d['pageSize']));
@endphp
@extends('layouts.app', ['title' => t($p.'metaTitle'), 'mainClass' => 's-wide', 'styles' => ['studio', 'admin'], 'noindex' => true])
@section('content')
<x-admin-head :title="t($p.'title')">
  <x-slot:action><a class="q-outline" href="{{ href('K-15').'/disa-aktar'.(($qs = http_build_query($q())) ? '?'.$qs : '') }}">{{ t($p.'export') }}</a></x-slot:action>
  {{ t($p.'readOnly') }}
</x-admin-head>
<form method="GET" action="{{ href('K-15') }}" class="yn-filter" role="search">
  <x-field name="kisi" :label="t($p.'person')" :value="$f['kisi']" maxlength="60"/>
  <x-field name="islem" type="select" :label="t($p.'action')" :value="$f['islem']" :options="['' => t($p.'all'), ...collect($d['actions'])->mapWithKeys(fn ($a) => [$a => $a])->all()]"/>
  <x-field name="konu" type="select" :label="t($p.'subject')" :value="$f['konu']" :options="['' => t($p.'all'), ...collect($d['subjectTypes'])->mapWithKeys(fn ($a) => [$a => $a])->all()]"/>
  <x-field name="baslangic" type="date" :label="t($p.'from')" :value="$f['baslangic']"/>
  <x-field name="bitis" type="date" :label="t($p.'to')" :value="$f['bitis']"/>
  <button type="submit" class="q-outline">{{ t($p.'filter') }}</button>
</form>
<p class="yn-sum">{{ $d['items'] ? t($p.'count', ['n' => $d['total']]) : t($p.'none') }}</p>
@if ($d['items'])
  <x-card>
    <ul class="yn-rows">
      @foreach ($d['items'] as $e)
        <li>
          <div class="yn-row-main">
            <span class="yn-row-title">{{ t($p.'line', ['at' => $at($e['at']), 'who' => $e['actor'], 'action' => $e['action']]) }}@if ($e['role']) ({{ $e['role'] }})@endif</span>
            @if ($e['reason'])<span class="yn-text">{{ t($p.'reason', ['v' => $e['reason']]) }}</span>@endif
            <span class="yn-soft">{{ t($p.'subjectLine', ['type' => $e['subjectType'], 'id' => $e['subjectId'] ?? '—']) }}</span>
            @if ($e['before'] || $e['after'])
              <details class="yn-more"><summary>{{ t($p.'detail') }}</summary>
                @if ($e['before'])<p class="yn-soft">{{ t($p.'before', ['v' => $e['before']]) }}</p>@endif
                @if ($e['after'])<p class="yn-soft">{{ t($p.'after', ['v' => $e['after']]) }}</p>@endif
              </details>
            @endif
          </div>
        </li>
      @endforeach
    </ul>
  </x-card>
  @include('admin.pages', ['page' => $d['page'], 'pages' => $pages, 'to' => fn ($n) => href('K-15', [], $q(['sayfa' => $n]))])
@endif
@endsection
