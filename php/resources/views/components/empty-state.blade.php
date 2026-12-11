{{-- Boş durum: yayında eser yokken ana sayfa (O-01) ve köşe sayfası (O-03). Ortada bekleme simgesi (100 px), altında
     davet metni, varsa yazım dönemi notu ve "İlk yazan sen ol" bağlantısı. Simge Hocam'ın isteğiyle (docs/kararlar.md). --}}
@props(['note' => null, 'href', 'cta'])
<section {{ $attributes->class('q-empty') }}>
  <svg class="q-empty-icon" viewBox="0 0 100 100" aria-hidden="true" focusable="false">
    <path d="M28 12h44M28 88h44" />
    <path d="M32 12c0 22 18 28 18 38S32 66 32 88M68 12c0 22-18 28-18 38s18 16 18 38" />
    <path class="q-empty-sand" d="M41 30h18c-2 6-6 10-9 12-3-2-7-6-9-12zM38 84c2-8 7-12 12-14 5 2 10 6 12 14z" />
    <path d="M50 46v18" class="q-empty-stream" />
  </svg>
  <p class="q-empty-text">{{ $slot }}</p>
  @if ($note)<p class="q-empty-note">{{ $note }}</p>@endif
  {{-- Eser başlatma sihirbazına gider (S-02); giriş yoksa giriş ekranına yönlenir. --}}
  <x-text-link :href="$href">{{ $cta }}</x-text-link>
</section>
