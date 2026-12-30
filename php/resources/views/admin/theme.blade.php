{{-- K-03 Tema ve kaynaklar: dil bazında tema metni, ilmî onay durumu ve kaynak listesi. --}}
@php
  $kinds = ['verse', 'hadith', 'writing_guide', 'sample_text', 'sample_question', 'common_mistakes'];
  $genres = ['story', 'essay', 'poem', 'letter', 'question', 'script'];
  $levels = ['primary', 'middle', 'high', 'university', 'adult'];
  $base = href('K-03');
  $locked = $data && $data['locked'];
@endphp
@extends('layouts.app', ['title' => t('admin.theme.metaTitle'), 'mainClass' => 's-wide', 'styles' => ['studio', 'admin'], 'noindex' => true])
@section('content')
<x-admin-head :title="t('admin.theme.title')" :saved="$saved">@if ($locked){{ t('admin.theme.locked') }}@endif</x-admin-head>
@include('admin.picker', ['code' => 'K-03', 'seasons' => $page['seasons'], 'selected' => $id])
@if (! $data)
  <x-gap tag="p" class="yn-text" :fix="\App\Support\Gap::fix('no_season')">{{ t('admin.noSeason') }}</x-gap>
@else
  @php($edit = $data['canEdit'] && ! $locked)
  @foreach ($data['themes'] as $th)
    @php($lang = $th['language'])
    @php($langName = t('admin.theme.langTitle', ['lang' => \App\Support\Msg::has('review.language.'.$lang) ? t('review.language.'.$lang) : $lang]))
    <x-card :title="$langName">
      <x-slot:status><x-status-label :kind="$th['status'] === 'approved' ? 'green' : ($th['status'] === 'review' ? 'yellow' : 'secondary')">{{ t('admin.theme.status_'.$th['status']) }}</x-status-label></x-slot:status>
      <x-slot:actions>
        @if ($edit)
          <x-window :window="'w-theme-'.$lang" :title="$th['title'] ? t('admin.theme.editTheme') : t('admin.theme.write')" :sub="$langName" :label="$th['title'] ? t('admin.edit') : t('admin.theme.write')" small wide>
            <x-form :action="$base.'/kaydet'" :name="'theme-'.$lang" :submit="t('admin.theme.save')">
              <input type="hidden" name="seasonId" value="{{ $id }}"><input type="hidden" name="language" value="{{ $lang }}">
              <x-field name="title" :label="t('admin.theme.themeTitle').' *'" :value="$th['title']" maxlength="120"/>
              <x-field name="body" type="textarea" :label="t('admin.theme.themeBody').' *'" :value="$th['body']" rows="8" maxlength="8000"/>
            </x-form>
          </x-window>
        @endif
        @if ($edit && $th['title'] && $th['status'] === 'draft')
          <x-act :action="$base.'/onaya'" :fields="['seasonId' => $id, 'language' => $lang]" small>{{ t('admin.theme.request') }}</x-act>
        @endif
        @if ($th['canApprove'])
          <x-act :action="$base.'/onay'" :fields="['seasonId' => $id, 'language' => $lang, 'seen' => $th['requestedAt']]" kind="pri">{{ t('admin.theme.approve') }}</x-act>
        @endif
      </x-slot:actions>
      @if ($th['title'])
        <h3 class="yn-legend">{{ $th['title'] }}</h3>
        <p class="yn-prose">{{ $th['body'] }}</p>
        @if ($th['status'] === 'approved' && $th['approvedBy'])<p class="yn-soft">{{ t('admin.theme.approvedBy', ['who' => implode(', ', $th['approvedBy'])]) }}</p>@endif
        @if ($th['status'] === 'review')
          <x-notice kind="info">{{ t('gap.how.theme_approve', ['n' => $data['approvalsNeeded']]) }}
            {{ t('admin.theme.approvals', ['n' => count($th['approvedBy']), 'who' => implode(', ', $th['approvedBy'])]) }}</x-notice>
        @endif
        <div class="yn-card-head">
          <h3 class="yn-legend">{{ t('admin.theme.resourcesTitle') }}</h3>
          @if ($edit)<x-window :window="'w-res-new-'.$lang" :title="t('admin.theme.addResource')" :sub="$langName" :label="t('admin.theme.addResource')" small>@include('admin.theme-resource', ['r' => null, 'form' => 'res-new-'.$lang])</x-window>@endif
        </div>
        @if (! $th['resources'])<p class="yn-soft">{{ t('admin.theme.noResources') }}</p>@endif
        <ul class="yn-rows">
          @foreach ($th['resources'] as $res)
            <li>
              <div class="yn-row-main">
                <span class="yn-row-title">{{ $res['title'] }}</span>
                <span class="yn-soft">{{ t('admin.theme.kind_'.$res['kind']) }}@if ($res['genreCode']) · {{ t('review.genre.'.$res['genreCode']) }}@endif @if ($res['levelCode']) · {{ t('review.level.'.$res['levelCode']) }}@endif</span>
              </div>
              @if ($edit)
                <x-window :window="'w-res-'.$res['id']" :title="t('admin.theme.editResource')" :sub="$res['title']" :label="t('admin.edit')" small>@include('admin.theme-resource', ['r' => $res, 'form' => 'res-'.$res['id']])</x-window>
              @endif
            </li>
          @endforeach
        </ul>
      @else
        <p class="yn-soft">{{ $lang !== $data['defaultLanguage'] ? t('admin.theme.fallback') : t('admin.theme.noTheme') }}</p>
      @endif
    </x-card>
  @endforeach
@endif
@endsection
