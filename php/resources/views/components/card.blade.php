{{-- Yönetim bölüm kartı: solda başlık (ve durum), sağda bölümün düğmesi, altta yalnızca okunan içerik. --}}
@props(['title' => null, 'level' => 2])
<section {{ $attributes->class('yn-card') }}>
  @if ($title || isset($actions) || isset($status))
    <div class="yn-card-head">
      <h{{ $level }} class="yn-card-title">{{ $title }}@isset($status) {{ $status }}@endisset</h{{ $level }}>
      @isset($actions)<div class="yn-acts">{{ $actions }}</div>@endisset
    </div>
  @endif
  {{ $slot }}
</section>
