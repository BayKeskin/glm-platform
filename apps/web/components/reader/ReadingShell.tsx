'use client';
import { type ReactNode, useEffect, useRef, useState } from 'react';
import s from './reading.module.css';

export type ReadingLabels = {
  settings: string;
  settingsTitle: string;
  progress: string;
  groups: {
    key: 'font' | 'size' | 'line' | 'theme';
    label: string;
    options: { value: string; label: string }[];
  }[];
};
type Prefs = { font: string; size: string; line: string; theme: string };
const DEFAULTS: Prefs = { font: 'serif', size: 'm', line: 'm', theme: 'light' };
const STORAGE = 'qlm_reading';

/**
 * O-06 çerçevesi: okurken üst çubuk yoktur, yalnızca ince ilerleme çizgisi ve "Yazı" ayarları.
 * Ayarlar (yazı tipi, boyut, satır aralığı, tema) bu cihazda saklanır.
 */
export function ReadingShell({ labels, children }: { labels: ReadingLabels; children: ReactNode }) {
  const [prefs, setPrefs] = useState<Prefs>(DEFAULTS);
  const [open, setOpen] = useState(false);
  const [pct, setPct] = useState(0);
  const body = useRef<HTMLDivElement>(null);

  useEffect(() => {
    try {
      const saved = JSON.parse(localStorage.getItem(STORAGE) ?? 'null');
      if (saved) setPrefs({ ...DEFAULTS, ...saved });
    } catch {
      /* bozuk kayıt yok sayılır */
    }
  }, []);

  useEffect(() => {
    const onScroll = () => {
      const el = body.current;
      if (!el) return;
      const r = el.getBoundingClientRect();
      const total = r.height - window.innerHeight;
      setPct(total <= 0 ? 100 : Math.min(100, Math.max(0, Math.round((-r.top / total) * 100))));
    };
    onScroll();
    window.addEventListener('scroll', onScroll, { passive: true });
    window.addEventListener('resize', onScroll);
    return () => {
      window.removeEventListener('scroll', onScroll);
      window.removeEventListener('resize', onScroll);
    };
  }, []);

  const set = (key: keyof Prefs, value: string) => {
    const next = { ...prefs, [key]: value };
    setPrefs(next);
    localStorage.setItem(STORAGE, JSON.stringify(next));
  };

  return (
    <div
      className={s.shell}
      data-theme={prefs.theme === 'light' ? undefined : prefs.theme}
      data-font={prefs.font}
      data-size={prefs.size}
      data-line={prefs.line}
    >
      <progress className={s.progress} value={pct} max={100} aria-label={labels.progress} />
      <div className={s.bar}>
        <button
          type="button"
          className={s.settingsButton}
          aria-expanded={open}
          aria-controls="reading-settings"
          onClick={() => setOpen(!open)}
        >
          {labels.settings}
        </button>
      </div>
      {open && (
        <section id="reading-settings" className={s.panel} aria-label={labels.settingsTitle}>
          {labels.groups.map((g) => (
            <fieldset key={g.key} className={s.group}>
              <legend className={s.legend}>{g.label}</legend>
              <div className={s.choices}>
                {g.options.map((o) => (
                  <button
                    key={o.value}
                    type="button"
                    className={prefs[g.key] === o.value ? s.choiceOn : s.choice}
                    aria-pressed={prefs[g.key] === o.value}
                    onClick={() => set(g.key, o.value)}
                  >
                    {o.label}
                  </button>
                ))}
              </div>
            </fieldset>
          ))}
        </section>
      )}
      <div ref={body} className={s.content}>
        {children}
      </div>
    </div>
  );
}
