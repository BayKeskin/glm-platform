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
@include('admin.crumbs', ['title' => t($p.'title')])
<p class="s-small">{{ t($p.'readOnly') }}</p>
<section class="s-section">
  <form method="GET" action="{{ href('K-15') }}" class="ad-grid">
    <x-field name="kisi" :label="t($p.'person')" :value="$f['kisi']" maxlength="60"/>
    <x-field name="islem" type="select" :label="t($p.'action')" :value="$f['islem']" :options="['' => t($p.'all'), ...collect($d['actions'])->mapWithKeys(fn ($a) => [$a => $a])->all()]"/>
    <x-field name="konu" type="select" :label="t($p.'subject')" :value="$f['konu']" :options="['' => t($p.'all'), ...collect($d['subjectTypes'])->mapWithKeys(fn ($a) => [$a => $a])->all()]"/>
    <x-field name="baslangic" type="date" :label="t($p.'from')" :value="$f['baslangic']"/>
    <x-field name="bitis" type="date" :label="t($p.'to')" :value="$f['bitis']"/>
    <x-text-link submit>{{ t($p.'filter') }}</x-text-link>
  </form>
  <p class="s-small">{{ t($p.'count', ['n' => $d['total']]) }} <x-text-link :href="href('K-15').'/disa-aktar'.(($qs = http_build_query($q())) ? '?'.$qs : '')">{{ t($p.'export') }}</x-text-link></p>
</section>
<section class="s-section">
  @if (! $d['items'])
    <p class="s-text">{{ t($p.'none') }}</p>
  @else
    <ul class="ad-plain">
      @foreach ($d['items'] as $e)
        <li class="ad-item">
          <span class="s-text">{{ t($p.'line', ['at' => $at($e['at']), 'who' => $e['actor'], 'action' => $e['action']]) }}@if ($e['role']) ({{ $e['role'] }})@endif</span>
          <span class="s-small">{{ t($p.'subjectLine', ['type' => $e['subjectType'], 'id' => $e['subjectId'] ?? '—']) }}</span>
          @if ($e['before'])<span class="s-small">{{ t($p.'before', ['v' => $e['before']]) }}</span>@endif
          @if ($e['after'])<span class="s-small">{{ t($p.'after', ['v' => $e['after']]) }}</span>@endif
          @if ($e['reason'])<span class="s-small">{{ t($p.'reason', ['v' => $e['reason']]) }}</span>@endif
        </li>
      @endforeach
    </ul>
  @endif
  <p class="s-small">
    @if ($d['page'] > 1)<x-text-link :href="href('K-15', [], $q(['sayfa' => $d['page'] - 1]))">{{ t($p.'prev') }}</x-text-link>@endif
    {{ t($p.'page', ['page' => $d['page'], 'pages' => $pages]) }}
    @if ($d['page'] < $pages)<x-text-link :href="href('K-15', [], $q(['sayfa' => $d['page'] + 1]))">{{ t($p.'next') }}</x-text-link>@endif
  </p>
</section>
@endsection
