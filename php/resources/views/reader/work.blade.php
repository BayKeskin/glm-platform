{{-- O-05 Eser sayfası. Takip, okuma listesi, paylaş ve şikâyet ikincil eylemlerdir. --}}
@php
  use App\Support\Fmt;
  $workId = $w['workId'];
  $first = $w['parts'][0]['partNo'] ?? 1;
  $readHref = href('O-06', ['workId' => $workId, 'partNo' => $w['continuePartNo'] ?? $first]);
  $ai = $w['aiDeclaration'];
  $aiUses = $ai ? array_map(fn ($k) => t('workPage.ai_'.$k), array_values(array_filter(['spellcheck', 'ideation', 'other'], fn ($k) => $ai[$k]))) : [];
  $language = \App\Support\Msg::has('language.'.$w['languageCode']) ? t('language.'.$w['languageCode']) : $w['languageCode'];
  $stats = array_filter([
    t('workPage.stats', ['status' => t('status.'.$w['status']), 'parts' => count($w['parts']), 'readers' => $w['stats']['readers']]),
    $w['stats']['likedPercent'] !== null ? t('workPage.liked', ['percent' => $w['stats']['likedPercent']]) : null,
  ]);
@endphp
@extends('layouts.app', ['title' => t('workPage.metaTitle', ['title' => $w['title'], 'pen' => $w['penName']]), 'mainClass' => 'r-page'])
@section('content')
<x-kicker>{{ t('workPage.kicker', ['corner' => t('corner.'.$w['corner']), 'level' => $w['levelName'], 'language' => $language]) }}</x-kicker>
<h1 class="r-cover">{{ $w['title'] }}</h1>
@if ($w['synopsis'])<p class="r-lede">{{ $w['synopsis'] }}</p>@endif
<div class="r-small">
  @if (count($w['coAuthors']) > 1)
    {{-- Ortak eser: imza satırında bütün yazarlar rumuzla ve rolüyle --}}
    @foreach ($w['coAuthors'] as $i => $c)@if ($i > 0) · @endif<a href="{{ href('O-12', ['penName' => $c['penName']]) }}">{{ $c['penName'] }}</a> ({{ t('workPage.role_'.$c['role']) }})@endforeach
  @else
    <a href="{{ href('O-12', ['penName' => $w['penName']]) }}">{{ $w['penName'] }}</a>
  @endif
</div>
@if ($w['readTogether'])<p class="r-note">{{ t('workPage.readTogether') }}</p>@endif
<div class="r-actions">
  <x-primary-button :href="$readHref">{{ t($w['continuePartNo'] ? 'workPage.continue' : 'workPage.read') }}</x-primary-button>
  @if ($w['isAuthor'])<x-text-link :href="href('S-03', ['workId' => $workId])">{{ t('workPage.openStudio') }}</x-text-link>@endif
</div>
<div class="r-actions">
  @if ($viewer)
    <form method="post" action="{{ href('O-05', ['workId' => $workId]) }}/takip">@csrf<input type="hidden" name="on" value="{{ $w['following'] ? '0' : '1' }}"><x-text-link submit>{{ t($w['following'] ? 'workPage.unfollow' : 'workPage.follow') }}</x-text-link></form>
    <form method="post" action="{{ href('O-05', ['workId' => $workId]) }}/liste">@csrf<input type="hidden" name="on" value="{{ $w['inReadingList'] ? '0' : '1' }}"><x-text-link submit>{{ t($w['inReadingList'] ? 'workPage.removeFromList' : 'workPage.addToList') }}</x-text-link></form>
  @else
    <x-text-link :href="href('H-10')">{{ t('workPage.loginToFollow') }}</x-text-link>
  @endif
  <x-text-link data-share="{{ url(href('O-05', ['workId' => $workId])) }}" data-share-title="{{ $w['title'] }}" data-copied="{{ t('workPage.copied') }}">{{ t('workPage.share') }}</x-text-link>
  @if ($viewer && ! $w['isAuthor'])<x-text-link :href="href('O-09', [], ['tur' => 'work', 'id' => $workId])">{{ t('workPage.report') }}</x-text-link>@endif
</div>
<div class="r-small">{{ implode(' · ', $stats) }}</div>
@if ($w['isNoncompeting'] || $w['status'] === 'incomplete')
  <div class="r-options">
    @if ($w['isNoncompeting'])<x-status-label>{{ t('workPage.noncompeting') }}</x-status-label>@endif
    @if ($w['status'] === 'incomplete')<x-status-label kind="yellow">{{ t('workPage.outOfPrize') }}</x-status-label>@endif
  </div>
@endif
<section class="r-section">
  <h2 class="r-section-title">{{ t('workPage.parts') }}</h2>
  <ol class="r-plain">
    @foreach ($w['parts'] as $p)
      <li class="r-row">
        <a href="{{ href('O-06', ['workId' => $workId, 'partNo' => $p['partNo']]) }}" class="r-row-link">
          <span class="r-rank">{{ $p['partNo'] }}</span>
          <span class="r-row-title">{{ $p['title'] ?? t('workPage.partFallback', ['no' => $p['partNo']]) }}</span>
          <span class="r-small">{{ Fmt::day($p['publishedAt'], 'd MMMM') }}@if ($p['read']) · {{ t('workPage.readMark') }}@endif</span>
        </a>
      </li>
    @endforeach
  </ol>
</section>
@if ($translations)
  <section class="r-section">
    <h2 class="r-section-title">{{ t('workPage.translations') }}</h2>
    <ul class="r-plain">
      @foreach ($translations as $x)
        <li class="r-row">
          <a href="{{ href('O-05', ['workId' => $x['workId']]) }}" class="r-row-link">
            <span class="r-row-title">{{ $x['languageName'] }} · {{ $x['title'] }}</span>
            <span class="r-small">{{ t('workPage.translatedBy', ['pen' => $x['translatorPenName']]) }}@if ($x['machine']) · {{ t('workPage.machine') }}@endif</span>
          </a>
        </li>
      @endforeach
    </ul>
  </section>
@endif
@if ($critiques)
  <section class="r-section">
    <h2 class="r-section-title">{{ t('workPage.critiques') }}</h2>
    @foreach ($critiques as $c)
      <article>
        <h3 class="r-row-title">{{ $c['title'] }}</h3>
        @foreach (preg_split('/\n{2,}/', $c['body']) as $para)<p class="r-body">{{ $para }}</p>@endforeach
        <p class="r-small">{{ t('workPage.criticSigned', ['pen' => $c['criticPenName'], 'at' => $c['publishedAt'] ? Fmt::day(substr($c['publishedAt'], 0, 10), 'd MMMM y') : '']) }}</p>
        @if ($c['replyBody'])<p class="r-body"><strong>{{ t('workPage.authorReply') }}. </strong>{{ $c['replyBody'] }}</p>@endif
        @if ($c['canReply'])
          <x-form :action="href('O-05', ['workId' => $workId]).'/elestiri-yanit'" :name="'reply-'.$c['id']" :submit="t('workPage.sendReply')" submit-as-link>
            <input type="hidden" name="critiqueId" value="{{ $c['id'] }}">
            <x-field name="body" type="textarea" :label="t('workPage.replyLabel')" :help="t('workPage.replyHelp')" maxlength="3000" rows="4" required/>
          </x-form>
        @endif
      </article>
    @endforeach
  </section>
@endif
<section class="r-section">
  <h2 class="r-section-title">{{ t('workPage.masthead') }}</h2>
  @if ($ai)
    <p class="r-body"><strong>{{ t('workPage.ai') }}. </strong>{{ $ai['none'] || ! $aiUses ? t('workPage.aiNone') : t('workPage.aiUsed', ['uses' => Fmt::listAnd($aiUses)]) }}@if ($ai['detail']) {{ $ai['detail'] }}@endif</p>
  @endif
  @if ($w['listDates'])
    <p class="r-body"><strong>{{ t('workPage.listHistory') }}. </strong>{{ t('workPage.listHistoryBody', ['dates' => Fmt::listAnd(array_reverse(array_map(fn ($d) => Fmt::day($d, 'd MMMM'), array_slice($w['listDates'], 0, 7))))]) }}</p>
  @endif
</section>
@endsection
