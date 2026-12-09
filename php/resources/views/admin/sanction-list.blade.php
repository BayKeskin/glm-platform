{{-- K-14 yaptırım listesi. --}}
<ul class="ad-plain">
  @foreach ($items as $x)
    <li class="ad-item">
      <span class="s-text">{{ t($p.'line', ['who' => $x['penName'], 'kind' => \App\Support\Msg::has($p.'kind_'.$x['kind']) ? t($p.'kind_'.$x['kind']) : $x['kind'], 'at' => $day($x['startsAt'])]) }}
        <x-status-label :kind="$x['active'] ? 'red' : 'secondary'">{{ $x['active'] ? t($p.'active') : ($x['liftedAt'] ? t($p.'lifted') : t($p.'expired')) }}</x-status-label></span>
      <span class="s-small">{{ $x['endsAt'] ? t($p.'until', ['at' => $day($x['endsAt'])]) : t($p.'noEnd') }}@if ($x['subjectLabel']) · {{ $x['subjectLabel'] }}@endif · {{ t($p.'by', ['who' => $x['imposedBy']]) }}</span>
      <span class="s-small">{{ t($p.'reasonLine', ['reason' => $x['reason']]) }}</span>
      @if ($x['appeal'])<span class="s-small">{{ \App\Support\Msg::has($p.'appeal_'.$x['appeal']) ? t($p.'appeal_'.$x['appeal']) : $x['appeal'] }}</span>@endif
      @if ($x['boardCaseId'])<span class="s-small">{{ t($p.'boardBased') }}</span>@endif
      @if ($x['liftReason'])<span class="s-small">{{ t($p.'liftReasonLine', ['reason' => $x['liftReason']]) }}</span>@endif
      @if ($canLift && $x['active'])
        <x-confirm-action :action="href('K-14').'/kaldir'" :label="t($p.'lift')" :consequence="t($p.'liftConsequence', ['who' => $x['penName']])" :confirm="t($p.'liftConfirm')" :cancel="t($p.'cancel')">
          <input type="hidden" name="id" value="{{ $x['id'] }}"><input type="hidden" name="hesap" value="{{ $x['penName'] }}">
          <x-field name="reason" :label="t($p.'liftReason').' *'" maxlength="500"/>
        </x-confirm-action>
      @endif
    </li>
  @endforeach
</ul>
