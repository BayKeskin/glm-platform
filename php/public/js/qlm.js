// Tefrika: küçük yardımcılar. Derleme aracı yok; yalnızca gerektiği yerde, satır içi betik yok (CSP).
(() => {
  // Üst çubuk: bir yüzen blok açılınca diğeri kapanır; Escape ve dışarı tıklama kapatır.
  const pops = () => Array.from(document.querySelectorAll('details.hdr-pop'));
  document.addEventListener('toggle', (e) => {
    const d = e.target;
    if (!(d instanceof HTMLDetailsElement) || !d.classList.contains('hdr-pop') || !d.open) return;
    for (const o of pops()) if (o !== d) o.open = false;
  }, true);
  document.addEventListener('keydown', (e) => {
    if (e.key !== 'Escape') return;
    for (const d of pops()) if (d.open) { d.open = false; d.querySelector('summary')?.focus(); }
  });
  document.addEventListener('click', (e) => {
    for (const d of pops()) if (d.open && !d.contains(e.target)) d.open = false;
  });
  // Tehlikeli eylem (x-confirm-action): "Vazgeç" ikinci onayı kapatır.
  document.addEventListener('click', (e) => {
    const b = e.target instanceof Element ? e.target.closest('[data-close-details]') : null;
    if (!b) return;
    e.preventDefault();
    const d = b.closest('details');
    if (d) { d.open = false; d.querySelector('summary')?.focus(); }
  });
  // Öneri düğmesi (x-suggestions): seçilen değer alana yazılır.
  document.addEventListener('click', (e) => {
    const b = e.target instanceof Element ? e.target.closest('[data-fill]') : null;
    if (!b) return;
    const input = document.querySelector(`[name="${b.getAttribute('data-fill')}"]`);
    if (input) { input.value = b.getAttribute('data-value') ?? ''; input.focus(); }
  });
  // Paylaş (ShareButton.tsx): destekleyen cihazda sistem paylaşım penceresi, yoksa bağlantı panoya kopyalanır.
  document.addEventListener('click', async (e) => {
    const b = e.target instanceof Element ? e.target.closest('[data-share]') : null;
    if (!b) return;
    const url = b.getAttribute('data-share');
    try {
      if (navigator.share) { await navigator.share({ title: b.getAttribute('data-share-title') ?? '', url }); return; }
      await navigator.clipboard.writeText(url);
      let out = b.nextElementSibling;
      if (!(out instanceof HTMLOutputElement)) { out = document.createElement('output'); b.after(out); }
      out.textContent = b.getAttribute('data-copied') ?? '';
    } catch { /* paylaşım penceresi kapatıldı */ }
  });
  // Yönetim penceresi (x-window): düğme açar, "Vazgeç" ve çarpı kapatır. Hatalı dönen form kendi penceresini yeniden açar.
  // Yazılan kaybolmasın diye dışarı tıklama pencereyi kapatmaz; Escape kapatır, odak açan düğmeye döner.
  const openWindow = (id) => {
    const w = id ? document.getElementById(id) : null;
    if (!(w instanceof HTMLDialogElement) || w.open) return false;
    for (const o of document.querySelectorAll('dialog.yn-window[open]')) o.close();
    w.showModal();
    const first = w.querySelector('[aria-invalid="true"]')
      ?? w.querySelector('.f-form :is(input:not([type="hidden"]), select, textarea):not(:disabled)');
    first?.focus();
    return true;
  };
  document.addEventListener('click', (e) => {
    const t = e.target instanceof Element ? e.target : null;
    const open = t?.closest('[data-window]');
    if (open) { if (openWindow(open.getAttribute('data-window'))) e.preventDefault(); return; }
    const close = t?.closest('[data-close-window]');
    if (close) { e.preventDefault(); close.closest('dialog')?.close(); }
  });
  document.addEventListener('keydown', (e) => {
    const b = e.key === ' ' && e.target instanceof Element ? e.target.closest('a[role="button"]') : null;
    if (b) { e.preventDefault(); b.click(); }
  });
  openWindow(document.querySelector('dialog[data-open]')?.id) || openWindow(decodeURIComponent(location.hash.slice(1)));
  // Alan değişince görünen bilgi (ör. e-posta değişince eski adrese giden ileti): data-when-changed="alan adı".
  for (const note of document.querySelectorAll('[data-when-changed]')) {
    const input = note.closest('form')?.elements.namedItem(note.getAttribute('data-when-changed'));
    if (!(input instanceof HTMLInputElement)) continue;
    const sync = () => { note.hidden = input.value.trim() === (input.dataset.original ?? input.defaultValue).trim(); };
    input.addEventListener('input', sync);
    sync();
  }
})();
