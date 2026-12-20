{{-- K-04 Kategoriler: tür, düzey, bölüm ve dil; açık/kapalı, ağırlıklar ve uzman editör durumu. --}}
@php
  $genres = ['story', 'essay', 'poem', 'letter', 'question', 'script'];
  $levels = ['primary', 'middle', 'high', 'university', 'adult'];
  $sections = ['authors', 'everyone', 'little_pens'];
  $base = href('K-04');
@endphp
@extends('layouts.app', ['title' => t('admin.categories.metaTitle'), 'mainClass' => 's-wide', 'styles' => ['studio', 'review', 'admin'], 'noindex' => true])
@section('content')
@include('admin.crumbs', ['title' => t('admin.categories.title')])
@include('admin.picker', ['code' => 'K-04', 'seasons' => $page['seasons'], 'selected' => $id])
@if (! $data)
  <x-gap tag="p" class="s-text" :fix="\App\Support\Gap::fix('no_season')">{{ t('admin.noSeason') }}</x-gap>
@else
  @if ($data['started'])<p class="s-small">{{ t('admin.categories.locked') }}</p>@endif
  @if (! $data['items'])<p class="s-text">{{ t('admin.categories.none') }}</p>@endif
  <ul class="ad-plain">
    @foreach ($data['items'] as $c)
      <li class="ad-item">
        <h2 class="s-heading">{{ t('review.genre.'.$c['genreCode']) }} · {{ t('review.level.'.$c['levelCode']) }} · {{ t('admin.categories.section_'.$c['section']) }} · {{ \App\Support\Msg::has('review.language.'.$c['languageCode']) ? t('review.language.'.$c['languageCode']) : $c['languageCode'] }}
          <x-status-label :kind="$c['isOpen'] ? 'green' : 'secondary'">{{ $c['isOpen'] ? t('admin.categories.open') : t('admin.categories.closed') }}</x-status-label></h2>
        <p class="s-text">{{ t('admin.categories.counts', ['works' => $c['workCount'], 'editors' => $c['editorCount']]) }}
          @foreach ($c['missing'] as $m) <x-status-label kind="yellow">{{ t('admin.categories.missing_'.$m) }}</x-status-label>@endforeach</p>
        @if ($data['canEdit'])
          <details class="rv-details" @if(session('qlm_form') === 'cat-'.$c['id']) open @endif>
            <summary>{{ t('admin.categories.edit') }}</summary>
            <x-form :action="$base.'/kaydet'" :name="'cat-'.$c['id']" :submit="t('admin.categories.save')" submit-as-link>
              <input type="hidden" name="categoryId" value="{{ $c['id'] }}">
              @if ($c['isOpen'] && ! $c['canClose'])<input type="hidden" name="isOpen" value="on">@endif
              <x-check name="isOpen" :label="t('admin.categories.isOpen')" :checked="$c['isOpen']" :disabled="$c['isOpen'] && ! $c['canClose']"/>
              <x-field name="judgeWeight" type="number" step="0.05" :label="t('admin.categories.judgeWeight').' *'" :value="$c['judgeWeight']" :help="t('admin.categories.weightHelp')"/>
              <x-field name="readerWeight" type="number" step="0.05" :label="t('admin.categories.readerWeight').' *'" :value="$c['readerWeight']"/>
              <x-field name="minVotes" type="number" :label="t('admin.categories.minVotes').' *'" :value="$c['minVotes']"/>
              <x-field name="maxVotesPerReader" type="number" :label="t('admin.categories.maxVotes')" :value="$c['maxVotesPerReader'] ?? ''"/>
              <x-check name="publicRanking" :label="t('admin.categories.publicRanking')" :checked="$c['publicRanking']"/>
            </x-form>
          </details>
        @endif
      </li>
    @endforeach
  </ul>
  @if ($data['canEdit'] && ! $data['started'])
    <section class="s-section">
      <h2 class="s-heading">{{ t('admin.categories.addTitle') }}</h2>
      <x-form :action="$base.'/ekle'" name="cat-new" :submit="t('admin.categories.add')" submit-as-link>
        <input type="hidden" name="seasonId" value="{{ $id }}">
        <x-field name="genreCode" type="select" :label="t('admin.categories.genre')" :options="collect($genres)->mapWithKeys(fn ($g) => [$g => t('review.genre.'.$g)])->all()"/>
        <x-field name="levelCode" type="select" :label="t('admin.categories.level')" :options="collect($levels)->mapWithKeys(fn ($l) => [$l => t('review.level.'.$l)])->all()"/>
        <x-field name="section" type="select" :label="t('admin.categories.section')" :options="collect($sections)->mapWithKeys(fn ($x) => [$x => t('admin.categories.section_'.$x)])->all()"/>
        <x-field name="languageCode" type="select" :label="t('admin.categories.language')" :options="['tr' => t('review.language.tr')]"/>
      </x-form>
    </section>
  @endif
@endif
@endsection
