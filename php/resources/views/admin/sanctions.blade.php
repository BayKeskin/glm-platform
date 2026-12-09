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
@include('admin.crumbs', ['title' => t($p.'title')])
<section class="s-section">
  <h2 class="s-heading">{{ t($p.'activeTitle') }}</h2>
  @if (! $d['active'])<p class="s-text">{{ t($p.'noneActive') }}</p>@else @include('admin.sanction-list', ['items' => $d['active'], 'canLift' => $canApply]) @endif
</section>
<section class="s-section">
  <h2 class="s-heading">{{ t($p.'accountTitle') }}</h2>
  <form method="GET" action="{{ $base }}" class="ad-row">
    <x-field name="hesap" :label="t($p.'penName')" :value="$hesap" maxlength="60"/>
    <x-text-link submit>{{ t($p.'lookup') }}</x-text-link>
  </form>
  @if ($a)
    <h3 class="s-heading">{{ t($p.'historyTitle', ['who' => $a['penName']]) }}</h3>
    @if (! $a['history'])<p class="s-text">{{ t($p.'noHistory') }}</p>@else @include('admin.sanction-list', ['items' => $a['history'], 'canLift' => $canApply]) @endif
    @if ($canApply)
      <x-form :action="$base.'/uygula'" name="apply" :submit="t($p.'apply')" submit-as-link>
        <input type="hidden" name="penName" value="{{ $a['penName'] }}">
        <x-field name="kind" type="select" :label="t($p.'kind').' *'" :options="collect($kinds)->mapWithKeys(fn ($k) => [$k => t($p.'kind_'.$k)])->all()"/>
        <x-field name="reasonCode" :label="t($p.'reasonCode').' *'" :help="t($p.'reasonCodeHelp')" maxlength="40"/>
        <x-field name="workId" type="select" :label="t($p.'subjectWork')" :help="t($p.'subjectWorkHelp')" :options="['' => t($p.'noWork'), ...collect($a['works'])->mapWithKeys(fn ($w) => [$w['id'] => $w['title']])->all()]"/>
        <x-field name="boardCaseId" type="select" :label="t($p.'boardCase')" :help="t($p.'boardCaseHelp')" :options="['' => t($p.'noBoardCase'), ...collect($a['boardCases'])->mapWithKeys(fn ($c) => [$c['id'] => t($p.'boardCaseLine', ['label' => $c['label'], 'at' => $day($c['decidedAt'])])])->all()]"/>
        <x-field name="days" type="number" :label="t($p.'days')" :help="t($p.'daysHelp')" min="1" max="3650"/>
        <x-field name="reason" type="textarea" :label="t($p.'reason').' *'" :help="t($p.'reasonHelp')" rows="3" maxlength="500"/>
      </x-form>
    @endif
  @endif
</section>
@if ($d['recent'])
  <section class="s-section">
    <h2 class="s-heading">{{ t($p.'recentTitle') }}</h2>
    @include('admin.sanction-list', ['items' => $d['recent'], 'canLift' => false])
  </section>
@endif
@endsection
