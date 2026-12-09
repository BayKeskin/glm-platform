// Yayın paneli (ReviewReader.tsx, DecisionForm.tsx karşılığı). Betik yoksa ekranlar formlarla çalışır; bu betik:
// - Y-02: metnin sonu görülünce "okundu" bildirir ve "Karar ver"i açar; seçilen pasajı konuma çevirip formu doldurur;
// - Y-03: seçilen karara ait olmayan alanları gizler, hazır kalıbı not alanına yazar.
// Konumlar karakter (kod noktası) cinsindendir: sunucudaki mb_substr ile aynı.
(() => {
  const token = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
  const cp = (s) => Array.from(s).length;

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

  // ---------------------------------------------------------------- Y-02 pasaj seçimi
  const text = document.querySelector('[data-review-text]');
  const pform = document.querySelector('[data-passage-form]');
  if (text && pform) {
    const startIn = pform.querySelector('[data-start-input]');
    const endIn = pform.querySelector('[data-end-input]');
    const label = pform.querySelector('[data-selected]');
    const pos = (node, off) => {
      const el = (node.nodeType === 3 ? node.parentElement : node)?.closest('[data-start]');
      if (!el || !text.contains(el)) return null;
      // off UTF-16 birimidir; parçanın başından o noktaya kadarki metnin kod noktası sayısına çevrilir.
      const head = node.nodeType === 3 ? node.textContent.slice(0, off) : '';
      return Number(el.dataset.start) + cp(head);
    };
    const onSelect = () => {
      const sel = window.getSelection();
      if (!sel || sel.isCollapsed || !sel.rangeCount) return;
      const r = sel.getRangeAt(0);
      const a = pos(r.startContainer, r.startOffset);
      const b = pos(r.endContainer, r.endOffset);
      if (a === null || b === null || b <= a) return;
      startIn.value = String(a);
      endIn.value = String(b);
      const picked = sel.toString();
      label.textContent = (pform.dataset.selectedLabel ?? '“{text}”').replace('{text}', Array.from(picked).slice(0, 120).join(''));
      pform.hidden = false;
    };
    text.addEventListener('mouseup', onSelect);
    text.addEventListener('keyup', onSelect);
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
