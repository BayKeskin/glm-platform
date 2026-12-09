{{-- O-07 Oy formu: bölüm sonunda, #oy. Formun açık ya da kapalı olmasına sunucu karar verir (VoteSection.tsx). --}}
@php
  use App\Support\Fmt;
  $mine = $vote['mine'];
  $open = $vote['gate'] === 'open';
  $action = url('bolum/'.$partId.'/oy');
  $withdraw = url('bolum/'.$partId.'/oy/geri-al');
  $here = href('O-06', ['workId' => $workId, 'partNo' => $partNo]);
@endphp
<section id="oy" class="e-block" aria-labelledby="oy-baslik">
  <h2 id="oy-baslik" class="e-heading">{{ t('vote.title') }}</h2>
  @if ($mine)
    <p class="e-text">
      {{ $mine['like'] ? t('vote.mineLike') : t('vote.mine', ['theme' => $mine['theme'] ?? 0, 'thought' => $mine['thought'] ?? 0, 'recommend' => $mine['recommend'] ?? 0]) }}
      {{ $mine['changeableUntil'] ? t('vote.changeUntil', ['time' => Fmt::dateTime($mine['changeableUntil'], 'd MMMM HH:mm')]) : t('vote.locked') }}
    </p>
    @if ($mine['changeableUntil'] && $open)
      <x-form :action="$action" :submit="t('vote.change')" submitAsLink name="vote">
        @if ($mine['like'])<input type="hidden" name="like" value="on">@else
          @foreach (['theme', 'thought', 'recommend'] as $q)
            <x-scale :name="$q" :legend="t('vote.q_'.$q).' *'" :low="t('vote.low')" :high="t('vote.high')" :value="$mine[$q]" />
          @endforeach
        @endif
      </x-form>
    @endif
    <form method="post" action="{{ $withdraw }}">@csrf<input type="hidden" name="back" value="{{ $here }}#oy"><x-text-link submit>{{ t('vote.withdraw') }}</x-text-link></form>
  @elseif ($open)
    <p class="e-small">{{ $vote['mode'] === 'like' ? t('vote.likeIntro') : t('vote.intro') }}</p>
    <x-form :action="$action" :submit="$vote['mode'] === 'like' ? t('vote.like') : t('vote.send')" name="vote">
      @if ($vote['mode'] === 'like')<input type="hidden" name="like" value="on">@else
        @foreach (['theme', 'thought', 'recommend'] as $q)
          <x-scale :name="$q" :legend="t('vote.q_'.$q).' *'" :low="t('vote.low')" :high="t('vote.high')" />
        @endforeach
      @endif
    </x-form>
  @else
    @if (session('qlm_notice') && session('qlm_form') === 'vote')<p role="status" class="f-notice">{{ session('qlm_notice') }}</p>@endif
    <p class="e-muted">{{ t('vote.gate_'.$vote['gate'], ['limit' => $vote['limit'] ?? 0]) }}</p>
    @if ($vote['gate'] === 'guest')<div><x-text-link :href="href('H-10')">{{ t('vote.login') }}</x-text-link></div>@endif
    @if ($vote['gate'] === 'category_full')
      <ul class="e-list">
        @foreach ($vote['previous'] as $p)
          <li class="e-item">
            <x-text-link :href="href('O-06', ['workId' => $p['workId'], 'partNo' => $p['partNo']])">{{ t('vote.previousItem', ['title' => $p['workTitle'], 'no' => $p['partNo']]) }}</x-text-link>
            <form method="post" action="{{ url('bolum/'.$p['partId'].'/oy/geri-al') }}">@csrf<input type="hidden" name="back" value="{{ $here }}#oy"><x-text-link submit>{{ t('vote.withdraw') }}</x-text-link></form>
          </li>
        @endforeach
      </ul>
    @endif
  @endif
</section>
