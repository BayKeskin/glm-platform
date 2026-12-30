{{-- Yönetim penceresi (Hocam, 2026-12-30): görüntüleme sayfada, düzenleme ve onay pencerede. Çağrıldığı yerde yalnızca açan
     düğme durur; pencerenin kendisi sayfanın sonuna eklenir (layouts/app: windows). Gönderim hatalı dönünce aynı pencere
     yazılanlarla yeniden açılır: içindeki x-form gizli _window alanı taşır, alanlar yalnızca kendi penceresinin hatasını gösterir.
     window: sayfada tek kimlik (döngüde kaydın kimliğiyle). kind: sec, pri, dan. trigger=false: düğme yok (open ile açılır). --}}
@props(['window', 'title', 'label' => null, 'sub' => null, 'kind' => 'sec', 'open' => false, 'wide' => false, 'small' => false, 'close' => null])
@php($opened = $open || (session('qlm_error') && old('_window') === $window))
@if ($label)<a href="#{{ $window }}" role="button" aria-haspopup="dialog" data-window="{{ $window }}" @class(['q-outline' => $kind !== 'pri', 'q-primary' => $kind === 'pri', 'is-danger' => $kind === 'dan', 'is-small' => $small])>{{ $label }}</a>@endif
@push('windows')
<dialog id="{{ $window }}" @class(['yn-window', 'is-wide' => $wide]) aria-labelledby="{{ $window }}-t" @if ($opened) data-open @endif>
  <div class="yn-window-head">
    <div>
      <h2 class="yn-window-title" id="{{ $window }}-t">{{ $title }}</h2>
      @if ($sub)<p class="yn-window-sub">{{ $sub }}</p>@endif
    </div>
    <a href="{{ $close ?? '#' }}" role="button" class="yn-window-x" @unless ($close) data-close-window @endunless aria-label="{{ t('ui.close') }}"></a>
  </div>
  {{ $slot }}
</dialog>
@endpush
