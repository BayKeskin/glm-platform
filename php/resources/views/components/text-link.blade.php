{{-- İkincil eylem: altı çizili metin. href yoksa formu gönderen düğmedir (submit). --}}
@props(['href' => null, 'submit' => false, 'name' => null, 'value' => null])
@if ($href)
<a href="{{ $href }}" {{ $attributes->class('q-text-link') }}>{{ $slot }}</a>
@else
<button type="{{ $submit ? 'submit' : 'button' }}" @if($name) name="{{ $name }}" value="{{ $value }}" @endif {{ $attributes->class('q-text-link') }}>{{ $slot }}</button>
@endif
