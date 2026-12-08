import type { AwardKind } from '@qlm/contracts';
import type { DB } from '@qlm/db';
import { sql, type Transaction } from 'kysely';
import { type Computed, placements, rankAll } from './results';

/** Sıra değişince yerini başka esere bırakan ödülün geri alma gerekçesi (kurul geri alması değildir). */
export const SUPERSEDED = 'superseded';

type Trx = Transaction<DB>;

/**
 * Kategorinin ödül yazmalarını sıraya sokar (işlem sonuna dek). İki eşzamanlı geri alma ya da geri alma ile
 * ilan birbirinin değişikliğini görmeden ödül türetirse aynı sıraya iki ödül çıkabilir.
 */
export async function lockAwards(trx: Trx, categoryId: string): Promise<void> {
  await sql`select pg_advisory_xact_lock(hashtext(${`awards:${categoryId}`}))`.execute(trx);
}

/**
 * Kategorinin ödüllerini saklı sonuçlardan yeniden türetir (E6). Kurulca geri alınan ödülün eseri ve yarışmadan
 * çıkarılan eser aday olmaz; sıradaki eser yükselir. Değişmeyen ödül yerinde kalır; yerini bırakan ödül
 * `superseded` gerekçesiyle kapanır, yenisi öncekine bağlanır. `announceAt` boşsa yeni ödüller ilansızdır.
 * Dönen değer: ödülü değişen eserler (yazarlarına bildirim için).
 */
export async function syncAwards(
  trx: Trx,
  categoryId: string,
  now: Date,
  announceAt: Date | null,
): Promise<string[]> {
  await lockAwards(trx, categoryId);
  const cr = await trx
    .selectFrom('category_results')
    .select(['season_id', 'no_award', 'announce_at'])
    .where('category_id', '=', categoryId)
    .executeTakeFirst();
  if (!cr) return [];
  // İleri tarihli ilan beklerken yükselen ödül ilandan önce okura görünmez: ilan anı ikisinden geç olanı
  if (announceAt && cr.announce_at && new Date(cr.announce_at).getTime() > announceAt.getTime())
    announceAt = new Date(cr.announce_at);
  const rows = await trx
    .selectFrom('work_results as r')
    .innerJoin('works as w', 'w.id', 'r.work_id')
    .select([
      'r.work_id',
      'r.reader_score',
      'r.reader_vote_count',
      'r.judge_score',
      'r.regularity_bonus',
      'r.combined_score',
      'r.shortlisted',
      'r.eligible',
      'r.ineligible_reason',
      'r.breakdown',
      'w.status',
    ])
    .where('r.category_id', '=', categoryId)
    .execute();
  const revokedByBoard = new Set(
    (
      await trx
        .selectFrom('awards')
        .select('work_id')
        .where('category_id', '=', categoryId)
        .where('revoked_at', 'is not', null)
        .where((eb) =>
          eb.or([eb('revoke_reason', 'is', null), eb('revoke_reason', '!=', SUPERSEDED)]),
        )
        .execute()
    ).map((r) => r.work_id),
  );
  const finalHeld = rows.some((r) => r.shortlisted);
  const computed: Computed[] = rows.map((r) => {
    const out = revokedByBoard.has(r.work_id) || r.status === 'disqualified';
    return {
      workId: r.work_id,
      readerScore: r.reader_score === null ? null : Number(r.reader_score),
      voteCount: r.reader_vote_count ?? 0,
      judgeScore: r.judge_score === null ? null : Number(r.judge_score),
      accuracyAvg: Number((r.breakdown as { accuracyAvg?: number } | null)?.accuracyAvg ?? 0),
      bonus: Number(r.regularity_bonus),
      combined: r.combined_score === null ? null : Number(r.combined_score),
      shortlisted: r.shortlisted,
      eligible: r.eligible && !out,
      reason: null,
      rank: null,
      tie: false,
    };
  });
  rankAll(computed, finalHeld);
  const want = placements(computed, { finalHeld, noAward: cr.no_award });
  const desired = new Set<string>();
  for (const [w, ks] of want) for (const k of ks) desired.add(`${k}|${w}`);

  const active = await trx
    .selectFrom('awards')
    .select(['id', 'kind', 'work_id'])
    .where('category_id', '=', categoryId)
    .where('revoked_at', 'is', null)
    .execute();
  const have = new Set(active.map((a) => `${a.kind}|${a.work_id}`));
  const changed = new Set<string>();
  const freed = new Map<string, string>();
  for (const a of active)
    if (!desired.has(`${a.kind}|${a.work_id}`)) {
      await trx
        .updateTable('awards')
        .set({ revoked_at: now, revoke_reason: SUPERSEDED })
        .where('id', '=', a.id)
        .execute();
      freed.set(a.kind, a.id);
      changed.add(a.work_id);
    }
  // Aynı türde kurulca geri alınmış ödül varsa yükselen ödül ona bağlanır
  const lastRevoked = await trx
    .selectFrom('awards')
    .select(['id', 'kind'])
    .where('category_id', '=', categoryId)
    .where('revoked_at', 'is not', null)
    .orderBy('revoked_at', 'desc')
    .execute();
  for (const key of desired) {
    if (have.has(key)) continue;
    const [kind, workId] = key.split('|') as [AwardKind, string];
    const from = freed.get(kind) ?? lastRevoked.find((x) => x.kind === kind)?.id ?? null;
    await trx
      .insertInto('awards')
      .values({
        season_id: cr.season_id,
        category_id: categoryId,
        kind,
        work_id: workId,
        announced_at: announceAt,
        promoted_from: from,
      })
      .execute();
    changed.add(workId);
  }
  return [...changed];
}
