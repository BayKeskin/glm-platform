{{-- Yönetim ekranının başı: nerede olduğu, başlık ve durum, tek satır bilgi (slot), sağda ekranın asıl düğmesi (action).
     İşlemin sonucu burada yeşil kutuda, pencereye ait olmayan hata kırmızı kutuda görünür. trail: [[ad, yol], …]. --}}
@props(['title', 'saved' => null, 'trail' => []])
<div class="yn-head">
  <nav class="yn-trail" aria-label="{{ t('ui.groupNav') }}">
    @foreach ([[t('admin.home.title'), href('K-01')], ...$trail] as [$label, $to])<a href="{{ $to }}">{{ $label }}</a>@endforeach<span aria-current="page">{{ $title }}</span>
  </nav>
  <div class="yn-head-row">
    <h1 class="yn-title">{{ $title }}@isset($status) {{ $status }}@endisset</h1>
    @isset($action)<div class="yn-acts">{{ $action }}</div>@endisset
  </div>
  @if (trim($slot) !== '')<div class="yn-meta">{{ $slot }}</div>@endif
</div>
@if (! empty($saved))<x-notice kind="ok">{{ t('admin.saved') }}</x-notice>@endif
@if (session('qlm_error') && ! old('_window') && in_array(session('qlm_form'), [null, 'page'], true))
  <x-notice kind="warn">{{ session('qlm_error') }}@if (session('qlm_fix')) <x-gap-fix :fix="session('qlm_fix')"/>@endif</x-notice>
@endif
@if (session('qlm_notice') && in_array(session('qlm_form'), [null, 'page'], true))<x-notice kind="ok">{{ session('qlm_notice') }}</x-notice>@endif
