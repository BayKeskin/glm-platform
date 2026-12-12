// S-04 bölüm editörü. Betik yoksa form kendisi kaydeder (düz yazı alanı); bu betik şunları ekler:
// - düzyazıda düz yazı alanının yerine beyaz kâğıt (contenteditable) açar: Enter yeni paragraf, kitap dizgisi;
//   her değişiklik kâğıttan düz metne çevrilip gizli alana yazılır (sunucunun DocText biçimi aynen korunur);
// - her değişiklik önce bu cihazda (localStorage) saklanır, 1,5 sn duraktan sonra sunucuya kaydedilir;
// - bağlantı yoksa "cihazda saklandı" yazar, bağlantı gelince kaydeder; kaydedilmemiş değişiklikle sayfadan çıkarken uyarır;
// - sunucu daha yeni bir taslak bildirirse (draft_conflict) iki sürümü gösterir, yazar birini seçer;
// - kelime/dize sayacı ve ayet/hadis bloğu ekleme.
// Kâğıt değişince belgeye "qlm:paper" olayı gönderilir; notes.js notları ve çizgileri yeniden yerleştirir.
(() => {
  const form = document.querySelector('[data-editor]');
  if (!form) return;
  const area = form.querySelector('[data-text]');
  const titleInput = form.querySelector('input[name="title"]');
  const versionInput = form.querySelector('[data-version]');
  const paper = form.querySelector('[data-paper]');
  if (!area || !titleInput || !versionInput) return;

  const SCENE = /^(\*\s?\*\s?\*|\*{3,})$/u;
  const CITE = /^\{\{alıntı:([^|}]*)\|([^|}]*)\|([\s\S]*)\}\}$/u;
  const notify = () => document.dispatchEvent(new CustomEvent('qlm:paper'));

  // ------------------------------------------------------------------ kâğıt: düz metin ↔ paragraflar
  const inlineHtml = (el, line) => {
    // *söz* → <em>; geri kalanı düz metin düğümü (innerHTML kullanılmaz).
    let last = 0;
    for (const m of line.matchAll(/\*([^*\n]+)\*/gu)) {
      if (m.index > last) el.append(line.slice(last, m.index));
      const em = document.createElement('em');
      em.textContent = m[1];
      el.append(em);
      last = m.index + m[0].length;
    }
    if (last < line.length) el.append(line.slice(last));
  };
  const citeEl = (raw) => {
    const m = raw.match(CITE);
    const el = document.createElement('blockquote');
    el.className = 'ed-cite';
    el.contentEditable = 'false';
    el.dataset.raw = raw;
    el.append(m ? m[3].trim() : raw);
    if (m) {
      const s = document.createElement('small');
      s.textContent = m[2].trim();
      el.append(s);
    }
    return el;
  };
  const render = (text) => {
    if (!paper) return;
    paper.replaceChildren();
    const blocks = text.replace(/\r\n?/g, '\n').split(/\n[ \t]*\n+/).map((b) => b.replace(/^\n+|\n+$/g, '')).filter((b) => b.trim() !== '');
    for (const raw of blocks) {
      const b = raw.trim();
      let el;
      if (CITE.test(b)) el = citeEl(b);
      else if (SCENE.test(b)) {
        el = document.createElement('p');
        el.className = 'ed-scene';
        el.textContent = '***';
      } else if (b.startsWith('## ')) {
        el = document.createElement('h2');
        inlineHtml(el, b.slice(3));
      } else {
        el = document.createElement('p');
        inlineHtml(el, b.replace(/\s*\n\s*/g, ' '));
      }
      paper.append(el);
    }
    ensureBlock();
    markEmpty();
  };
  const flat = (node) => {
    let out = '';
    for (const c of node.childNodes) {
      if (c.nodeType === 3) out += c.data;
      else if (c.nodeType === 1) {
        const tag = c.tagName;
        if (tag === 'BR') out += ' ';
        else if (tag === 'EM' || tag === 'I') {
          const inner = flat(c);
          out += inner.trim() ? `*${inner}*` : inner;
        } else out += flat(c);
      }
    }
    return out.replace(/\s+/gu, ' ');
  };
  const serialize = () => {
    const out = [];
    for (const el of paper.children) {
      if (el.classList.contains('ed-cite')) {
        out.push(el.dataset.raw);
        continue;
      }
      const t = flat(el).replace(/\*\*/g, '').trim();
      if (!t) continue;
      if (SCENE.test(t)) out.push('***');
      else if (el.tagName === 'H2') out.push(`## ${t}`);
      else out.push(t);
    }
    return out.join('\n\n');
  };
  const ensureBlock = () => {
    // Kâğıt hep en az bir paragraf taşır; tarayıcının eklediği <div> ve çıplak metin paragrafa çevrilir.
    for (const n of [...paper.childNodes]) {
      if (n.nodeType === 3 && n.data.trim()) {
        const p = document.createElement('p');
        n.replaceWith(p);
        p.append(n);
      } else if (n.nodeType === 1 && n.tagName === 'DIV') {
        const p = document.createElement('p');
        p.append(...n.childNodes);
        n.replaceWith(p);
      } else if (n.nodeType === 3 || (n.nodeType === 1 && !['P', 'H2', 'BLOCKQUOTE'].includes(n.tagName))) {
        if (n.nodeType === 1 && n.textContent.trim()) {
          const p = document.createElement('p');
          p.append(n.textContent);
          n.replaceWith(p);
        } else n.remove();
      }
    }
    if (!paper.firstElementChild) {
      const p = document.createElement('p');
      p.append(document.createElement('br'));
      paper.append(p);
    }
    for (const el of paper.children) {
      if (el.tagName === 'P') el.classList.toggle('ed-scene', SCENE.test(el.textContent.trim()));
    }
  };
  const markEmpty = () => {
    if (!paper) return;
    paper.toggleAttribute('data-empty', paper.textContent.trim() === '' && paper.children.length <= 1);
  };
  const setText = (v) => {
    area.value = v;
    render(v);
    notify();
  };

  const readOnly = area.readOnly;
  if (paper) {
    render(area.value);
    area.hidden = true;
    paper.hidden = false;
    for (const el of document.querySelectorAll('[data-plain-only]')) el.hidden = true;
    for (const el of document.querySelectorAll('[data-paper-only]')) el.hidden = false;
    if (!readOnly) {
      paper.contentEditable = 'true';
      try {
        document.execCommand('defaultParagraphSeparator', false, 'p');
      } catch {
        /* eski tarayıcı */
      }
      const bar = form.querySelector('[data-toolbar]');
      if (bar) bar.hidden = false;
    }
    notify();
  }
  if (readOnly) return;

  // ------------------------------------------------------------------ kayıt
  const d = form.dataset;
  const key = d.key;
  const mode = d.mode;
  const num = (v) => (v === undefined || v === '' ? null : Number(v));
  const maxWords = num(d.maxWords);
  const maxLines = num(d.maxLines);
  const listMin = num(d.listMin);
  const token = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
  const $ = (sel) => document.querySelector(sel);
  const stateEl = $('[data-state]');
  const countEl = form.querySelector('[data-count]');
  const message = $('[data-editor-message]');
  const conflictBox = $('[data-editor-conflict]');
  const AUTOSAVE_MS = 1500;

  let dirty = false;
  let busy = false;
  let timer = null;
  let conflict = null;

  // Sayaç: sunucudaki DocText ile aynı kural (boşlukla ayrılan sözcükler; şiirde boş olmayan dizeler).
  const words = (t) => {
    const s = t
      .replace(/\{\{alıntı:[^|}]*\|[^|}]*\|([\s\S]*?)\}\}/gu, '$1')
      .replace(/^(\*\s?\*\s?\*|\*{3,})$/gmu, '')
      .replace(/^## /gmu, '')
      .replace(/\*/g, ' ')
      .trim();
    return s ? s.split(/\s+/u).length : 0;
  };
  const lines = (t) => t.split('\n').filter((l) => l.trim() !== '').length;
  const fill = (tpl, n) => tpl.replace('#', String(n));

  const recount = () => {
    const t = area.value;
    const w = words(t);
    const l = lines(t);
    countEl.textContent = mode === 'poetry' ? fill(d.lLines, l) : fill(d.lWords, w);
    const over = (maxWords !== null && w > maxWords) || (mode === 'poetry' && maxLines !== null && l > maxLines);
    form.querySelector('[data-over]').hidden = !over;
    form.querySelector('[data-below-list]').hidden = !(listMin !== null && w > 0 && w < listMin);
  };

  const setState = (s) => {
    if (stateEl) stateEl.textContent = s;
  };
  const say = (s) => {
    if (!message) return;
    message.textContent = s;
    message.hidden = !s;
  };
  const persist = () => {
    try {
      localStorage.setItem(key, JSON.stringify({ text: area.value, title: titleInput.value, baseVersion: Number(versionInput.value) }));
    } catch {
      /* depolama doluysa yalnızca sunucu kaydı kalır */
    }
  };

  const save = async () => {
    if (conflict || busy) return false;
    if (!dirty) return true;
    busy = true;
    setState(d.lSaving);
    const sent = { text: area.value, title: titleInput.value };
    const body = new URLSearchParams({ text: sent.text, title: sent.title, baseVersion: versionInput.value });
    let res;
    try {
      res = await fetch(form.action, {
        method: 'POST',
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token, 'Content-Type': 'application/x-www-form-urlencoded' },
        credentials: 'same-origin',
        body,
      });
    } catch {
      busy = false;
      setState(d.lOffline);
      $('[data-offline]').hidden = false;
      return false;
    }
    busy = false;
    $('[data-offline]').hidden = true;
    const data = await res.json().catch(() => ({}));
    if (res.ok) {
      versionInput.value = String(data.version);
      setState(data.savedLabel);
      dirty = area.value !== sent.text || titleInput.value !== sent.title;
      persist();
      if (dirty) timer = setTimeout(save, AUTOSAVE_MS);
      return !dirty;
    }
    setState(d.lError);
    const err = data.error ?? {};
    if (err.code === 'draft_conflict') {
      // Sunucudaki sürümü yeni sayfadan oku: aynı sayfa, gizli düz metin alanı.
      const html = await fetch(location.pathname, { credentials: 'same-origin' }).then((r) => r.text()).catch(() => '');
      const doc = new DOMParser().parseFromString(html, 'text/html');
      const server = {
        text: doc.querySelector('[data-text]')?.value ?? '',
        title: doc.querySelector('input[name="title"]')?.value ?? '',
        version: doc.querySelector('[data-version]')?.value ?? versionInput.value,
      };
      showConflict(sent, server);
    } else if (err.message) {
      say(err.message);
      if (err.code === 'not_editable' || err.code === 'work_closed') {
        area.readOnly = true;
        if (paper) paper.contentEditable = 'false';
      }
    }
    return false;
  };

  const touch = () => {
    dirty = true;
    persist();
    recount();
    clearTimeout(timer);
    if (!navigator.onLine) {
      setState(d.lOffline);
      $('[data-offline]').hidden = false;
      return;
    }
    timer = setTimeout(save, AUTOSAVE_MS);
  };

  const showConflict = (local, server) => {
    conflict = { local, server };
    conflictBox.querySelector('[data-conflict-local]').textContent = local.text;
    conflictBox.querySelector('[data-conflict-server]').textContent = server.text;
    conflictBox.hidden = false;
    form.hidden = true;
  };
  const closeConflict = () => {
    conflict = null;
    conflictBox.hidden = true;
    form.hidden = false;
    notify();
  };
  conflictBox?.querySelector('[data-keep="local"]')?.addEventListener('click', () => {
    if (!conflict) return;
    versionInput.value = conflict.server.version;
    setText(conflict.local.text);
    titleInput.value = conflict.local.title;
    closeConflict();
    dirty = true;
    timer = setTimeout(save, 100);
  });
  conflictBox?.querySelector('[data-keep="server"]')?.addEventListener('click', () => {
    if (!conflict) return;
    versionInput.value = conflict.server.version;
    setText(conflict.server.text);
    titleInput.value = conflict.server.title;
    closeConflict();
    dirty = false;
    persist();
    recount();
  });

  area.addEventListener('input', touch);
  titleInput.addEventListener('input', touch);
  window.addEventListener('online', () => {
    $('[data-offline]').hidden = true;
    if (dirty) save();
  });
  window.addEventListener('offline', () => setState(d.lOffline));
  window.addEventListener('beforeunload', (e) => {
    if (dirty) e.preventDefault();
  });
  // Gönder/zamanla/önizle: form kendisi kaydeder; bekleyen otomatik kaydı iptal et ki sürüm yarışmasın.
  form.addEventListener('submit', () => {
    if (paper) area.value = serialize();
    clearTimeout(timer);
    dirty = false;
    try {
      localStorage.removeItem(key);
    } catch {
      /* yok sayılır */
    }
  });

  // ------------------------------------------------------------------ kâğıtta yazma
  let insertBlock = null;
  if (paper) {
    const sync = () => {
      ensureBlock();
      markEmpty();
      const v = serialize();
      if (v !== area.value) {
        area.value = v;
        touch();
      }
      notify();
    };
    paper.addEventListener('input', sync);
    paper.addEventListener('keydown', (e) => {
      const k = e.key.toLowerCase();
      // Kalın ve altı çizili yok: okur görünümünde karşılığı yok. Shift+Enter de paragraf açar.
      if ((e.ctrlKey || e.metaKey) && (k === 'b' || k === 'u')) e.preventDefault();
      if (e.key === 'Enter' && e.shiftKey) {
        e.preventDefault();
        document.execCommand('insertParagraph');
      }
    });
    paper.addEventListener('paste', (e) => {
      // Yalnızca düz metin: boş satır ya da satır sonu yeni paragraf.
      e.preventDefault();
      const t = (e.clipboardData?.getData('text/plain') ?? '').replace(/\r\n?/g, '\n');
      const paras = t.split(/\n+/).map((x) => x.trim()).filter(Boolean);
      paras.forEach((x, i) => {
        if (i > 0) document.execCommand('insertParagraph');
        document.execCommand('insertText', false, x);
      });
    });
    paper.addEventListener('drop', (e) => e.preventDefault());

    const blockAtCaret = () => {
      const sel = window.getSelection();
      if (!sel?.rangeCount) return null;
      let n = sel.getRangeAt(0).startContainer;
      while (n && n.parentNode !== paper) n = n.parentNode;
      return n && n.nodeType === 1 ? n : null;
    };
    const caretTo = (el) => {
      const r = document.createRange();
      r.selectNodeContents(el);
      r.collapse(false);
      const sel = window.getSelection();
      sel.removeAllRanges();
      sel.addRange(r);
    };
    const swapTag = (el, tag) => {
      if (!el || el.tagName === tag || el.classList.contains('ed-cite')) return;
      const n = document.createElement(tag);
      n.append(...el.childNodes);
      if (!n.firstChild) n.append(document.createElement('br'));
      el.replaceWith(n);
      caretTo(n);
    };
    const insertAfter = (ref, el) => {
      if (ref) ref.after(el);
      else paper.append(el);
    };
    const bar = form.querySelector('[data-toolbar]');
    bar?.addEventListener('mousedown', (e) => e.preventDefault()); // kâğıttaki seçim kaybolmasın
    bar?.addEventListener('click', (e) => {
      const b = e.target instanceof Element ? e.target.closest('[data-cmd]') : null;
      if (!b) return;
      paper.focus();
      const cur = blockAtCaret();
      switch (b.dataset.cmd) {
        case 'italic':
          document.execCommand('italic');
          break;
        case 'heading':
          swapTag(cur, cur?.tagName === 'H2' ? 'P' : 'H2');
          break;
        case 'paragraph':
          swapTag(cur, 'P');
          break;
        case 'scene': {
          const s = document.createElement('p');
          s.className = 'ed-scene';
          s.textContent = '***';
          const next = document.createElement('p');
          next.append(document.createElement('br'));
          insertAfter(cur, s);
          s.after(next);
          caretTo(next);
          break;
        }
        default:
          return;
      }
      sync();
    });
    document.addEventListener('selectionchange', () => {
      if (!bar) return;
      const cur = blockAtCaret();
      for (const t of bar.querySelectorAll('[data-cmd="heading"]')) t.setAttribute('aria-pressed', String(cur?.tagName === 'H2'));
    });

    // Ayet/hadis bloğu imlecin bulunduğu paragraftan sonra eklenir.
    insertBlock = (tok) => {
      const cur = blockAtCaret();
      const el = citeEl(tok);
      insertAfter(cur, el);
      const next = document.createElement('p');
      next.append(document.createElement('br'));
      el.after(next);
      paper.focus();
      caretTo(next);
      sync();
    };
  }

  // Açılışta bu cihazdaki kayıt sunucudakiyle karşılaştırılır.
  try {
    const raw = localStorage.getItem(key);
    if (raw) {
      const st = JSON.parse(raw);
      const v = Number(versionInput.value);
      if (st.text !== area.value || st.title !== titleInput.value) {
        if (st.baseVersion === v) {
          setText(st.text);
          titleInput.value = st.title;
          say(d.lRestored);
          touch();
        } else if (st.baseVersion < v) {
          showConflict({ text: st.text, title: st.title }, { text: area.value, title: titleInput.value, version: String(v) });
        }
      }
    }
  } catch {
    /* bozuk kayıt yok sayılır */
  }

  // Ayet/hadis bloğu: kâğıtta imlecin paragrafından sonra, düz alanda imlecin olduğu yere boş satırlarla eklenir.
  const insert = (tok) => {
    if (insertBlock) {
      insertBlock(tok);
      return;
    }
    const at = area.selectionStart ?? area.value.length;
    area.value = `${area.value.slice(0, at)}${at > 0 ? '\n\n' : ''}${tok}\n\n${area.value.slice(at)}`;
    area.focus();
    touch();
  };
  for (const b of document.querySelectorAll('[data-insert]')) b.addEventListener('click', () => insert(b.dataset.insert));
  const clean = (v) => v.replace(/[|{}]/g, ' ').replace(/\s+/g, ' ').trim();
  document.querySelector('[data-insert-manual]')?.addEventListener('click', () => {
    const box = document.querySelector('[data-manual-cite]');
    const ref = box.querySelector('[name="cite_ref"]');
    const body = box.querySelector('[name="cite_text"]');
    if (!clean(ref.value) || !clean(body.value)) return;
    insert(`{{alıntı:|${clean(ref.value)}|${clean(body.value)}}}`);
    ref.value = '';
    body.value = '';
  });
  recount();
})();
