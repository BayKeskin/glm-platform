{{-- Giderme yolu: bir cümle nasıl + bağlantı (yetkiliyse) ya da kimin yapabileceği. Eksik satırında ve form hatalarında. --}}
@props(['fix'])
<span class="q-gap-fix">
  <span class="q-gap-how">{{ $fix['how'] }}</span>
  @if ($fix['href'])<x-text-link :href="$fix['href']" class="q-gap-action">{{ $fix['action'] }}</x-text-link>
  @elseif ($fix['who'])<span class="q-gap-who">{{ $fix['who'] }}</span>@endif
</span>
