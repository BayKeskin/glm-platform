{{-- Stüdyo gezinme satırı (Crumbs.tsx): ikincil bağlantılar. $items = [[etiket, yol], ...] --}}
<nav class="s-crumbs" aria-label="{{ t('ui.groupNav') }}">
  @foreach ($items as [$label, $to])
    <x-text-link :href="$to">{{ $label }}</x-text-link>
  @endforeach
</nav>
