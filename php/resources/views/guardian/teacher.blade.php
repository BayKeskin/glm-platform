{{-- V-04 Öğretmen: kurum doğrulama (A6). Okul aranır ya da eklenir; kurum e-postası ya da görev belgesiyle başvurulur.
     Koordinatör K-06'da doğrular; doğrulanan öğretmen Küçük Kalemler'e gönderebilir (V-05). --}}
@php
  $p = 'faz2.teacher.';
  $m = $d['membership'];
  $canApply = $d['adult'] && (! $m || in_array($m['status'], ['rejected', 'ended'], true));
@endphp
@extends('layouts.app', ['title' => t($p.'title'), 'styles' => ['studio'], 'noindex' => true])
@section('content')
<h1 class="s-title">{{ t($p.'title') }}</h1>
@unless ($d['adult'])<p class="s-warn">{{ t($p.'minor') }}</p>@endunless
@if ($m)
  <section class="s-section">
    <p class="s-text">{{ $m['city'] ? $m['institutionName'].', '.$m['city'] : $m['institutionName'] }}
      <x-status-label :kind="match ($m['status']) { 'approved' => 'green', 'pending' => 'yellow', default => 'secondary' }">{{ t($p.'status_'.$m['status']) }}</x-status-label></p>
    <p class="s-small">{{ t($p.'requested', ['at' => \App\Support\Fmt::dateTime($m['requestedAt'], 'd MMMM')]) }}@if ($m['status'] === 'pending' && ! $m['institutionVerified']) {{ t($p.'newSchool') }}@endif</p>
    @if ($m['rejectReason'])<p class="s-small">{{ $m['rejectReason'] }}</p>@endif
    @if ($m['status'] === 'approved')<p class="s-text"><x-text-link :href="href('V-05')">{{ t($p.'toSubmit') }}</x-text-link></p>@endif
  </section>
@endif
@if ($canApply)
  <section class="s-section">
    <h2 class="s-heading">{{ t($p.'searchTitle') }}</h2>
    <form method="get" action="{{ href('V-04') }}" class="f-row">
      <x-field name="q" :label="t($p.'search')" :value="$q" minlength="2"/>
      <x-text-link submit>{{ t($p.'find') }}</x-text-link>
    </form>
  </section>
  <section class="s-section">
    <h2 class="s-heading">{{ t($p.'formTitle') }}</h2>
    <x-form :action="href('V-04')" name="apply" :submit="t($p.'submit')">
      <x-group name="institutionId" :legend="t($p.'school').' *'">
        @foreach ($found as $n => $i)
          <x-check type="radio" name="institutionId" :value="$i['id']" :checked="$n === 0" :label="$i['name'].($i['city'] ? ', '.$i['city'] : '').($i['verified'] ? '' : ' ('.t($p.'unverified').')')"/>
        @endforeach
        <x-check type="radio" name="institutionId" value="new" :label="t($p.'addNew')" :checked="! $found"/>
      </x-group>
      <x-field name="newName" :label="t($p.'newName')"/>
      <x-field name="newCity" :label="t($p.'newCity')"/>
      <x-field name="position" :label="t($p.'position').' *'"/>
      <x-group name="evidenceKind" :legend="t($p.'evidenceKind').' *'">
        <x-check type="radio" name="evidenceKind" value="email" :label="t($p.'evidence_email')" :checked="true"/>
        <x-check type="radio" name="evidenceKind" value="document" :label="t($p.'evidence_document')"/>
      </x-group>
      <x-field name="evidence" :label="t($p.'evidence').' *'" :help="t($p.'evidenceHelp')"/>
    </x-form>
  </section>
@endif
@endsection
