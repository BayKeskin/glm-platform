{{-- S-10 Yorumlar ve yanıt. Yazar yorum silemez; uygunsuz bulursa şikâyet eder. Yorum başına tek yanıt yazılır. --}}
@php
  $workId = $data['workId'];
  $max = \App\Modules\Works\AuthorCommentsService::REPLY_MAX;
  $base = href('S-10');
@endphp
@extends('layouts.app', ['title' => t('studio.comments.metaTitle'), 'mainClass' => 's-wide', 'styles' => ['studio', 'review'], 'noindex' => true])
@section('content')
@include('studio.crumbs', ['items' => [[t('studio.comments.toStudio'), href('S-01')]]])
<h1 class="s-title">{{ t('studio.comments.title') }}</h1>
<x-form-error name="page"/>
@if (! $data['works'] || ! $workId)
  <p class="s-text">{{ t('studio.comments.noWorks') }}</p>
@else
  <form method="get" action="{{ $base }}" class="rv-filters">
    <x-field type="select" name="workId" :label="t('studio.comments.work')" :value="$workId"
      :options="collect($data['works'])->mapWithKeys(fn ($w) => [$w['workId'] => $w['title']])->all()"/>
    <x-text-link submit>{{ t('studio.comments.show') }}</x-text-link>
  </form>
  <p class="s-text">{{ t('studio.comments.unanswered', ['n' => $data['unanswered']]) }}</p>
  @if (! $data['parts'])<p class="s-text">{{ t('studio.comments.empty') }}</p>@endif
  @foreach ($data['parts'] as $p)
    <section class="s-section">
      <h2 class="s-heading">{{ $p['title'] ? $p['partNo'].'. '.$p['title'] : t('studio.comments.partNo', ['n' => $p['partNo']]) }}</h2>
      <ul class="s-list">
        @foreach ($p['comments'] as $c)
          <li class="s-section">
            <p class="s-small">{{ t('studio.comments.byline', ['pen' => $c['commenter'], 'date' => \App\Support\Fmt::dateTime($c['createdAt'], 'd MMMM')]) }}</p>
            @if ($c['likedAspect'])<p class="s-text"><span class="s-small">{{ t('studio.comments.liked') }}</span> {{ $c['likedAspect'] }}</p>@endif
            @if ($c['improvableAspect'])<p class="s-text"><span class="s-small">{{ t('studio.comments.improvable') }}</span> {{ $c['improvableAspect'] }}</p>@endif
            @if ($c['reply'])
              <p class="s-text"><span class="s-small">{{ t('studio.comments.yourReply') }}</span> {{ $c['reply']['body'] }}
                @if ($c['reply']['status'] === 'pending')<x-status-label kind="yellow">{{ t('studio.comments.pending') }}</x-status-label>@endif
                @if ($c['reply']['status'] === 'rejected')<x-status-label kind="red">{{ t('studio.comments.rejected') }}</x-status-label>@endif
              </p>
            @else
              <x-form :action="$base.'/'.$c['id'].'/yanit'" :name="'reply-'.$c['id']" :submit="t('studio.comments.reply')" submit-as-link>
                <input type="hidden" name="workId" value="{{ $workId }}">
                <x-field type="textarea" name="body" :label="t('studio.comments.replyLabel')" :maxlength="$max" :help="t('studio.comments.replyHelp', ['max' => $max])"/>
              </x-form>
            @endif
            <div class="s-actions">
              <x-text-link :href="href('O-09', [], ['tur' => 'comment', 'id' => $c['id']])">{{ t('studio.comments.report') }}</x-text-link>
              <form method="post" action="{{ $base.'/'.$c['id'].'/gizle' }}">
                @csrf
                <input type="hidden" name="_form" value="page">
                <input type="hidden" name="workId" value="{{ $workId }}">
                <x-text-link submit>{{ t('studio.comments.hide') }}</x-text-link>
              </form>
            </div>
          </li>
        @endforeach
      </ul>
    </section>
  @endforeach
  <p class="s-small">{{ t('studio.comments.noDelete') }}</p>
@endif
@endsection
