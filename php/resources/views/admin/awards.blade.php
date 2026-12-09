{{-- K-11 Ödüller. Teslim sistem dışında yapılır, burada durumu işlenir. Ödül geri alma yalnızca sonuçlanmış kurul kararıyla;
     sıradaki eser yükselir. İletişim adresi ekrana gelmez, yalnızca ulaşılabilir olup olmadığı. Antoloji bölümü Faz 2. --}}
@php
  $p = 'admin.awards.';
  $base = href('K-11');
  $day = fn ($d) => \App\Support\Fmt::dateTime($d, 'd MMMM y');
@endphp
@extends('layouts.app', ['title' => t($p.'metaTitle'), 'mainClass' => 's-wide', 'styles' => ['studio', 'admin', 'judging'], 'noindex' => true])
@section('content')
@include('admin.crumbs', ['title' => t($p.'title')])
@include('admin.picker', ['code' => 'K-11', 'seasons' => $seasons, 'selected' => $sezon])
@if (! $d || ! $d['items'])<p class="s-text">{{ t($p.'empty') }}</p>@endif
@if ($d && $d['items'])
  <ul class="ad-plain">
    @foreach ($d['items'] as $a)
      <li class="ad-item">
        <span><strong>{{ t($p.'kind_'.$a['kind']) }}</strong> · @include('judging.cat', ['c' => $a, 'withSection' => true])</span>
        <span>{{ t($p.'workLine', ['title' => $a['workTitle'], 'pen' => $a['penName']]) }}@if ($a['promoted']) · {{ t($p.'promoted') }}@endif</span>
        <span class="s-small">{{ t($p.'name_'.$a['nameStatus']) }}@if ($a['announcedAt']) · {{ t($p.'announced', ['at' => $day($a['announcedAt'])]) }}@endif</span>
        @if ($a['revokedAt'])
          <span><x-status-label kind="red">{{ t($p.'revoked', ['at' => $day($a['revokedAt'])]) }}</x-status-label>@if ($a['revokeReason']) <span class="s-small">{{ $a['revokeReason'] }}</span>@endif</span>
        @else
          <span><x-status-label :kind="$a['delivery'] === 'delivered' ? 'green' : ($a['delivery'] === 'declined' ? 'secondary' : 'yellow')">{{ t($p.'delivery_'.$a['delivery']) }}</x-status-label>@if ($a['contactedAt']) · {{ t($p.'contacted', ['at' => $day($a['contactedAt'])]) }}@endif @if ($a['deliveryNote']) · {{ $a['deliveryNote'] }}@endif @if (! $a['contactable']) · {{ t($p.'notContactable') }}@endif</span>
          @php $shared = count($a['recipients']) > 1; @endphp
          @if ($shared)
            {{-- Ortak eser: ödül paylara göre bölünür, teslim kişi başınadır --}}
            <ul class="ad-plain">
              @foreach ($a['recipients'] as $x)
                <li class="s-small">{{ t($p.'recipientLine', ['pen' => $x['penName'], 'share' => $x['shareBp'] / 100]) }} · {{ t($p.'delivery_'.$x['delivery']) }}@if (! $x['contactable']) · {{ t($p.'notContactable') }}@endif</li>
              @endforeach
            </ul>
          @endif
          @if ($d['isCoordinator'])
            <x-form :action="$base.'/teslim'" :name="'delivery-'.$a['awardId']" :submit="t($p.'deliverySave')" submit-as-link>
              <input type="hidden" name="sezon" value="{{ $sezon }}"><input type="hidden" name="awardId" value="{{ $a['awardId'] }}">
              @if ($shared)<x-field name="accountId" type="select" :label="t($p.'recipient')" :options="collect($a['recipients'])->mapWithKeys(fn ($x) => [$x['accountId'] => $x['penName']])->all()"/>@endif
              <x-field name="status" type="select" :label="t($p.'deliveryStatus')" :value="$a['delivery'] === 'pending' ? 'contacted' : $a['delivery']" :options="collect(\App\Modules\Judging\AwardsService::DELIVERY)->mapWithKeys(fn ($s) => [$s => t($p.'delivery_'.$s)])->all()"/>
              <x-field name="note" :label="t($p.'deliveryNote')" maxlength="1000"/>
            </x-form>
            @if ($shared)
              <x-confirm-action :action="$base.'/paylar'" :label="t($p.'sharesAdjust')" :consequence="t($p.'sharesConsequence')" :confirm="t($p.'sharesConfirm')" :cancel="t($p.'cancel')">
                <input type="hidden" name="sezon" value="{{ $sezon }}"><input type="hidden" name="workId" value="{{ $a['workId'] }}">
                @foreach ($a['recipients'] as $x)
                  <x-field :name="'share_'.$x['accountId']" type="number" :label="t($p.'shareField', ['pen' => $x['penName']])" :value="$x['shareBp'] / 100" min="0" max="100" step="0.01" required/>
                @endforeach
                <x-field name="reason" :label="t($p.'sharesReason')" required minlength="10" maxlength="1000"/>
              </x-confirm-action>
            @endif
            @if ($a['child'] && in_array($a['nameStatus'], ['guardian_none', 'guardian_rejected'], true))
              <x-post-link :action="$base.'/veli-adi'" :fields="['awardId' => $a['awardId'], 'sezon' => $sezon]">{{ t($p.'askGuardian') }}</x-post-link>
            @endif
            @if (! $a['boardCases'])
              <span class="s-small">{{ t($p.'noBoardCase') }}</span>
            @else
              <x-confirm-action :action="$base.'/geri-al'" :label="t($p.'revoke')" :consequence="t($p.'revokeConsequence')" :confirm="t($p.'revokeConfirm')" :cancel="t($p.'cancel')">
                <input type="hidden" name="sezon" value="{{ $sezon }}"><input type="hidden" name="awardId" value="{{ $a['awardId'] }}">
                <x-field name="boardCaseId" type="select" :label="t($p.'boardCase')" :options="collect($a['boardCases'])->mapWithKeys(fn ($b) => [$b['id'] => t($p.'boardCaseLine', ['label' => $b['label'], 'at' => $day($b['decidedAt'])])])->all()"/>
                <x-field name="reason" :label="t($p.'revokeReason')" required minlength="10" maxlength="1000"/>
              </x-confirm-action>
            @endif
          @endif
        @endif
      </li>
    @endforeach
  </ul>
@endif
@if ($anthology)
  @php($pa = 'faz2.anthologyAdmin.')
  <section class="s-section">
    <h2 class="s-heading">{{ t($pa.'title') }}</h2>
    @foreach ($anthology['anthologies'] as $a)
      <div class="ad-stack">
        <p class="s-text">{{ $a['title'] }} <x-status-label :kind="$a['status'] === 'printed' ? 'green' : 'secondary'">{{ t($pa.'status_'.$a['status']) }}</x-status-label></p>
        @if ($a['respondBy'])<p class="s-small">{{ t($pa.'respondBy', ['at' => \App\Support\Fmt::dateTime($a['respondBy'], 'd MMMM')]) }}</p>@endif
        <ul class="ad-plain">
          @foreach ($a['items'] as $i)
            <li class="s-small">{{ t($pa.'itemLine', ['title' => $i['workTitle'], 'who' => $i['penName']]) }}@if ($i['minor']) · {{ t($pa.'minor') }}@endif
              <x-status-label :kind="match ($i['status']) { 'licensed' => 'green', 'invited' => 'yellow', default => 'secondary' }">{{ t($pa.'item_'.$i['status']) }}</x-status-label>@if ($i['displayName']) · {{ t($pa.'bookName', ['name' => $i['displayName']]) }}@endif</li>
          @endforeach
        </ul>
        <p class="ad-row">
          <x-text-link :href="$base.'/antoloji/'.$a['id']">{{ t($pa.'export') }}</x-text-link>
          @if ($a['status'] === 'exported')
            <x-post-link :action="$base.'/antoloji/basildi'" :fields="['id' => $a['id'], 'sezon' => $sezon]">{{ t($pa.'printed') }}</x-post-link>
          @endif
        </p>
      </div>
    @endforeach
    @if (! $anthology['candidates'])
      <p class="s-small">{{ t($pa.'noCandidates') }}</p>
    @else
      <h3 class="s-heading">{{ t($pa.'newTitle') }}</h3>
      <x-form :action="$base.'/antoloji'" name="anthology" :submit="t($pa.'create')" submit-as-link>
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
    @endif
  </section>
@endif
@endsection
