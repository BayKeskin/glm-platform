import { Injectable, NotFoundException } from '@nestjs/common';
import type { LibraryItem, LibraryPage, Ok } from '@qlm/contracts';
import { apiError } from '../../core/api-error';
import { cornerOf, i18n, nn, ReaderBase } from './reader-base';

const empty = (workId: string): LibraryItem => ({
  workId,
  available: false,
  title: null,
  penName: null,
  corner: null,
  levelName: null,
  partNo: null,
  vote: null,
});

/** D5 engelleme, D6 takip ve okuma listesi, O-11 kitaplık. */
@Injectable()
export class ShelfService {
  constructor(private readonly base: ReaderBase) {}

  // ---- takip ve okuma listesi
  private async requireWork(workId: string, viewerId: string) {
    const w = await this.base.db
      .selectFrom('reader_parts')
      .select('level_code')
      .where('work_id', '=', workId)
      .limit(1)
      .executeTakeFirst();
    if (!w) throw new NotFoundException();
    await this.base.requireLevel(w.level_code as string, viewerId);
  }

  async follow(workId: string, viewerId: string, on: boolean): Promise<Ok> {
    if (on) {
      await this.requireWork(workId, viewerId);
      await this.base.db
        .insertInto('follows')
        .values({ account_id: viewerId, work_id: workId })
        .onConflict((oc) => oc.doNothing())
        .execute();
    } else {
      await this.base.db
        .deleteFrom('follows')
        .where('account_id', '=', viewerId)
        .where('work_id', '=', workId)
        .execute();
    }
    return { ok: true };
  }

  async readingList(workId: string, viewerId: string, on: boolean): Promise<Ok> {
    if (on) {
      await this.requireWork(workId, viewerId);
      await this.base.db
        .insertInto('reading_list_items')
        .values({ account_id: viewerId, work_id: workId })
        .onConflict((oc) => oc.doNothing())
        .execute();
    } else {
      await this.base.db
        .deleteFrom('reading_list_items')
        .where('account_id', '=', viewerId)
        .where('work_id', '=', workId)
        .execute();
    }
    return { ok: true };
  }

  // ---- engelleme: yalnızca engelleyenin gördüğü yorumları süzer, karşı tarafa bildirilmez
  async block(penName: string, viewerId: string, on: boolean): Promise<Ok> {
    const p = await this.base.db
      .selectFrom('reader_profiles')
      .select('account_id')
      .where('pen_name', '=', penName)
      .executeTakeFirst();
    if (!p) throw new NotFoundException();
    const target = p.account_id as string;
    if (target === viewerId)
      throw apiError(
        400,
        'validation',
        'Kendi yorumlarınızı gizleyemezsiniz. Başka bir kullanıcı seçin.',
      );
    if (on)
      await this.base.db
        .insertInto('account_blocks')
        .values({ blocker_account_id: viewerId, blocked_account_id: target })
        .onConflict((oc) => oc.doNothing())
        .execute();
    else
      await this.base.db
        .deleteFrom('account_blocks')
        .where('blocker_account_id', '=', viewerId)
        .where('blocked_account_id', '=', target)
        .execute();
    return { ok: true };
  }

  // ---- kitaplık
  /** Eser kimliklerinden kart bilgisi; yayında olmayan eser için null. */
  private async describe(workIds: string[], viewerId: string) {
    const out = new Map<string, LibraryItem>();
    if (!workIds.length) return out;
    const allowed = await this.base.allowedLevels(viewerId);
    const rows = await this.base.db
      .selectFrom('reader_parts')
      .select(['work_id', 'work_title', 'pen_name', 'genre_code', 'level_code', 'part_no'])
      .distinctOn('work_id')
      .where('work_id', 'in', workIds)
      .orderBy('work_id')
      .orderBy('part_no')
      .execute();
    const levels = await this.base.db.selectFrom('levels').select(['code', 'name_i18n']).execute();
    for (const r of rows.map(nn)) {
      if (!allowed.includes(r.level_code)) continue;
      out.set(r.work_id, {
        workId: r.work_id,
        available: true,
        title: r.work_title,
        penName: r.pen_name,
        corner: cornerOf(r.genre_code),
        levelName: i18n(levels.find((l) => l.code === r.level_code)?.name_i18n),
        partNo: null,
        vote: null,
      });
    }
    return out;
  }

  async library(viewerId: string): Promise<LibraryPage> {
    const { db } = this.base;
    const [follows, list, votes, progress] = await Promise.all([
      db
        .selectFrom('follows')
        .select('work_id')
        .where('account_id', '=', viewerId)
        .orderBy('created_at', 'desc')
        .limit(100)
        .execute(),
      db
        .selectFrom('reading_list_items')
        .select('work_id')
        .where('account_id', '=', viewerId)
        .orderBy('added_at', 'desc')
        .limit(100)
        .execute(),
      db
        .selectFrom('votes')
        .leftJoin('reader_parts', 'reader_parts.part_id', 'votes.part_id')
        .select([
          'votes.work_id',
          'votes.kind',
          'votes.q_theme',
          'votes.q_thought',
          'votes.q_recommend',
          'reader_parts.part_no',
        ])
        .where('votes.account_id', '=', viewerId)
        .orderBy('votes.created_at', 'desc')
        .limit(100)
        .execute(),
      db
        .selectFrom('reading_progress as rp')
        .innerJoin('reader_parts as p', 'p.part_id', 'rp.part_id')
        .select(['p.work_id', 'p.part_no', 'rp.verified_read', 'rp.updated_at'])
        .where('rp.account_id', '=', viewerId)
        .orderBy('rp.updated_at', 'desc')
        .orderBy('p.part_no', 'desc')
        .limit(200)
        .execute(),
    ]);

    // Okumaya devam: eser başına en son hareket; doğrulanmışsa sonraki bölüm, değilse aynı bölüm.
    const latest = new Map<string, { partNo: number; verified: boolean }>();
    for (const r of progress)
      if (!latest.has(r.work_id as string))
        latest.set(r.work_id as string, {
          partNo: r.part_no as number,
          verified: r.verified_read,
        });
    const continueIds = [...latest.keys()].slice(0, 30);
    const partNos = continueIds.length
      ? await db
          .selectFrom('reader_parts')
          .select(['work_id', 'part_no'])
          .where('work_id', 'in', continueIds)
          .execute()
      : [];

    const ids = [
      ...new Set([
        ...continueIds,
        ...follows.map((f) => f.work_id),
        ...list.map((l) => l.work_id),
        ...votes.map((v) => v.work_id),
      ]),
    ];
    const cards = await this.describe(ids, viewerId);
    const card = (id: string) => cards.get(id) ?? empty(id);

    const cont: LibraryItem[] = [];
    for (const id of continueIds) {
      const c = cards.get(id);
      const l = latest.get(id);
      if (!c || !l) continue;
      const nos = partNos
        .filter((p) => p.work_id === id)
        .map((p) => p.part_no as number)
        .sort((a, b) => a - b);
      const next = l.verified ? nos.find((n) => n > l.partNo) : l.partNo;
      if (next === undefined) continue; // sonuna kadar okunmuş
      cont.push({ ...c, partNo: next });
    }

    return {
      continue: cont.slice(0, 12),
      following: follows.map((f) => card(f.work_id)),
      list: list.map((l) => card(l.work_id)),
      voted: votes.map((v) => ({
        ...card(v.work_id),
        partNo: v.part_no as number | null,
        vote: {
          like: v.kind === 'like',
          theme: v.q_theme,
          thought: v.q_thought,
          recommend: v.q_recommend,
        },
      })),
      downloads: [],
    };
  }
}
