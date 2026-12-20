{{-- Form (Form.tsx): üstte iki cümlelik hata ya da bildirim, altta asıl eylem ve ikincil bağlantılar.
     submit boşsa form yalnızca ikincil eylem taşır; submitAsLink ekranda başka asıl eylem varken kullanılır. --}}
@props(['action', 'submit' => null, 'submitAsLink' => false, 'method' => 'post', 'name' => null])
<form method="{{ $method }}" action="{{ $action }}" class="f-form" novalidate {{ $attributes }}>
  @csrf
  @if ($name)<input type="hidden" name="_form" value="{{ $name }}">@endif
  @php($mine = ! session('qlm_form') || session('qlm_form') === $name)
  @if (session('qlm_error') && $mine)
    <p role="alert" class="f-alert">{{ session('qlm_error') }}@if (session('qlm_fix')) <x-gap-fix :fix="session('qlm_fix')"/>@endif</p>
  @endif
  @if (session('qlm_notice') && $mine)
    <p role="status" class="f-notice">{{ session('qlm_notice') }}</p>
  @endif
  {{ $slot }}
  <div class="f-actions">
    @if ($submit)
      @if ($submitAsLink)<x-text-link submit>{{ $submit }}</x-text-link>@else<x-primary-button type="submit">{{ $submit }}</x-primary-button>@endif
    @endif
    {{ $secondary ?? '' }}
  </div>
</form>
