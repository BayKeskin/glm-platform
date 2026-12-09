{{-- Geri alınması zor ama tehlikeli olmayan eylem (Confirm.tsx): önce bağlantı, açılınca sonucu yazan cümle ve onay. --}}
@props(['action', 'label', 'consequence', 'confirm', 'cancel' => null])
<details class="q-confirm">
  <summary class="q-text-link">{{ $label }}</summary>
  <form method="POST" action="{{ $action }}" class="ad-stack">
    @csrf
    {{ $slot }}
    <p class="s-text">{{ $consequence }}</p>
    <div class="ad-row">
      <x-text-link submit>{{ $confirm }}</x-text-link>
      <button type="button" class="q-text-link" data-close-details>{{ $cancel ?? t('admin.cancel') }}</button>
    </div>
  </form>
</details>
