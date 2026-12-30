{{-- K-04 Kategoriler: tür, düzey, bölüm ve dil; açık/kapalı, ağırlıklar ve uzman editör durumu. --}}
@php
  $genres = ['story', 'essay', 'poem', 'letter', 'question', 'script'];
  $levels = ['primary', 'middle', 'high', 'university', 'adult'];
  $sections = ['authors', 'everyone', 'little_pens'];
  $base = href('K-04');
@endphp
@extends('layouts.app', ['title' => t('admin.categories.metaTitle'), 'mainClass' => 's-wide', 'styles' => ['studio', 'admin'], 'noindex' => true])
@section('content')
@php($newCat = $data && $data['canEdit'] && ! $data['started'])
<x-admin-head :title="t('admin.categories.title')" :saved="$saved">
  @if ($newCat)
    <x-slot:action>
      <x-window window="w-new" :title="t('admin.categories.addTitle')" :label="t('admin.categories.addTitle')" kind="pri">
        <x-form :action="$base.'/ekle'" name="cat-new" :submit="t('admin.categories.add')">
          <input type="hidden" name="seasonId" value="{{ $id }}">
          <x-field name="genreCode" type="select" :label="t('admin.categories.genre').' *'" :options="collect($genres)->mapWithKeys(fn ($g) => [$g => t('review.genre.'.$g)])->all()"/>
          <x-field name="levelCode" type="select" :label="t('admin.categories.level').' *'" :options="collect($levels)->mapWithKeys(fn ($l) => [$l => t('review.level.'.$l)])->all()"/>
          <x-field name="section" type="select" :label="t('admin.categories.section').' *'" :options="collect($sections)->mapWithKeys(fn ($x) => [$x => t('admin.categories.section_'.$x)])->all()"/>
          <x-field name="languageCode" type="select" :label="t('admin.categories.language').' *'" :options="['tr' => t('review.language.tr')]"/>
        </x-form>
      </x-window>
    </x-slot:action>
  @endif
  @if ($data && $data['started']){{ t('admin.categories.locked') }}@endif
</x-admin-head>
@include('admin.picker', ['code' => 'K-04', 'seasons' => $page['seasons'], 'selected' => $id])
@if (! $data)
  <x-gap tag="p" class="yn-text" :fix="\App\Support\Gap::fix('no_season')">{{ t('admin.noSeason') }}</x-gap>
@else
  <p class="yn-sum">{{ t('admin.categories.sum', ['n' => count($data['items']), 'open' => collect($data['items'])->where('isOpen', true)->count()]) }}</p>
  @if ($data['items'])
    <div class="yn-frame">
      <table class="yn-table is-stack">
        <thead><tr><th scope="col">{{ t('admin.categories.colName') }}</th><th scope="col">{{ t('admin.categories.colState') }}</th><th scope="col">{{ t('admin.categories.colUse') }}</th><th scope="col">{{ t('admin.categories.colWeights') }}</th><th></th></tr></thead>
        <tbody>
          @foreach ($data['items'] as $c)
            @php($title = t('review.genre.'.$c['genreCode']).' · '.t('review.level.'.$c['levelCode']))
            <tr>
              <td><strong>{{ $title }}</strong><br><span class="yn-soft">{{ t('admin.categories.section_'.$c['section']) }} · {{ \App\Support\Msg::has('review.language.'.$c['languageCode']) ? t('review.language.'.$c['languageCode']) : $c['languageCode'] }}</span></td>
              <td><x-status-label :kind="$c['isOpen'] ? 'green' : 'secondary'">{{ $c['isOpen'] ? t('admin.categories.open') : t('admin.categories.closed') }}</x-status-label></td>
              <td>{{ t('admin.categories.counts', ['works' => $c['workCount'], 'editors' => $c['editorCount']]) }}
                @foreach ($c['missing'] as $m) <x-status-label kind="yellow">{{ t('admin.categories.missing_'.$m) }}</x-status-label>@endforeach</td>
              <td data-label="{{ t('admin.categories.colWeights') }}">{{ \App\Support\Fmt::number($c['judgeWeight'], 2) }} / {{ \App\Support\Fmt::number($c['readerWeight'], 2) }}</td>
              <td @class(['is-acts', 'is-empty' => ! $data['canEdit']])>
                @if ($data['canEdit'])
                  <x-window :window="'w-cat-'.$c['id']" :title="t('admin.categories.editTitle')" :sub="$title" :label="t('admin.edit')" small>
                    <x-form :action="$base.'/kaydet'" :name="'cat-'.$c['id']" :submit="t('admin.categories.save')">
                      <input type="hidden" name="categoryId" value="{{ $c['id'] }}">
                      @if ($c['isOpen'] && ! $c['canClose'])<input type="hidden" name="isOpen" value="on">@endif
                      <x-check name="isOpen" :label="t('admin.categories.isOpen')" :checked="$c['isOpen']" :disabled="$c['isOpen'] && ! $c['canClose']"/>
                      <x-check name="publicRanking" :label="t('admin.categories.publicRanking')" :checked="$c['publicRanking']"/>
                      @if ($data['started'])
                        <input type="hidden" name="judgeWeight" value="{{ $c['judgeWeight'] }}"><input type="hidden" name="readerWeight" value="{{ $c['readerWeight'] }}">
                      @else
                        <div class="f-row">
                          <x-field name="judgeWeight" type="number" step="0.05" :label="t('admin.categories.judgeWeight').' *'" :value="$c['judgeWeight']" :help="t('admin.categories.weightHelp')"/>
                          <x-field name="readerWeight" type="number" step="0.05" :label="t('admin.categories.readerWeight').' *'" :value="$c['readerWeight']"/>
                        </div>
                      @endif
                      <div class="f-row">
                        <x-field name="minVotes" type="number" :label="t('admin.categories.minVotes').' *'" :value="$c['minVotes']"/>
                        <x-field name="maxVotesPerReader" type="number" :label="t('admin.categories.maxVotes')" :value="$c['maxVotesPerReader'] ?? ''"/>
                      </div>
                    </x-form>
                  </x-window>
                @endif
              </td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
  @endif
@endif
@endsection
