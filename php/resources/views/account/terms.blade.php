{{-- H-09 Sözleşme onayı: ilk kayıtta ve yeni sürüm yayımlandığında. --}}
@extends('layouts.app', ['title' => t('account.terms.title'), 'mainClass' => 'r-page'])
@section('content')
<x-kicker>{{ t('account.terms.kicker') }}</x-kicker>
<h1 class="r-title">{{ $pending['isUpdate'] ? t('account.terms.titleUpdate') : t('account.terms.title') }}</h1>
@foreach ($pending['documents'] as $d)
  <section class="r-section">
    <h2 class="r-small">{{ $d['title'] }}</h2>
    <p class="r-small">{{ t('account.terms.version', ['version' => $d['version'], 'date' => \App\Support\Fmt::dateTime($d['effectiveFrom'], 'd MMMM y')]) }}</p>
    <p class="r-body">{{ preg_split('/\n\s*\n/', $d['body'])[0] }}</p>
    @if ($d['changeSummary'] && $pending['isUpdate'])<p class="r-note">{{ t('account.terms.changes', ['text' => $d['changeSummary']]) }}</p>@endif
    <details>
      <summary>{{ t('account.terms.full') }}</summary>
      @foreach (preg_split('/\n\s*\n/', $d['body']) as $para)<p class="r-body">{{ $para }}</p>@endforeach
    </details>
  </section>
@endforeach
@if ($pending['needsGuardian'])
  <p class="r-body">{{ t('account.terms.waitingGuardian') }}</p>
@else
  <x-form :action="href('H-09')" :submit="t('account.terms.accept')">
    @foreach ($pending['documents'] as $d)<input type="hidden" name="doc[]" value="{{ $d['id'] }}">@endforeach
    @foreach ($pending['documents'] as $d)
      @php($k = \App\Http\Controllers\Account\AccountController::consentField($d['kind']))
      <x-check :name="$k" :label="t('account.terms.accept_'.$k)" />
      @if ((session('qlm_fields') ?? [])[$k] ?? null)<p class="f-error">{{ session('qlm_fields')[$k] }}</p>@endif
    @endforeach
    @unless ($pending['isUpdate'])<x-check name="announcements" :label="t('account.terms.announcements')" />@endunless
    <x-slot:secondary><x-text-link :href="href('O-01')">{{ t('account.terms.decline') }}</x-text-link></x-slot:secondary>
  </x-form>
@endif
@endsection
