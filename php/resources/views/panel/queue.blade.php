{{-- Y-01 Editör kuyruğu: sınırı en yakın gönderim en üstte. Yazar kimliği yerine rumuz görünür. --}}
@php
  $now = \App\Support\Clock::now()->getTimestamp();
  $left = function ($d) use ($now) {
      $m = max(0, (int) round(($d->getTimestamp() - $now) / 60));
      return $m >= 60 ? t('review.queue.hours', ['h' => intdiv($m, 60), 'm' => $m % 60]) : t('review.queue.minutes', ['m' => $m]);
  };
  $flagKind = fn ($f) => in_array($f, ['green', 'yellow', 'red'], true) ? $f : 'secondary';
  $opts = fn ($group, $keys) => ['' => t('review.queue.all')] + collect($keys)->mapWithKeys(fn ($k) => [$k => t("review.{$group}.{$k}")])->all();
  $crumbs = [[t('review.queue.toGuide'), href('Y-10')], [t('review.queue.toReports'), href('Y-08')], [t('review.queue.toComments'), href('Y-07')]];
  if ($isBoard) { $crumbs[] = [t('review.queue.toBoard'), href('Y-04')]; }
  if ($canMetrics) { $crumbs[] = [t('review.queue.toMetrics'), href('Y-12')]; }
  $crumbs[] = [t('review.queue.toSecond'), href('Y-09')];
  $crumbs[] = [t('review.queue.toShifts'), href('Y-11')];
  $crumbs[] = [t('review.queue.toCritiques'), href('Y-14')];
  if ($canApplications ?? false) { $crumbs[] = [t('review.queue.toApplications'), href('Y-13')]; }
@endphp
@extends('layouts.app', ['title' => t('review.queue.metaTitle'), 'mainClass' => 's-wide', 'styles' => ['studio', 'review'], 'noindex' => true])
@section('content')
@include('panel.crumbs', ['items' => $crumbs])
<h1 class="s-title">{{ t('review.queue.title') }}</h1>
@if ($notice)<p class="s-small" role="status">{{ t('review.queue.'.$notice) }}</p>@endif
<x-form-error name="page"/>

@if ($page['guideLocked'])
  <x-gap tag="p" class="s-warn" :label="false" :fix="\App\Support\Gap::fix('guide_unread')">{{ t('review.queue.locked') }}</x-gap>
  <div><x-primary-button :href="href('Y-10')">{{ t('review.queue.readGuide') }}</x-primary-button></div>
@else
  <p class="s-text">{{ t('review.queue.stats', ['size' => $page['stats']['size'], 'near' => $page['stats']['nearDue'], 'mine' => $page['stats']['mine']]) }}</p>
  <form method="post" action="{{ href('Y-01') }}/siradaki">
    @csrf
    <input type="hidden" name="_form" value="page">
    <x-primary-button>{{ t('review.queue.next') }}</x-primary-button>
  </form>

  @if ($appeals)
    <section class="s-section">
      <h2 class="s-heading">{{ t('review.queue.appealsTitle', ['n' => count($appeals)]) }}</h2>
      <ul class="s-list">
        @foreach ($appeals as $a)
          <li class="s-item">
            <span class="s-item-main"><x-text-link :href="href('Y-06', ['appealId' => $a['appealId']])">{{ $a['title'] }}</x-text-link></span>
            <span class="s-small">{{ t('review.queue.appealAge', ['date' => \App\Support\Fmt::dateTime($a['submittedAt'], 'd MMMM')]) }}</span>
          </li>
        @endforeach
      </ul>
    </section>
  @endif

  <form method="get" action="{{ href('Y-01') }}" class="rv-filters">
    <x-field type="select" name="language" :label="t('review.queue.filter_language')" :value="$q['language']" :options="['' => t('review.queue.all'), 'tr' => t('review.language.tr')]"/>
    <x-field type="select" name="level" :label="t('review.queue.filter_level')" :value="$q['level']" :options="$opts('level', ['primary', 'middle', 'high', 'university', 'adult'])"/>
    <x-field type="select" name="genre" :label="t('review.queue.filter_genre')" :value="$q['genre']" :options="$opts('genre', ['story', 'essay', 'poem', 'letter', 'question'])"/>
    <x-field type="select" name="flag" :label="t('review.queue.filter_flag')" :value="$q['flag']" :options="$opts('flag', ['green', 'yellow', 'red', 'unscanned'])"/>
    <x-field type="select" name="specialty" :label="t('review.queue.filter_specialty')" :value="$q['specialty']" :options="$opts('specialty', ['theology', 'pedagogy'])"/>
    <x-field type="select" name="kind" :label="t('review.queue.filter_kind')" :value="$q['kind']" :options="$opts('kind', ['new', 'resubmission', 'typo_fix'])"/>
    <x-text-link submit>{{ t('review.queue.apply') }}</x-text-link>
  </form>

  @if (! $page['items'])
    <p class="s-text">{{ t('review.queue.empty') }}</p>
  @else
    <table class="s-table">
      <thead><tr>
        @foreach (['work', 'type', 'words', 'flag', 'specialty', 'kind', 'time', 'action'] as $c)<th scope="col">{{ t('review.queue.col_'.$c) }}</th>@endforeach
      </tr></thead>
      <tbody>
        @foreach ($page['items'] as $i)
          <tr>
            <td>{{ $i['workTitle'] }}<br><span class="s-small">{{ t('review.queue.part', ['no' => $i['partNo']]) }} · {{ t('review.queue.by', ['pen' => $i['penName']]) }}</span></td>
            <td>{{ t('review.genre.'.$i['genre']) }}, {{ t('review.level.'.$i['level']) }}</td>
            <td>{{ \App\Support\Fmt::number($i['words']) }}</td>
            <td><x-status-label :kind="$flagKind($i['flag'])">{{ t('review.flag.'.$i['flag']) }}</x-status-label></td>
            <td>{{ t('review.specialty.'.($i['specialty'] ?? 'none')) }}</td>
            <td>{{ t('review.kind.'.$i['kind']) }}</td>
            <td><span class="rv-cell">
              <span>{{ $i['pastTarget'] ? t('review.queue.targetPast') : t('review.queue.target', ['time' => $left($i['targetAt'])]) }}</span>
              <span class="s-small">{{ $i['dueAt']->getTimestamp() < $now ? t('review.queue.duePast') : ($i['nearDue'] ? t('review.queue.dueNear', ['time' => $left($i['dueAt'])]) : t('review.queue.due', ['time' => $left($i['dueAt'])])) }}</span>
              @if ($i['mine'] && $i['lockMinutesLeft'] !== null)<span class="s-small">{{ t('review.queue.mine', ['min' => $i['lockMinutesLeft']]) }}</span>@endif
            </span></td>
            <td>
              @if ($i['mine'])
                <x-text-link :href="href('Y-02', ['submissionId' => $i['submissionId']])">{{ t('review.queue.continue') }}</x-text-link>
              @else
                <form method="post" action="{{ href('Y-02', ['submissionId' => $i['submissionId']]) }}/al">
                  @csrf
                  <input type="hidden" name="_form" value="page">
                  <x-text-link submit>{{ t('review.queue.take') }}</x-text-link>
                </form>
              @endif
            </td>
          </tr>
        @endforeach
      </tbody>
    </table>
  @endif
@endif
@endsection
