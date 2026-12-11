// Etiket alanı (K-06 Uzmanlık Alanları): virgülle ayrılan değerler; yazarken mevcut etiketlerden öneri çıkar, eşleşme
// yoksa yazılan yeni etiket olarak önerilir. Betik yoksa alan düz metin + tarayıcı önerisi (datalist) olarak çalışır.
(() => {
  const MAX = 6;
  const low = (s) => s.toLocaleLowerCase('tr');
  let seq = 0;

  for (const input of document.querySelectorAll('input[data-tags]')) {
    let tags = [];
    try { tags = JSON.parse(input.dataset.tags || '[]'); } catch { tags = []; }
    const newLabel = input.dataset.newLabel || '{name}';
    const list = document.createElement('ul');
    const id = `tags-${++seq}`;
    list.id = id;
    list.className = 'ad-tags';
    list.setAttribute('role', 'listbox');
    list.hidden = true;
    input.removeAttribute('list');
    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-controls', id);
    input.setAttribute('aria-expanded', 'false');
    input.setAttribute('autocomplete', 'off');
    input.insertAdjacentElement('afterend', list);
    let active = -1;

    const parts = () => input.value.split(',');
    const chosen = () => parts().slice(0, -1).map((s) => low(s.trim())).filter(Boolean);
    const close = () => { list.hidden = true; list.replaceChildren(); active = -1; input.setAttribute('aria-expanded', 'false'); input.removeAttribute('aria-activedescendant'); };
    const pick = (value) => {
      const p = parts();
      p[p.length - 1] = ` ${value}`;
      input.value = `${p.join(',').trim()}, `;
      close();
      input.focus();
    };
    const mark = (i) => {
      const items = list.querySelectorAll('[role="option"]');
      active = items.length ? (i + items.length) % items.length : -1;
      items.forEach((el, k) => el.setAttribute('aria-selected', k === active ? 'true' : 'false'));
      if (active >= 0) input.setAttribute('aria-activedescendant', items[active].id);
    };
    const render = () => {
      const token = (parts().at(-1) ?? '').trim();
      if (!token) { close(); return; }
      const t = low(token);
      const taken = chosen();
      const matches = tags.filter((n) => low(n).includes(t) && !taken.includes(low(n)))
        .sort((a, b) => (low(b).startsWith(t) - low(a).startsWith(t)) || a.localeCompare(b, 'tr')).slice(0, MAX);
      const options = matches.map((n) => ({ value: n, text: n }));
      if (token.length >= 2 && !tags.some((n) => low(n) === t) && !taken.includes(t)) {
        options.push({ value: token, text: newLabel.replace('{name}', token) });
      }
      if (!options.length) { close(); return; }
      list.replaceChildren(...options.map((o, k) => {
        const li = document.createElement('li');
        li.id = `${id}-${k}`;
        li.setAttribute('role', 'option');
        li.setAttribute('aria-selected', 'false');
        li.textContent = o.text;
        li.addEventListener('mousedown', (e) => e.preventDefault());
        li.addEventListener('click', () => pick(o.value));
        li.dataset.value = o.value;
        return li;
      }));
      list.hidden = false;
      input.setAttribute('aria-expanded', 'true');
      mark(0);
    };

    input.addEventListener('input', render);
    input.addEventListener('focus', render);
    input.addEventListener('blur', close);
    input.addEventListener('keydown', (e) => {
      if (list.hidden) return;
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); mark(active + (e.key === 'ArrowDown' ? 1 : -1)); }
      else if (e.key === 'Enter' && active >= 0) { e.preventDefault(); pick(list.querySelectorAll('[role="option"]')[active].dataset.value); }
      else if (e.key === 'Escape') { e.preventDefault(); close(); }
    });
  }
})();
