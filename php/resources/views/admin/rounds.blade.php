{{-- K-09 Hakem turu yönetimi. Kategori başına kör kodlama, final kurulu, ön tur ve final turu; dağıtım, açma, hatırlatma ve
     kilit. Kod-eser eşleşmesi ve kimlik taraması yalnızca koordinatöre. İlmî ekip üyesi doğruluk hatası işaretlerini burada doğrular. --}}
@php
  $p = 'admin.rounds.';
  $base = href('K-09');
  $local = fn ($d) => $d ? $d->setTimezone(new DateTimeZone($tz))->format('Y-m-d\TH:i') : '';
  $num = fn ($n) => \App\Support\Fmt::number($n, 2);
  $stateKind = ['submitted' => 'green', 'recusal_pending' => 'yellow', 'in_progress' => 'secondary', 'not_started' => 'secondary'];
@endphp
@extends('layouts.app', ['title' => t($p.'metaTitle'), 'mainClass' => 's-wide', 'styles' => ['studio', 'admin', 'judging'], 'noindex' => true])
@section('content')
@include('admin.crumbs', ['title' => t($p.'title')])
@include('admin.picker', ['code' => 'K-09', 'seasons' => $seasons, 'selected' => $sezon])
@if (! $d)<p class="s-text">{{ t($p.'noSeason') }}</p>@endif
@if ($d && $d['accuracyFlags'])
  <section class="s-section">
    <h2 class="s-heading">{{ t($p.'accuracyTitle') }}</h2>
    <ul class="ad-plain">
      @foreach ($d['accuracyFlags'] as $a)
        <li class="ad-item">
          <span><strong>{{ $a['blindCode'] }}</strong> · {{ $a['note'] }}</span>
          @if ($a['verdict'])
            <x-status-label :kind="$a['verdict'] === 'confirmed' ? 'red' : 'green'">{{ t($p.'verdict_'.$a['verdict']) }}</x-status-label>
          @elseif ($d['isTheology'])
            <x-form :action="$base.'/dogruluk'" :name="'acc-'.$a['assignmentId']" :submit="t($p.'verdictSave')" submit-as-link>
              <input type="hidden" name="sezon" value="{{ $sezon }}"><input type="hidden" name="assignmentId" value="{{ $a['assignmentId'] }}">
              <x-field name="verdict" type="select" :label="t($p.'verdict')" :options="['confirmed' => t($p.'verdict_confirmed'), 'dismissed' => t($p.'verdict_dismissed')]"/>
              <x-field name="note" :label="t($p.'verdictNote')" minlength="5" maxlength="1000"/>
            </x-form>
          @else
            <x-status-label kind="yellow">{{ t($p.'verdictPending') }}</x-status-label>
          @endif
        </li>
      @endforeach
    </ul>
  </section>
@endif
@foreach ($d['categories'] ?? [] as $c)
  <section class="s-section">
    <h2 class="s-heading">@include('judging.cat', ['c' => $c, 'withSection' => true])</h2>
    <p class="s-text">{{ t($p.'categoryLine', ['works' => $c['eligibleWorks'], 'codes' => $c['codes']]) }}@if ($c['childLevel']) {{ t($p.'childNote') }}@endif</p>
    <p class="s-small">{{ ! $c['panel'] ? t($p.'noPanel') : t($p.'panel', ['names' => collect($c['panel'])->map(fn ($m) => $m['pedagogue'] ? t($p.'pedagogue', ['name' => $m['penName']]) : $m['penName'])->implode(', ')]) }}</p>
    @if ($d['isCoordinator'])
      <div class="ad-row"><x-post-link :action="$base.'/kodlar'" :fields="['categoryId' => $c['categoryId'], 'sezon' => $sezon]">{{ $c['codes'] ? t($p.'codesAgain') : t($p.'codes') }}</x-post-link></div>
      <x-form :action="$base.'/kurul'" :name="'panel-'.$c['categoryId']" :submit="t($p.'panelSave')" submit-as-link>
        <input type="hidden" name="sezon" value="{{ $sezon }}"><input type="hidden" name="categoryId" value="{{ $c['categoryId'] }}">
        <x-field name="members" type="textarea" :label="t($p.'panelMembers')" :help="$c['childLevel'] ? t($p.'panelHelpChild') : t($p.'panelHelp')" :value="collect($c['panel'])->pluck('penName')->implode(', ')" rows="2" maxlength="400"/>
      </x-form>
    @endif
    @if ($c['codeMap'])
      <details class="rv-details">
        <summary class="s-small">{{ t($p.'codeMap', ['n' => count($c['codeMap'])]) }}</summary>
        <table class="s-table">
          <thead><tr><th scope="col">{{ t($p.'code') }}</th><th scope="col">{{ t($p.'work') }}</th><th scope="col">{{ t($p.'identity') }}</th></tr></thead>
          <tbody>
            @foreach ($c['codeMap'] as $m)
              <tr><td>{{ $m['blindCode'] }}</td><td>{{ $m['title'] }}</td>
                <td>@if ($m['identityHits'] > 0)<x-status-label kind="yellow">{{ t($p.'identityHits', ['n' => $m['identityHits']]) }}</x-status-label>@else{{ t($p.'identityNone') }}@endif</td></tr>
            @endforeach
          </tbody>
        </table>
      </details>
    @endif
    @foreach ($c['rounds'] as $r)
      @php($can = $d['isCoordinator'] && $r['status'] !== 'locked')
      <div class="ad-item">
        <h3 class="s-heading">{{ t($p.'stage_'.$r['stage']) }} <x-status-label :kind="$r['status'] === 'locked' ? 'green' : ($r['status'] === 'open' ? 'accent' : 'secondary')">{{ t($p.'status_'.$r['status']) }}</x-status-label></h3>
        <dl class="jd-numbers">
          <dt>{{ t($p.'n_works') }}</dt><dd>{{ $r['works'] }}</dd>
          <dt>{{ t($p.'n_judges') }}</dt><dd>{{ t($p.'judgesSigned', ['judges' => $r['judges'], 'signed' => $r['signed']]) }}</dd>
          <dt>{{ t($p.'n_assignments') }}</dt><dd>{{ t($p.'assignmentsLine', ['total' => $r['assignments'], 'submitted' => $r['submitted'], 'pct' => $r['completionPct']]) }}</dd>
          <dt>{{ t($p.'n_rules') }}</dt><dd>{{ t($p.'rulesLine', ['per' => $r['judgesPerWork'], 'threshold' => $num($r['threshold']), 'shortlist' => $r['shortlistSize'] ?? 0]) }}</dd>
          @if ($r['tiebreaks'] > 0 || $r['recusals'] > 0)<dt>{{ t($p.'n_events') }}</dt><dd>{{ t($p.'eventsLine', ['tiebreaks' => $r['tiebreaks'], 'recusals' => $r['recusals']]) }}</dd>@endif
        </dl>
        @if ($r['blockers'])
          <ul class="ad-plain">@foreach ($r['blockers'] as $b)<li class="s-small"><x-status-label kind="yellow">{{ t($p.'blocker_'.$b) }}</x-status-label></li>@endforeach</ul>
        @endif
        @if ($can)
          <div class="ad-row">
            @if ($r['status'] === 'planned')
              <x-post-link :action="$base.'/dagit'" :fields="['roundId' => $r['roundId'], 'sezon' => $sezon]">{{ t($p.'distribute') }}</x-post-link>
              <x-confirm-link :action="$base.'/ac'" :label="t($p.'open')" :consequence="t($p.'openConsequence')" :confirm="t($p.'openConfirm')" :cancel="t($p.'cancel')">
                <input type="hidden" name="sezon" value="{{ $sezon }}"><input type="hidden" name="roundId" value="{{ $r['roundId'] }}">
              </x-confirm-link>
            @endif
            @if ($r['status'] === 'open')
              <x-post-link :action="$base.'/hatirlat'" :fields="['roundId' => $r['roundId'], 'sezon' => $sezon]">{{ t($p.'remind') }}</x-post-link>
            @endif
            @if ($r['status'] !== 'planned')
              <x-confirm-link :action="$base.'/kilitle'" :label="t($p.'lock')" :consequence="$r['stage'] === 'final' ? t($p.'lockConsequenceFinal') : t($p.'lockConsequence')" :confirm="t($p.'lockConfirm')" :cancel="t($p.'cancel')">
                <input type="hidden" name="sezon" value="{{ $sezon }}"><input type="hidden" name="roundId" value="{{ $r['roundId'] }}">
                <x-field name="reason" :label="t($p.'reason')" required minlength="5" maxlength="1000"/>
              </x-confirm-link>
            @endif
          </div>
        @endif
        @if ($can && $r['status'] === 'planned')
          <details class="rv-details"><summary class="s-small">{{ t($p.'edit') }}</summary>
            @include('admin.round-form', ['c' => $c, 'stage' => $r['stage'], 'r' => $r])
          </details>
        @endif
        @if ($r['assignmentList'])
          <details class="rv-details">
            <summary class="s-small">{{ t($p.'assignments', ['n' => count($r['assignmentList'])]) }}</summary>
            <ul class="ad-plain">
              @foreach ($r['assignmentList'] as $a)
                <li class="ad-item">
                  <span>{{ t($p.'assignmentLine', ['code' => $a['blindCode'], 'judge' => $a['judge']]) }} <x-status-label :kind="$stateKind[$a['state']]">{{ t($p.'state_'.$a['state']) }}</x-status-label>@if ($a['tiebreak']) · {{ t($p.'tiebreak') }}@endif</span>
                  @if ($a['recusalReason'])<span class="s-small">{{ t($p.'recusalLine', ['reason' => t('judging.recuse.reason_'.$a['recusalReason']), 'note' => $a['recusalNote'] ?? '']) }}</span>@endif
                  @if ($d['isCoordinator'])
                    <div class="ad-row">
                      @if ($a['state'] === 'recusal_pending')
                        @foreach (['1' => 'recusalApprove', '0' => 'recusalReject'] as $ap => $k)
                          <x-confirm-link :action="$base.'/cekilme'" :label="t($p.$k)" :consequence="t($p.$k.'Consequence')" :confirm="t($p.$k.'Confirm')" :cancel="t($p.'cancel')">
                            <input type="hidden" name="sezon" value="{{ $sezon }}"><input type="hidden" name="assignmentId" value="{{ $a['assignmentId'] }}"><input type="hidden" name="approve" value="{{ $ap }}">
                            <x-field name="reason" :label="t($p.'reason')" required minlength="5" maxlength="1000"/>
                          </x-confirm-link>
                        @endforeach
                      @endif
                      @if (! in_array($a['state'], ['submitted', 'recusal_pending'], true) && $r['status'] !== 'locked')
                        <x-confirm-link :action="$base.'/yeniden-ata'" :label="t($p.'reassign')" :consequence="t($p.'reassignConsequence')" :confirm="t($p.'reassignConfirm')" :cancel="t($p.'cancel')">
                          <input type="hidden" name="sezon" value="{{ $sezon }}"><input type="hidden" name="assignmentId" value="{{ $a['assignmentId'] }}">
                          <x-field name="toPenName" :label="t($p.'reassignTo')" maxlength="60"/>
                          <x-field name="reason" :label="t($p.'reason')" required minlength="5" maxlength="1000"/>
                        </x-confirm-link>
                      @endif
                      @if ($a['locked'] && $r['status'] !== 'locked')
                        <x-confirm-link :action="$base.'/kilit-ac'" :label="t($p.'unlock')" :consequence="t($p.'unlockConsequence')" :confirm="t($p.'unlockConfirm')" :cancel="t($p.'cancel')">
                          <input type="hidden" name="sezon" value="{{ $sezon }}"><input type="hidden" name="assignmentId" value="{{ $a['assignmentId'] }}">
                          <x-field name="reason" :label="t($p.'reason')" required minlength="5" maxlength="1000"/>
                        </x-confirm-link>
                      @endif
                    </div>
                  @endif
                </li>
              @endforeach
            </ul>
          </details>
        @endif
      </div>
    @endforeach
    @if ($d['isCoordinator'])
      @foreach (['preliminary', 'final'] as $stage)
        @unless (collect($c['rounds'])->contains('stage', $stage))
          <details class="rv-details"><summary class="s-small">{{ t($p.'create_'.$stage) }}</summary>
            @include('admin.round-form', ['c' => $c, 'stage' => $stage, 'r' => null])
          </details>
        @endunless
      @endforeach
    @endif
  </section>
@endforeach
@if ($d && $d['judges'])
  <section class="s-section">
    <h2 class="s-heading">{{ t($p.'judgesTitle') }}</h2>
    <ul class="ad-plain">
      @foreach ($d['judges'] as $x)
        <li class="ad-item"><span>{{ $x['penName'] }} · {{ t($p.'load', ['n' => $x['load']]) }} <x-status-label :kind="$x['signed'] ? 'green' : 'yellow'">{{ $x['signed'] ? t($p.'signed') : t($p.'unsigned') }}</x-status-label></span></li>
      @endforeach
    </ul>
  </section>
@endif
@endsection
