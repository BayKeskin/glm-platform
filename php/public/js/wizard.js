// S-02 Eser başlatma sihirbazı: formu adımlara böler (her adım ayrı ekran), "İleri" ile sonraki adıma geçer, son adımda
// seçimlerin özetini gösterir. Betik yoksa bütün adımlar tek formda görünür; asıl denetim sunucudadır.
(() => {
  const form = document.querySelector('form[data-wizard]');
  if (!form) return;
  const steps = Array.from(form.querySelectorAll('[data-step]'));
  const submit = form.querySelector('.f-actions [type="submit"]');
  const back = form.querySelector('[data-back]');
  const error = form.querySelector('[data-step-error]');
  if (!steps.length || !submit) return;
  const finalLabel = submit.textContent;
  const msg = (k) => form.dataset['msg' + k] ?? '';
  let current = 0;

  const serialChosen = () => form.querySelector('input[name="genre"]:checked')?.dataset.serial === '1';
  const syncSerial = () => {
    for (const el of form.querySelectorAll('[data-serial-only]')) el.hidden = !serialChosen();
  };
  // Gizli adımlar değil, yalnızca bölümlü olmayan türde gizlenen alanlar sayılmaz.
  const visible = (el) => !el.closest('[data-serial-only][hidden]');
  const labelOf = (input) => (input.closest('label')?.textContent ?? '').trim().replace(/\s*\*$/, '');

  // Adımın eksik bırakılan zorunlu alanı varsa ileti, yoksa boş metin.
  const problem = (step) => {
    const pick = step.dataset.pick;
    if (pick && !step.querySelector(`input[name="${pick}"]:checked`)) return msg('Pick');
    for (const el of step.querySelectorAll('[data-required]')) {
      if (!visible(el) || el.disabled) continue;
      if (el.type === 'checkbox' ? !el.checked : el.value.trim() === '') return el.type === 'checkbox' ? msg('Check') : msg('Fill');
    }
    return '';
  };

  const summary = () => {
    const dl = form.querySelector('[data-summary]');
    if (!dl) return;
    dl.replaceChildren();
    for (const step of steps) {
      if (step.hasAttribute('data-confirm')) continue;
      const parts = [];
      for (const el of step.querySelectorAll('input, textarea, select')) {
        if (!visible(el) || el.type === 'hidden') continue;
        if (el.type === 'radio' || el.type === 'checkbox') {
          if (el.checked) parts.push(labelOf(el));
        } else if (el.value.trim() !== '') {
          const name = form.querySelector(`label[for="${el.id}"]`)?.textContent.replace(/\s*\*$/, '').trim();
          parts.push(name ? `${name}: ${el.value.trim()}` : el.value.trim());
        }
      }
      const dt = document.createElement('dt');
      dt.textContent = step.dataset.name ?? '';
      const dd = document.createElement('dd');
      dd.textContent = parts.length ? parts.join(' · ') : msg('None');
      dl.append(dt, dd);
    }
  };

  const show = (i, focus = true) => {
    current = Math.max(0, Math.min(i, steps.length - 1));
    steps.forEach((s, n) => { s.hidden = n !== current; });
    const last = current === steps.length - 1;
    submit.textContent = last ? finalLabel : msg('Next');
    if (back) back.hidden = current === 0;
    if (error) { error.hidden = true; error.textContent = ''; }
    if (last) summary();
    if (focus) {
      const target = steps[current].querySelector('input:not([type="hidden"]):not(:disabled), textarea') ?? steps[current].querySelector('legend');
      if (target instanceof HTMLElement) {
        if (target.tagName === 'LEGEND') target.tabIndex = -1;
        target.focus({ preventScroll: true });
      }
      form.closest('.s-modal')?.scrollIntoView({ block: 'start' });
    }
  };

  submit.addEventListener('click', (e) => {
    if (current === steps.length - 1) return; // son adım: form gönderilir
    e.preventDefault();
    const p = problem(steps[current]);
    if (p) {
      if (error) { error.textContent = p; error.hidden = false; }
      return;
    }
    show(current + 1);
  });
  // Bir metin alanında Enter, formu göndermek yerine sonraki adıma geçer.
  form.addEventListener('keydown', (e) => {
    if (e.key === 'Enter' && e.target instanceof HTMLInputElement && current < steps.length - 1) {
      e.preventDefault();
      submit.click();
    }
  });
  back?.addEventListener('click', (e) => { e.preventDefault(); show(current - 1); });
  form.addEventListener('change', (e) => {
    if (e.target instanceof HTMLInputElement && e.target.name === 'genre') syncSerial();
  });

  syncSerial();
  // Sunucudan hatayla dönüldüyse hatalı ilk adım açılır.
  // Alana bağlı olmayan hata (formun üstündeki uyarı) onay adımında görünür.
  const bad = steps.findIndex((s) => s.querySelector('.f-error, [aria-invalid="true"]'));
  const alert = form.querySelector('.f-alert');
  show(bad >= 0 ? bad : (alert ? steps.length - 1 : 0), bad >= 0);
})();
