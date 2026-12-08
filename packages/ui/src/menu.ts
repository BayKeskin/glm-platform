import {
  type Corner,
  corners,
  href,
  type LevelCode,
  type Section,
  type Viewer,
} from '@qlm/contracts';
import type { UiStrings } from './strings.ts';

export type MenuRowItem = { label: string; href: string; selected?: boolean };
export type MenuGroupItem = { id: string; label: string; rows: MenuRowItem[]; note?: string };

/** Okurun dergi seçimi: hangi köşe, düzey ve bölüm. Ana sayfanın adres parametrelerinde taşınır. */
export type IssueSelection = { corner: Corner; level: LevelCode; section: Section };
export const defaultSelection: IssueSelection = {
  corner: 'tefrika',
  level: 'high',
  section: 'everyone',
};

export function issueHref(sel: IssueSelection): string {
  const p = new URLSearchParams();
  if (sel.corner !== defaultSelection.corner) p.set('corner', sel.corner);
  if (sel.level !== defaultSelection.level) p.set('level', sel.level);
  if (sel.section !== defaultSelection.section) p.set('section', sel.section);
  const q = p.toString();
  return q ? `/?${q}` : '/';
}

export type MenuInput = {
  viewer: Viewer | null;
  selection: IssueSelection;
  cornerNames: Record<Corner, string>;
  /** Hesabın görebildiği düzeyler (çocuk hesabında yaşına kapalı düzey hiç görünmez). */
  levels: { code: LevelCode; name: string }[];
  sections: Section[];
  themeTitle?: string | null;
  resumeHref?: string | null;
  languageName: string;
  strings: UiStrings;
};

const sectionLabel = (s: Section, t: UiStrings) =>
  s === 'everyone' ? t.sectionEveryone : s === 'authors' ? t.sectionAuthors : t.sectionLittle;

/** Menü grupları (Tasarım §2 Üst çubuk > Menü). Görev gerektiren bağlantılar yalnızca yetkiliye görünür. */
export function buildMenu(m: MenuInput): MenuGroupItem[] {
  const t = m.strings;
  const sel = m.selection;
  const v = m.viewer;
  const groups: MenuGroupItem[] = [
    {
      id: 'corners',
      label: t.groupCorners,
      rows: corners.map((c) => ({
        label: m.cornerNames[c],
        href: issueHref({ ...sel, corner: c }),
        selected: c === sel.corner,
      })),
    },
    {
      id: 'level',
      label: t.groupLevel,
      rows: m.levels.map((l) => ({
        label: l.name,
        href: issueHref({ ...sel, level: l.code }),
        selected: l.code === sel.level,
      })),
    },
    {
      id: 'section',
      label: t.groupSection,
      rows: m.sections.map((s) => ({
        label: sectionLabel(s, t),
        href: issueHref({ ...sel, section: s }),
        selected: s === sel.section,
      })),
    },
  ];
  const nav: MenuRowItem[] = [{ label: t.home, href: href('O-01') }];
  if (v && m.resumeHref) nav.push({ label: t.resume, href: m.resumeHref });
  nav.push({ label: m.themeTitle ? `${t.theme}: ${m.themeTitle}` : t.theme, href: href('O-02') });
  nav.push({ label: t.search, href: href('O-10') });
  nav.push({ label: t.results, href: href('O-15') });
  nav.push({ label: t.archive, href: href('O-16') });
  nav.push({ label: t.workshops, href: href('O-17') });
  nav.push({ label: t.littlePens, href: href('O-18') });
  if (v) nav.push({ label: t.badges, href: href('O-14') });
  if (v)
    nav.push({
      label: v.unreadNotifications
        ? `${t.notifications} (${v.unreadNotifications})`
        : t.notifications,
      href: href('O-13'),
    });
  groups.push({ id: 'nav', label: t.groupNav, rows: nav });

  if (v) {
    const r = new Set(v.roles);
    const work: MenuRowItem[] = [{ label: t.studio, href: href('S-01') }];
    if (r.has('editor') || r.has('board_member') || r.has('comment_moderator'))
      work.push({ label: t.reviewPanel, href: href('Y-01') });
    if (r.has('judge')) work.push({ label: t.judgePanel, href: href('J-02') });
    if (r.has('applications_board') || r.has('ustad'))
      work.push({ label: t.applicationsPanel, href: href('Y-13') });
    if (r.has('coordinator')) work.push({ label: t.shifts, href: href('Y-11') });
    work.push({ label: t.promotion, href: href('S-12') });
    if (!v.isMinor) work.push({ label: t.teacher, href: href('V-05') });
    if (v.isGuardian) work.push({ label: t.guardianPanel, href: href('V-01') });
    if (
      r.has('ustad') ||
      r.has('coordinator') ||
      r.has('safeguarding_officer') ||
      r.has('data_officer') ||
      r.has('legal_officer')
    )
      work.push({ label: t.admin, href: href('K-01') });
    groups.push({ id: 'work', label: t.groupWork, rows: work });
  }

  const account: MenuRowItem[] = [];
  if (v) account.push({ label: t.settings, href: href('H-12') });
  account.push({
    label: `${t.language}: ${m.languageName}`,
    href: v ? href('H-12') : href('H-01'),
  });
  if (v) account.push({ label: t.logout, href: '/cikis' });
  groups.push({
    id: 'account',
    label: t.groupAccount,
    rows: account,
    note: v?.otherTitles.length ? `${t.otherTitles}: ${v.otherTitles.join(', ')}` : undefined,
  });
  return groups;
}
