{{-- Y-07 Yorum denetim kuyruğu: çocukla ilgili yorumlar önce. Yayımla doğrudan; ret nedeni, hak kaldırma süresi ve
     koruma notu açılır bölümlerde sorulur (betik gerekmez). Karar, okurun düzenlemesine karşı sürümle gönderilir. --}}
@php
  $when = fn ($x) => \App\Support\Fmt::dateTime($x, 'd MMMM HH:mm');
  $flagKind = fn ($f) => in_array($f, ['green', 'yellow', 'red'], true) ? $f : 'secondary';
  $reasons = ['personal_attack', 'mockery', 'faith_questioning', 'personal_data', 'age_inappropriate', 'other'];
  $open = session('qlm_form');
@endphp
@extends('layouts.app', ['title' => t('panel.comments.metaTitle'), 'mainClass' => 's-wide', 'styles' => ['studio', 'review'], 'noindex' => true])
@section('content')
@include('panel.crumbs', ['items' => $isEditor ? [[t('panel.comments.toQueue'), href('Y-01')]] : []])
<h1 class="s-title">{{ t('panel.comments.title') }}</h1>
<p class="s-text">{{ t('panel.comments.size', ['n' => $q['size']]) }}</p>
@if ($q['backlog'])<p class="s-warn" role="alert">{{ t('panel.comments.backlog') }}</p>@endif
@if (in_array($notice, ['banned', 'safeguarded'], true))<p class="s-warn" role="status">{{ t('panel.comments.'.$notice) }}</p>@endif
<x-form-error name="page"/>
@if (! $q['items'])
  <p class="s-text">{{ t('panel.comments.empty') }}</p>
@else
  <ul class="s-list">
    @foreach ($q['items'] as $c)
      @php($base = href('Y-07').'/'.$c['commentId'])
      <li class="s-section">
        <p class="s-actions">
          <strong>{{ $c['workTitle'] }} · {{ $c['partNo'] }}</strong>
          <x-status-label :kind="$c['kind'] === 'reply' ? 'secondary' : 'accent'">{{ t('panel.comments.kind_'.$c['kind']) }}</x-status-label>
          <x-status-label :kind="$flagKind($c['flag'])">{{ t('panel.comments.flag_'.$c['flag']) }}</x-status-label>
          @if ($c['commenterMinor'] || $c['authorMinor'])<x-status-label kind="yellow">{{ t('panel.comments.child') }}</x-status-label>@endif
        </p>
        <p class="s-small">{{ t('panel.comments.byline', ['pen' => $c['commenter'], 'date' => $when($c['createdAt'])]) }}@if ($c['priorViolations'] > 0) · {{ t('panel.comments.prior', ['n' => $c['priorViolations']]) }}@endif @if ($c['commenterMinor']) · {{ t('panel.comments.commenterMinor') }}@endif @if ($c['authorMinor']) · {{ t('panel.comments.authorMinor') }}@endif</p>
        @if ($c['likedAspect'])<p class="s-text"><span class="s-small">{{ t('panel.comments.liked') }}</span> {{ $c['likedAspect'] }}</p>@endif
        @if ($c['improvableAspect'])<p class="s-text"><span class="s-small">{{ t('panel.comments.improvable') }}</span> {{ $c['improvableAspect'] }}</p>@endif
        @if ($c['replyBody'])<p class="s-text">{{ $c['replyBody'] }}</p>@endif
        <x-form :action="$base.'/karar'" :name="'publish-'.$c['commentId']" :submit="t('panel.comments.publish')" submit-as-link>
          <input type="hidden" name="version" value="{{ $c['version'] }}">
          <input type="hidden" name="decision" value="publish">
        </x-form>
        <details class="rv-details" @if($open === 'reject-'.$c['commentId']) open @endif>
          <summary>{{ t('panel.comments.reject') }}</summary>
          <x-form :action="$base.'/karar'" :name="'reject-'.$c['commentId']" :submit="t('panel.comments.rejectConfirm')" submit-as-link>
            <input type="hidden" name="version" value="{{ $c['version'] }}">
            <input type="hidden" name="decision" value="reject">
            <x-group name="reason" :legend="t('panel.comments.reason').' *'">
              @foreach ($reasons as $r)<x-check type="radio" name="reason" :value="$r" :label="t('panel.comments.reason_'.$r)"/>@endforeach
            </x-group>
            <p class="s-small">{{ t('panel.comments.rejectHelp') }}</p>
          </x-form>
        </details>
        <details class="rv-details" @if($open === 'ban-'.$c['commentId']) open @endif>
          <summary>{{ t('panel.comments.ban') }}</summary>
          <x-form :action="$base.'/hak'" :name="'ban-'.$c['commentId']" :submit="t('panel.comments.banConfirm')" submit-as-link>
            <x-field type="number" name="days" :label="t('panel.comments.banDays')" min="1" max="3650" :help="t('panel.comments.banHelp')"/>
          </x-form>
        </details>
        <details class="rv-details" @if($open === 'sg-'.$c['commentId']) open @endif>
          <summary>{{ t('panel.comments.safeguard') }}</summary>
          <x-form :action="$base.'/koruma'" :name="'sg-'.$c['commentId']" :submit="t('panel.comments.safeguardConfirm')" submit-as-link>
            <x-field type="select" name="concern" :label="t('review.inspect.concern')" :options="collect(['abuse', 'self_harm', 'bullying', 'grooming', 'other'])->mapWithKeys(fn ($x) => [$x => t('review.inspect.concern_'.$x)])->all()"/>
            <x-field type="select" name="severity" :label="t('review.inspect.severity')" :options="collect(['low', 'medium', 'high', 'urgent'])->mapWithKeys(fn ($x) => [$x => t('review.inspect.sev_'.$x)])->all()"/>
            <x-field type="textarea" name="note" :label="t('panel.comments.safeguardNote').' *'" maxlength="1000" rows="3"/>
          </x-form>
        </details>
      </li>
    @endforeach
  </ul>
@endif
@endsection
