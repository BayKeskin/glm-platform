{{-- Etiketli alan (Field.tsx). Alan altı uyarı ya da yardım metni aria-describedby ile bağlanır. Şifre hiç yeniden doldurulmaz.
     type=text|email|password|number|time|tel|date|textarea|select; select için options = [değer => etiket]. --}}
@aware(['window' => null])
@props(['name', 'label', 'type' => 'text', 'value' => null, 'hint' => null, 'help' => null, 'required' => false, 'options' => [], 'autocomplete' => null, 'id' => null])
@php
  $help ??= $hint;
  // Sayı alanı: tarayıcı harfi sessizce yutar; kullanıcı neden yazamadığını bilsin diye sınırlar yardım metninde söylenir.
  if ($type === 'number') {
      $min = $attributes->get('min');
      $max = $attributes->get('max');
      if ($help === null && $min !== null && $max !== null && ! $attributes->get('disabled')) {
          $help = t('ui.numberRange', ['min' => $min, 'max' => $max]);
      }
      if (! $attributes->has('inputmode')) {
          $attributes = $attributes->merge(['inputmode' => in_array($attributes->get('step'), [null, '1'], true) ? 'numeric' : 'decimal']);
      }
  }
  $key = str_replace(['[]', '[', ']'], ['', '.', ''], $name);
  // Pencere içinde yalnızca o pencereden dönen hata ve eski değer kullanılır; aynı adlı alanlar birbirine karışmaz.
  $mine = old('_window') === $window;
  $err = $mine ? ((session('qlm_fields') ?? [])[$key] ?? null) : null;
  // Aynı ekranda aynı adlı iki alan varsa (ör. sezon düzenleme ve yeni sezon) etiket doğru alana bağlansın diye id verilir.
  $id ??= 'f-'.($window ? $window.'-' : '').preg_replace('/[^a-z0-9]+/i', '-', $name);
  $note = $err ? $id.'-e' : ($help ? $id.'-h' : null);
  $current = $type === 'password' ? '' : ($mine ? old($key, $value) : $value);
@endphp
<div class="f-field">
  <label for="{{ $id }}" class="f-label">{{ $label }}</label>
  @if ($type === 'textarea')
    <textarea id="{{ $id }}" name="{{ $name }}" class="f-area" @if($required) required @endif @if($err) aria-invalid="true" @endif @if($note) aria-describedby="{{ $note }}" @endif {{ $attributes }}>{{ $current }}</textarea>
  @elseif ($type === 'select')
    <select id="{{ $id }}" name="{{ $name }}" class="f-input" @if($required) required @endif @if($err) aria-invalid="true" @endif @if($note) aria-describedby="{{ $note }}" @endif {{ $attributes }}>
      @foreach ($options as $v => $l)
        <option value="{{ $v }}" @selected((string) $current === (string) $v)>{{ $l }}</option>
      @endforeach
    </select>
  @else
    <input id="{{ $id }}" type="{{ $type }}" name="{{ $name }}" class="f-input" value="{{ $current }}" @if($required) required @endif @if($autocomplete) autocomplete="{{ $autocomplete }}" @endif @if($err) aria-invalid="true" @endif @if($note) aria-describedby="{{ $note }}" @endif {{ $attributes }}>
  @endif
  @if ($err)<p id="{{ $id }}-e" class="f-error">{{ $err }}</p>@elseif ($help)<p id="{{ $id }}-h" class="f-help">{{ $help }}</p>@endif
</div>
