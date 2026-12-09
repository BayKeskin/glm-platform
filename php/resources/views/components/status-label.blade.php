{{-- Durum etiketi: renk her zaman sözcükle birlikte. kind: secondary, green, yellow, red, accent --}}
@props(['kind' => 'secondary'])
<span class="q-status" data-kind="{{ $kind }}" {{ $attributes }}>{{ $slot }}</span>
