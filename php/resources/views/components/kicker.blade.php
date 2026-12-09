@props(['strong' => false, 'as' => 'div'])
<{{ $as }} {{ $attributes->class([$strong ? 'q-kicker-strong' : 'q-kicker']) }}>{{ $slot }}</{{ $as }}>
