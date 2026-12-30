{{-- Onay penceresi: sonucu olan ama sayfada formu olmayan işlem. Düğme ne yapacağını söyler, pencere sonucunu yazar.
     kind: dan (kırmızı kutu ve kırmızı düğme) ya da sec. Slot: gizli alanlar ve varsa gerekçe. --}}
@props(['window', 'action', 'label', 'consequence', 'confirm', 'title' => null, 'sub' => null, 'kind' => 'dan', 'small' => false])
<x-window :window="$window" :title="$title ?? $label" :sub="$sub" :label="$label" :kind="$kind" :small="$small">
  <x-form :action="$action" :submit="$confirm" :danger="$kind === 'dan'">
    <x-notice :kind="$kind === 'dan' ? 'warn' : 'info'" :title="t('admin.whatHappens')">{{ $consequence }}</x-notice>
    {{ $slot }}
  </x-form>
</x-window>
