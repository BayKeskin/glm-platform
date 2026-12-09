{{-- Tek eylemli form (PostLink.tsx): gizli alanlar ve ikincil bağlantı biçiminde gönder düğmesi. --}}
@props(['action', 'fields' => []])
<form method="POST" action="{{ $action }}" class="ad-inline">
  @csrf
  @foreach ($fields as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
  <x-text-link submit>{{ $slot }}</x-text-link>
</form>
