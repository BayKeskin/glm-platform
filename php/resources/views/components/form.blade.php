{{-- Form (Form.tsx): üstte iki cümlelik hata ya da bildirim, altta asıl eylem ve ikincil bağlantılar.
     submit boşsa form yalnızca ikincil eylem taşır; submitAsLink ekranda başka asıl eylem varken kullanılır.
     x-window içinde: _window alanı eklenir, altta sağa yaslı "Vazgeç" ve asıl düğme (danger: kırmızı), solda aside olur. --}}
@aware(['window' => null])
@props(['action', 'submit' => null, 'submitAsLink' => false, 'method' => 'post', 'name' => null, 'danger' => false])
<form method="{{ $method }}" action="{{ $action }}" class="f-form" novalidate {{ $attributes }}>
  @csrf
  @if ($name)<input type="hidden" name="_form" value="{{ $name }}">@endif
  @if ($window)<input type="hidden" name="_window" value="{{ $window }}">@endif
  @php($mine = $window ? old('_window') === $window : (! old('_window') && (! session('qlm_form') || session('qlm_form') === $name)))
  @if (session('qlm_error') && $mine)
    <p role="alert" class="f-alert">{{ session('qlm_error') }}@if (session('qlm_fix')) <x-gap-fix :fix="session('qlm_fix')"/>@endif</p>
  @endif
  @if (session('qlm_notice') && $mine)
    <p role="status" class="f-notice">{{ session('qlm_notice') }}</p>
  @endif
  {{ $slot }}
  @if ($window)
  <div class="yn-window-foot">
    @isset($aside)<div class="yn-window-aside">{{ $aside }}</div>@endisset
    {{ $secondary ?? '' }}
    @empty($secondary)<a href="#" role="button" class="q-outline" data-close-window>{{ t('admin.cancel') }}</a>@endempty
    @if ($submit)<button type="submit" class="{{ $danger ? 'q-danger-fill' : 'q-primary' }}">{{ $submit }}</button>@endif
  </div>
  @else
  <div class="f-actions">
    @if ($submit)
      @if ($submitAsLink)<x-text-link submit>{{ $submit }}</x-text-link>@else<x-primary-button type="submit">{{ $submit }}</x-primary-button>@endif
    @endif
    {{ $secondary ?? '' }}
  </div>
  @endif
</form>
