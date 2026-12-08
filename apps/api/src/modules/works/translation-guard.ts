import type { DB } from '@qlm/db';
import type { Kysely, Transaction } from 'kysely';
import { apiError } from '../../core/api-error';

type Db = Kysely<DB> | Transaction<DB>;

/**
 * Çeviri eserine bölüm yazmak ve göndermek yalnızca etkin üstlenme varken olur: yazar izni geri almış ya da
 * üstlenme düşmüşse yeni bölüm çevrilemez. Çeviri olmayan eserde bir şey yapmaz.
 */
export async function assertTranslationOpen(
  db: Db,
  w: { id: string; original_work_id: string | null },
): Promise<void> {
  if (!w.original_work_id) return;
  const c = await db
    .selectFrom('translation_claims')
    .select('id')
    .where('translation_work_id', '=', w.id)
    .where('status', '=', 'active')
    .executeTakeFirst();
  if (!c)
    throw apiError(
      409,
      'translation_closed',
      'Bu çeviriye yeni bölüm eklenemiyor: yazarın izni geri alındı ya da üstlenme düştü. Yayımlanmış bölümleriniz etkilenmez.',
    );
}

/** Çevirmen bölüm gönderince üstlenmenin süre sayacı sıfırlanır. */
export async function touchClaim(db: Db, workId: string, at: Date): Promise<void> {
  await db
    .updateTable('translation_claims')
    .set({ last_part_at: at })
    .where('translation_work_id', '=', workId)
    .where('status', '=', 'active')
    .execute();
}
