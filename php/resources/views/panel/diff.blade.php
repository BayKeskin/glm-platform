{{-- Fark görünümü (Diff.tsx): silinenler üstü çizili, eklenenler altı çizili (renge dayanmaz). --}}
<p class="rv-diff-box">@foreach ($ops as $o)@if ($o['t'] === 'same')<span>{{ $o['text'] }}</span>@elseif ($o['t'] === 'del')<del class="rv-del">{{ $o['text'] }}</del>@else<ins class="rv-add">{{ $o['text'] }}</ins>@endif @endforeach</p>
