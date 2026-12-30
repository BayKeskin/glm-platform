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
<x-admin-head :title="t($p.'title')" :saved="$saved"/>
@include('admin.picker', ['code' => 'K-09', 'seasons' => $seasons, 'selected' => $sezon])
@if (! $d)<p class="yn-soft">{{ t($p.'noSeason') }}</p>@endif
@if ($d && $d['accuracyFlags'])
  <x-card :title="t($p.'accuracyTitle')">
    <ul class="yn-rows">
      @foreach ($d['accuracyFlags'] as $a)
        <li>
          <div class="yn-row-main">
            <span class="yn-row-title">{{ $a['blindCode'] }}
              @if ($a['verdict'])<x-status-label :kind="$a['verdict'] === 'confirmed' ? 'red' : 'green'">{{ t($p.'verdict_'.$a['verdict']) }}</x-status-label>
              @else<x-status-label kind="yellow">{{ t($p.'verdictPending') }}</x-status-label>@endif</span>
            <span class="yn-text">{{ $a['note'] }}</span>
          </div>
          @if (! $a['verdict'] && $d['isTheology'])
            <x-window :window="'w-acc-'.$a['assignmentId']" :title="t($p.'verdictButton')" :sub="$a['blindCode']" :label="t($p.'verdictButton')" small>
              <x-form :action="$base.'/dogruluk'" :name="'acc-'.$a['assignmentId']" :submit="t($p.'verdictSave')">
                <input type="hidden" name="sezon" value="{{ $sezon }}"><input type="hidden" name="assignmentId" value="{{ $a['assignmentId'] }}">
                <p class="yn-soft">{{ $a['note'] }}</p>
                <x-field name="verdict" type="select" :label="t($p.'verdict').' *'" :options="['confirmed' => t($p.'verdict_confirmed'), 'dismissed' => t($p.'verdict_dismissed')]"/>
                <x-field name="note" :label="t($p.'verdictNote').' *'" minlength="5" maxlength="1000"/>
              </x-form>
            </x-window>
          @endif
        </li>
      @endforeach
    </ul>
  </x-card>
@endif
@foreach ($d['categories'] ?? [] as $c)
  @php($title = html_entity_decode(trim(view('judging.cat', ['c' => $c, 'withSection' => true])->render()), ENT_QUOTES))
  <x-card :title="$title">
    <p class="yn-soft">{{ t($p.'categoryLine', ['works' => $c['eligibleWorks'], 'codes' => $c['codes']]) }}@if ($c['childLevel']) {{ t($p.'childNote') }}@endif</p>
    <p class="yn-text">{{ ! $c['panel'] ? t($p.'noPanel') : t($p.'panel', ['names' => collect($c['panel'])->map(fn ($m) => $m['pedagogue'] ? t($p.'pedagogue', ['name' => $m['penName']]) : $m['penName'])->implode(', ')]) }}</p>
    @if ($d['isCoordinator'])
      <div class="yn-acts">
        <x-act :action="$base.'/kodlar'" :fields="['categoryId' => $c['categoryId'], 'sezon' => $sezon]" small>{{ $c['codes'] ? t($p.'codesAgain') : t($p.'codes') }}</x-act>
        <x-window :window="'w-panel-'.$c['categoryId']" :title="t($p.'panelTitle')" :sub="$title" :label="t($p.'panelEdit')" small>
          <x-form :action="$base.'/kurul'" :name="'panel-'.$c['categoryId']" :submit="t($p.'panelSave')">
            <input type="hidden" name="sezon" value="{{ $sezon }}"><input type="hidden" name="categoryId" value="{{ $c['categoryId'] }}">
            <x-field name="members" type="textarea" :label="t($p.'panelMembers').' *'" :help="$c['childLevel'] ? t($p.'panelHelpChild') : t($p.'panelHelp')" :value="collect($c['panel'])->pluck('penName')->implode(', ')" rows="2" maxlength="400"/>
          </x-form>
        </x-window>
        @foreach (['preliminary', 'final'] as $stage)
          @unless (collect($c['rounds'])->contains('stage', $stage))
            <x-window :window="'w-round-'.$c['categoryId'].'-'.$stage" :title="t($p.'create_'.$stage)" :sub="$title" :label="t($p.'create_'.$stage)" small>@include('admin.round-form', ['c' => $c, 'stage' => $stage, 'r' => null])</x-window>
          @endunless
        @endforeach
      </div>
    @endif
    @if ($c['codeMap'])
      <details class="yn-more">
        <summary>{{ t($p.'codeMap', ['n' => count($c['codeMap'])]) }}</summary>
        <div class="yn-frame">
          <table class="yn-table">
            <thead><tr><th scope="col">{{ t($p.'code') }}</th><th scope="col">{{ t($p.'work') }}</th><th scope="col">{{ t($p.'identity') }}</th></tr></thead>
            <tbody>
              @foreach ($c['codeMap'] as $m)
                <tr><td>{{ $m['blindCode'] }}</td><td>{{ $m['title'] }}</td>
                  <td>@if ($m['identityHits'] > 0)<x-status-label kind="yellow">{{ t($p.'identityHits', ['n' => $m['identityHits']]) }}</x-status-label>@else{{ t($p.'identityNone') }}@endif</td></tr>
              @endforeach
            </tbody>
          </table>
        </div>
      </details>
    @endif
    @foreach ($c['rounds'] as $r)
      @php($can = $d['isCoordinator'] && $r['status'] !== 'locked')
      @php($sub = $title.', '.t($p.'stage_'.$r['stage']))
      <div class="yn-block">
        <div class="yn-card-head">
          <h3 class="yn-card-title">{{ t($p.'stage_'.$r['stage']) }} <x-status-label :kind="$r['status'] === 'locked' ? 'green' : ($r['status'] === 'open' ? 'accent' : 'secondary')">{{ t($p.'status_'.$r['status']) }}</x-status-label></h3>
          @if ($can)
            <div class="yn-acts">
              @if ($r['status'] === 'planned')
                <x-window :window="'w-round-'.$r['roundId']" :title="t($p.'edit')" :sub="$sub" :label="t('admin.edit')" small>@include('admin.round-form', ['c' => $c, 'stage' => $r['stage'], 'r' => $r])</x-window>
                <x-act :action="$base.'/dagit'" :fields="['roundId' => $r['roundId'], 'sezon' => $sezon]" small>{{ t($p.'distribute') }}</x-act>
                <x-act-confirm :window="'w-open-'.$r['roundId']" :action="$base.'/ac'" kind="sec" :label="t($p.'open')" :sub="$sub" :consequence="t($p.'openConsequence')" :confirm="t($p.'openConfirm')" small>
                  <input type="hidden" name="sezon" value="{{ $sezon }}"><input type="hidden" name="roundId" value="{{ $r['roundId'] }}">
                </x-act-confirm>
              @endif
              @if ($r['status'] === 'open')<x-act :action="$base.'/hatirlat'" :fields="['roundId' => $r['roundId'], 'sezon' => $sezon]" small>{{ t($p.'remind') }}</x-act>@endif
              @if ($r['status'] !== 'planned')
                <x-act-confirm :window="'w-lock-'.$r['roundId']" :action="$base.'/kilitle'" kind="dan" :label="t($p.'lock')" :sub="$sub" :consequence="$r['stage'] === 'final' ? t($p.'lockConsequenceFinal') : t($p.'lockConsequence')" :confirm="t($p.'lockConfirm')" small>
                  <input type="hidden" name="sezon" value="{{ $sezon }}"><input type="hidden" name="roundId" value="{{ $r['roundId'] }}">
                  <x-field name="reason" :label="t($p.'reason').' *'" :help="t('admin.reasonHelp')" required minlength="5" maxlength="1000"/>
                </x-act-confirm>
              @endif
            </div>
          @endif
        </div>
        <dl class="yn-kv">
          <div><dt>{{ t($p.'n_works') }}</dt><dd>{{ $r['works'] }}</dd></div>
          <div><dt>{{ t($p.'n_judges') }}</dt><dd>{{ t($p.'judgesSigned', ['judges' => $r['judges'], 'signed' => $r['signed']]) }}</dd></div>
          <div><dt>{{ t($p.'n_assignments') }}</dt><dd>{{ t($p.'assignmentsLine', ['total' => $r['assignments'], 'submitted' => $r['submitted'], 'pct' => $r['completionPct']]) }}</dd></div>
          <div><dt>{{ t($p.'n_rules') }}</dt><dd>{{ t($p.'rulesLine', ['per' => $r['judgesPerWork'], 'threshold' => $num($r['threshold']), 'shortlist' => $r['shortlistSize'] ?? 0]) }}</dd></div>
          @if ($r['tiebreaks'] > 0 || $r['recusals'] > 0)<div><dt>{{ t($p.'n_events') }}</dt><dd>{{ t($p.'eventsLine', ['tiebreaks' => $r['tiebreaks'], 'recusals' => $r['recusals']]) }}</dd></div>@endif
        </dl>
        @if ($r['blockers'])
          <ul class="yn-plain">@foreach ($r['blockers'] as $b)<x-gap class="yn-text" :fix="\App\Support\Gap::fix($b)">{{ t($p.'blocker_'.$b) }}</x-gap>@endforeach</ul>
        @endif
        @if ($r['assignmentList'])
          <details class="yn-more">
            <summary>{{ t($p.'assignments', ['n' => count($r['assignmentList'])]) }}</summary>
            <ul class="yn-rows">
              @foreach ($r['assignmentList'] as $a)
                @php($line = t($p.'assignmentLine', ['code' => $a['blindCode'], 'judge' => $a['judge']]))
                <li>
                  <div class="yn-row-main">
                    <span class="yn-row-title">{{ $line }} <x-status-label :kind="$stateKind[$a['state']]">{{ t($p.'state_'.$a['state']) }}</x-status-label></span>
                    @if ($a['tiebreak'])<span class="yn-soft">{{ t($p.'tiebreak') }}</span>@endif
                    @if ($a['recusalReason'])<span class="yn-soft">{{ t($p.'recusalLine', ['reason' => t('judging.recuse.reason_'.$a['recusalReason']), 'note' => $a['recusalNote'] ?? '']) }}</span>@endif
                  </div>
                  @if ($d['isCoordinator'])
                    <div class="yn-acts">
                      @if ($a['state'] === 'recusal_pending')
                        @foreach (['1' => 'recusalApprove', '0' => 'recusalReject'] as $ap => $k)
                          <x-act-confirm :window="'w-'.$k.'-'.$a['assignmentId']" :action="$base.'/cekilme'" kind="sec" :label="t($p.$k)" :sub="$line" :consequence="t($p.$k.'Consequence')" :confirm="t($p.$k.'Confirm')" small>
                            <input type="hidden" name="sezon" value="{{ $sezon }}"><input type="hidden" name="assignmentId" value="{{ $a['assignmentId'] }}"><input type="hidden" name="approve" value="{{ $ap }}">
                            <x-field name="reason" :label="t($p.'reason').' *'" :help="t('admin.reasonHelp')" required minlength="5" maxlength="1000"/>
                          </x-act-confirm>
                        @endforeach
                      @endif
                      @if (! in_array($a['state'], ['submitted', 'recusal_pending'], true) && $r['status'] !== 'locked')
                        <x-act-confirm :window="'w-reassign-'.$a['assignmentId']" :action="$base.'/yeniden-ata'" kind="sec" :label="t($p.'reassign')" :sub="$line" :consequence="t($p.'reassignConsequence')" :confirm="t($p.'reassignConfirm')" small>
                          <input type="hidden" name="sezon" value="{{ $sezon }}"><input type="hidden" name="assignmentId" value="{{ $a['assignmentId'] }}">
                          <x-field name="toPenName" :label="t($p.'reassignTo')" maxlength="60"/>
                          <x-field name="reason" :label="t($p.'reason').' *'" :help="t('admin.reasonHelp')" required minlength="5" maxlength="1000"/>
                        </x-act-confirm>
                      @endif
                      @if ($a['locked'] && $r['status'] !== 'locked')
                        <x-act-confirm :window="'w-unlock-'.$a['assignmentId']" :action="$base.'/kilit-ac'" kind="sec" :label="t($p.'unlock')" :sub="$line" :consequence="t($p.'unlockConsequence')" :confirm="t($p.'unlockConfirm')" small>
                          <input type="hidden" name="sezon" value="{{ $sezon }}"><input type="hidden" name="assignmentId" value="{{ $a['assignmentId'] }}">
                          <x-field name="reason" :label="t($p.'reason').' *'" :help="t('admin.reasonHelp')" required minlength="5" maxlength="1000"/>
                        </x-act-confirm>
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
  </x-card>
@endforeach
@if ($d && $d['judges'])
  <x-card :title="t($p.'judgesTitle')">
    <ul class="yn-rows">
      @foreach ($d['judges'] as $x)
        <li><div class="yn-row-main"><span class="yn-row-title">{{ $x['penName'] }}</span><span class="yn-soft">{{ t($p.'load', ['n' => $x['load']]) }}</span></div>
          <x-status-label :kind="$x['signed'] ? 'green' : 'yellow'">{{ $x['signed'] ? t($p.'signed') : t($p.'unsigned') }}</x-status-label></li>
      @endforeach
    </ul>
  </x-card>
@endif
@endsection
