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
@include('admin.crumbs', ['title' => t($p.'title')])
@if (! $d['canAct'])<p class="s-small">{{ t($p.'viewOnly') }}</p>@endif
<section class="s-section">
  <h2 class="s-heading">{{ t($p.'requestsTitle') }}</h2>
  @if (! $live)
    <p class="s-text">{{ t($p.'noRequests') }}</p>
  @else
    <ul class="ad-plain">
      @foreach ($live as $r)
        <li class="ad-item">
          <span class="s-text">{{ t($p.'line', ['who' => $r['penName'], 'kind' => t($p.'kind_'.$r['kind']), 'at' => $day($r['requestedAt'])]) }}
            <x-status-label :kind="$r['urgent'] ? 'red' : 'secondary'">{{ $r['urgent'] ? t($p.'urgent', ['at' => $day($r['dueAt'])]) : t($p.'due', ['at' => $day($r['dueAt'])]) }}</x-status-label></span>
          @if ($r['byGuardian'])<span class="s-small">{{ t($p.'byGuardian') }}</span>@endif
          @if ($r['workTitle'])<span class="s-small">{{ t($p.'work', ['title' => $r['workTitle']]) }}</span>@endif
          @if ($r['detail'])<span class="s-small">{{ $r['detail'] }}</span>@endif
          @if ($r['erase'])
            @php($e = $r['erase'])
            <div class="ad-stack">
              <p class="s-small">{{ $e['worksChoice'] ? t($p.'choice_'.$e['worksChoice']) : t($p.'choiceNone') }}@if ($e['competingWork']) {{ t($p.'competing') }}@endif</p>
              @if ($e['openMatters'])<p class="s-warn">{{ t($p.'openMatters') }}</p>@endif
              <p class="s-small">{{ t($p.'retainedTitle') }}</p>
              @if (! $e['retained'])<p class="s-small">{{ t($p.'retainedNone') }}</p>
              @else<ul class="ad-plain">@foreach ($e['retained'] as $x)<li class="s-small">{{ t($p.'retained_'.$x['key'], ['n' => $x['count']]) }}</li>@endforeach</ul>@endif
              @if (! $e['waitOver'])<p class="s-small">{{ t($p.'waitUntil', ['at' => $day($e['waitEndsAt'])]) }}</p>@endif
            </div>
          @endif
          @if ($d['canAct'])
            <div class="ad-stack">
              @if (in_array($r['kind'], ['access', 'export'], true))
                <div class="ad-row">
                  <x-post-link :action="$base.'/hazirla'" :fields="['id' => $r['id']]">{{ $r['hasExport'] ? t($p.'prepareAgain') : t($p.'prepare') }}</x-post-link>
                  @if ($r['hasExport'])<x-text-link :href="$base.'/'.$r['id'].'/dosya'">{{ t($p.'download') }}</x-text-link>@endif
                </div>
              @endif
              @if ($r['kind'] === 'erase' && ($r['erase']['waitOver'] ?? false))
                <x-confirm-action :action="$base.'/sil'" :label="t($p.'erase')" :consequence="t($p.'eraseConsequence', ['who' => $r['penName']])" :confirm="t($p.'eraseConfirm')" :cancel="t($p.'cancel')">
                  <input type="hidden" name="id" value="{{ $r['id'] }}">
                  <x-field name="note" :label="t($p.'eraseNote').' *'" maxlength="2000"/>
                </x-confirm-action>
              @endif
              @if ($r['kind'] === 'work_removal')
                <x-form :action="$base.'/eser-kaldir'" :name="'rw-'.$r['id']" :submit="t($p.'removeWork')" submit-as-link>
                  <input type="hidden" name="id" value="{{ $r['id'] }}">
                  <x-field name="note" type="textarea" :label="t($p.'resultNote').' *'" rows="2" maxlength="2000"/>
                </x-form>
              @endif
              <x-form :action="$base.'/sonuc'" :name="'rs-'.$r['id']" :submit="t($p.'resolve')" submit-as-link>
                <input type="hidden" name="id" value="{{ $r['id'] }}">
                <x-field name="result" type="select" :label="t($p.'result').' *'" :options="collect(in_array($r['kind'], ['erase', 'work_removal'], true) ? ['rejected'] : ['completed', 'rejected'])->mapWithKeys(fn ($v) => [$v => t($p.'result_'.$v)])->all()"/>
                <x-field name="note" type="textarea" :label="t($p.'resultNote').' *'" rows="2" maxlength="2000"/>
              </x-form>
            </div>
          @endif
        </li>
      @endforeach
    </ul>
  @endif
  @if ($done)
    <h3 class="s-heading">{{ t($p.'doneTitle') }}</h3>
    <ul class="ad-plain">
      @foreach (array_slice($done, 0, 20) as $r)
        <li class="s-small">{{ t($p.'doneLine', ['who' => $r['penName'], 'kind' => t($p.'kind_'.$r['kind']), 'status' => t($p.'status_'.$r['status']), 'at' => $day($r['requestedAt'])]) }}@if ($r['resultNote']) — {{ $r['resultNote'] }}@endif</li>
      @endforeach
    </ul>
  @endif
</section>
<section class="s-section">
  <h2 class="s-heading">{{ t($p.'claimsTitle') }}</h2>
  @if (! $d['claims'])
    <p class="s-text">{{ t($p.'noClaims') }}</p>
  @else
    <ul class="ad-plain">
      @foreach ($d['claims'] as $c)
        @php($closed = in_array($c['status'], ['upheld', 'rejected'], true))
        <li class="ad-item">
          <span class="s-text">{{ t($p.'claimLine', ['who' => $c['claimantName'], 'work' => $c['workTitle'], 'author' => $c['authorPenName']]) }}
            <x-status-label :kind="$closed ? 'secondary' : 'yellow'">{{ t($p.'claim_'.$c['status']) }}</x-status-label></span>
          <dl class="ad-evidence">
            <dt>{{ t($p.'claimant') }}</dt><dd>{{ $c['claimantName'] }} · {{ $c['claimantEmail'] }}</dd>
            <dt>{{ t($p.'original') }}</dt><dd>{{ $c['originalRef'] }}</dd>
            <dt>{{ t($p.'claimDetail') }}</dt><dd>{{ $c['detail'] }}</dd>
            <dt>{{ t($p.'received') }}</dt><dd>{{ $day($c['createdAt']) }}</dd>
            @if ($c['explanationRequestedAt'])<dt>{{ t($p.'explanationAsked') }}</dt><dd>{{ $day($c['explanationRequestedAt']) }}</dd>@endif
            <dt>{{ t($p.'authorExplanation') }}</dt><dd>{{ $c['authorExplanation'] ?? t($p.'noExplanation') }}</dd>
            @if ($c['decisionNote'])<dt>{{ t($p.'decisionNote') }}</dt><dd>{{ $c['decisionNote'] }}</dd>@endif
            @if ($c['boardCaseId'])<dt>{{ t($p.'board') }}</dt><dd>{{ t($p.'boardOpened') }}</dd>@endif
          </dl>
          @if ($d['canAct'] && ! $closed)
            <div class="ad-stack">
              @if (! $c['explanationRequestedAt'])
                <x-post-link :action="$base.'/telif/yazar'" :fields="['id' => $c['id']]">{{ t($p.'askAuthor') }}</x-post-link>
              @else
                <x-form :action="$base.'/telif/aciklama'" :name="'ex-'.$c['id']" :submit="t($p.'saveExplanation')" submit-as-link>
                  <input type="hidden" name="id" value="{{ $c['id'] }}">
                  <x-field name="text" type="textarea" :label="t($p.'authorExplanation').' *'" rows="3" maxlength="2000"/>
                </x-form>
              @endif
              <x-form :action="$base.'/telif/karar'" :name="'dc-'.$c['id']" :submit="t($p.'decide')" submit-as-link>
                <input type="hidden" name="id" value="{{ $c['id'] }}">
                <x-field name="decision" type="select" :label="t($p.'decision').' *'" :options="['upheld' => t($p.'claim_upheld_option'), 'rejected' => t($p.'claim_rejected_option')]"/>
                <x-field name="note" type="textarea" :label="t($p.'decisionNote').' *'" rows="2" maxlength="2000"/>
              </x-form>
              @if (! $c['boardCaseId'])
                <x-form :action="$base.'/telif/kurul'" :name="'fw-'.$c['id']" :submit="t($p.'forward')" submit-as-link>
                  <input type="hidden" name="id" value="{{ $c['id'] }}">
                  <x-field name="note" type="textarea" :label="t($p.'forwardNote').' *'" rows="2" maxlength="2000"/>
                </x-form>
              @endif
            </div>
          @endif
        </li>
      @endforeach
    </ul>
  @endif
</section>
@endsection
