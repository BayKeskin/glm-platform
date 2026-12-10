{{-- Kutu ya da seçenek grubu; başlığı fieldset açıklamasıdır. --}}
@props(['name', 'legend'])
@php($err = (session('qlm_fields') ?? [])[$name] ?? null)
<fieldset {{ $attributes->class('f-group') }}>
  <legend class="f-label">{{ $legend }}</legend>
  {{ $slot }}
  @if ($err)<p class="f-error">{{ $err }}</p>@endif
</fieldset>
