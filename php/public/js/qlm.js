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
})();
