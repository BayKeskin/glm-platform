// S-04 bölüm editörü (Editor.tsx karşılığı). Betik yoksa form kendisi kaydeder; bu betik şunları ekler:
// - her değişiklik önce bu cihazda (localStorage) saklanır, 1,5 sn duraktan sonra sunucuya kaydedilir;
// - bağlantı yoksa "cihazda saklandı" yazar, bağlantı gelince kaydeder; kaydedilmemiş değişiklikle sayfadan çıkarken uyarır;
// - sunucu daha yeni bir taslak bildirirse (draft_conflict) iki sürümü gösterir, yazar birini seçer;
// - kelime/dize sayacı ve ayet/hadis bloğu ekleme.
(() => {
  const form = document.querySelector('[data-editor]');
  if (!form) return;
  const area = form.querySelector('[data-text]');
  const titleInput = form.querySelector('input[name="title"]');
  const versionInput = form.querySelector('[data-version]');
  if (!area || !titleInput || !versionInput || area.readOnly) return;

  const d = form.dataset;
  const key = d.key;
  const mode = d.mode;
  const num = (v) => (v === undefined || v === '' ? null : Number(v));
  const maxWords = num(d.maxWords);
  const maxLines = num(d.maxLines);
  const listMin = num(d.listMin);
  const token = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
  const $ = (sel) => document.querySelector(sel);
  const stateEl = form.querySelector('[data-state]');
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
    stateEl.textContent = s;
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
      // Sunucudaki sürümü yeni sayfadan oku: aynı sayfa, salt metin alanı.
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
      if (err.code === 'not_editable' || err.code === 'work_closed') area.readOnly = true;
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
  };
  conflictBox?.querySelector('[data-keep="local"]')?.addEventListener('click', () => {
    if (!conflict) return;
    versionInput.value = conflict.server.version;
    area.value = conflict.local.text;
    titleInput.value = conflict.local.title;
    closeConflict();
    dirty = true;
    timer = setTimeout(save, 100);
  });
  conflictBox?.querySelector('[data-keep="server"]')?.addEventListener('click', () => {
    if (!conflict) return;
    versionInput.value = conflict.server.version;
    area.value = conflict.server.text;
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
    clearTimeout(timer);
    dirty = false;
    try {
      localStorage.removeItem(key);
    } catch {
      /* yok sayılır */
    }
  });

  // Açılışta bu cihazdaki kayıt sunucudakiyle karşılaştırılır.
  try {
    const raw = localStorage.getItem(key);
    if (raw) {
      const st = JSON.parse(raw);
      const v = Number(versionInput.value);
      if (st.text !== area.value || st.title !== titleInput.value) {
        if (st.baseVersion === v) {
          area.value = st.text;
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

  // Ayet/hadis bloğu: imlecin olduğu yere boş satırlarla eklenir.
  const insert = (tok) => {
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
