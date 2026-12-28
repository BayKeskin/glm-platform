{{-- Elden şifre bağlantısı (K-21, K-22): $help kaybolursa yenisinin nereden üretileceğini söyler. --}}
@if ($h = session('qlm_handover'))
  {{-- Elden şifre bağlantısı yalnızca bu yanıtta bir kez görünür; günlüğe ve e-postaya yazılmaz. --}}
  <x-notice kind="ok" :title="t('admin.invites.handoverTitle', ['pen' => $h['penName']])">
    <p class="s-text">{{ t('admin.invites.handoverBody', ['until' => \App\Support\Fmt::dateTime(\App\Support\Clock::parse($h['expiresAt']), 'd MMMM y HH:mm')]) }}</p>
    <div class="f-field">
      <label for="f-handover" class="f-label">{{ t('admin.invites.handoverLink') }}</label>
      <input id="f-handover" type="text" class="f-input" value="{{ $h['link'] }}" readonly aria-describedby="f-handover-h">
      <p id="f-handover-h" class="f-help">{{ $help }}</p>
    </div>
  </x-notice>
@endif
