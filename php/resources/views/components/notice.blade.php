{{-- Bildirim kutusu (tuval: info/warn/ok). kind: info (sarı, i), warn (kırmızı, !: uyarı ve hata), ok (yeşil, ✓).
     Renkli zemin, ince kenar, kutunun içinde simge; tür ekran okuyucuya sözcükle söylenir. Uyarı role=alert. --}}
@props(['kind' => 'info', 'title' => null])
<div {{ $attributes->class('q-note')->merge(['data-kind' => $kind, 'role' => $kind === 'warn' ? 'alert' : 'status']) }}>
  <div class="q-note-body"><span class="sr-only">{{ t('ui.notice_'.$kind) }}: </span>@if ($title)<strong class="q-note-title">{{ $title }}</strong>@endif{{ $slot }}</div>
</div>
