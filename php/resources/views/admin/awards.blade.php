{{-- K-11 Ödüller. Teslim sistem dışında yapılır, burada durumu işlenir. Ödül geri alma yalnızca sonuçlanmış kurul kararıyla;
     sıradaki eser yükselir. İletişim adresi ekrana gelmez, yalnızca ulaşılabilir olup olmadığı. Antoloji bölümü Faz 2. --}}
@php
  $p = 'admin.awards.';
  $base = href('K-11');
  $day = fn ($d) => \App\Support\Fmt::dateTime($d, 'd MMMM y');
@endphp
@extends('layouts.app', ['title' => t($p.'metaTitle'), 'mainClass' => 's-wide', 'styles' => ['studio', 'admin', 'judging'], 'noindex' => true])
@section('content')
<x-admin-head :title="t($p.'title')" :saved="$saved"/>
@include('admin.picker', ['code' => 'K-11', 'seasons' => $seasons, 'selected' => $sezon])
@if (! $d || ! $d['items'])<p class="yn-soft">{{ t($p.'empty') }}</p>@endif
@foreach ($d['items'] ?? [] as $a)
  @php($shared = count($a['recipients']) > 1)
  @php($sub = t($p.'workLine', ['title' => $a['workTitle'], 'pen' => $a['penName']]))
  <x-card :title="t($p.'kind_'.$a['kind'])">
    <x-slot:status>
      @if ($a['revokedAt'])<x-status-label kind="red">{{ t($p.'revoked', ['at' => $day($a['revokedAt'])]) }}</x-status-label>
      @else<x-status-label :kind="$a['delivery'] === 'delivered' ? 'green' : ($a['delivery'] === 'declined' ? 'secondary' : 'yellow')">{{ t($p.'delivery_'.$a['delivery']) }}</x-status-label>@endif
    </x-slot:status>
    @if ($d['isCoordinator'] && ! $a['revokedAt'])
      <x-slot:actions>
        <x-window :window="'w-delivery-'.$a['awardId']" :title="t($p.'deliveryEdit')" :sub="$sub" :label="t($p.'deliveryEdit')" small>
          <x-form :action="$base.'/teslim'" :name="'delivery-'.$a['awardId']" :submit="t($p.'deliverySave')">
            <input type="hidden" name="sezon" value="{{ $sezon }}"><input type="hidden" name="awardId" value="{{ $a['awardId'] }}">
            @if ($shared)<x-field name="accountId" type="select" :label="t($p.'recipient').' *'" :options="collect($a['recipients'])->mapWithKeys(fn ($x) => [$x['accountId'] => $x['penName']])->all()"/>@endif
            <x-field name="status" type="select" :label="t($p.'deliveryStatus').' *'" :value="$a['delivery'] === 'pending' ? 'contacted' : $a['delivery']" :options="collect(\App\Modules\Judging\AwardsService::DELIVERY)->mapWithKeys(fn ($s) => [$s => t($p.'delivery_'.$s)])->all()"/>
            <x-field name="note" :label="t($p.'deliveryNote')" maxlength="1000"/>
          </x-form>
        </x-window>
        @if ($shared)
          <x-act-confirm :window="'w-shares-'.$a['awardId']" :action="$base.'/paylar'" kind="sec" :label="t($p.'sharesAdjust')" :sub="$sub" :consequence="t($p.'sharesConsequence')" :confirm="t($p.'sharesConfirm')" small>
            <input type="hidden" name="sezon" value="{{ $sezon }}"><input type="hidden" name="workId" value="{{ $a['workId'] }}">
            @foreach ($a['recipients'] as $x)
              <x-field :name="'share_'.$x['accountId']" type="number" :label="t($p.'shareField', ['pen' => $x['penName']]).' *'" :value="$x['shareBp'] / 100" min="0" max="100" step="0.01" required/>
            @endforeach
            <x-field name="reason" :label="t($p.'sharesReason').' *'" :help="t('admin.reasonHelp')" required minlength="10" maxlength="1000"/>
          </x-act-confirm>
        @endif
        @if ($a['child'] && in_array($a['nameStatus'], ['guardian_none', 'guardian_rejected'], true))
          <x-act :action="$base.'/veli-adi'" :fields="['awardId' => $a['awardId'], 'sezon' => $sezon]" small>{{ t($p.'askGuardian') }}</x-act>
        @endif
        @if ($a['boardCases'])
          <x-act-confirm :window="'w-revoke-'.$a['awardId']" :action="$base.'/geri-al'" :label="t($p.'revoke')" :sub="$sub" :consequence="t($p.'revokeConsequence')" :confirm="t($p.'revokeConfirm')" small>
            <input type="hidden" name="sezon" value="{{ $sezon }}"><input type="hidden" name="awardId" value="{{ $a['awardId'] }}">
            <x-field name="boardCaseId" type="select" :label="t($p.'boardCase').' *'" :options="collect($a['boardCases'])->mapWithKeys(fn ($b) => [$b['id'] => t($p.'boardCaseLine', ['label' => $b['label'], 'at' => $day($b['decidedAt'])])])->all()"/>
            <x-field name="reason" :label="t($p.'revokeReason').' *'" :help="t('admin.reasonHelp')" required minlength="10" maxlength="1000"/>
          </x-act-confirm>
        @endif
      </x-slot:actions>
    @endif
    <p class="yn-soft">@include('judging.cat', ['c' => $a, 'withSection' => true])</p>
    <dl class="yn-kv">
      <div><dt>{{ t($p.'workLabel') }}</dt><dd>{{ $sub }}@if ($a['promoted']) · {{ t($p.'promoted') }}@endif</dd></div>
      <div><dt>{{ t($p.'nameLabel') }}</dt><dd>{{ t($p.'name_'.$a['nameStatus']) }}@if ($a['announcedAt']) · {{ t($p.'announced', ['at' => $day($a['announcedAt'])]) }}@endif</dd></div>
      @if ($a['revokedAt'])
        @if ($a['revokeReason'])<div><dt>{{ t($p.'revokeReason') }}</dt><dd>{{ $a['revokeReason'] }}</dd></div>@endif
      @else
        <div><dt>{{ t($p.'deliveryLabel') }}</dt><dd>{{ t($p.'delivery_'.$a['delivery']) }}@if ($a['contactedAt']) · {{ t($p.'contacted', ['at' => $day($a['contactedAt'])]) }}@endif @if ($a['deliveryNote']) · {{ $a['deliveryNote'] }}@endif @if (! $a['contactable']) · {{ t($p.'notContactable') }}@endif</dd></div>
        @if ($shared)
          {{-- Ortak eser: ödül paylara göre bölünür, teslim kişi başınadır --}}
          <div><dt>{{ t($p.'recipientsLabel') }}</dt><dd>
            @foreach ($a['recipients'] as $x){{ t($p.'recipientLine', ['pen' => $x['penName'], 'share' => $x['shareBp'] / 100]) }} · {{ t($p.'delivery_'.$x['delivery']) }}@if (! $x['contactable']) · {{ t($p.'notContactable') }}@endif<br>@endforeach
          </dd></div>
        @endif
      @endif
    </dl>
    @if ($d['isCoordinator'] && ! $a['revokedAt'] && ! $a['boardCases'])<p class="yn-soft">{{ t($p.'noBoardCase') }}</p>@endif
  </x-card>
@endforeach
@if ($anthology)
  @php($pa = 'faz2.anthologyAdmin.')
  <x-card :title="t($pa.'title')">
    @if ($anthology['candidates'])
      <x-slot:actions>
        <x-window window="w-anthology" :title="t($pa.'newTitle')" :label="t($pa.'newTitle')" small wide>
          <x-form :action="$base.'/antoloji'" name="anthology" :submit="t($pa.'create')">
            <input type="hidden" name="sezon" value="{{ $sezon }}">
            <x-field name="title" :label="t($pa.'name').' *'" maxlength="200"/>
            <x-field name="scope" type="textarea" :label="t($pa.'scope')" :help="t($pa.'scopeHelp')" rows="3" maxlength="2000"/>
            <x-field name="respondBy" type="datetime-local" :label="t($pa.'due').' *'"/>
            <x-group name="workIds" :legend="t($pa.'works').' *'">
              @foreach ($anthology['candidates'] as $c)
                <x-check name="workIds[]" :value="$c['workId']" :label="t($pa.'candidate', ['title' => $c['title'], 'who' => $c['penName'], 'kind' => t('admin.awards.kind_'.$c['kind'])])"/>
              @endforeach
            </x-group>
          </x-form>
        </x-window>
      </x-slot:actions>
    @else
      <p class="yn-soft">{{ t($pa.'noCandidates') }}</p>
    @endif
    @foreach ($anthology['anthologies'] as $a)
      <div class="yn-block">
        <div class="yn-card-head">
          <h3 class="yn-card-title">{{ $a['title'] }} <x-status-label :kind="$a['status'] === 'printed' ? 'green' : 'secondary'">{{ t($pa.'status_'.$a['status']) }}</x-status-label></h3>
          <div class="yn-acts">
            <a class="q-outline is-small" href="{{ $base }}/antoloji/{{ $a['id'] }}">{{ t($pa.'export') }}</a>
            @if ($a['status'] === 'exported')<x-act :action="$base.'/antoloji/basildi'" :fields="['id' => $a['id'], 'sezon' => $sezon]" small>{{ t($pa.'printed') }}</x-act>@endif
          </div>
        </div>
        @if ($a['respondBy'])<p class="yn-soft">{{ t($pa.'respondBy', ['at' => \App\Support\Fmt::dateTime($a['respondBy'], 'd MMMM')]) }}</p>@endif
        <ul class="yn-rows">
          @foreach ($a['items'] as $i)
            <li><div class="yn-row-main"><span>{{ t($pa.'itemLine', ['title' => $i['workTitle'], 'who' => $i['penName']]) }}</span>
              @if ($i['minor'] || $i['displayName'])<span class="yn-soft">{{ implode(' · ', array_filter([$i['minor'] ? t($pa.'minor') : null, $i['displayName'] ? t($pa.'bookName', ['name' => $i['displayName']]) : null])) }}</span>@endif</div>
              <x-status-label :kind="match ($i['status']) { 'licensed' => 'green', 'invited' => 'yellow', default => 'secondary' }">{{ t($pa.'item_'.$i['status']) }}</x-status-label></li>
          @endforeach
        </ul>
      </div>
    @endforeach
  </x-card>
@endif
@endsection
