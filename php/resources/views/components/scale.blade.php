{{-- 1-5 ölçeği (Field.tsx Scale). Seçili değer old() ya da $value'dan. --}}
@props(['name', 'legend', 'low', 'high', 'value' => null])
@php($err = (session('qlm_fields') ?? [])[$name] ?? null)
@php($current = (string) old($name, $value))
<fieldset class="f-scale" @if($err) aria-invalid="true" @endif>
  <legend class="f-label">{{ $legend }}</legend>
  <div class="f-scale-row">
    <span class="f-help">{{ $low }}</span>
    @foreach ([1, 2, 3, 4, 5] as $n)
      <label class="f-scale-option"><input type="radio" name="{{ $name }}" value="{{ $n }}" @checked($current === (string) $n) required><span>{{ $n }}</span></label>
    @endforeach
    <span class="f-help">{{ $high }}</span>
  </div>
  @if ($err)<p class="f-error">{{ $err }}</p>@endif
</fieldset>
