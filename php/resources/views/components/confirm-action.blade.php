{{--
  Tehlikeli eylem (DangerLink + ikinci onay): önce kırmızı bağlantı, açılınca sonucu yazan cümle ve onay.
  <x-confirm-action :action="$url" :label="t('...')" :consequence="t('...')" :confirm="t('...')"> gizli alanlar </x-confirm-action>
--}}
@props(['action', 'label', 'consequence', 'confirm', 'cancel' => null, 'method' => 'POST'])
<details class="q-confirm">
  <summary class="q-danger">{{ $label }}</summary>
  <form method="POST" action="{{ $action }}" class="q-confirm-body">
    @csrf
    @if (strtoupper($method) !== 'POST') @method($method) @endif
    {{ $slot }}
    <p class="q-hint">{{ $consequence }}</p>
    <div class="q-actions">
      <button type="submit" class="q-danger">{{ $confirm }}</button>
      <button type="button" class="q-text-link" data-close-details>{{ $cancel ?? t('ui.close') }}</button>
    </div>
  </form>
</details>
