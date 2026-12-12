// Yayın paneli (ReviewReader.tsx, DecisionForm.tsx karşılığı). Betik yoksa ekranlar formlarla çalışır; bu betik:
// - Y-02: metnin sonu görülünce "okundu" bildirir ve "Karar ver"i açar (pasaj notları notes.js'te);
// - Y-03: seçilen karara ait olmayan alanları gizler, hazır kalıbı not alanına yazar.
(() => {
  const token = document.querySelector('meta[name="csrf-token"]')?.content ?? '';

  // ---------------------------------------------------------------- Y-02 okundu
  const endForm = document.querySelector('[data-read-end-form]');
  const sentinel = document.querySelector('[data-read-end]');
  const decide = document.querySelector('[data-decide]');
  if (endForm && sentinel && 'IntersectionObserver' in window) {
    let sent = false;
    const io = new IntersectionObserver((entries) => {
      if (sent || !entries.some((x) => x.isIntersecting)) return;
      sent = true;
      fetch(endForm.action, {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': token, Accept: 'application/json' },
        credentials: 'same-origin',
      }).then((r) => {
        if (!r.ok) { sent = false; return; }
        io.disconnect();
        endForm.hidden = true;
        if (decide) decide.hidden = false;
      }).catch(() => { sent = false; });
    });
    io.observe(sentinel);
  }

  // ---------------------------------------------------------------- Y-03 karar formu
  const dform = document.querySelector('[data-decision-form]');
  if (dform) {
    const groups = Array.from(dform.querySelectorAll('[data-for]'));
    const sync = () => {
      const o = dform.querySelector('input[name="outcome"]:checked')?.value ?? '';
      for (const g of groups) g.hidden = !g.dataset.for.split(' ').includes(o);
    };
    dform.addEventListener('change', (e) => { if (e.target.name === 'outcome') sync(); });
    sync();
    const note = dform.querySelector('[data-note]');
    dform.addEventListener('click', (e) => {
      const b = e.target instanceof Element ? e.target.closest('[data-template]') : null;
      if (!b || !note) return;
      e.preventDefault();
      note.value = b.dataset.template;
      note.focus();
    });
  }
})();
