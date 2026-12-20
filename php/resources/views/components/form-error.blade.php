{{-- Formun üstündeki hata: ne oldu + ne yapılabilir (ApiError). name verilirse yalnızca o adla (_form) gönderilen
     formların hatası ve bildirimi gösterilir; aynı sayfadaki <x-form name="..."> kendi hatasını kendisi gösterir. --}}
@props(['name' => null])
@if (! $name || session('qlm_form') === $name)
@if (session('qlm_error'))
<p class="q-error q-notice" role="alert">{{ session('qlm_error') }}@if (session('qlm_fix')) <x-gap-fix :fix="session('qlm_fix')"/>@endif</p>
@endif
@if (session('qlm_notice'))
<p class="q-notice" role="status">{{ session('qlm_notice') }}</p>
@endif
@endif
