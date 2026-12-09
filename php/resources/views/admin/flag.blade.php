{{-- K-08 hile işareti satırı. --}}
<li class="ad-item">
  <h3 class="s-heading">{{ \App\Support\Msg::has('admin.lists.signal_'.$x['signal']) ? t('admin.lists.signal_'.$x['signal']) : $x['signal'] }}
    <x-status-label :kind="$x['status'] === 'open' ? 'yellow' : ($x['status'] === 'confirmed' ? 'red' : 'green')">{{ t('admin.lists.flagStatus_'.$x['status']) }}</x-status-label></h3>
  <p class="s-text">{{ $x['workTitle'] ? t('admin.lists.flagWork', ['title' => $x['workTitle']]) : t('admin.lists.flagNoWork') }}@if ($x['score'] !== null) · {{ t('admin.lists.flagScore', ['score' => $num($x['score'])]) }}@endif</p>
  <dl class="ad-evidence">@foreach ($x['evidence'] as $k => $v)<dt>{{ $k }}</dt><dd>{{ is_scalar($v) ? $v : json_encode($v, JSON_UNESCAPED_UNICODE) }}</dd>@endforeach</dl>
  @if ($x['note'])<p class="s-small">{{ $x['note'] }}</p>@endif
  @if ($canEdit && $x['status'] === 'open')
    <x-form :action="$base.'/isaret'" :name="'flag-'.$x['id']" :submit="t('admin.lists.flagSave')" submit-as-link>
      <input type="hidden" name="flagId" value="{{ $x['id'] }}"><input type="hidden" name="date" value="{{ $a['date'] }}">
      <x-field name="result" type="select" :label="t('admin.lists.flagResult').' *'" :options="['cleared' => t('admin.lists.flagStatus_cleared'), 'confirmed' => t('admin.lists.flagStatus_confirmed')]"/>
      <x-check name="authorInvolved" :label="t('admin.lists.authorInvolved')"/>
      <x-field name="note" type="textarea" :label="t('admin.lists.flagNote').' *'" rows="2" maxlength="1000"/>
    </x-form>
    <div class="ad-row">
      @if ($x['subjectType'] !== 'reading')<x-post-link :action="$base.'/oy-gecersiz'" :fields="['flagId' => $x['id'], 'date' => $a['date']]">{{ t('admin.lists.invalidate') }}</x-post-link>@endif
      @if ($x['workId'])<x-post-link :action="$base.'/kurul'" :fields="['flagId' => $x['id'], 'date' => $a['date']]">{{ t('admin.lists.toBoard') }}</x-post-link>@endif
    </div>
  @endif
</li>
