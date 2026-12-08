import type { DB } from '@qlm/db';
import type { Kysely, Transaction } from 'kysely';
import { apiError } from '../../core/api-error';

type Db = Transaction<DB> | Kysely<DB>;

/** Veritabanı tetikleyicisinin hata kodlarını yazara anlaşılır iki cümleye çevirir. */
export function mapDbError(e: unknown): never {
  const m = (e as { message?: string }).message ?? '';
  const known: Record<string, [number, string, string]> = {
    contributor_not_adult: [
      422,
      'not_adult',
      'Ortak eser yalnızca yetişkin hesaplar arasında yazılır. Çocuk hesapları katkıcı olamaz.',
    ],
    contributor_work_kind: [
      422,
      'work_kind',
      'Küçük Kalemler ve çeviri eserlerinde ortak eser olmaz. Bu eser yalnız bir hesapla yazılır.',
    ],
    contributor_no_craft: [
      422,
      'no_craft',
      'Seçilen rol için hesabın o dalda basamağı yok. Hesabın dallarından birini seçin.',
    ],
    contributor_limit: [
      409,
      'limit',
      'Bir eserde en çok üç kişi olur. Önce bir katkıcıyı çıkarın.',
    ],
    contributor_participation: [
      409,
      'participation',
      'Bu katkıcının bu sezondaki katılım hakkı dolu. Başka bir eserde yer alıyor.',
    ],
    contributor_shares: [
      422,
      'shares',
      'Paylar toplamı yüzde yüz olmalı ve yanıt bekleyen davet kalmamalı.',
    ],
    contributors_locked: [
      409,
      'locked',
      'Paylar ilk gönderimde kilitlendi. Değişiklik için koordinatöre başvurun.',
    ],
  };
  for (const [k, [status, code, text]] of Object.entries(known))
    if (m.includes(k)) throw apiError(status, code, text);
  throw e;
}

/**
 * Gönderimde çağrılır (işlemin içinde). Ortak eser değilse hiçbir şey yapmaz. Ortak eserde herkes kabul etmiş,
 * paylar yüzde yüz ve her katkıcının katılım hakkı hâlâ boş olmalı; sonra paylar kilitlenir (idempotent).
 */
export async function assertContributorsReady(trx: Db, workId: string, now: Date): Promise<void> {
  const rows = await trx
    .selectFrom('work_contributors')
    .select(['is_lead', 'status', 'share_bp', 'shares_locked_at'])
    .where('work_id', '=', workId)
    .where('status', 'in', ['invited', 'accepted'])
    .execute();
  if (!rows.some((r) => !r.is_lead)) return;
  if (rows.some((r) => r.status === 'invited'))
    throw apiError(
      409,
      'contributors_pending',
      'Bazı katkıcılar daveti henüz yanıtlamadı. Yanıtlarını bekleyin ya da daveti geri çekin.',
    );
  if (rows.reduce((n, r) => n + r.share_bp, 0) !== 10000)
    throw apiError(
      422,
      'shares',
      'Paylar toplamı yüzde yüz değil. Payları düzeltip yeniden deneyin.',
    );
  if (rows.every((r) => r.shares_locked_at)) return;
  try {
    await trx
      .updateTable('work_contributors')
      .set({ shares_locked_at: now })
      .where('work_id', '=', workId)
      .where('status', '=', 'accepted')
      .where('shares_locked_at', 'is', null)
      .execute();
  } catch (e) {
    mapDbError(e);
  }
}
