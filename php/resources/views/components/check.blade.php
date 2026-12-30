{{-- Tek kutu ya da seçenek (Check). Gönderimden dönüşte eski değer önceliklidir. --}}
@aware(['window' => null])
@props(['name', 'label', 'value' => 'on', 'checked' => false, 'type' => 'checkbox', 'disabled' => false, 'hideLabel' => false])
@php
  $key = str_replace(['[]', '[', ']'], ['', '.', ''], $name);
  $id = 'c-'.($window ? $window.'-' : '').preg_replace('/[^a-z0-9]+/i', '-', $name.'-'.$value);
  $back = session()->hasOldInput() && old('_window') === $window;
  $old = $back ? old($key) : null;
  $on = $back ? (is_array($old) ? in_array((string) $value, $old, true) : (string) $old === (string) $value) : $checked;
@endphp
<label for="{{ $id }}" class="f-check">
  <input id="{{ $id }}" type="{{ $type }}" name="{{ $name }}" value="{{ $value }}" @checked($on) @disabled($disabled) {{ $attributes }}>
  <span @class(['sr-only' => $hideLabel])>{{ $label }}</span>
</label>
