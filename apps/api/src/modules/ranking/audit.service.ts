import { Injectable } from '@nestjs/common';
import type {
  AuditedList,
  ExcludeDayBody,
  FlagItem,
  FlagResultBody,
  ListAudit,
  ListAuditQuery,
  ListEntryAudit,
  Recomputed,
  RecomputePublishBody,
  RerunBody,
} from '@qlm/contracts';
import type { DB } from '@qlm/db';
import type { Kysely, Transaction } from 'kysely';
import { apiError } from '../../core/api-error';
import { InjectDb } from '../../core/db.module';
import { AdminBase, uuid } from '../program/admin-base';
import { addDays, dayIn, dayStart } from '../works/rules';
import { ListService } from './list.service';
import { buildLists, type RankInput, scoreCategory } from './ranking';

const day = (d: Date) => dayIn('UTC', d);
const asDate = (s: string) => new Date(`${s}T00:00:00Z`);

/** K-08: günün listeleri, hile incelemesi (E2) ve düzeltilmiş liste. Listeye elle sıra ya da puan girilmez. */
@Injectable()
export class AuditService {
  constructor(
    private readonly base: AdminBase,
    private readonly lists: ListService,
    @InjectDb() private readonly db: Kysely<DB>,
  ) {}

  private async officer(accountId: string) {
    const r = await this.base.need(accountId, 'data_officer', 'coordinator', 'ustad');
    return { r, canEdit: r.has('data_officer'), actor: { accountId, role: r.role } };
  }
  private async writer(accountId: string) {
    const o = await this.officer(accountId);
    if (!o.canEdit)
      throw apiError(
        403,
        'forbidden',
        'Liste denetimini yalnızca veri sorumlusu yapar. Okuma yetkiniz var.',
      );
    return o.actor;
  }

  async page(accountId: string, q: ListAuditQuery): Promise<ListAudit> {
    await this.officer(accountId);
    const season = await this.base.currentSeason();
    const empty: ListAudit = {
      date: q.date ?? dayIn('Europe/Istanbul', this.base.now()),
      run: null,
      lists: [],
      flags: [],
      excludedDays: [],
      formulaVersion: null,
      seasonId: season?.id ?? null,
    };
    if (!season) return empty;
    let listDate = q.date;
    if (!listDate) {
      const last = await this.db
        .selectFrom('daily_lists as l')
        .innerJoin('categories as c', 'c.id', 'l.category_id')
        .select((eb) => eb.fn.max('l.list_date').as('d'))
        .where('c.season_id', '=', season.id)
        .executeTakeFirst();
      listDate = last?.d ? day(last.d as Date) : empty.date;
    }
    const statDate = addDays(listDate, -1);
    const rows = await this.db
      .selectFrom('daily_lists as l')
      .innerJoin('categories as c', 'c.id', 'l.category_id')
      .select([
        'l.id',
        'l.category_id',
        'l.kind',
        'l.revision',
        'l.correction_reason',
        'l.published_at',
        'c.genre_code',
        'c.level_code',
      ])
      .where('c.season_id', '=', season.id)
      .where('l.list_date', '=', asDate(listDate))
      .orderBy('c.genre_code')
      .orderBy('c.level_code')
      .orderBy('l.kind')
      .execute();
    const ids = rows.map((r) => r.id);
    const entries = ids.length
      ? await this.db
          .selectFrom('daily_list_entries as e')
          .innerJoin('works as w', 'w.id', 'e.work_id')
          .innerJoin('profiles as p', 'p.account_id', 'w.author_account_id')
          .leftJoin('work_daily_scores as s', (j) =>
            j.onRef('s.work_id', '=', 'e.work_id').on('s.stat_date', '=', asDate(statDate)),
          )
          .select([
            'e.list_id',
            'e.rank',
            'e.work_id',
            'e.score',
            'w.title',
            'p.pen_name',
            's.read_score',
            's.vote_score',
            's.continuation_score',
            's.consistency_score',
            's.inputs',
          ])
          .where('e.list_id', 'in', ids)
          .orderBy('e.rank')
          .execute()
      : [];
    const recs = ids.length
      ? await this.db
          .selectFrom('daily_list_recomputes')
          .selectAll()
          .where('list_id', 'in', ids)
          .where('published_at', 'is', null)
          .orderBy('created_at', 'desc')
          .execute()
      : [];
    const titles = new Map<string, string>();
    const recWorkIds = recs.flatMap((r) =>
      (r.entries as { workId: string }[]).map((x) => x.workId),
    );
    if (recWorkIds.length)
      for (const t of await this.db
        .selectFrom('works')
        .select(['id', 'title'])
        .where('id', 'in', recWorkIds)
        .execute())
        titles.set(t.id, t.title);

    const lists: AuditedList[] = rows.map((l) => {
      const rec = recs.find((r) => r.list_id === l.id);
      return {
        id: l.id,
        categoryId: l.category_id,
        category: `${l.genre_code}:${l.level_code}`,
        kind: l.kind as AuditedList['kind'],
        revision: l.revision,
        correctionReason: l.correction_reason,
        publishedAt: l.published_at ? new Date(l.published_at).toISOString() : null,
        entries: entries
          .filter((e) => e.list_id === l.id)
          .map(
            (e): ListEntryAudit => ({
              rank: e.rank,
              workId: e.work_id,
              title: e.title,
              penName: e.pen_name,
              score: e.score === null ? null : Number(e.score),
              read: e.read_score === null ? null : Number(e.read_score),
              vote: e.vote_score === null ? null : Number(e.vote_score),
              continuation: e.continuation_score === null ? null : Number(e.continuation_score),
              consistency: e.consistency_score === null ? null : Number(e.consistency_score),
              inputs: (e.inputs ?? {}) as ListEntryAudit['inputs'],
            }),
          ),
        recompute: rec
          ? {
              id: rec.id,
              differs: rec.differs,
              entries: (rec.entries as { rank: number; workId: string }[]).map((x) => ({
                rank: x.rank,
                workId: x.workId,
                title: titles.get(x.workId) ?? '',
              })),
            }
          : null,
      };
    });

    const flags = await this.db
      .selectFrom('fraud_flags as f')
      .leftJoin('works as w', 'w.id', 'f.work_id')
      .selectAll('f')
      .select('w.title as work_title')
      .where((eb) =>
        eb.or([
          eb('f.status', '=', 'open'),
          eb('f.reviewed_at', '>', new Date(Date.now() - 14 * 86_400_000)),
        ]),
      )
      .orderBy('f.status')
      .orderBy('f.created_at', 'desc')
      .limit(100)
      .execute();
    const excl = await this.db
      .selectFrom('season_excluded_days')
      .select(['excluded_on', 'reason'])
      .where('season_id', '=', season.id)
      .orderBy('excluded_on', 'desc')
      .limit(30)
      .execute();
    const run = await this.db
      .selectFrom('list_runs')
      .select(['status', 'attempts', 'error'])
      .where('season_id', '=', season.id)
      .where('stat_date', '=', asDate(statDate))
      .executeTakeFirst();
    const f = await this.db
      .selectFrom('ranking_formulas')
      .select('version')
      .where('season_id', '=', season.id)
      .orderBy('version', 'desc')
      .executeTakeFirst();
    return {
      date: listDate,
      run: run
        ? {
            status: run.status as 'running' | 'done' | 'failed',
            attempts: run.attempts,
            error: run.error,
          }
        : null,
      lists,
      flags: flags.map(
        (x): FlagItem => ({
          id: x.id,
          signal: x.signal as FlagItem['signal'],
          score: x.score === null ? null : Number(x.score),
          workId: x.work_id,
          workTitle: x.work_title,
          subjectType: x.subject_type as FlagItem['subjectType'],
          evidence: (x.evidence ?? {}) as Record<string, unknown>,
          status: x.status as FlagItem['status'],
          authorInvolved: x.author_involved,
          note: x.note,
          createdAt: new Date(x.created_at).toISOString(),
        }),
      ),
      excludedDays: excl.map((e) => ({ date: day(e.excluded_on), reason: e.reason })),
      formulaVersion: f?.version ?? null,
      seasonId: season.id,
    };
  }

  // ------------------------------------------------------------ hile işareti (E2)
  private async flag(id: string) {
    const f = await this.db
      .selectFrom('fraud_flags')
      .selectAll()
      .where('id', '=', uuid(id))
      .executeTakeFirst();
    if (!f) throw apiError(404, 'not_found', 'İşaret bulunamadı. Listeyi yenileyin.');
    return f;
  }

  /** İşaretin oylarını geçersiz sayar: oy, hesabın oyları ya da eserin oyları. */
  private async invalidate(
    trx: Transaction<DB>,
    f: Awaited<ReturnType<AuditService['flag']>>,
  ): Promise<number> {
    let q = trx.updateTable('votes').set({ status: 'invalid' }).where('status', '!=', 'invalid');
    if (f.subject_type === 'vote') q = q.where('id', '=', f.subject_id);
    else if (f.subject_type === 'account') q = q.where('account_id', '=', f.subject_id);
    else if (f.subject_type === 'work') q = q.where('work_id', '=', f.subject_id);
    else return 0;
    return Number((await q.executeTakeFirst()).numUpdatedRows);
  }

  async result(accountId: string, flagId: string, b: FlagResultBody) {
    const actor = await this.writer(accountId);
    const f = await this.flag(flagId);
    if (f.status !== 'open')
      throw apiError(
        409,
        'wrong_state',
        'Bu işaretin sonucu kaydedilmiş. Yeni bir karar için yeni işaret gerekir.',
      );
    await this.db.transaction().execute(async (trx) => {
      const done = await trx
        .updateTable('fraud_flags')
        .set({
          status: b.result,
          author_involved: b.result === 'confirmed' ? b.authorInvolved : null,
          reviewed_by: accountId,
          reviewed_at: new Date(),
          note: b.note,
        })
        .where('id', '=', f.id)
        .where('status', '=', 'open')
        .executeTakeFirst();
      // Eşzamanlı ikinci karar ilkini ezmez.
      if (!Number(done.numUpdatedRows))
        throw apiError(
          409,
          'wrong_state',
          'Bu işaretin sonucu kaydedilmiş. Yeni bir karar için yeni işaret gerekir.',
        );
      let invalidated = 0;
      let board: string | null = null;
      if (b.result === 'confirmed' && !b.authorInvolved)
        invalidated = await this.invalidate(trx, f);
      if (b.result === 'confirmed' && b.authorInvolved && f.work_id)
        board = await this.openBoard(trx, f, accountId);
      await this.base.audit(trx, actor, 'fraud.result', 'fraud_flag', f.id, {
        new: { result: b.result, authorInvolved: b.authorInvolved, invalidated, board },
        reason: b.note,
      });
    });
    return { ok: true as const };
  }

  private async openBoard(
    trx: Transaction<DB>,
    f: { id: string; work_id: string | null },
    by: string,
  ): Promise<string | null> {
    if (!f.work_id) return null;
    const dup = await trx
      .selectFrom('board_cases')
      .select('id')
      .where('subject_type', '=', 'work')
      .where('subject_id', '=', f.work_id)
      .where('status', '=', 'open')
      .where('reason', '=', 'other')
      .executeTakeFirst();
    if (dup) return dup.id;
    const c = await trx
      .insertInto('board_cases')
      .values({ subject_type: 'work', subject_id: f.work_id, reason: 'other', opened_by: by })
      .returning('id')
      .executeTakeFirstOrThrow();
    return c.id;
  }

  async invalidateVotes(accountId: string, flagId: string) {
    const actor = await this.writer(accountId);
    const f = await this.flag(flagId);
    if (f.subject_type === 'reading')
      throw apiError(
        409,
        'wrong_state',
        'Bu işaret okuma işaretidir; geçersiz sayılacak oy yok. Sonucu kaydedin.',
      );
    // E2: temiz çıkan işaretin oyları geçerlidir; geçersiz sayılamaz.
    if (f.status !== 'open' && f.status !== 'confirmed')
      throw apiError(
        409,
        'wrong_state',
        'Bu işaret temiz sonuçlandı; oyları geçerli sayılır. Yeni bir şüphe için yeni işaret gerekir.',
      );
    await this.db.transaction().execute(async (trx) => {
      const n = await this.invalidate(trx, f);
      await this.base.audit(trx, actor, 'vote.invalidate', 'fraud_flag', f.id, {
        new: { invalidated: n },
      });
    });
    return { ok: true as const };
  }

  async toBoard(accountId: string, flagId: string) {
    const actor = await this.writer(accountId);
    const f = await this.flag(flagId);
    if (!f.work_id)
      throw apiError(
        409,
        'wrong_state',
        'İşaretin bir eseri yok. Kurula yalnızca esere bağlı işaretler aktarılır.',
      );
    await this.db.transaction().execute(async (trx) => {
      const id = await this.openBoard(trx, f, accountId);
      await this.base.audit(trx, actor, 'fraud.to_board', 'fraud_flag', f.id, {
        new: { board: id },
      });
    });
    return { ok: true as const };
  }

  // ------------------------------------------------------------ düzeltilmiş liste (E1)
  /** Aynı girdilerle yeniden hesaplar; yayımlanmış listeye dokunmaz, fark varsa öneri olarak saklar. */
  async recompute(accountId: string, listId: string): Promise<Recomputed> {
    const actor = await this.writer(accountId);
    const l = await this.db
      .selectFrom('daily_lists as l')
      .innerJoin('categories as c', 'c.id', 'l.category_id')
      .select(['l.id', 'l.kind', 'l.list_date', 'l.category_id', 'c.season_id', 'c.min_votes'])
      .where('l.id', '=', uuid(listId))
      .executeTakeFirst();
    if (!l) throw apiError(404, 'not_found', 'Liste bulunamadı. Sayfayı yenileyin.');
    const ctx = await this.lists.context(l.season_id);
    if (!ctx) throw apiError(409, 'no_formula', 'Bu sezonun formülü yok. Yeniden hesaplanamaz.');
    const statDate = addDays(day(l.list_date), -1);
    const stored = await this.db
      .selectFrom('work_daily_scores as s')
      .innerJoin('works as w', 'w.id', 's.work_id')
      .select(['s.inputs'])
      .where('w.category_id', '=', l.category_id)
      .where('s.stat_date', '=', asDate(statDate))
      .execute();
    const rows = stored.map((s) => s.inputs as unknown as RankInput);
    const scored = scoreCategory(rows, { ...ctx.params, minVotes: l.min_votes });
    const built = buildLists(scored, dayStart(day(l.list_date), ctx.tz).getTime())[
      l.kind as 'top10'
    ];
    const cur = await this.db
      .selectFrom('daily_list_entries')
      .select(['rank', 'work_id', 'score'])
      .where('list_id', '=', l.id)
      .orderBy('rank')
      .execute();
    const next = built.map((s, i) => ({ rank: i + 1, workId: s.workId, score: s.total }));
    const differs =
      cur.length !== next.length ||
      cur.some(
        (c, i) =>
          c.work_id !== next[i]?.workId ||
          Math.abs(Number(c.score ?? 0) - (next[i]?.score ?? 0)) > 1e-5,
      );
    const rec = await this.db.transaction().execute(async (trx) => {
      const r = await trx
        .insertInto('daily_list_recomputes')
        .values({ list_id: l.id, entries: JSON.stringify(next), differs, created_by: accountId })
        .returning('id')
        .executeTakeFirstOrThrow();
      await this.base.audit(trx, actor, 'list.recompute', 'daily_list', l.id, { new: { differs } });
      return r;
    });
    return { recomputeId: rec.id, differs };
  }

  async publishRecompute(accountId: string, recomputeId: string, b: RecomputePublishBody) {
    const actor = await this.writer(accountId);
    const r = await this.db
      .selectFrom('daily_list_recomputes')
      .selectAll()
      .where('id', '=', uuid(recomputeId))
      .executeTakeFirst();
    if (!r || r.published_at)
      throw apiError(
        404,
        'not_found',
        'Yeniden hesap bulunamadı ya da yayımlanmış. Sayfayı yenileyin.',
      );
    if (!r.differs)
      throw apiError(
        409,
        'no_difference',
        'Yeniden hesap aynı sonucu verdi. Yayımlanacak bir düzeltme yok.',
      );
    const entries = r.entries as { rank: number; workId: string; score: number }[];
    await this.db.transaction().execute(async (trx) => {
      // Liste satırı kilitlenir. Bu hesaptan sonra liste başka bir düzeltmeyle yeniden yayımlandıysa eski
      // hesap yayımlanmaz (eski öneri yeni düzeltmeyi geri almasın); aynı öneri iki kez yayımlanmaz.
      const list = await trx
        .selectFrom('daily_lists')
        .select(['published_at', 'revision'])
        .where('id', '=', r.list_id)
        .forUpdate()
        .executeTakeFirstOrThrow();
      const claimed = await trx
        .updateTable('daily_list_recomputes')
        .set({ published_at: new Date() })
        .where('id', '=', r.id)
        .where('published_at', 'is', null)
        .executeTakeFirst();
      if (!Number(claimed.numUpdatedRows))
        throw apiError(
          404,
          'not_found',
          'Yeniden hesap bulunamadı ya da yayımlanmış. Sayfayı yenileyin.',
        );
      if (
        list.revision > 1 &&
        list.published_at &&
        new Date(list.published_at).getTime() > new Date(r.created_at).getTime()
      )
        throw apiError(
          409,
          'stale_recompute',
          'Liste bu hesaptan sonra yeniden yayımlandı. Listeyi aynı girdilerle yeniden hesaplayın.',
        );
      const old = await trx
        .selectFrom('daily_list_entries')
        .select(['rank', 'work_id', 'score'])
        .where('list_id', '=', r.list_id)
        .orderBy('rank')
        .execute();
      await trx.deleteFrom('daily_list_entries').where('list_id', '=', r.list_id).execute();
      if (entries.length)
        await trx
          .insertInto('daily_list_entries')
          .values(
            entries.map((e) => ({
              list_id: r.list_id,
              rank: e.rank,
              work_id: e.workId,
              score: e.score,
            })),
          )
          .execute();
      await trx
        .updateTable('daily_lists')
        .set((eb) => ({
          revision: eb('revision', '+', 1),
          correction_reason: b.reason,
          published_at: new Date(),
        }))
        .where('id', '=', r.list_id)
        .execute();
      await this.base.audit(trx, actor, 'list.correct', 'daily_list', r.list_id, {
        old: old.map((o) => ({ rank: o.rank, workId: o.work_id })),
        new: entries.map((e) => ({ rank: e.rank, workId: e.workId })),
        reason: b.reason,
      });
    });
    return { ok: true as const };
  }

  async excludeDay(accountId: string, b: ExcludeDayBody) {
    const actor = await this.writer(accountId);
    const s = await this.base.currentSeason();
    if (!s) throw apiError(409, 'no_season', 'Açık sezon yok. Önce sezonu açın.');
    await this.db.transaction().execute(async (trx) => {
      await trx
        .insertInto('season_excluded_days')
        .values({ season_id: s.id, excluded_on: b.date, reason: b.reason, marked_by: accountId })
        .onConflict((oc) => oc.doNothing())
        .execute();
      await this.base.audit(trx, actor, 'season.excluded_day', 'season', s.id, {
        new: { date: b.date },
        reason: b.reason,
      });
    });
    return { ok: true as const };
  }

  /** Başarısız toplu işi yeniden çalıştırır (yeniden deneme sayacı sıfırlanır). */
  async rerun(accountId: string, b: RerunBody) {
    const actor = await this.writer(accountId);
    const s = await this.base.currentSeason();
    if (!s) throw apiError(409, 'no_season', 'Açık sezon yok. Önce sezonu açın.');
    await this.db
      .updateTable('list_runs')
      .set({ attempts: 0 })
      .where('season_id', '=', s.id)
      .where('stat_date', '=', asDate(b.date))
      .where('status', '=', 'failed')
      .execute();
    const res = await this.lists.runLogged(s.id, b.date);
    await this.base.audit(this.db, actor, 'list.rerun', 'season', s.id, {
      new: { date: b.date, result: res },
    });
    if (res === 'failed')
      throw apiError(
        500,
        'run_failed',
        'Liste işi yine başarısız oldu. Hata ayrıntısı sayfada; sorun sürerse teknik ekibe bildirin.',
      );
    return { ok: true as const };
  }
}
