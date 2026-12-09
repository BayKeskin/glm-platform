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
@include('admin.crumbs', ['title' => t($p.'title')])
<p class="s-small">{{ t($p.'accessNote') }}</p>
<section class="s-section">
  <h2 class="s-heading">{{ t($p.'openTitle') }}</h2>
  @if (! $d['items'])
    <p class="s-text">{{ t($p.'noneOpen') }}</p>
  @else
    <ul class="ad-plain">
      @foreach ($d['items'] as $i)
        <li class="ad-item">
          <span class="s-text"><x-text-link :href="href('K-12', [], ['vaka' => $i['id']])">{{ t($p.'line', ['who' => $i['penName'], 'concern' => t($p.'concern_'.$i['concern'])]) }}</x-text-link>
            <x-status-label :kind="$kindOf($i['severity'])">{{ t($p.'severity_'.$i['severity']) }}</x-status-label></span>
          <span class="s-small">{{ t($p.'meta', ['source' => t($p.'source_'.$i['source']), 'at' => $when($i['openedAt']), 'who' => $i['assignedTo'] ?? t($p.'unassigned')]) }}</span>
          @if ($i['minutesLeft'] !== null)<span class="s-warn">{{ $i['minutesLeft'] > 0 ? t($p.'countdown', ['minutes' => $i['minutesLeft']]) : t($p.'overdue') }}</span>@endif
          @if ($i['escalated'])<span class="s-warn">{{ t($p.'escalated') }}</span>@endif
        </li>
      @endforeach
    </ul>
  @endif
</section>
@if ($c)
  @php($closed = $c['status'] === 'closed')
  @php($base = href('K-12').'/'.$c['id'])
  <section class="s-section">
    <h2 class="s-heading">{{ t($p.'detailTitle', ['who' => $c['penName']]) }}</h2>
    <dl class="ad-evidence">
      <dt>{{ t($p.'fConcern') }}</dt><dd>{{ t($p.'concern_'.$c['concern']) }}</dd>
      <dt>{{ t($p.'fSource') }}</dt><dd>{{ t($p.'source_'.$c['source']) }}</dd>
      <dt>{{ t($p.'fSeverity') }}</dt><dd><x-status-label :kind="$kindOf($c['severity'])">{{ t($p.'severity_'.$c['severity']) }}</x-status-label></dd>
      <dt>{{ t($p.'fAge') }}</dt><dd>{{ t($p.'age_'.$c['ageGroup']) }}</dd>
      <dt>{{ t($p.'fGuardian') }}</dt><dd>{{ t($p.'guardian_'.$c['guardian']['status']) }}@if ($c['guardian']['penName']) · {{ $c['guardian']['penName'] }}@endif</dd>
      <dt>{{ t($p.'fOpened') }}</dt><dd>{{ $when($c['openedAt']) }}</dd>
      @if ($c['guardianContactedAt'])<dt>{{ t($p.'fContacted') }}</dt><dd>{{ $when($c['guardianContactedAt']) }}</dd>@endif
      @if ($c['authorityReferredAt'])<dt>{{ t($p.'fReferred') }}</dt><dd>{{ $when($c['authorityReferredAt']) }}</dd>@endif
      @if ($c['accountFrozen'])<dt>{{ t($p.'fAccount') }}</dt><dd><x-status-label kind="yellow">{{ t($p.'frozen') }}</x-status-label></dd>@endif
      @if ($closed)<dt>{{ t($p.'fClosure') }}</dt><dd>{{ $c['closureKind'] ? t($p.'closure_'.$c['closureKind']) : '' }} — {{ $c['closureReason'] }}</dd>@endif
    </dl>
    @if ($c['content'])
      <div class="ad-stack">
        <h3 class="s-heading">{{ t($p.'contentTitle') }}</h3>
        <p class="s-small">{{ $c['content']['label'] }}</p>
        @if ($c['content']['excerpt'])<blockquote class="s-quote">{{ $c['content']['excerpt'] }}</blockquote>@endif
      </div>
    @endif
    @if ($c['previous'])
      <div class="ad-stack">
        <h3 class="s-heading">{{ t($p.'previousTitle') }}</h3>
        <ul class="ad-plain">@foreach ($c['previous'] as $x)<li class="s-small">{{ t($p.'previousLine', ['at' => $when($x['openedAt']), 'concern' => t($p.'concern_'.$x['concern']), 'status' => t($p.'status_'.$x['status'])]) }}</li>@endforeach</ul>
      </div>
    @endif
    @if (! $closed && ! $c['assignedToMe'])
      <x-form :action="$base.'/ustlen'" name="claim" :submit="t($p.'claim')">
        <p class="s-small">{{ $c['assignedTo'] ? t($p.'claimedByOther', ['who' => $c['assignedTo']]) : t($p.'claimHelp') }}</p>
      </x-form>
    @endif
    @if (! $closed && $c['assignedToMe'])
      <x-form :action="$base.'/kaydet'" name="update" :submit="t($p.'save')">
        <x-field name="severity" type="select" :label="t($p.'fSeverity').' *'" :value="$c['severity']" :options="collect(['low', 'medium', 'high', 'urgent'])->mapWithKeys(fn ($v) => [$v => t($p.'severity_'.$v)])->all()"/>
        <x-field name="notes" type="textarea" :label="t($p.'notes')" :help="t($p.'notesHelp')" rows="6" :value="$c['notes']" maxlength="4000"/>
        <x-check name="guardianIsConcern" :label="t($p.'guardianIsConcern')" :checked="$c['guardianIsConcern']"/>
      </x-form>
      @if ($c['guardianIsConcern'])
        <p class="s-small">{{ t($p.'noGuardianContact') }}</p>
      @else
        <x-form :action="$base.'/veli'" name="contact" :submit="t($p.'contact')" submit-as-link>
          <x-field name="at" type="datetime-local" :label="t($p.'contactAt')"/>
          <x-field name="note" :label="t($p.'contactNote')" maxlength="1000"/>
        </x-form>
      @endif
      <x-form :action="$base.'/bildir'" name="refer" :submit="t($p.'refer')" submit-as-link>
        <x-field name="at" type="datetime-local" :label="t($p.'referAt')"/>
        <x-field name="note" :label="t($p.'referNote')" maxlength="1000"/>
      </x-form>
      @if (! $c['accountFrozen'])
        <x-confirm-action :action="$base.'/dondur'" :label="t($p.'freeze')" :consequence="t($p.'freezeConsequence', ['who' => $c['penName']])" :confirm="t($p.'freezeConfirm')" :cancel="t($p.'cancel')">
          <x-field name="reason" :label="t($p.'freezeReason').' *'" maxlength="500"/>
        </x-confirm-action>
      @endif
      <x-form :action="$base.'/kapat'" name="close" :submit="t($p.'close')" submit-as-link>
        <x-field name="kind" type="select" :label="t($p.'closeKind').' *'" :options="collect(['resolved', 'false_alarm', 'referred'])->mapWithKeys(fn ($v) => [$v => t($p.'closure_'.$v)])->all()"/>
        <x-field name="reason" type="textarea" :label="t($p.'closeReason').' *'" rows="2" maxlength="500"/>
      </x-form>
    @endif
    <p class="s-small">{{ t($p.'escalationNote', ['minutes' => $d['escalationMinutes']]) }}</p>
  </section>
@endif
@endsection
