import type { DB } from '@qlm/db';
import type { Kysely } from 'kysely';

export const DAY_MS = 86_400_000;

/**
 * İtiraz süresi (C5): kararın ya da yaptırımın sezonundaki `seasons.appeal_days`. Eser sezonu
 * bilinmiyorsa kararın verildiği tarihte yürürlükte olan sezon, o da yoksa en son sezon, o da yoksa 7 gün.
 * Süre bir kez burada hesaplanır; S-06, H-15 ve S-11 aynı yardımcıyı kullanır.
 */
export async function appealWindow(
  db: Kysely<DB>,
  seasonId: string | null,
  decidedAt: Date,
): Promise<{ days: number; until: Date }> {
  let row: { appeal_days: number } | undefined;
  if (seasonId)
    row = await db
      .selectFrom('seasons')
      .select('appeal_days')
      .where('id', '=', seasonId)
      .executeTakeFirst();
  if (!row)
    row = await db
      .selectFrom('seasons')
      .select('appeal_days')
      .where((eb) =>
        eb.or([eb('writing_starts_at', 'is', null), eb('writing_starts_at', '<=', decidedAt)]),
      )
      .orderBy('season_year', 'desc')
      .limit(1)
      .executeTakeFirst();
  if (!row)
    row = await db
      .selectFrom('seasons')
      .select('appeal_days')
      .orderBy('season_year', 'desc')
      .limit(1)
      .executeTakeFirst();
  const days = row?.appeal_days ?? 7;
  return { days, until: new Date(new Date(decidedAt).getTime() + days * DAY_MS) };
}

/** Yaptırımın sezonu: konusu bir eserse eserin sezonu, değilse null (tarihe göre sezon seçilir). */
export async function sanctionSeasonId(
  db: Kysely<DB>,
  s: { subject_type: string | null; subject_id: string | null },
): Promise<string | null> {
  if (s.subject_type !== 'work' || !s.subject_id) return null;
  const w = await db
    .selectFrom('works')
    .select('season_id')
    .where('id', '=', s.subject_id)
    .executeTakeFirst();
  return w?.season_id ?? null;
}
