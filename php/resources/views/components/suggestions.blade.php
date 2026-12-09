{{-- Hatanın döndürdüğü öneriler (ör. rumuz). Seçilince alana yazılır (qlm.js: data-fill). --}}
@props(['label', 'for'])
@php($list = (session('qlm_extra') ?? [])['suggestions'] ?? [])
@if ($list)
<div class="f-suggest">
  <span class="f-help">{{ $label }}</span>
  @foreach ($list as $s)
    <button type="button" class="q-text-link" data-fill="{{ $for }}" data-value="{{ $s }}">{{ $s }}</button>
  @endforeach
</div>
@endif
