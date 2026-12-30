{{-- Kutu ya da seçenek grubu; başlığı fieldset açıklamasıdır. --}}
@aware(['window' => null])
@props(['name', 'legend'])
@php($err = old('_window') === $window ? ((session('qlm_fields') ?? [])[$name] ?? null) : null)
<fieldset {{ $attributes->class('f-group') }}>
  <legend class="f-label">{{ $legend }}</legend>
  {{ $slot }}
  @if ($err)<p class="f-error">{{ $err }}</p>@endif
</fieldset>
