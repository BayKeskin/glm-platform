{{-- O-08 Yorumlar ve yorum formu: bölüm sonunda, #yorumlar (CommentsSection.tsx). --}}
@php
  use App\Support\Fmt;
  $mine = collect($page['items'])->firstWhere('mine', true);
  $open = $page['gate'] === 'open';
  $here = href('O-06', ['workId' => $workId, 'partNo' => $partNo]);
  $day = fn ($d) => Fmt::day($d, 'd MMMM');
@endphp
<section id="yorumlar" class="e-block" aria-labelledby="yorum-baslik">
  <h2 id="yorum-baslik" class="e-heading">{{ t('comments.title') }}</h2>
  <p class="e-small">{{ t('comments.intro') }}</p>
  @if (! $page['items'])
    <p class="e-muted">{{ t('comments.empty') }}</p>
  @else
    <ul class="e-list">
      @foreach ($page['items'] as $c)
        <li class="e-item">
          @if ($c['liked'])<div><div class="e-label">{{ t('comments.liked') }}</div><p class="e-text">{{ $c['liked'] }}</p></div>@endif
          @if ($c['improvable'])<div><div class="e-label">{{ t('comments.improvable') }}</div><p class="e-text">{{ $c['improvable'] }}</p></div>@endif
          <div class="e-meta">
            <span>{{ t('comments.meta', ['pen' => $c['penName'], 'date' => $day($c['createdAt'])]) }}</span>
            @if ($c['status'] === 'pending')<x-status-label kind="yellow">{{ t('comments.pending') }}</x-status-label>@endif
            @if ($c['status'] === 'rejected')<x-status-label kind="red">{{ t('comments.rejected') }}</x-status-label>@endif
            @if ($c['mine'])
              <x-confirm-action :action="url('bolum/'.$partId.'/yorum/sil')" :label="t('comments.delete')" :consequence="t('comments.deleteConsequence')" :confirm="t('comments.deleteConfirm')" :cancel="t('comments.cancel')" />
            @else
              <x-text-link :href="href('O-09', [], ['tur' => 'comment', 'id' => $c['id']])">{{ t('comments.report') }}</x-text-link>
              @if ($viewerId)
                <form method="post" action="{{ href('O-12', ['penName' => $c['penName']]) }}/gizle">@csrf<input type="hidden" name="on" value="1"><input type="hidden" name="back" value="{{ $here }}#yorumlar"><x-text-link submit>{{ t('comments.hide') }}</x-text-link></form>
              @endif
            @endif
          </div>
          @if ($c['status'] === 'pending' && $c['mine'])<p class="e-small">{{ t('comments.pendingNote') }}</p>@endif
          @if ($c['status'] === 'rejected' && $c['reason'])<p class="e-small">{{ t('comments.reason', ['reason' => $c['reason']]) }}</p>@endif
          @if ($c['reply'])
            <div class="e-reply">
              <div class="e-label">{{ t('comments.reply') }}</div>
              <p class="e-text">{{ $c['reply']['body'] }}</p>
              <div class="e-small">{{ t('comments.meta', ['pen' => $c['reply']['penName'], 'date' => $day($c['reply']['createdAt'])]) }}</div>
            </div>
          @endif
        </li>
      @endforeach
    </ul>
  @endif
  @if ($open)
    <h3 class="e-heading">{{ t($mine ? 'comments.formEdit' : 'comments.formTitle') }}</h3>
    @if ($page['childWork'])<p class="e-small">{{ t('comments.childReminder') }}</p>@endif
    @if ($mine)<p class="e-small">{{ t('comments.editNote') }}</p>@endif
    <x-form :action="url('bolum/'.$partId.'/yorum')" :submit="t($mine ? 'comments.edit' : 'comments.send')" submitAsLink name="comment">
      <x-field name="liked" type="textarea" :label="t('comments.liked')" :value="$mine['liked'] ?? null" :help="t('comments.limit', ['max' => $page['maxChars']])" maxlength="{{ $page['maxChars'] }}" />
      <x-field name="improvable" type="textarea" :label="t('comments.improvable')" :value="$mine['improvable'] ?? null" :help="t('comments.atLeast')" maxlength="{{ $page['maxChars'] }}" />
    </x-form>
  @else
    @if (session('qlm_notice') && session('qlm_form') === 'comment')<p role="status" class="f-notice">{{ session('qlm_notice') }}</p>@endif
    <p class="e-muted">{{ $page['gate'] === 'banned' && $page['bannedUntil'] ? t('comments.gate_banned_until', ['date' => $day($page['bannedUntil'])]) : t('comments.gate_'.$page['gate']) }}</p>
    @if ($page['gate'] === 'guest')<div><x-text-link :href="href('H-10')">{{ t('comments.login') }}</x-text-link></div>@endif
  @endif
</section>
