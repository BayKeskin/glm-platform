import type { MissingExpert } from '@qlm/contracts';
import type { DB } from '@qlm/db';
import type { Kysely } from 'kysely';

export type CategoryKey = { id: string; level_code: string; language_code: string };

/**
 * Kategorinin uzman editör durumu (F1). Her kategoride dilinde editör ve ayet-hadis için ilahiyat
 * editörü gerekir; ilkokul ve ortaokulda ayrıca pedagoji editörü.
 */
export async function categoryExperts(
  db: Kysely<DB>,
  seasonId: string,
  cats: CategoryKey[],
): Promise<Map<string, { editorCount: number; missing: MissingExpert[] }>> {
  const now = new Date();
  const editors = await db
    .selectFrom('staff_roles')
    .select(['language_code', 'specialties'])
    .where('role', '=', 'editor')
    .where('revoked_at', 'is', null)
    .where((eb) => eb.or([eb('valid_until', 'is', null), eb('valid_until', '>', now)]))
    .where((eb) => eb.or([eb('season_id', 'is', null), eb('season_id', '=', seasonId)]))
    .execute();
  const out = new Map<string, { editorCount: number; missing: MissingExpert[] }>();
  for (const c of cats) {
    const mine = editors.filter((e) => !e.language_code || e.language_code === c.language_code);
    const missing: MissingExpert[] = [];
    if (!mine.length) missing.push('editor');
    if (
      ['primary', 'middle'].includes(c.level_code) &&
      !mine.some((e) => e.specialties.includes('pedagogy'))
    )
      missing.push('pedagogy');
    if (!mine.some((e) => e.specialties.includes('theology'))) missing.push('theology');
    out.set(c.id, { editorCount: mine.length, missing });
  }
  return out;
}
