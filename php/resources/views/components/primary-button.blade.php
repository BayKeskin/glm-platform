{{-- Ekranın TEK asıl eylemi. Vurgu rengi taşıyan tek öge budur; etiketi bir fiildir. --}}
@props(['href' => null, 'type' => 'submit', 'name' => null, 'value' => null])
@if ($href)
<a href="{{ $href }}" {{ $attributes->class('q-primary') }}>{{ $slot }}</a>
@else
<button type="{{ $type }}" @if($name) name="{{ $name }}" value="{{ $value }}" @endif {{ $attributes->class('q-primary') }}>{{ $slot }}</button>
@endif
