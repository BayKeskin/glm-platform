{{-- K-14 yaptırım satırları. key: aynı yaptırım iki bölümde de görünebildiği için pencere kimliğinin öneki. --}}
<ul class="yn-rows">
  @foreach ($items as $x)
    @php($kindName = \App\Support\Msg::has($p.'kind_'.$x['kind']) ? t($p.'kind_'.$x['kind']) : $x['kind'])
    <li>
      <div class="yn-row-main">
        <span class="yn-row-title">{{ t($p.'line', ['who' => $x['penName'], 'kind' => $kindName, 'at' => $day($x['startsAt'])]) }}
          <x-status-label :kind="$x['active'] ? 'red' : 'secondary'">{{ $x['active'] ? t($p.'active') : ($x['liftedAt'] ? t($p.'lifted') : t($p.'expired')) }}</x-status-label></span>
        <span class="yn-text">{{ t($p.'reasonLine', ['reason' => $x['reason']]) }}</span>
        <span class="yn-soft">{{ $x['endsAt'] ? t($p.'until', ['at' => $day($x['endsAt'])]) : t($p.'noEnd') }}@if ($x['subjectLabel']) · {{ $x['subjectLabel'] }}@endif · {{ t($p.'by', ['who' => $x['imposedBy']]) }}@if ($x['appeal']) · {{ \App\Support\Msg::has($p.'appeal_'.$x['appeal']) ? t($p.'appeal_'.$x['appeal']) : $x['appeal'] }}@endif @if ($x['boardCaseId']) · {{ t($p.'boardBased') }}@endif</span>
        @if ($x['liftReason'])<span class="yn-soft">{{ t($p.'liftReasonLine', ['reason' => $x['liftReason']]) }}</span>@endif
      </div>
      @if ($canLift && $x['active'])
        <x-act-confirm :window="'w-lift-'.$key.'-'.$x['id']" :action="href('K-14').'/kaldir'" kind="sec" :label="t($p.'lift')" :sub="$x['penName'].', '.$kindName" :consequence="t($p.'liftConsequence', ['who' => $x['penName']])" :confirm="t($p.'liftConfirm')" small>
          <input type="hidden" name="id" value="{{ $x['id'] }}"><input type="hidden" name="hesap" value="{{ $x['penName'] }}">
          <x-field name="reason" :label="t($p.'liftReason').' *'" :help="t('admin.reasonHelp')" maxlength="500"/>
        </x-act-confirm>
      @endif
    </li>
  @endforeach
</ul>
