@extends('layouts.app', ['title' => 'Tefrika', 'noindex' => true])
@section('content')
<div class="q-narrow">
  <h1 class="q-title">{{ $status === 404 ? t('notFound.title') : t('error.title') }}</h1>
  <p>{{ $message }}</p>
  @if (! empty($fix))<p><x-gap-fix :fix="$fix"/></p>@endif
  @if (! empty($hint))<p>{{ $hint }}</p>@endif
  @isset($incident)<p class="q-hint">{{ t('error.incident', ['id' => $incident]) }}</p>@endisset
  <div class="q-actions"><x-text-link :href="href('O-01')">{{ t('error.home') }}</x-text-link></div>
</div>
@endsection
