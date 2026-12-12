// Not kâğıtları (S-04, Y-02, J-03; tuval Editor.dc.html, EditorYorum.dc.html).
// [data-anno-root] içinde: metin [data-anno-text], notlar [data-anno-list], çizgiler <svg data-anno-wires>.
// - Her not ([data-anno]) metindeki yerine bağlanır: data-anno-mode="range" ise data-start/data-end (metnin kod noktası
//   konumları; Y-02'de sunucudaki body_text ile aynı), "excerpt" ise data-excerpt metinde aranır (yazar metni
//   değiştirmiş olabilir). Yer CSS vurgu arayüzüyle boyanır; metne öge eklenmez.
// - Geniş ekranda notlar yerlerinin hizasına dizilir ve yere ince bir çizgiyle bağlanır; dar ekranda alt alta durur.
// - data-anno-url varsa (editör ve hakem): metinde bir yer seçilince yeni not kâğıdı açılır; yazılanlar 0,8 sn
//   duraktan sonra kendiliğinden kaydedilir ve köşede "Kaydedildi" görünür. Boşaltılan not silinir.
(() => {
  const root = document.querySelector('[data-anno-root]');
  if (!root) return;
  const list = root.querySelector('[data-anno-list]');
  const wires = root.querySelector('[data-anno-wires]');
  const mode = root.dataset.annoMode || 'range';
  const url = root.dataset.annoUrl || '';
  const tpl = root.querySelector('template[data-anno-template]');
  const token = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
  const wide = window.matchMedia('(min-width: 1240px)');
  const canPaint = typeof CSS !== 'undefined' && 'highlights' in CSS && typeof Highlight === 'function';
  const SVG = 'http://www.w3.org/2000/svg';
  const KINDS = ['ed', 'jd', 'sp'];
  const BLOCK = /^(P|H1|H2|H3|H4|BLOCKQUOTE|DIV|LI|SECTION|ARTICLE)$/;

  const textEl = () => root.querySelector('[data-anno-text]:not([hidden])');
  const notes = () => [...list.querySelectorAll('[data-anno]')];
  let active = null;
  let idx = null;

  // ------------------------------------------------------------------ metin dizini
  // s: metnin düz hâli (UTF-16), at[u]: u birimine karşılık gelen [düğüm, konum], cpToU[k]: k. kod noktasının u'su.
  const index = () => {
    const el = textEl();
    if (!el) return null;
    let s = '';
    const at = [];
    const cpToU = [];
    const starts = new Map();
    let lastBlock = null;
    let lastNode = null;
    const walker = document.createTreeWalker(el, NodeFilter.SHOW_TEXT);
    for (let n = walker.nextNode(); n; n = walker.nextNode()) {
      if (mode === 'excerpt') {
        let b = n.parentElement;
        while (b && b !== el && !BLOCK.test(b.tagName)) b = b.parentElement;
        if (lastBlock && b !== lastBlock && lastNode) {
          at.push([lastNode, lastNode.data.length]);
          s += ' ';
        }
        lastBlock = b;
      }
      starts.set(n, s.length);
      const d = n.data;
      for (let i = 0; i < d.length; ) {
        const cp = d.codePointAt(i);
        const len = cp > 0xffff ? 2 : 1;
        cpToU.push(s.length);
        for (let k = 0; k < len; k++) at.push([n, i + k]);
        s += /\s/u.test(d[i]) && len === 1 ? ' ' : d.slice(i, i + len);
        i += len;
      }
      lastNode = n;
    }
    if (lastNode) at.push([lastNode, lastNode.data.length]);
    cpToU.push(s.length);
    return { el, s, at, cpToU, starts };
  };
  const rangeOf = (a, b) => {
    if (!idx || a < 0 || b <= a || b > idx.s.length || !idx.at[a] || !idx.at[b - 1]) return null;
    const r = document.createRange();
    const [n1, o1] = idx.at[a];
    const [n2, o2] = idx.at[b - 1];
    r.setStart(n1, o1);
    r.setEnd(n2, Math.min(o2 + 1, n2.data.length));
    return r;
  };
  const norm = (t) => t.replace(/\*/g, '').replace(/\s+/gu, ' ').trim();
  const locate = (note) => {
    if (!idx) return null;
    if (mode === 'excerpt') {
      const ex = norm(note.dataset.excerpt || '');
      if (!ex) return null;
      let u = idx.s.indexOf(ex);
      let len = ex.length;
      if (u < 0 && ex.length > 40) {
        u = idx.s.indexOf(ex.slice(0, 40));
        len = 40;
      }
      return u < 0 ? null : [u, u + len];
    }
    const a = Number(note.dataset.start);
    const b = Number(note.dataset.end);
    if (!Number.isFinite(a) || !Number.isFinite(b) || a >= idx.cpToU.length || b >= idx.cpToU.length) return null;
    return [idx.cpToU[a], idx.cpToU[b]];
  };
  // DOM konumu → kod noktası (seçimden yeni not açılırken; yalnız "range" kipinde): metnin başından o noktaya
  // kadarki aralığın metni, metin düğümlerinin art arda eklenmiş hâlidir; uzunluğu kod noktası cinsinden konumdur.
  const cpOf = (node, off) => {
    if (!idx) return null;
    const r = document.createRange();
    r.setStart(idx.el, 0);
    try {
      r.setEnd(node, off);
    } catch {
      return null;
    }
    return Array.from(r.toString()).length;
  };

  // ------------------------------------------------------------------ boyama, yerleştirme, çizgiler
  const kindOf = (n) => (KINDS.includes(n.dataset.annoKind) ? n.dataset.annoKind : 'ed');
  let frame = 0;
  const layout = () => {
    cancelAnimationFrame(frame);
    frame = requestAnimationFrame(draw);
  };
  const draw = () => {
    idx = index();
    const items = notes().map((n) => {
      const span = locate(n);
      const range = span ? rangeOf(span[0], span[1]) : null;
      n.toggleAttribute('data-unanchored', !range);
      return { n, span, range };
    });
    if (canPaint) {
      const groups = {};
      for (const k of KINDS) groups[k] = [];
      const act = {};
      for (const k of KINDS) act[k] = [];
      for (const it of items) {
        if (!it.range) continue;
        (it.n === active ? act : groups)[kindOf(it.n)].push(it.range);
      }
      for (const k of KINDS) {
        CSS.highlights.set(`qlm-${k}`, new Highlight(...groups[k]));
        CSS.highlights.set(`qlm-active-${k}`, new Highlight(...act[k]));
      }
    }
    if (wires) wires.replaceChildren();
    const pinned = wide.matches && !!idx;
    list.classList.toggle('is-pinned', pinned);
    if (!pinned) {
      list.style.minHeight = '';
      for (const it of items) it.n.style.top = '';
      return;
    }
    const lr = list.getBoundingClientRect();
    const rr = root.getBoundingClientRect();
    const edge = (idx.el.closest('[data-anno-edge]') ?? idx.el).getBoundingClientRect().right - rr.left;
    // Bağsız notlar (genel not, yeri bulunamayan) en üstte; bağlılar yerlerinin sırasıyla, çakışmadan.
    const anchored = items.filter((it) => it.range).sort((x, y) => x.span[0] - y.span[0]);
    const loose = [...list.children].filter((c) => !anchored.some((it) => it.n === c));
    let y = 0;
    for (const c of loose) {
      c.style.top = `${y}px`;
      y += c.offsetHeight + 16;
    }
    for (const it of anchored) {
      const first = it.range.getClientRects()[0] ?? it.range.getBoundingClientRect();
      const want = first.top - lr.top - 10;
      const top = Math.max(want, y);
      it.n.style.top = `${top}px`;
      y = top + it.n.offsetHeight + 16;
      if (!wires) continue;
      const x1 = first.right - rr.left;
      const y1 = first.bottom - rr.top;
      const x2 = lr.left - rr.left;
      const y2 = top + (lr.top - rr.top) + 18;
      const p = document.createElementNS(SVG, 'path');
      p.setAttribute('d', `M${x1} ${y1} H${Math.max(edge, x1)} L${x2} ${y2}`);
      p.setAttribute('class', `nt-wire-${kindOf(it.n)}${it.n === active ? ' is-active' : ''}`);
      wires.append(p);
    }
    list.style.minHeight = `${y}px`;
  };
  const activate = (n) => {
    if (active === n) return;
    active?.classList.remove('is-active');
    active = n;
    active?.classList.add('is-active');
    layout();
  };

  list.addEventListener('focusin', (e) => activate(e.target.closest?.('[data-anno]') ?? null));
  list.addEventListener('click', (e) => {
    const n = e.target.closest?.('[data-anno]');
    if (n) activate(n);
  });
  // Metinde işaretli bir yere tıklanınca o not öne çıkar.
  root.addEventListener('click', (e) => {
    const el = textEl();
    if (!el || !el.contains(e.target) || !idx) return;
    const sel = window.getSelection();
    if (!sel?.rangeCount || !sel.isCollapsed) return;
    const r = sel.getRangeAt(0);
    const base = idx.starts.get(r.startContainer);
    if (base === undefined) return;
    const u = base + r.startOffset;
    const hit = notes().find((n) => {
      const sp = locate(n);
      return sp && sp[0] <= u && u <= sp[1];
    });
    if (hit) activate(hit);
  });
  window.addEventListener('resize', layout);
  wide.addEventListener?.('change', layout);
  document.addEventListener('qlm:paper', layout);
  document.fonts?.ready.then(layout);
  if ('ResizeObserver' in window) new ResizeObserver(layout).observe(root);
  layout();

  // ------------------------------------------------------------------ not ekleme ve otomatik kayıt
  if (!url || !tpl) return;
  const L = root.dataset;
  const send = async (payload) => {
    const res = await fetch(url, {
      method: 'POST',
      headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
      credentials: 'same-origin',
      body: JSON.stringify(payload),
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) throw new Error(data.error?.message || L.lError);
    return data;
  };
  const wire = (n) => {
    const input = n.querySelector('[data-anno-input]');
    const saved = n.querySelector('[data-anno-saved]');
    const say = (t) => {
      if (saved) saved.textContent = t;
    };
    let timer = null;
    let busy = false;
    let again = false;
    const save = async () => {
      if (busy) {
        again = true;
        return;
      }
      const note = input.value.trim();
      if (!note && !n.dataset.id) return;
      busy = true;
      say(L.lSaving);
      try {
        if (!note) {
          await send({ id: n.dataset.id, remove: true });
          delete n.dataset.id;
          say('');
        } else {
          const data = await send({ id: n.dataset.id || null, start: Number(n.dataset.start), end: Number(n.dataset.end), excerpt: n.dataset.excerpt || '', note });
          if (!n.dataset.id) {
            // Kaydedilen not artık "yeni" değil: başlığı ve düğmesi kalıcı notunkine döner.
            const kick = n.querySelector('.nt-kick');
            if (kick && L.lKick) kick.textContent = L.lKick;
            const rm = n.querySelector('[data-anno-remove]');
            if (rm && L.lRemove) rm.textContent = L.lRemove;
          }
          n.dataset.id = data.id;
          say(data.savedLabel);
        }
      } catch (err) {
        say(err.message || L.lError);
      }
      busy = false;
      if (again) {
        again = false;
        save();
      }
    };
    input?.addEventListener('input', () => {
      clearTimeout(timer);
      timer = setTimeout(save, 800);
      layout();
    });
    input?.addEventListener('blur', () => {
      clearTimeout(timer);
      save();
    });
    n.querySelector('[data-anno-remove]')?.addEventListener('click', async (e) => {
      e.preventDefault();
      clearTimeout(timer);
      if (n.dataset.id) {
        try {
          await send({ id: n.dataset.id, remove: true });
        } catch (err) {
          say(err.message || L.lError);
          return;
        }
      }
      if (active === n) active = null;
      n.remove();
      layout();
    });
  };
  for (const n of notes()) wire(n);

  const open = () => {
    const el = textEl();
    const sel = window.getSelection();
    if (!el || !sel?.rangeCount || sel.isCollapsed) return;
    const r = sel.getRangeAt(0);
    if (!el.contains(r.commonAncestorContainer)) return;
    idx = index();
    const a = cpOf(r.startContainer, r.startOffset);
    const b = cpOf(r.endContainer, r.endOffset);
    if (a === null || b === null || b <= a) return;
    const picked = sel.toString().replace(/\s+/gu, ' ').trim();
    if (!picked) return;
    // Aynı yere açılmış, henüz kaydedilmemiş bir not varsa ona dön.
    const same = notes().find((n) => Number(n.dataset.start) === a && Number(n.dataset.end) === b);
    if (same) {
      activate(same);
      same.querySelector('[data-anno-input]')?.focus();
      return;
    }
    const n = tpl.content.firstElementChild.cloneNode(true);
    n.dataset.start = String(a);
    n.dataset.end = String(b);
    n.dataset.excerpt = Array.from(picked).slice(0, 600).join('');
    const q = n.querySelector('[data-anno-quote]');
    if (q) q.textContent = (L.lQuote || '“{text}”').replace('{text}', Array.from(picked).slice(0, 90).join('') + (Array.from(picked).length > 90 ? '…' : ''));
    list.querySelector('[data-anno-empty]')?.remove();
    list.append(n);
    wire(n);
    activate(n);
    draw();
    n.querySelector('[data-anno-input]')?.focus({ preventScroll: true });
  };
  const host = textEl();
  host?.addEventListener('mouseup', () => setTimeout(open, 0));
  host?.addEventListener('keyup', (e) => {
    if (e.shiftKey || e.key === 'Enter') open();
  });
})();
