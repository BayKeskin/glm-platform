'use client';
import { href, type Viewer } from '@qlm/contracts';
import { useEffect, useState } from 'react';
import { useUi } from './context.tsx';
import s from './header.module.css';
import { LibraryIcon, MenuIcon } from './icons.tsx';
import type { MenuGroupItem, MenuRowItem } from './menu.ts';

export type LibraryData = { continue: MenuRowItem[]; newParts: MenuRowItem[] };

/**
 * Bütün ekranlarda aynı üst çubuk: solda ad ve unvan (giriş yoksa "Giriş"), ortada logo,
 * sağda kitaplık ve menü simgeleri. Başka öge taşımaz. Ekrana özgü ikinci satır ayrı bir bileşendir.
 */
export function Header(props: {
  viewer: Viewer | null;
  menu: MenuGroupItem[];
  library?: LibraryData;
  big?: boolean;
}) {
  const { Link, strings: t } = useUi();
  const [open, setOpen] = useState<'menu' | 'lib' | null>(null);
  const v = props.viewer;

  useEffect(() => {
    if (!open) return;
    const onKey = (e: KeyboardEvent) => e.key === 'Escape' && setOpen(null);
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [open]);

  return (
    <header className={s.bar}>
      {v ? (
        <div className={s.who}>
          <span className={s.name}>{v.displayName}</span>
          <span className={s.role}>{v.title}</span>
        </div>
      ) : (
        <Link href={href('H-10')} className={s.login}>
          {t.login}
        </Link>
      )}

      <Link href={href('O-01')} className={props.big ? s.logoBig : s.logo} aria-label={t.homeLabel}>
        qLm
      </Link>

      <div className={s.icons}>
        {open && (
          <button
            type="button"
            className={s.scrim}
            aria-label={t.close}
            tabIndex={-1}
            onClick={() => setOpen(null)}
          />
        )}
        <button
          type="button"
          className={s.iconBtn}
          aria-label={t.library}
          aria-expanded={open === 'lib'}
          onClick={() => setOpen(open === 'lib' ? null : 'lib')}
        >
          <LibraryIcon />
        </button>
        <button
          type="button"
          className={s.iconBtn}
          aria-label={t.menu}
          aria-expanded={open === 'menu'}
          onClick={() => setOpen(open === 'menu' ? null : 'menu')}
        >
          <MenuIcon />
        </button>

        {open === 'lib' && (
          <div role="dialog" aria-label={t.libraryTitle} className={s.float}>
            {v ? (
              <>
                {props.library?.continue.length ? (
                  <Group
                    label={t.continueReading}
                    rows={props.library.continue}
                    close={() => setOpen(null)}
                  />
                ) : null}
                {props.library?.newParts.length ? (
                  <Group
                    label={t.newParts}
                    rows={props.library.newParts}
                    close={() => setOpen(null)}
                  />
                ) : null}
                <Group
                  label={t.library}
                  rows={[
                    { label: t.readingList, href: href('O-11') },
                    { label: t.seeAll, href: href('O-11') },
                  ]}
                  close={() => setOpen(null)}
                />
              </>
            ) : (
              <Group
                label={t.library}
                rows={[{ label: t.libraryGuest, href: href('H-10') }]}
                close={() => setOpen(null)}
              />
            )}
          </div>
        )}

        {open === 'menu' && (
          <nav aria-label={t.menu} className={s.float}>
            {props.menu.map((g) => (
              <Group
                key={g.id}
                label={g.label}
                rows={g.rows}
                note={g.note}
                close={() => setOpen(null)}
              />
            ))}
          </nav>
        )}
      </div>
    </header>
  );
}

function Group(p: { label: string; rows: MenuRowItem[]; note?: string; close: () => void }) {
  const { Link } = useUi();
  return (
    // biome-ignore lint/a11y/useSemanticElements: bağlantı grubu; fieldset form denetimleri içindir
    <div role="group" aria-label={p.label}>
      <div className={s.groupLabel}>{p.label}</div>
      {p.rows.map((r) => (
        <Link
          key={r.label}
          href={r.href}
          className={r.selected ? s.rowSelected : s.row}
          aria-current={r.selected ? 'page' : undefined}
          onClick={p.close}
        >
          {r.label}
        </Link>
      ))}
      {p.note && <div className={s.note}>{p.note}</div>}
    </div>
  );
}
