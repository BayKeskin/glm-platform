{{-- Atölye taslakları: kayıtlı üyeler taslak ya da özet paylaşır; grup üç alanlı geri bildirim verir. Metin kopyalanamaz. --}}
@extends('layouts.app', ['title' => t('faz2.drafts.title'), 'styles' => ['admin']])
@section('content')
<x-kicker>{{ $title }}</x-kicker>
<h1 class="r-title">{{ t('faz2.drafts.title') }}</h1>
<p class="r-lede">{{ t('faz2.drafts.intro') }}</p>
<p class="r-small"><x-text-link :href="href('O-17')">{{ t('faz2.drafts.back') }}</x-text-link></p>
<x-rule/>
<section class="r-section">
  @if (! $drafts)
    <p class="r-small">{{ t('faz2.drafts.none') }}</p>
  @endif
  <ul class="r-plain">
    @foreach ($drafts as $dr)
      <li class="r-card">
        <span class="r-card-title">{{ $dr['author'] }} · {{ t('faz2.drafts.kind_'.$dr['kind']) }}
          @if ($dr['mine'])<x-status-label kind="green">{{ t('faz2.drafts.mine') }}</x-status-label>@endif</span>
        <span class="r-small">{{ \App\Support\Fmt::dateTime(\App\Support\Clock::parse($dr['createdAt'])->setTimezone(new DateTimeZone('Europe/Istanbul')), 'd MMMM HH:mm') }}</span>
        <div class="r-nocopy">{!! nl2br(e($dr['body'])) !!}</div>
        @if ($dr['mine'])
          @foreach ($received[$dr['id']] ?? [] as $f)
            <p class="r-small"><strong>{{ t('faz2.drafts.liked') }}:</strong> {{ $f['liked'] }}<br><strong>{{ t('faz2.drafts.improve') }}:</strong> {{ $f['improve'] }}<br><strong>{{ t('faz2.drafts.suggestion') }}:</strong> {{ $f['suggestion'] }}</p>
          @endforeach
        @elseif ($dr['given'])
          <span class="r-small">{{ t('faz2.drafts.given') }}</span>
        @else
          <x-form :action="href('O-17').'/'.$workshopId.'/taslaklar/'.$dr['id']" :name="'fb-'.$dr['id']" :submit="t('faz2.drafts.give')" submit-as-link>
            <x-field type="textarea" name="liked" :label="t('faz2.drafts.liked').' *'" maxlength="4000" rows="2"/>
            <x-field type="textarea" name="improve" :label="t('faz2.drafts.improve').' *'" maxlength="4000" rows="2"/>
            <x-field type="textarea" name="suggestion" :label="t('faz2.drafts.suggestion').' *'" maxlength="4000" rows="2"/>
          </x-form>
        @endif
      </li>
    @endforeach
  </ul>
</section>
<x-rule/>
<x-form :action="href('O-17').'/'.$workshopId.'/taslaklar'" name="share" :submit="t('faz2.drafts.share')">
  <x-field type="select" name="kind" :label="t('faz2.drafts.kind')" :options="['draft' => t('faz2.drafts.kind_draft'), 'synopsis' => t('faz2.drafts.kind_synopsis')]"/>
  <x-field type="textarea" name="body" :label="t('faz2.drafts.body').' *'" maxlength="20000" rows="8"/>
</x-form>
@endsection
