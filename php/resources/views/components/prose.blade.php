{{-- Okuma metni: yapılandırılmış belge (doc JSON) kitap dizgisiyle. App\View\Prose dizer. --}}
@props(['doc', 'dropCap' => true, 'dir' => 'ltr'])
{!! \App\View\Prose::render($doc, $dropCap, $dir) !!}
