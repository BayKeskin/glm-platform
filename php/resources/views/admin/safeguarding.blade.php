{{-- K-12 Koruma vakaları. Yalnızca koruma sorumlusu girer; bu ekrana her erişim denetim kaydına yazılır.
     Çocuk hesaplarında yalnızca rumuz görünür; notlar yalnızca bu ekranda okunur. --}}
@php
  $when = fn ($x) => \App\Support\Fmt::dateTime($x);
  $kindOf = fn ($s) => $s === 'urgent' ? 'red' : ($s === 'high' ? 'yellow' : 'secondary');
  $c = $d['selected'];
  $p = 'admin.safeguarding.';
@endphp
@extends('layouts.app', ['title' => t($p.'metaTitle'), 'mainClass' => 's-wide', 'styles' => ['studio', 'admin'], 'noindex' => true])
@section('content')
@if (! $c)
<x-admin-head :title="t($p.'title')" :saved="$saved">{{ t($p.'accessNote') }}</x-admin-head>
<x-card :title="t($p.'openTitle')">
  @if (! $d['items'])
    <p class="yn-soft">{{ t($p.'noneOpen') }}</p>
  @else
    <ul class="yn-rows">
      @foreach ($d['items'] as $i)
        <li>
          <div class="yn-row-main">
            <span class="yn-row-title"><a href="{{ href('K-12', [], ['vaka' => $i['id']]) }}">{{ t($p.'line', ['who' => $i['penName'], 'concern' => t($p.'concern_'.$i['concern'])]) }}</a>
              <x-status-label :kind="$kindOf($i['severity'])">{{ t($p.'severity_'.$i['severity']) }}</x-status-label></span>
            <span class="yn-soft">{{ t($p.'meta', ['source' => t($p.'source_'.$i['source']), 'at' => $when($i['openedAt']), 'who' => $i['assignedTo'] ?? t($p.'unassigned')]) }}</span>
            @if ($i['minutesLeft'] !== null)<strong>{{ $i['minutesLeft'] > 0 ? t($p.'countdown', ['minutes' => $i['minutesLeft']]) : t($p.'overdue') }}</strong>@endif
            @if ($i['escalated'])<span class="yn-text">{{ t($p.'escalated') }}</span>@endif
          </div>
        </li>
      @endforeach
    </ul>
  @endif
  <p class="yn-soft">{{ t($p.'escalationNote', ['minutes' => $d['escalationMinutes']]) }}</p>
</x-card>
@else
  @php($closed = $c['status'] === 'closed')
  @php($base = href('K-12').'/'.$c['id'])
  @php($mine = ! $closed && $c['assignedToMe'])
  @php($sevs = collect(['low', 'medium', 'high', 'urgent'])->mapWithKeys(fn ($v) => [$v => t($p.'severity_'.$v)])->all())
<x-admin-head :title="t($p.'detailTitle', ['who' => $c['penName']])" :saved="$saved" :trail="[[t($p.'title'), href('K-12')]]">
  <x-slot:status><x-status-label :kind="$closed ? 'secondary' : $kindOf($c['severity'])">{{ $closed ? t($p.'status_closed') : t($p.'severity_'.$c['severity']) }}</x-status-label></x-slot:status>
  @if (! $closed && ! $c['assignedToMe'])
    <x-slot:action><x-act :action="$base.'/ustlen'" kind="pri">{{ t($p.'claim') }}</x-act></x-slot:action>
  @endif
  {{ t($p.'accessNote') }}
</x-admin-head>
@if (! $closed && ! $c['assignedToMe'])<x-notice>{{ $c['assignedTo'] ? t($p.'claimedByOther', ['who' => $c['assignedTo']]) : t($p.'claimHelp') }}</x-notice>@endif
<x-card :title="t($p.'recordTitle')">
  @if ($mine)
    <x-slot:actions>
      <x-window window="w-update" :title="t($p.'updateButton')" :sub="$c['penName']" :label="t('admin.edit')" small>
        <x-form :action="$base.'/kaydet'" name="update" :submit="t($p.'save')">
          <x-field name="severity" type="select" :label="t($p.'fSeverity').' *'" :value="$c['severity']" :options="$sevs"/>
          <x-field name="notes" type="textarea" :label="t($p.'notes')" :help="t($p.'notesHelp')" rows="6" :value="$c['notes']" maxlength="4000"/>
          <x-check name="guardianIsConcern" :label="t($p.'guardianIsConcern')" :checked="$c['guardianIsConcern']"/>
        </x-form>
      </x-window>
    </x-slot:actions>
  @endif
  <dl class="yn-kv">
    <div><dt>{{ t($p.'fConcern') }}</dt><dd>{{ t($p.'concern_'.$c['concern']) }}</dd></div>
    <div><dt>{{ t($p.'fSource') }}</dt><dd>{{ t($p.'source_'.$c['source']) }}</dd></div>
    <div><dt>{{ t($p.'fSeverity') }}</dt><dd><x-status-label :kind="$kindOf($c['severity'])">{{ t($p.'severity_'.$c['severity']) }}</x-status-label></dd></div>
    <div><dt>{{ t($p.'fAge') }}</dt><dd>{{ t($p.'age_'.$c['ageGroup']) }}</dd></div>
    <div><dt>{{ t($p.'fGuardian') }}</dt><dd>{{ t($p.'guardian_'.$c['guardian']['status']) }}@if ($c['guardian']['penName']) · {{ $c['guardian']['penName'] }}@endif</dd></div>
    <div><dt>{{ t($p.'fOpened') }}</dt><dd>{{ $when($c['openedAt']) }}</dd></div>
    @if ($c['guardianContactedAt'])<div><dt>{{ t($p.'fContacted') }}</dt><dd>{{ $when($c['guardianContactedAt']) }}</dd></div>@endif
    @if ($c['authorityReferredAt'])<div><dt>{{ t($p.'fReferred') }}</dt><dd>{{ $when($c['authorityReferredAt']) }}</dd></div>@endif
    @if ($c['accountFrozen'])<div><dt>{{ t($p.'fAccount') }}</dt><dd><x-status-label kind="yellow">{{ t($p.'frozen') }}</x-status-label></dd></div>@endif
    @if ($closed)<div><dt>{{ t($p.'fClosure') }}</dt><dd>{{ $c['closureKind'] ? t($p.'closure_'.$c['closureKind']) : '' }} — {{ $c['closureReason'] }}</dd></div>@endif
  </dl>
  @if ($c['guardianIsConcern'])<p class="yn-soft">{{ t($p.'noGuardianContact') }}</p>@endif
  <h3 class="yn-legend">{{ t($p.'notes') }}</h3>
  <p @class(['yn-text yn-keep' => $c['notes'], 'yn-soft' => ! $c['notes']])>{{ $c['notes'] ?: t($p.'noNotes') }}</p>
</x-card>
@if ($c['content'])
  <x-card :title="t($p.'contentTitle')">
    <p class="yn-soft">{{ $c['content']['label'] }}</p>
    @if ($c['content']['excerpt'])<blockquote class="s-quote">{{ $c['content']['excerpt'] }}</blockquote>@endif
  </x-card>
@endif
@if ($c['previous'])
  <x-card :title="t($p.'previousTitle')">
    <ul class="yn-rows">@foreach ($c['previous'] as $x)<li>{{ t($p.'previousLine', ['at' => $when($x['openedAt']), 'concern' => t($p.'concern_'.$x['concern']), 'status' => t($p.'status_'.$x['status'])]) }}</li>@endforeach</ul>
  </x-card>
@endif
@if ($mine)
  <x-card :title="t($p.'actionsTitle')">
    <div class="yn-acts">
      @if (! $c['guardianIsConcern'])
        <x-window window="w-contact" :title="t($p.'contactButton')" :sub="$c['penName']" :label="t($p.'contactButton')">
          <x-form :action="$base.'/veli'" name="contact" :submit="t($p.'contact')">
            <x-field name="at" type="datetime-local" :label="t($p.'contactAt')"/>
            <x-field name="note" :label="t($p.'contactNote')" maxlength="1000"/>
          </x-form>
        </x-window>
      @endif
      <x-window window="w-refer" :title="t($p.'referButton')" :sub="$c['penName']" :label="t($p.'referButton')">
        <x-form :action="$base.'/bildir'" name="refer" :submit="t($p.'refer')">
          <x-field name="at" type="datetime-local" :label="t($p.'referAt')"/>
          <x-field name="note" :label="t($p.'referNote')" maxlength="1000"/>
        </x-form>
      </x-window>
      <x-window window="w-close" :title="t($p.'close')" :sub="$c['penName']" :label="t($p.'close')">
        <x-form :action="$base.'/kapat'" name="close" :submit="t($p.'close')">
          <x-field name="kind" type="select" :label="t($p.'closeKind').' *'" :options="collect(['resolved', 'false_alarm', 'referred'])->mapWithKeys(fn ($v) => [$v => t($p.'closure_'.$v)])->all()"/>
          <x-field name="reason" type="textarea" :label="t($p.'closeReason').' *'" rows="2" maxlength="500"/>
        </x-form>
      </x-window>
      @if (! $c['accountFrozen'])
        <x-act-confirm window="w-freeze" :action="$base.'/dondur'" :label="t($p.'freeze')" :sub="$c['penName']" :consequence="t($p.'freezeConsequence', ['who' => $c['penName']])" :confirm="t($p.'freezeConfirm')">
          <x-field name="reason" :label="t($p.'freezeReason').' *'" :help="t('admin.reasonHelp')" maxlength="500"/>
        </x-act-confirm>
      @endif
    </div>
  </x-card>
@endif
@endif
@endsection
