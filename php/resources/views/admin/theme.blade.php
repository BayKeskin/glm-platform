{{-- K-03 Tema ve kaynaklar: dil bazında tema metni, ilmî onay durumu ve kaynak listesi. --}}
@php
  $kinds = ['verse', 'hadith', 'writing_guide', 'sample_text', 'sample_question', 'common_mistakes'];
  $genres = ['story', 'essay', 'poem', 'letter', 'question', 'script'];
  $levels = ['primary', 'middle', 'high', 'university', 'adult'];
  $base = href('K-03');
  $locked = $data && $data['locked'];
@endphp
@extends('layouts.app', ['title' => t('admin.theme.metaTitle'), 'mainClass' => 's-wide', 'styles' => ['studio', 'review', 'admin'], 'noindex' => true])
@section('content')
@include('admin.crumbs', ['title' => t('admin.theme.title')])
@include('admin.picker', ['code' => 'K-03', 'seasons' => $page['seasons'], 'selected' => $id])
@if (! $data)
  <x-gap tag="p" class="s-text" :fix="\App\Support\Gap::fix('no_season')">{{ t('admin.noSeason') }}</x-gap>
@else
  @if ($locked)<p class="s-small">{{ t('admin.theme.locked') }}</p>@endif
  @foreach ($data['themes'] as $th)
    @php($lang = $th['language'])
    <section class="s-section">
      <h2 class="s-heading">{{ t('admin.theme.langTitle', ['lang' => \App\Support\Msg::has('review.language.'.$lang) ? t('review.language.'.$lang) : $lang]) }}
        <x-status-label :kind="$th['status'] === 'approved' ? 'green' : ($th['status'] === 'review' ? 'yellow' : 'secondary')">{{ t('admin.theme.status_'.$th['status']) }}</x-status-label></h2>
      @if ($lang !== $data['defaultLanguage'] && ! $th['title'])<p class="s-small">{{ t('admin.theme.fallback') }}</p>@endif
      @if ($th['status'] === 'approved' && $th['approvedBy'])<p class="s-small">{{ t('admin.theme.approvedBy', ['who' => $th['approvedBy']]) }}</p>@endif
      <x-form :action="$base.'/kaydet'" :name="'theme-'.$lang" :submit="$data['canEdit'] && ! $locked ? t('admin.theme.save') : null" submit-as-link>
        <input type="hidden" name="seasonId" value="{{ $id }}"><input type="hidden" name="language" value="{{ $lang }}">
        <x-field name="title" :label="t('admin.theme.themeTitle').' *'" :value="$th['title']" maxlength="120" :disabled="! $data['canEdit'] || $locked"/>
        <x-field name="body" type="textarea" :label="t('admin.theme.themeBody').' *'" :value="$th['body']" rows="6" maxlength="8000" :disabled="! $data['canEdit'] || $locked"/>
      </x-form>
      <div class="ad-row">
        @if ($data['canEdit'] && $th['title'] && $th['status'] === 'draft' && ! $locked)
          <x-post-link :action="$base.'/onaya'" :fields="['seasonId' => $id, 'language' => $lang]">{{ t('admin.theme.request') }}</x-post-link>
        @endif
        @if ($data['canApprove'] && $th['status'] === 'review')
          <x-post-link :action="$base.'/onay'" :fields="['seasonId' => $id, 'language' => $lang]">{{ t('admin.theme.approve') }}</x-post-link>
        @endif
      </div>
      @if ($th['title'])
        <h3 class="s-heading">{{ t('admin.theme.resourcesTitle') }}</h3>
        @if (! $th['resources'])<p class="s-small">{{ t('admin.theme.noResources') }}</p>@endif
        <ul class="ad-plain">
          @foreach ($th['resources'] as $res)
            <li class="ad-item">
              <span class="s-text">{{ t('admin.theme.kind_'.$res['kind']) }} · {{ $res['title'] }}@if ($res['genreCode']) · {{ t('review.genre.'.$res['genreCode']) }}@endif @if ($res['levelCode']) · {{ t('review.level.'.$res['levelCode']) }}@endif</span>
              @if ($data['canEdit'] && ! $locked)
                <details class="rv-details" @if(session('qlm_form') === 'res-'.$res['id']) open @endif>
                  <summary>{{ t('admin.theme.edit') }}</summary>
                  @include('admin.theme-resource', ['r' => $res, 'form' => 'res-'.$res['id']])
                </details>
                <x-post-link :action="$base.'/kaynak-sil'" :fields="['resourceId' => $res['id']]">{{ t('admin.theme.delete') }}</x-post-link>
              @endif
            </li>
          @endforeach
        </ul>
        @if ($data['canEdit'] && ! $locked)
          <details class="rv-details" @if(session('qlm_form') === 'res-new-'.$lang) open @endif>
            <summary>{{ t('admin.theme.addResource') }}</summary>
            @include('admin.theme-resource', ['r' => null, 'form' => 'res-new-'.$lang])
          </details>
        @endif
      @endif
    </section>
  @endforeach
@endif
@endsection
