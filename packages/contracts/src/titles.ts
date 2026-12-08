import type { StaffRole } from './viewer.js';

/**
 * Üst çubuktaki unvanın önceliği: en yüksek görev gösterilir, diğerleri menüde listelenir.
 * Görev yoksa dal basamağı (crafts.rank_titles_i18n), o da yoksa "Okuyucu".
 */
export const rolePriority: StaffRole[] = [
  'ustad',
  'coordinator',
  'editor',
  'board_member',
  'applications_board',
  'judge',
  'critic',
  'safeguarding_officer',
  'data_officer',
  'legal_officer',
  'comment_moderator',
  'mentor',
  'translator_reviewer',
];

export const roleTitles: Record<string, Record<StaffRole, string>> = {
  tr: {
    ustad: 'Üstad',
    coordinator: 'Koordinatör',
    editor: 'Editör',
    board_member: 'Kurul üyesi',
    applications_board: 'Başvuru kurulu',
    judge: 'Hakem',
    critic: 'Eleştirmen',
    comment_moderator: 'Yorum moderatörü',
    data_officer: 'Veri sorumlusu',
    safeguarding_officer: 'Koruma sorumlusu',
    legal_officer: 'Hukuk sorumlusu',
    mentor: 'Mentor',
    translator_reviewer: 'Çeviri denetçisi',
  },
};
export const readerTitle: Record<string, string> = { tr: 'Okuyucu' };

/** "Serpil Özcan" → "Serpil ÖZCAN": soyadı dile göre büyük harfle (Türkçede i → İ). */
export function formatDisplayName(realName: string, locale = 'tr'): string {
  const parts = realName.trim().split(/\s+/);
  if (parts.length < 2) return realName.trim();
  const last = parts.pop() as string;
  return `${parts.join(' ')} ${last.toLocaleUpperCase(locale)}`;
}
