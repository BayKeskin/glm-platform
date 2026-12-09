{{-- K-17 Hukuki metinler: sürümler, onay oranı, taslak ve yayım. Yayımlanan sürüm değiştirilemez. --}}
@php
  $kinds = ['terms', 'privacy_notice', 'contest_rules', 'content_license', 'anthology_license', 'guardian_consent', 'public_name_consent',
    'translation_license', 'data_transfer_notice', 'conflict_declaration'];
  $date = fn ($x) => \App\Support\Fmt::dateTime($x, 'd MMMM y');
  $base = href('K-17');
@endphp
@extends('layouts.app', ['title' => t('admin.legal.metaTitle'), 'mainClass' => 's-wide', 'styles' => ['studio', 'admin'], 'noindex' => true])
@section('content')
@include('admin.crumbs', ['title' => t('admin.legal.title')])
<p class="s-small">{{ t('admin.legal.immutable') }}</p>
@if ($d['seasonInProgress'])<p class="s-warn">{{ t('admin.legal.seasonWarning') }}</p>@endif
<section class="s-section">
  <h2 class="s-heading">{{ t('admin.legal.docsTitle') }}</h2>
  <table class="s-table">
    <thead><tr><th scope="col">{{ t('admin.legal.kind') }}</th><th scope="col">{{ t('admin.legal.version') }}</th><th scope="col">{{ t('admin.legal.language') }}</th>
      <th scope="col">{{ t('admin.legal.region') }}</th><th scope="col">{{ t('admin.legal.effective') }}</th><th scope="col">{{ t('admin.legal.accepted') }}</th></tr></thead>
    <tbody>
      @foreach ($d['documents'] as $x)
        <tr><td>{{ t('admin.legal.kind_'.$x['kind']) }}</td><td>{{ $x['version'] }}</td><td>{{ $x['languageCode'] }}</td>
          <td>{{ $x['regionCode'] ?? t('admin.legal.allRegions') }}</td><td>{{ $date($x['effectiveFrom']) }}</td>
          <td>{{ $x['acceptedPct'] === null ? t('admin.legal.notYet') : '%'.$x['acceptedPct'] }}</td></tr>
      @endforeach
    </tbody>
  </table>
</section>
@if ($d['drafts'])
  <section class="s-section">
    <h2 class="s-heading">{{ t('admin.legal.draftsTitle') }}</h2>
    <ul class="ad-plain">
      @foreach ($d['drafts'] as $x)
        <li class="ad-item">
          <span class="s-text">{{ t('admin.legal.kind_'.$x['kind']) }} · {{ $x['version'] }} · {{ t('admin.legal.effectiveOn', ['at' => $date($x['effectiveFrom'])]) }}
            <x-status-label kind="yellow">{{ t('admin.legal.draft') }}</x-status-label></span>
          <span class="s-small">{{ $x['changeSummary'] }}</span>
          @if ($d['canEdit'])
            <div class="ad-row">
              <x-text-link :href="href('K-17', [], ['taslak' => $x['id']])">{{ t('admin.legal.editDraft') }}</x-text-link>
              <form method="POST" action="{{ $base }}/yayimla" class="ad-row">
                @csrf<input type="hidden" name="draftId" value="{{ $x['id'] }}">
                @if ($x['kind'] === 'contest_rules' && $d['seasonInProgress'])<x-check :name="'confirm'" :label="t('admin.legal.confirmNotAgainst')"/>@endif
                <x-text-link submit>{{ t('admin.legal.publish') }}</x-text-link>
              </form>
              <x-post-link :action="$base.'/taslak-sil'" :fields="['draftId' => $x['id']]">{{ t('admin.legal.deleteDraft') }}</x-post-link>
            </div>
          @endif
        </li>
      @endforeach
    </ul>
  </section>
@endif
@if ($d['canEdit'])
  <section class="s-section">
    <h2 class="s-heading">{{ $edit ? t('admin.legal.editTitle') : t('admin.legal.newTitle') }}</h2>
    <x-form :action="$base.'/taslak'" name="draft" :submit="t('admin.legal.saveDraft')">
      @if ($edit)<input type="hidden" name="draftId" value="{{ $edit['id'] }}">@endif
      <x-field name="kind" type="select" :label="t('admin.legal.kind').' *'" :value="$edit['kind'] ?? null" :options="collect($kinds)->mapWithKeys(fn ($k) => [$k => t('admin.legal.kind_'.$k)])->all()"/>
      <x-field name="version" :label="t('admin.legal.version').' *'" :value="$edit['version'] ?? ''" maxlength="20"/>
      <x-field name="languageCode" :label="t('admin.legal.language').' *'" :value="$edit['languageCode'] ?? 'tr'" maxlength="8"/>
      <x-field name="regionCode" :label="t('admin.legal.region')" :value="$edit['regionCode'] ?? ''" maxlength="2" :help="t('admin.legal.regionHelp')"/>
      <x-field name="title" :label="t('admin.legal.docTitle').' *'" :value="$edit['title'] ?? ''" maxlength="120"/>
      <x-field name="body" type="textarea" :label="t('admin.legal.body').' *'" :value="$edit['body'] ?? ''" rows="10"/>
      <x-field name="effectiveFrom" type="datetime-local" :label="t('admin.legal.effective').' *'" :value="$edit ? $edit['effectiveFrom']->setTimezone(new DateTimeZone($tz))->format('Y-m-d\TH:i') : ''"/>
      <x-field name="changeSummary" type="textarea" :label="t('admin.legal.summary').' *'" :value="$edit['changeSummary'] ?? ''" rows="2" maxlength="1000"/>
    </x-form>
  </section>
@endif
@endsection
