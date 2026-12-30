{{-- K-14 Yaptırımlar. Yarışmadan çıkarma, sonraki yıl yasağı ve ödül geri alma yalnızca sonuçlanmış bir kurul kararı seçilerek
     uygulanır; veritabanı da bunu ister. Çocuk hesaplarında yalnızca rumuz görünür. --}}
@php
  $day = fn ($x) => \App\Support\Fmt::dateTime($x, 'd MMMM y');
  $p = 'admin.sanctions.';
  $kinds = array_values(array_filter(\App\Modules\Protection\SanctionsService::KINDS, fn ($k) => $d['canApplyBoard'] || ! in_array($k, \App\Modules\Protection\SanctionsService::BOARD_ONLY, true)));
  $a = $d['account'];
  $base = href('K-14');
@endphp
@extends('layouts.app', ['title' => t($p.'metaTitle'), 'mainClass' => 's-wide', 'styles' => ['studio', 'admin'], 'noindex' => true])
@section('content')
<x-admin-head :title="t($p.'title')" :saved="$saved">{{ $canApply ? t($p.'lookupHelp') : '' }}</x-admin-head>
<form method="GET" action="{{ $base }}" class="yn-filter is-short" role="search">
  <x-field name="hesap" :label="t($p.'penName')" :value="$hesap" maxlength="60" autocomplete="off"/>
  <button type="submit" class="q-outline">{{ t($p.'lookup') }}</button>
</form>
@if ($a)
  <x-card :title="t($p.'historyTitle', ['who' => $a['penName']])">
    @if ($canApply)
      <x-slot:actions>
        <x-window window="w-apply" :title="t($p.'apply')" :sub="$a['penName']" :label="t($p.'apply')" kind="dan" small>
          <x-form :action="$base.'/uygula'" name="apply" :submit="t($p.'apply')" danger>
            <input type="hidden" name="penName" value="{{ $a['penName'] }}">
            <x-field name="kind" type="select" :label="t($p.'kind').' *'" :options="collect($kinds)->mapWithKeys(fn ($k) => [$k => t($p.'kind_'.$k)])->all()"/>
            <x-field name="reasonCode" :label="t($p.'reasonCode').' *'" :help="t($p.'reasonCodeHelp')" maxlength="40"/>
            <x-field name="workId" type="select" :label="t($p.'subjectWork')" :help="t($p.'subjectWorkHelp')" :options="['' => t($p.'noWork'), ...collect($a['works'])->mapWithKeys(fn ($w) => [$w['id'] => $w['title']])->all()]"/>
            <x-field name="boardCaseId" type="select" :label="t($p.'boardCase')" :help="t($p.'boardCaseHelp')" :options="['' => t($p.'noBoardCase'), ...collect($a['boardCases'])->mapWithKeys(fn ($c) => [$c['id'] => t($p.'boardCaseLine', ['label' => $c['label'], 'at' => $day($c['decidedAt'])])])->all()]"/>
            <x-field name="days" type="number" :label="t($p.'days')" :help="t($p.'daysHelp')" min="1" max="3650"/>
            <x-field name="reason" type="textarea" :label="t($p.'reason').' *'" :help="t($p.'reasonHelp')" rows="3" maxlength="500"/>
          </x-form>
        </x-window>
      </x-slot:actions>
    @endif
    @if (! $a['history'])<p class="yn-soft">{{ t($p.'noHistory') }}</p>@else @include('admin.sanction-list', ['items' => $a['history'], 'canLift' => $canApply, 'key' => 'h']) @endif
  </x-card>
@endif
<x-card :title="t($p.'activeTitle')">
  @if (! $d['active'])<p class="yn-soft">{{ t($p.'noneActive') }}</p>@else @include('admin.sanction-list', ['items' => $d['active'], 'canLift' => $canApply, 'key' => 'a']) @endif
</x-card>
@if ($d['recent'])
  <x-card :title="t($p.'recentTitle')">@include('admin.sanction-list', ['items' => $d['recent'], 'canLift' => false, 'key' => 'r'])</x-card>
@endif
@endsection
