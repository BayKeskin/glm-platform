{{-- K-13 Veri talepleri ve telif şikâyetleri. Son tarihi yaklaşanlar üstte. Silme geri alınamaz: bekleme süresi dolmadan
     uygulanmaz, sonucu yazan ikinci onay ister. Veri sorumlusu yalnızca görür. --}}
@php
  $day = fn ($x) => \App\Support\Fmt::dateTime($x, 'd MMMM y');
  $p = 'admin.data.';
  $isOpen = fn ($r) => in_array($r['status'], ['open', 'in_progress'], true);
  $live = array_values(array_filter($d['requests'], $isOpen));
  $done = array_values(array_filter($d['requests'], fn ($r) => ! $isOpen($r)));
  $base = href('K-13');
@endphp
@extends('layouts.app', ['title' => t($p.'metaTitle'), 'mainClass' => 's-wide', 'styles' => ['studio', 'admin'], 'noindex' => true])
@section('content')
<x-admin-head :title="t($p.'title')" :saved="$saved">@if (! $d['canAct']){{ t($p.'viewOnly') }}@endif</x-admin-head>
<h2 class="yn-card-title">{{ t($p.'requestsTitle') }}</h2>
@if (! $live)<p class="yn-soft">{{ t($p.'noRequests') }}</p>@endif
@foreach ($live as $r)
  @php($kindName = t($p.'kind_'.$r['kind']))
  @php($sub = $r['penName'].', '.$kindName)
  <x-card :title="t($p.'line', ['who' => $r['penName'], 'kind' => $kindName, 'at' => $day($r['requestedAt'])])" :level="3">
    <x-slot:status><x-status-label :kind="$r['urgent'] ? 'red' : 'secondary'">{{ $r['urgent'] ? t($p.'urgent', ['at' => $day($r['dueAt'])]) : t($p.'due', ['at' => $day($r['dueAt'])]) }}</x-status-label></x-slot:status>
    @if ($r['byGuardian'] || $r['workTitle'] || $r['detail'])
      <p class="yn-text">{{ implode(' ', array_filter([$r['byGuardian'] ? t($p.'byGuardian') : null, $r['workTitle'] ? t($p.'work', ['title' => $r['workTitle']]) : null])) }} {{ $r['detail'] }}</p>
    @endif
    @if ($r['erase'])
      @php($e = $r['erase'])
      @if ($e['openMatters'])<x-notice>{{ t($p.'openMatters') }}</x-notice>@endif
      @if (! $e['waitOver'])<x-notice>{{ t($p.'waitUntil', ['at' => $day($e['waitEndsAt'])]) }}</x-notice>@endif
      <dl class="yn-kv">
        <div><dt>{{ t($p.'choice') }}</dt><dd>{{ $e['worksChoice'] ? t($p.'choice_'.$e['worksChoice']) : t($p.'choiceNone') }}@if ($e['competingWork']) {{ t($p.'competing') }}@endif</dd></div>
        <div><dt>{{ t($p.'retainedTitle') }}</dt><dd>@if (! $e['retained']){{ t($p.'retainedNone') }}@else @foreach ($e['retained'] as $x){{ t($p.'retained_'.$x['key'], ['n' => $x['count']]) }}<br>@endforeach @endif</dd></div>
      </dl>
    @endif
    @if ($d['canAct'])
      <div class="yn-acts">
        @if (in_array($r['kind'], ['access', 'export'], true))
          <x-act :action="$base.'/hazirla'" :fields="['id' => $r['id']]" small>{{ $r['hasExport'] ? t($p.'prepareAgain') : t($p.'prepare') }}</x-act>
          @if ($r['hasExport'])<a class="q-outline is-small" href="{{ $base }}/{{ $r['id'] }}/dosya">{{ t($p.'download') }}</a>@endif
        @endif
        @if ($r['kind'] === 'erase' && ($r['erase']['waitOver'] ?? false))
          <x-act-confirm :window="'w-erase-'.$r['id']" :action="$base.'/sil'" :label="t($p.'erase')" :sub="$sub" :consequence="t($p.'eraseConsequence', ['who' => $r['penName']])" :confirm="t($p.'eraseConfirm')" small>
            <input type="hidden" name="id" value="{{ $r['id'] }}">
            <x-field name="note" :label="t($p.'eraseNote').' *'" maxlength="2000"/>
          </x-act-confirm>
        @endif
        @if ($r['kind'] === 'work_removal')
          <x-window :window="'w-remove-'.$r['id']" :title="t($p.'removeWork')" :sub="$r['workTitle'] ?? $sub" :label="t($p.'removeWork')" kind="dan" small>
            <x-form :action="$base.'/eser-kaldir'" :name="'rw-'.$r['id']" :submit="t($p.'removeWork')" danger>
              <input type="hidden" name="id" value="{{ $r['id'] }}">
              <x-field name="note" type="textarea" :label="t($p.'resultNote').' *'" rows="2" maxlength="2000"/>
            </x-form>
          </x-window>
        @endif
        <x-window :window="'w-result-'.$r['id']" :title="t($p.'resolveButton')" :sub="$sub" :label="t($p.'resolveButton')" small>
          <x-form :action="$base.'/sonuc'" :name="'rs-'.$r['id']" :submit="t($p.'resolve')">
            <input type="hidden" name="id" value="{{ $r['id'] }}">
            <x-field name="result" type="select" :label="t($p.'result').' *'" :options="collect(in_array($r['kind'], ['erase', 'work_removal'], true) ? ['rejected'] : ['completed', 'rejected'])->mapWithKeys(fn ($v) => [$v => t($p.'result_'.$v)])->all()"/>
            <x-field name="note" type="textarea" :label="t($p.'resultNote').' *'" rows="2" maxlength="2000"/>
          </x-form>
        </x-window>
      </div>
    @endif
  </x-card>
@endforeach
@if ($done)
  <details class="yn-more">
    <summary>{{ t($p.'doneTitle') }}</summary>
    <x-card>
      <ul class="yn-rows">
        @foreach (array_slice($done, 0, 20) as $r)
          <li><div class="yn-row-main"><span>{{ t($p.'doneLine', ['who' => $r['penName'], 'kind' => t($p.'kind_'.$r['kind']), 'status' => t($p.'status_'.$r['status']), 'at' => $day($r['requestedAt'])]) }}</span>@if ($r['resultNote'])<span class="yn-soft">{{ $r['resultNote'] }}</span>@endif</div></li>
        @endforeach
      </ul>
    </x-card>
  </details>
@endif
<h2 class="yn-card-title">{{ t($p.'claimsTitle') }}</h2>
@if (! $d['claims'])<p class="yn-soft">{{ t($p.'noClaims') }}</p>@endif
@foreach ($d['claims'] as $c)
  @php($closed = in_array($c['status'], ['upheld', 'rejected'], true))
  <x-card :title="t($p.'claimLine', ['who' => $c['claimantName'], 'work' => $c['workTitle'], 'author' => $c['authorPenName']])" :level="3">
    <x-slot:status><x-status-label :kind="$closed ? 'secondary' : 'yellow'">{{ t($p.'claim_'.$c['status']) }}</x-status-label></x-slot:status>
    <dl class="yn-kv">
      <div><dt>{{ t($p.'claimant') }}</dt><dd>{{ $c['claimantName'] }} · {{ $c['claimantEmail'] }}</dd></div>
      <div><dt>{{ t($p.'original') }}</dt><dd>{{ $c['originalRef'] }}</dd></div>
      <div><dt>{{ t($p.'claimDetail') }}</dt><dd>{{ $c['detail'] }}</dd></div>
      <div><dt>{{ t($p.'received') }}</dt><dd>{{ $day($c['createdAt']) }}</dd></div>
      @if ($c['explanationRequestedAt'])<div><dt>{{ t($p.'explanationAsked') }}</dt><dd>{{ $day($c['explanationRequestedAt']) }}</dd></div>@endif
      <div><dt>{{ t($p.'authorExplanation') }}</dt><dd>{{ $c['authorExplanation'] ?? t($p.'noExplanation') }}</dd></div>
      @if ($c['decisionNote'])<div><dt>{{ t($p.'decisionNote') }}</dt><dd>{{ $c['decisionNote'] }}</dd></div>@endif
      @if ($c['boardCaseId'])<div><dt>{{ t($p.'board') }}</dt><dd>{{ t($p.'boardOpened') }}</dd></div>@endif
    </dl>
    @if ($d['canAct'] && ! $closed)
      <div class="yn-acts">
        @if (! $c['explanationRequestedAt'])
          <x-act :action="$base.'/telif/yazar'" :fields="['id' => $c['id']]" small>{{ t($p.'askAuthor') }}</x-act>
        @else
          <x-window :window="'w-explain-'.$c['id']" :title="t($p.'authorExplanation')" :sub="$c['workTitle']" :label="t($p.'explainButton')" small>
            <x-form :action="$base.'/telif/aciklama'" :name="'ex-'.$c['id']" :submit="t($p.'saveExplanation')">
              <input type="hidden" name="id" value="{{ $c['id'] }}">
              <x-field name="text" type="textarea" :label="t($p.'authorExplanation').' *'" rows="3" maxlength="2000"/>
            </x-form>
          </x-window>
        @endif
        @if (! $c['boardCaseId'])
          <x-window :window="'w-board-'.$c['id']" :title="t($p.'forward')" :sub="$c['workTitle']" :label="t($p.'forwardButton')" small>
            <x-form :action="$base.'/telif/kurul'" :name="'fw-'.$c['id']" :submit="t($p.'forwardButton')">
              <input type="hidden" name="id" value="{{ $c['id'] }}">
              <x-field name="note" type="textarea" :label="t($p.'forwardNote').' *'" rows="2" maxlength="2000"/>
            </x-form>
          </x-window>
        @endif
        <x-window :window="'w-decide-'.$c['id']" :title="t($p.'decideButton')" :sub="$c['workTitle']" :label="t($p.'decideButton')" small>
          <x-form :action="$base.'/telif/karar'" :name="'dc-'.$c['id']" :submit="t($p.'decide')">
            <input type="hidden" name="id" value="{{ $c['id'] }}">
            <x-field name="decision" type="select" :label="t($p.'decision').' *'" :options="['upheld' => t($p.'claim_upheld_option'), 'rejected' => t($p.'claim_rejected_option')]"/>
            <x-field name="note" type="textarea" :label="t($p.'decisionNote').' *'" rows="2" maxlength="2000"/>
          </x-form>
        </x-window>
      </div>
    @endif
  </x-card>
@endforeach
@endsection
