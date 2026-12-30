{{-- K-17 Hukuki metinler: sürümler, onay oranı, taslak ve yayım. Yayımlanan sürüm değiştirilemez. --}}
@php
  $kinds = ['terms', 'privacy_notice', 'contest_rules', 'content_license', 'anthology_license', 'guardian_consent', 'public_name_consent',
    'translation_license', 'data_transfer_notice', 'conflict_declaration'];
  $date = fn ($x) => \App\Support\Fmt::dateTime($x, 'd MMMM y');
  $base = href('K-17');
@endphp
@extends('layouts.app', ['title' => t('admin.legal.metaTitle'), 'mainClass' => 's-wide', 'styles' => ['studio', 'admin'], 'noindex' => true])
@section('content')
<x-admin-head :title="t('admin.legal.title')" :saved="$saved">
  @if ($d['canEdit'])
    <x-slot:action>
      <x-window window="w-new" :title="t('admin.legal.newTitle')" :label="t('admin.legal.newTitle')" kind="pri" wide>@include('admin.legal-form', ['edit' => null])</x-window>
    </x-slot:action>
  @endif
  {{ t('admin.legal.immutable') }}
</x-admin-head>
@if ($d['seasonInProgress'])<x-notice>{{ t('admin.legal.seasonWarning') }}</x-notice>@endif
@if ($d['drafts'])
  <x-card :title="t('admin.legal.draftsTitle')">
    <ul class="yn-rows">
      @foreach ($d['drafts'] as $x)
        @php($sub = t('admin.legal.kind_'.$x['kind']).' · '.$x['version'])
        <li>
          <div class="yn-row-main">
            <span class="yn-row-title">{{ $sub }} <x-status-label kind="yellow">{{ t('admin.legal.draft') }}</x-status-label></span>
            <span class="yn-soft">{{ t('admin.legal.effectiveOn', ['at' => $date($x['effectiveFrom'])]) }}. {{ $x['changeSummary'] }}</span>
          </div>
          @if ($d['canEdit'])
            <div class="yn-acts">
              <x-window :window="'w-draft-'.$x['id']" :title="t('admin.legal.editTitle')" :sub="$sub" :label="t('admin.legal.editDraft')" :open="($edit['id'] ?? null) === $x['id']" small wide>@include('admin.legal-form', ['edit' => $x])</x-window>
              <x-act-confirm :window="'w-publish-'.$x['id']" :action="$base.'/yayimla'" kind="sec" :label="t('admin.legal.publish')" :title="t('admin.legal.publishConfirm')" :sub="$sub" :consequence="t('admin.legal.publishConsequence')" :confirm="t('admin.legal.publishConfirm')" small>
                <input type="hidden" name="draftId" value="{{ $x['id'] }}">
                @if ($x['kind'] === 'contest_rules' && $d['seasonInProgress'])<x-check name="confirm" :label="t('admin.legal.confirmNotAgainst')"/>@endif
              </x-act-confirm>
              <x-act-confirm :window="'w-draft-del-'.$x['id']" :action="$base.'/taslak-sil'" :label="t('admin.legal.deleteDraft')" :title="t('admin.legal.deleteTitle')" :sub="$sub" :consequence="t('admin.legal.deleteConsequence')" :confirm="t('admin.legal.deleteTitle')" small>
                <input type="hidden" name="draftId" value="{{ $x['id'] }}">
              </x-act-confirm>
            </div>
          @endif
        </li>
      @endforeach
    </ul>
  </x-card>
@endif
<x-card :title="t('admin.legal.docsTitle')">
  @if (! $d['documents'])<p class="yn-soft">{{ t('admin.legal.noDocs') }}</p>@else
    <div class="yn-frame">
      <table class="yn-table is-stack">
        <thead><tr>@foreach (['kind', 'version', 'language', 'region', 'effective', 'accepted'] as $h)<th scope="col">{{ t('admin.legal.'.$h) }}</th>@endforeach</tr></thead>
        <tbody>
          @foreach ($d['documents'] as $x)
            <tr><td><strong>{{ t('admin.legal.kind_'.$x['kind']) }}</strong></td><td data-label="{{ t('admin.legal.version') }}">{{ $x['version'] }}</td><td data-label="{{ t('admin.legal.language') }}">{{ $x['languageCode'] }}</td>
              <td data-label="{{ t('admin.legal.region') }}">{{ $x['regionCode'] ?? t('admin.legal.allRegions') }}</td><td data-label="{{ t('admin.legal.effective') }}">{{ $date($x['effectiveFrom']) }}</td>
              <td data-label="{{ t('admin.legal.accepted') }}">{{ $x['acceptedPct'] === null ? t('admin.legal.notYet') : '%'.$x['acceptedPct'] }}</td></tr>
          @endforeach
        </tbody>
      </table>
    </div>
  @endif
</x-card>
@endsection
