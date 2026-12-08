import type { DB } from '@qlm/db';
import type { Kysely, Transaction } from 'kysely';

/**
 * Eserin düzeyini değiştirir ve kategorisini yeni düzeyin kategorisine taşır (E1: düzey değişikliğiyle
 * kategori değiştiren eser yeni kategoride hesaplanır). Yalnızca düzey değişirse eser eski düzeyin
 * köşesinde, listesinde ve rastgele önerisinde kalır; yaşa göre kısıtlı eser alt düzey okuruna görünür.
 * `from` verilirse yalnızca eser hâlâ o düzeydeyse değiştirir (itirazla geri alma).
 */
export async function moveLevel(
  db: Kysely<DB> | Transaction<DB>,
  workId: string,
  level: string,
  from?: string,
): Promise<void> {
  const w = await db
    .selectFrom('works')
    .select(['level_code', 'category_id'])
    .where('id', '=', workId)
    .executeTakeFirst();
  if (!w || (from !== undefined && w.level_code !== from)) return;
  let categoryId: string | null = w.category_id;
  if (w.category_id) {
    const old = await db
      .selectFrom('categories')
      .select(['season_id', 'genre_code', 'section', 'language_code'])
      .where('id', '=', w.category_id)
      .executeTakeFirstOrThrow();
    const next = await db
      .selectFrom('categories')
      .select('id')
      .where('season_id', '=', old.season_id)
      .where('genre_code', '=', old.genre_code)
      .where('section', '=', old.section)
      .where('language_code', '=', old.language_code)
      .where('level_code', '=', level as never)
      .executeTakeFirst();
    // Yeni düzeyin kategorisi yoksa eser hiçbir listeye girmez (eski düzeyin listesinde kalmaz).
    categoryId = next?.id ?? null;
  }
  await db
    .updateTable('works')
    .set({ level_code: level as never, category_id: categoryId })
    .where('id', '=', workId)
    .execute();
}
