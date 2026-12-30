{{-- K-08 hile işareti satırı. --}}
@php($signal = \App\Support\Msg::has('admin.lists.signal_'.$x['signal']) ? t('admin.lists.signal_'.$x['signal']) : $x['signal'])
<li>
  <div class="yn-row-main">
    <h3 class="yn-row-title yn-legend">{{ $signal }}
      <x-status-label :kind="$x['status'] === 'open' ? 'yellow' : ($x['status'] === 'confirmed' ? 'red' : 'green')">{{ t('admin.lists.flagStatus_'.$x['status']) }}</x-status-label></h3>
    <span class="yn-text">{{ $x['workTitle'] ? t('admin.lists.flagWork', ['title' => $x['workTitle']]) : t('admin.lists.flagNoWork') }}@if ($x['score'] !== null) · {{ t('admin.lists.flagScore', ['score' => $num($x['score'])]) }}@endif</span>
    <dl class="yn-evidence">@foreach ($x['evidence'] as $k => $v)<dt>{{ $k }}</dt><dd>{{ is_scalar($v) ? $v : json_encode($v, JSON_UNESCAPED_UNICODE) }}</dd>@endforeach</dl>
    @if ($x['note'])<span class="yn-soft">{{ $x['note'] }}</span>@endif
  </div>
  @if ($canEdit && $x['status'] === 'open')
    <div class="yn-acts">
      <x-window :window="'w-flag-'.$x['id']" :title="t('admin.lists.flagButton')" :sub="$signal" :label="t('admin.lists.flagButton')" small>
        <x-form :action="$base.'/isaret'" :name="'flag-'.$x['id']" :submit="t('admin.lists.flagSave')">
          <input type="hidden" name="flagId" value="{{ $x['id'] }}"><input type="hidden" name="date" value="{{ $a['date'] }}">
          <x-field name="result" type="select" :label="t('admin.lists.flagResult').' *'" :options="['cleared' => t('admin.lists.flagStatus_cleared'), 'confirmed' => t('admin.lists.flagStatus_confirmed')]"/>
          <x-check name="authorInvolved" :label="t('admin.lists.authorInvolved')"/>
          <x-field name="note" type="textarea" :label="t('admin.lists.flagNote').' *'" rows="2" maxlength="1000"/>
        </x-form>
      </x-window>
      @if ($x['workId'])<x-act :action="$base.'/kurul'" :fields="['flagId' => $x['id'], 'date' => $a['date']]" small>{{ t('admin.lists.toBoard') }}</x-act>@endif
      @if ($x['subjectType'] !== 'reading')
        <x-act-confirm :window="'w-votes-'.$x['id']" :action="$base.'/oy-gecersiz'" :label="t('admin.lists.invalidate')" :sub="$signal" :consequence="t('admin.lists.invalidateConsequence')" :confirm="t('admin.lists.invalidateConfirm')" small>
          <input type="hidden" name="flagId" value="{{ $x['id'] }}"><input type="hidden" name="date" value="{{ $a['date'] }}">
        </x-act-confirm>
      @endif
    </div>
  @endif
</li>
