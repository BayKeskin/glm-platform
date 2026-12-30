{{-- O-01 "Seni bekleyenler" satırı. $w: WaitingService satırı. Sayı cümlenin içindedir; aciliyet renk ve sözcükle söylenir. --}}
<li>
  <a class="home-waiting-link" href="{{ $w['href'] }}">
    <span class="home-waiting-text">
      <span>{{ t('home.waiting.'.$w['kind'], ['n' => $w['count'], ...$w['params']]) }}</span>
      @if ($w['urgent'] || $w['role'])
        <span class="home-waiting-meta">
          @if ($w['urgent'])<x-status-label kind="red">{{ t('home.waiting.urgent') }}</x-status-label>@endif
          @if ($w['role'])<span class="home-small">{{ $w['role'] === 'guardian' ? t('home.waiting.role_guardian') : t('api.roles.'.$w['role']) }}</span>@endif
        </span>
      @endif
    </span>
    <span class="q-outline is-small">{{ t('home.waiting.do_'.$w['action']) }}</span>
  </a>
</li>
