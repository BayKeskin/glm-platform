{{-- Eksik satırı (Karar, Hocam 2026-12-20): "Eksik:" etiketi, eksiğin kendisi, nasıl giderileceği ve yetkiliyse ilgili
     ekrana giden bağlantı; değilse kimin giderebileceği. fix: App\Support\Gap::fix(...) çıktısı. Liste içinde <li> olarak
     kullanılır; tag="p" ile paragraf olur. label=false eksik etiketini kaldırır (uyarı cümlesi zaten eksiği söylüyorsa). --}}
@props(['fix' => null, 'tag' => 'li', 'label' => true])
<{{ $tag }} {{ $attributes->class('q-gap') }}>
  <span class="q-gap-text">@if ($label)<x-status-label kind="yellow">{{ t('gap.missing') }}</x-status-label> @endif{{ $slot }}</span>
  @if ($fix)<x-gap-fix :fix="$fix"/>@endif
</{{ $tag }}>
