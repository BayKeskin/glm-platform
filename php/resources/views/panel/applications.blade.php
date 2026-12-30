{{-- Y-13 Başvuru değerlendirme (B10, B11). Başvuru kurulu Yazarlar Bölümü başvurularına, kurul ya da dalın Üstad'ı Usta
     terfisine bakar; süperadmin hepsini görür, kurul başvurularına görüş yazmaz. Diğer görüşler kendi görüşünden sonra açılır. Yeter sayıya ulaşınca karar verilir ve yazara bildirilir. --}}
@php
  $p = 'faz2.board.';
  $ta = 'faz2.apply.';
@endphp
@extends('layouts.app', ['title' => t($p.'title'), 'mainClass' => 's-wide', 'styles' => ['studio', 'admin'], 'noindex' => true])
@section('content')
@include('panel.crumbs', ['items' => [[t($p.'toPanel'), href('Y-01')]]])
<h1 class="s-title">{{ t($p.'title') }}</h1>
<x-form-error name="page"/>
<p class="s-small">{{ t($p.'lede', ['quorum' => $d['quorum']]) }}</p>
@if (! $d['items'])<p class="s-text">{{ t($p.'empty') }}</p>@endif
@if ($d['boardShort'])
  <x-gap tag="p" :fix="\App\Support\Gap::fix('applications_board_short')">{{ t($p.'boardShort') }}</x-gap>
@endif
@foreach ($d['items'] as $a)
  <section class="s-section">
    <h2 class="s-heading">{{ t($p.'heading', ['who' => $a['penName'], 'craft' => $a['craftName'], 'target' => t($ta.'rank_'.$a['targetRank'])]) }}@if ($a['renewal']) · {{ t($ta.'renewalShort') }}@endif</h2>
    <p class="s-small">{{ \App\Support\Fmt::dateTime($a['createdAt'], 'd MMMM') }} · {{ t($p.'record', ['completed' => $a['history']['completedWorks'], 'awards' => $a['history']['awards'], 'sanctions' => $a['history']['sanctions']]) }}</p>
    @if ($a['history']['lastYear'])
      <p class="s-small">{{ t($p.'lastYear', $a['history']['lastYear']) }}</p>
    @endif
    @if ($a['resume'])<p class="s-text">{{ $a['resume'] }}</p>@endif
    @if ($a['publications'])
      <ul class="yn-plain">
        @foreach ($a['publications'] as $pub)<li class="s-small">{{ implode(', ', array_filter([$pub['name'] ?? '', $pub['place'] ?? '', $pub['year'] ?? ''])) }}</li>@endforeach
      </ul>
    @endif
    @if ($a['sample'])<p class="s-quote">{{ $a['sample'] }}</p>@endif
    @unless ($a['votable'])<p class="s-small">{{ t($p.'watchOnly') }}</p>@endunless
    @if ($a['mineDone'])
      <ul class="yn-plain">
        @foreach ($a['opinions'] as $o)
          <li class="s-small">{{ $o['penName'] }}:
            @if ($o['recused']){{ t($p.'recused') }}@elseif ($o['verdict'])<x-status-label :kind="$o['verdict'] === 'approve' ? 'green' : 'red'">{{ t($p.'verdict_'.$o['verdict']) }}</x-status-label>@else{{ t($p.'waiting') }}@endif
            @if ($o['note']) {{ $o['note'] }}@endif
          </li>
        @endforeach
      </ul>
    @else
      <x-form :action="href('Y-13').'/gorus'" :name="'verdict-'.$a['id']" :submit="t($p.'save')" submit-as-link>
        <input type="hidden" name="id" value="{{ $a['id'] }}">
        <x-group name="verdict" :legend="t($p.'verdict').' *'">
          <x-check type="radio" name="verdict" value="approve" :label="t($p.'verdict_approve')"/>
          <x-check type="radio" name="verdict" value="reject" :label="t($p.'verdict_reject')"/>
        </x-group>
        <x-field name="note" type="textarea" :label="t($p.'note')" :help="t($p.'noteHelp')" rows="3" maxlength="2000"/>
      </x-form>
      <x-post-link :action="href('Y-13').'/cekil'" :fields="['id' => $a['id']]">{{ t($p.'recuse') }}</x-post-link>
    @endif
  </section>
@endforeach
@endsection
