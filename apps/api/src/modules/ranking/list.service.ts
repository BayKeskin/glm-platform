import { Injectable, Logger } from '@nestjs/common';
import type { DB } from '@qlm/db';
import { type Kysely, type SqlBool, sql } from 'kysely';
import { InjectDb } from '../../core/db.module';
import { AdminBase } from '../program/admin-base';
import { readFormula, readRules } from '../program/rules.service';
import { addDays, computeCadence, dayIn, dayStart } from '../works/rules';
import {
  buildLists,
  type ListKindName,
  type RankInput,
  type RankParams,
  type Scored,
  scoreCategory,
} from './ranking';

const DAY = 86_400_000;
const MAX_ATTEMPTS = 5;

export type SeasonCtx = {
  id: string;
  tz: string;
  rules: ReturnType<typeof readRules>;
  formulaId: string;
  params: RankParams;
  lookback: number;
};

/**
 * E1 günlük liste hesabı. Gün kapanınca (programın saat dilimine göre) her bölümün günlük toplamları,
 * her eserin dört bileşeni ve kategori listeleri çıkarılır; girdiler puanla birlikte saklanır.
 * Hiçbir yerde elle sıralama ya da puan girişi yoktur.
 */
@Injectable()
export class ListService {
  private readonly log = new Logger('Liste');
  constructor(
    private readonly base: AdminBase,
    @InjectDb() private readonly db: Kysely<DB>,
  ) {}

  async context(seasonId: string): Promise<SeasonCtx | null> {
    const s = await this.base.season(seasonId);
    const f = await this.db
      .selectFrom('ranking_formulas')
      .selectAll()
      .where('season_id', '=', s.id)
      .orderBy('version', 'desc')
      .executeTakeFirst();
    if (!f) return null;
    const fm = readFormula(f);
    const rules = readRules(s.rules);
    return {
      id: s.id,
      tz: s.tz,
      rules,
      formulaId: f.id,
      lookback: fm.lookbackDays,
      params: {
        wReads: fm.wVerifiedReads,
        wVotes: fm.wVotes,
        wContinuation: fm.wContinuation,
        wConsistency: fm.wConsistency,
        bonusPct: rules.consistencyBonusPct,
        minVotes: 1,
      },
    };
  }

  // ------------------------------------------------------------ bölüm günlük toplamları
  /** Günün bölüm toplamları. Aynı gün yeniden çağrılırsa üzerine yazar (aynı girdi, aynı sonuç). */
  async ensureStats(ctx: SeasonCtx, day: string): Promise<void> {
    const from = dayStart(day, ctx.tz);
    const to = dayStart(addDays(day, 1), ctx.tz);
    const parts = await this.db
      .selectFrom('work_parts as p')
      .innerJoin('works as w', 'w.id', 'p.work_id')
      .innerJoin('part_revisions as r', 'r.id', 'p.published_revision_id')
      .select(['p.id', 'p.work_id', 'p.part_no', 'r.word_count'])
      .where('w.season_id', '=', ctx.id)
      .where('p.status', '=', 'published')
      .where('p.published_at', '<', to)
      .execute();
    if (!parts.length) return;
    // 300 kelimenin altındaki bölüm o günün puanına sayılmaz (K-05: bölüm alt sınırı).
    const counted = parts.filter((p) => p.word_count >= ctx.rules.minPartWords);
    const ids = counted.map((p) => p.id);
    if (!ids.length) return;
    const badge = sql<number>`COALESCE((SELECT max(b.vote_weight) FROM account_badges ab JOIN badges b ON b.code = ab.badge_code
                              WHERE ab.account_id = rp.account_id AND ab.season_id = ${ctx.id}), 1)`;
    const flagged = sql<SqlBool>`NOT EXISTS (SELECT 1 FROM fraud_flags f WHERE f.subject_type = 'account' AND f.subject_id = rp.account_id
                         AND f.status IN ('open', 'confirmed'))`;
    const reads = await this.db
      .selectFrom('reading_progress as rp')
      .select(['rp.part_id', sql<string>`count(*)`.as('n'), sql<string>`sum(${badge})`.as('w')])
      .where('rp.part_id', 'in', ids)
      .where('rp.verified_read', '=', true)
      .where('rp.verified_at', '>=', from)
      .where('rp.verified_at', '<', to)
      .where(flagged)
      .groupBy('rp.part_id')
      .execute();
    const votes = await this.db
      .selectFrom('votes as v')
      .select([
        'v.part_id',
        sql<string>`count(*)`.as('n'),
        sql<string>`sum(CASE WHEN v.kind = 'like' THEN 1.0 ELSE (v.q_theme + v.q_thought + v.q_recommend) / 15.0 END * v.weight)
                    / NULLIF(sum(v.weight), 0)`.as('avg'),
      ])
      .where('v.part_id', 'in', ids)
      .where('v.status', '=', 'valid')
      // E1: şüpheli işaretli hesabın oyu da okuması gibi hesaba katılmaz (işaret açık ya da doğrulanmış).
      .where(
        sql<SqlBool>`NOT EXISTS (SELECT 1 FROM fraud_flags f WHERE f.subject_type = 'account' AND f.subject_id = v.account_id
                     AND f.status IN ('open', 'confirmed'))`,
      )
      .where('v.created_at', '>=', from)
      .where('v.created_at', '<', to)
      .groupBy('v.part_id')
      .execute();
    const rByPart = new Map(reads.map((r) => [r.part_id, r]));
    const vByPart = new Map(votes.map((v) => [v.part_id, v]));
    const byWork = new Map<string, typeof parts>();
    for (const p of parts) byWork.set(p.work_id, [...(byWork.get(p.work_id) ?? []), p]);

    for (const p of counted) {
      let cont: number | null = null;
      if (p.part_no > 1) {
        const prev = (byWork.get(p.work_id) ?? []).find((x) => x.part_no === p.part_no - 1);
        if (prev) {
          const r = await sql<{ prev: string; both: string }>`
            SELECT count(*) AS prev,
                   count(*) FILTER (WHERE EXISTS (SELECT 1 FROM reading_progress c WHERE c.account_id = a.account_id
                                    AND c.part_id = ${p.id} AND c.verified_read AND c.verified_at < ${to})) AS both
            FROM reading_progress a WHERE a.part_id = ${prev.id} AND a.verified_read AND a.verified_at < ${to}
              AND NOT EXISTS (SELECT 1 FROM fraud_flags f WHERE f.subject_type = 'account' AND f.subject_id = a.account_id
                              AND f.status IN ('open', 'confirmed'))`.execute(this.db);
          const row = r.rows[0];
          if (row && Number(row.prev) > 0) cont = Number(row.both) / Number(row.prev);
        }
      }
      const rd = rByPart.get(p.id);
      const vt = vByPart.get(p.id);
      await this.db
        .insertInto('part_daily_stats')
        .values({
          part_id: p.id,
          stat_date: day,
          verified_readers: Number(rd?.n ?? 0),
          weighted_readers: Number(rd?.w ?? 0),
          vote_count: Number(vt?.n ?? 0),
          vote_avg: vt?.avg === null || vt?.avg === undefined ? null : Number(vt.avg),
          continuation_rate: cont,
        })
        .onConflict((oc) =>
          oc.columns(['part_id', 'stat_date']).doUpdateSet((eb) => ({
            verified_readers: eb.ref('excluded.verified_readers'),
            weighted_readers: eb.ref('excluded.weighted_readers'),
            vote_count: eb.ref('excluded.vote_count'),
            vote_avg: eb.ref('excluded.vote_avg'),
            continuation_rate: eb.ref('excluded.continuation_rate'),
          })),
        )
        .execute();
    }
  }

  // ------------------------------------------------------------ üç gün kuralı
  /**
   * `works.listed` işçisi: bölümlü, devam eden eserlerde üst üste `maxMissedDays` boş gün eseri listeden
   * çıkarır; yeni bölüm gelince geri alır. Yalnızca bu kuralla çıkarılanlara (`three_day`) dokunur.
   */
  async refreshListed(
    ctx: SeasonCtx,
    day: string,
  ): Promise<{ delisted: number; relisted: number }> {
    const works = await this.db
      .selectFrom('works')
      .select(['id', 'listed', 'delist_reason'])
      .where('season_id', '=', ctx.id)
      .where('is_serial', '=', true)
      .where('status', '=', 'active')
      .execute();
    if (!works.length) return { delisted: 0, relisted: 0 };
    const excluded = await this.db
      .selectFrom('season_excluded_days')
      .select('excluded_on')
      .where('season_id', '=', ctx.id)
      .execute();
    const ex = new Set(excluded.map((e) => dayIn('UTC', e.excluded_on)));
    const parts = await this.db
      .selectFrom('work_parts')
      .select(['work_id', 'first_submitted_at', 'scheduled_for', 'status'])
      .where(
        'work_id',
        'in',
        works.map((w) => w.id),
      )
      .execute();
    let delisted = 0;
    let relisted = 0;
    for (const w of works) {
      const days = parts
        .filter((p) => p.work_id === w.id)
        .map((p) => p.first_submitted_at ?? (p.status === 'scheduled' ? p.scheduled_for : null))
        .filter((d): d is Date => !!d)
        .map((d) => dayIn(ctx.tz, d));
      const c = computeCadence({
        today: addDays(day, 1),
        pace: 'daily',
        submissionDays: days,
        excluded: ex,
        rules: { weeklyBreak: ctx.rules.weeklyBreak, maxMissedDays: ctx.rules.maxMissedDays },
      }).cadence;
      if (!c) continue;
      if (c.delisted && w.listed) {
        await this.db
          .updateTable('works')
          .set({ listed: false, delist_reason: 'three_day' })
          .where('id', '=', w.id)
          .execute();
        delisted++;
      } else if (!c.delisted && !w.listed && w.delist_reason === 'three_day') {
        await this.db
          .updateTable('works')
          .set({ listed: true, delist_reason: null })
          .where('id', '=', w.id)
          .execute();
        relisted++;
      }
    }
    return { delisted, relisted };
  }

  // ------------------------------------------------------------ girdiler
  /** Kategori başına girdi satırları (pencere toplamları). `day` hesaplanan gündür. */
  async inputs(
    ctx: SeasonCtx,
    day: string,
  ): Promise<Map<string, { rows: RankInput[]; minVotes: number }>> {
    const start = addDays(day, -(ctx.lookback - 1));
    const to = dayStart(addDays(day, 1), ctx.tz);
    const cats = await this.db
      .selectFrom('categories')
      .select(['id', 'min_votes'])
      .where('season_id', '=', ctx.id)
      .where('is_open', '=', true)
      .execute();
    const works = await this.db
      .selectFrom('works as w')
      .select([
        'w.id',
        'w.category_id',
        'w.is_serial',
        'w.status',
        'w.listed',
        'w.is_noncompeting',
        'w.first_published_at',
      ])
      .where('w.season_id', '=', ctx.id)
      .where('w.category_id', 'is not', null)
      .where('w.status', 'in', ['active', 'completed', 'incomplete'])
      .execute();
    if (!works.length) return new Map();
    const parts = await this.db
      .selectFrom('work_parts as p')
      .leftJoin('part_revisions as r', 'r.id', 'p.published_revision_id')
      .select([
        'p.id',
        'p.work_id',
        'p.status',
        'p.published_at',
        'p.first_submitted_at',
        'p.scheduled_for',
        'r.word_count',
      ])
      .where(
        'p.work_id',
        'in',
        works.map((w) => w.id),
      )
      .execute();
    const stats = await this.db
      .selectFrom('part_daily_stats')
      .selectAll()
      .where(
        'part_id',
        'in',
        parts.map((p) => p.id),
      )
      .where('stat_date', '>=', new Date(`${start}T00:00:00Z`))
      .where('stat_date', '<=', new Date(`${day}T00:00:00Z`))
      .execute();
    const excluded = await this.db
      .selectFrom('season_excluded_days')
      .select('excluded_on')
      .where('season_id', '=', ctx.id)
      .execute();
    const ex = new Set(excluded.map((e) => dayIn('UTC', e.excluded_on)));

    const out = new Map<string, { rows: RankInput[]; minVotes: number }>();
    for (const c of cats) out.set(c.id, { rows: [], minVotes: c.min_votes });
    for (const w of works) {
      const bucket = out.get(w.category_id as string);
      if (!bucket) continue;
      const mine = parts.filter((p) => p.work_id === w.id);
      const published = mine.filter(
        (p) => p.status === 'published' && p.published_at && new Date(p.published_at) < to,
      );
      const counted = published.filter((p) => (p.word_count ?? 0) >= ctx.rules.minPartWords);
      const st = stats.filter((s) => counted.some((p) => p.id === s.part_id));
      const reads = st.reduce((a, s) => a + Number(s.weighted_readers), 0);
      const vc = st.reduce((a, s) => a + s.vote_count, 0);
      const vsum = st.reduce(
        (a, s) => a + (s.vote_avg === null ? 0 : Number(s.vote_avg) * s.vote_count),
        0,
      );
      const conts = st
        .map((s) => s.continuation_rate)
        .filter((x): x is string => x !== null)
        .map(Number);
      const days = mine
        .map((p) => p.first_submitted_at ?? (p.status === 'scheduled' ? p.scheduled_for : null))
        .filter((d): d is Date => !!d)
        .map((d) => dayIn(ctx.tz, d));
      const cad = w.is_serial
        ? computeCadence({
            today: addDays(day, 1),
            pace: 'daily',
            submissionDays: days,
            excluded: ex,
            rules: { weeklyBreak: ctx.rules.weeklyBreak, maxMissedDays: ctx.rules.maxMissedDays },
          })
        : null;
      const missed = cad ? [...cad.missed].filter((d) => d >= start && d <= day).length : 0;
      const firstSub = days.length
        ? Math.min(
            ...mine.map((p) =>
              p.first_submitted_at ? new Date(p.first_submitted_at).getTime() : Infinity,
            ),
          )
        : Infinity;
      bucket.rows.push({
        workId: w.id,
        reads,
        voteCount: vc,
        voteAvg: vc > 0 ? vsum / vc : null,
        continuation: conts.length ? conts.reduce((a, b) => a + b, 0) / conts.length : null,
        missedDays: missed,
        windowDays: ctx.lookback,
        serial: w.is_serial,
        eligible: w.listed && !w.is_noncompeting && counted.length > 0,
        submittedAt: Number.isFinite(firstSub)
          ? firstSub
          : w.first_published_at
            ? new Date(w.first_published_at).getTime()
            : 0,
        firstPublishedAt: w.first_published_at ? new Date(w.first_published_at).getTime() : null,
      });
    }
    return out;
  }

  // ------------------------------------------------------------ günün işi
  /**
   * `day` (hesaplanan gün) için bütün kategorilerde listeleri üretir ve yayımlar (list_date = ertesi gün).
   * Var olan listeye dokunmaz; düzeltme yalnızca K-08'den gerekçeyle yapılır.
   */
  async runDay(seasonId: string, day: string): Promise<{ lists: number }> {
    const ctx = await this.context(seasonId);
    if (!ctx) return { lists: 0 };
    for (let k = ctx.lookback - 1; k >= 0; k--) await this.ensureStats(ctx, addDays(day, -k));
    await this.refreshListed(ctx, day);
    const byCat = await this.inputs(ctx, day);
    const listDate = addDays(day, 1);
    const listStart = dayStart(listDate, ctx.tz).getTime();
    let made = 0;
    for (const [categoryId, { rows, minVotes }] of byCat) {
      const scored = scoreCategory(rows, { ...ctx.params, minVotes });
      const inputsBy = new Map(rows.map((r) => [r.workId, r]));
      await this.db.transaction().execute(async (trx) => {
        for (const s of scored) {
          const vals = {
            formula_id: ctx.formulaId,
            read_score: s.read,
            vote_score: s.vote,
            continuation_score: s.continuation,
            consistency_score: s.consistency,
            total_score: s.total,
            eligible: s.eligible,
            inputs: JSON.stringify(inputsBy.get(s.workId)),
          };
          await trx
            .insertInto('work_daily_scores')
            .values({ work_id: s.workId, stat_date: day, ...vals })
            .onConflict((oc) => oc.columns(['work_id', 'stat_date']).doUpdateSet(vals))
            .execute();
        }
        const lists = buildLists(scored, listStart);
        for (const kind of Object.keys(lists) as ListKindName[]) {
          const made1 = await trx
            .insertInto('daily_lists')
            .values({
              category_id: categoryId,
              list_date: listDate,
              kind,
              formula_id: ctx.formulaId,
              published_at: new Date(),
            })
            .onConflict((oc) => oc.doNothing())
            .returning('id')
            .executeTakeFirst();
          if (!made1) continue;
          made++;
          const entries = lists[kind];
          if (entries.length)
            await trx
              .insertInto('daily_list_entries')
              .values(
                entries.map((e, i) => ({
                  list_id: made1.id,
                  rank: i + 1,
                  work_id: e.workId,
                  score: e.total,
                })),
              )
              .execute();
          if (kind === 'top10') await this.notifyEntries(trx, made1.id, entries, listDate);
        }
      });
    }
    return { lists: made };
  }

  /** Listeye giren eserin yazarına bildirim (E1 adım 5). */
  private async notifyEntries(
    trx: Kysely<DB>,
    listId: string,
    entries: Scored[],
    listDate: string,
  ) {
    if (!entries.length) return;
    const rows = await trx
      .selectFrom('works')
      .select(['id', 'title', 'author_account_id'])
      .where(
        'id',
        'in',
        entries.map((e) => e.workId),
      )
      .execute();
    if (!rows.length) return;
    await trx
      .insertInto('notifications')
      .values(
        rows.map((w) => ({
          account_id: w.author_account_id,
          kind: 'list_entry',
          channel: 'in_app' as const,
          payload: JSON.stringify({ workId: w.id, workTitle: w.title, date: listDate }),
          sent_at: new Date(),
          dedupe_key: `list:${listId}:${w.id}`,
        })),
      )
      .onConflict((oc) => oc.doNothing())
      .execute();
  }

  /** Günün işi, kaydıyla: başarısızlık kaydedilir ve yeniden denenir; üçüncüde veri sorumlusuna uyarı yazılır. */
  async runLogged(seasonId: string, day: string): Promise<'done' | 'failed' | 'skipped'> {
    const cur = await this.db
      .selectFrom('list_runs')
      .selectAll()
      .where('season_id', '=', seasonId)
      .where('stat_date', '=', new Date(`${day}T00:00:00Z`))
      .executeTakeFirst();
    if (cur?.status === 'done') return 'skipped';
    if (cur && cur.attempts >= MAX_ATTEMPTS && cur.status === 'failed') return 'skipped';
    const attempts = (cur?.attempts ?? 0) + 1;
    await this.db
      .insertInto('list_runs')
      .values({ season_id: seasonId, stat_date: day, status: 'running', attempts })
      .onConflict((oc) =>
        oc
          .columns(['season_id', 'stat_date'])
          .doUpdateSet({ status: 'running', attempts, error: null, started_at: new Date() }),
      )
      .execute();
    try {
      await this.runDay(seasonId, day);
      await this.db
        .updateTable('list_runs')
        .set({ status: 'done', finished_at: new Date() })
        .where('season_id', '=', seasonId)
        .where('stat_date', '=', new Date(`${day}T00:00:00Z`))
        .execute();
      return 'done';
    } catch (e) {
      const msg = String((e as Error).message).slice(0, 500);
      this.log.error(`Liste işi başarısız (${day}, deneme ${attempts}): ${msg}`);
      await this.db
        .updateTable('list_runs')
        .set({ status: 'failed', error: msg, finished_at: new Date() })
        .where('season_id', '=', seasonId)
        .where('stat_date', '=', new Date(`${day}T00:00:00Z`))
        .execute();
      if (attempts === 3)
        await this.db
          .insertInto('audit_log')
          .values({
            actor_account_id: null,
            actor_role: 'system',
            action: 'ranking.run_failed',
            subject_type: 'season',
            subject_id: seasonId,
            new_data: JSON.stringify({ day, error: msg }),
          })
          .execute();
      return 'failed';
    }
  }

  /** Çalışan: sabah (06:00) geçince önceki günün listesini üretir; başarısızlar her turda yeniden denenir. */
  async tick(now = this.base.now()): Promise<number> {
    const seasons = await this.db
      .selectFrom('seasons as s')
      .innerJoin('programs as p', 'p.id', 's.program_id')
      .select(['s.id', 's.writing_starts_at', 'p.timezone as tz'])
      .where('s.status', 'in', ['writing', 'completion', 'reading'])
      .execute();
    let n = 0;
    for (const s of seasons) {
      const hour = Number(
        new Intl.DateTimeFormat('en-GB', {
          timeZone: s.tz,
          hour: '2-digit',
          hourCycle: 'h23',
        }).format(now),
      );
      if (hour < 6) continue;
      const day = addDays(dayIn(s.tz, now), -1);
      if (s.writing_starts_at && day < dayIn(s.tz, s.writing_starts_at)) continue;
      if ((await this.runLogged(s.id, day)) === 'done') n++;
    }
    return n;
  }
}
export { DAY };
