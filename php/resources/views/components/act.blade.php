{{-- Tek dokunuşluk işlem: gizli alanlar ve ne yapacağını söyleyen çerçeveli düğme. Altı çizili yazı yalnızca başka sayfaya gider. --}}
@props(['action', 'fields' => [], 'kind' => 'sec', 'small' => false])
<form method="POST" action="{{ $action }}" class="yn-inline">
  @csrf
  @foreach ($fields as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
  <button type="submit" @class(['q-outline' => $kind !== 'pri', 'q-primary' => $kind === 'pri', 'is-danger' => $kind === 'dan', 'is-small' => $small])>{{ $slot }}</button>
</form>
