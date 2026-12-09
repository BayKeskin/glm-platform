// O-06 okuma çerçevesi (ReadingShell.tsx): yazı ayarları bu cihazda saklanır, ince ilerleme çizgisi kaydırmayla dolar.
(() => {
  const shell = document.querySelector('.rd-shell');
  if (!shell) return;
  const KEY = 'qlm_reading';
  const DEFAULTS = { font: 'serif', size: 'm', line: 'm', theme: 'light' };
  let prefs = { ...DEFAULTS };
  try { prefs = { ...DEFAULTS, ...(JSON.parse(localStorage.getItem(KEY) ?? 'null') ?? {}) }; } catch { /* bozuk kayıt yok sayılır */ }

  const apply = () => {
    for (const k of ['font', 'size', 'line']) shell.dataset[k] = prefs[k];
    if (prefs.theme === 'light') delete shell.dataset.theme; else shell.dataset.theme = prefs.theme;
    for (const b of shell.querySelectorAll('[data-pref]')) {
      const on = prefs[b.dataset.pref] === b.dataset.value;
      b.setAttribute('aria-pressed', on ? 'true' : 'false');
      b.classList.toggle('rd-choice-on', on);
      b.classList.toggle('rd-choice', !on);
    }
  };
  apply();

  const button = shell.querySelector('.rd-settings-button');
  const panel = document.getElementById('reading-settings');
  if (button && panel) {
    button.hidden = false;
    button.addEventListener('click', () => {
      const open = panel.hidden;
      panel.hidden = !open;
      button.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
  }
  shell.addEventListener('click', (e) => {
    const b = e.target instanceof Element ? e.target.closest('[data-pref]') : null;
    if (!b) return;
    prefs[b.dataset.pref] = b.dataset.value;
    localStorage.setItem(KEY, JSON.stringify(prefs));
    apply();
  });

  const bar = shell.querySelector('.rd-progress');
  const body = shell.querySelector('.rd-content');
  const onScroll = () => {
    if (!bar || !body) return;
    const r = body.getBoundingClientRect();
    const total = r.height - window.innerHeight;
    bar.value = total <= 0 ? 100 : Math.min(100, Math.max(0, Math.round((-r.top / total) * 100)));
  };
  onScroll();
  window.addEventListener('scroll', onScroll, { passive: true });
  window.addEventListener('resize', onScroll);

  // D2 okuma sinyalleri (ProgressReporter.tsx): yalnızca sekme görünürken ve son bir dakikada kaydırma, dokunma ya da
  // tuş hareketi varken süre sayılır. Kararı sunucu verir; doğrulama gelince sayfa yenilenir, oy ve yorum açılır.
  const url = shell.dataset.progress;
  const text = document.getElementById('okuma-metni');
  if (url && text && shell.dataset.verified !== '1') {
    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
    const st = { seconds: 0, sent: 0, scroll: 0, lastMove: Date.now(), done: false };
    const measure = () => {
      const r = text.getBoundingClientRect();
      const seen = ((window.innerHeight - r.top) / Math.max(r.height, 1)) * 100;
      st.scroll = Math.max(st.scroll, Math.min(100, Math.max(0, Math.round(seen))));
    };
    const move = () => { st.lastMove = Date.now(); measure(); };
    const tick = setInterval(() => {
      if (document.visibilityState === 'visible' && Date.now() - st.lastMove < 60000) st.seconds++;
    }, 1000);
    const send = setInterval(async () => {
      if (st.done) return;
      const delta = st.seconds - st.sent;
      if (delta <= 0) return;
      st.sent += delta;
      try {
        const res = await fetch(url, {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token },
          body: JSON.stringify({ scrollPct: st.scroll, activeSeconds: delta }),
        });
        const r = res.ok ? await res.json() : null;
        if (!r || !r.counted) { st.done = true; return; } // oturum yok ya da yazar: yeniden denenmez
        if (r.verified) {
          st.done = true;
          clearInterval(tick);
          clearInterval(send);
          window.location.reload();
        }
      } catch { /* ağ hatası: sonraki turda yeniden */ }
    }, 15000);
    measure();
    window.addEventListener('scroll', move, { passive: true });
    window.addEventListener('pointerdown', move);
    window.addEventListener('keydown', move);
  }
})();
