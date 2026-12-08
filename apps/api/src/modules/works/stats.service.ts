import { Injectable } from '@nestjs/common';
import type { StatsQuery, WorkStats } from '@qlm/contracts';
import type { DB } from '@qlm/db';
import { type Kysely, sql } from 'kysely';
import { InjectDb } from '../../core/db.module';
import { WorksBase } from './works-base';

const day = (d: Date) => d.toISOString().slice(0, 10);
const num = (v: unknown): number | null => (v === null || v === undefined ? null : Number(v));
const round = (v: number | null, p = 100) => (v === null ? null : Math.round(v * p) / p);

/**
 * S-09: yazarın kendi eserinin sayıları. Okurların kimliği ve kimin hangi oyu verdiği hiçbir yerde döndürülmez;
 * yalnızca toplamlar ve ortalamalar vardır. En az oy sayısının (kategori kuralı) altında ortalama gösterilmez.
 */
@Injectable()
export class StatsService {
  constructor(
    private readonly base: WorksBase,
    @InjectDb() private readonly db: Kysely<DB>,
  ) {}

  async stats(accountId: string, workId: string, q: StatsQuery): Promise<WorkStats> {
    const w = await this.base.ownWork(accountId, workId);
    const today = this.base.now();
    const to = q.to ? new Date(`${q.to}T00:00:00Z`) : new Date(`${day(today)}T00:00:00Z`);
    const from = q.from
      ? new Date(`${q.from}T00:00:00Z`)
      : new Date(to.getTime() - 29 * 86_400_000);
    // Aralık [from, to+1 gün)
    const end = new Date(to.getTime() + 86_400_000);

    const [cat, followers, parts, readers, cont, votes, scores, lists, invalid, sanction] =
      await Promise.all([
        w.category_id
          ? this.db
              .selectFrom('categories')
              .select('min_votes')
              .where('id', '=', w.category_id)
              .executeTakeFirst()
          : undefined,
        this.db
          .selectFrom('follows')
          .select((eb) => eb.fn.countAll<string>().as('n'))
          .where('work_id', '=', workId)
          .executeTakeFirstOrThrow(),
        this.db
          .selectFrom('work_parts')
          .select(['id', 'part_no', 'title'])
          .where('work_id', '=', workId)
          .where('status', '=', 'published')
          .orderBy('part_no')
          .execute(),
        sql<{ part_id: string; started: string; done: string; verified: string }>`
          select rp.part_id,
                 count(*) filter (where rp.updated_at >= ${from} and rp.updated_at < ${end}) as started,
                 count(*) filter (where rp.verified_read and rp.updated_at >= ${from} and rp.updated_at < ${end}) as done,
                 count(*) filter (where rp.verified_read and rp.verified_at >= ${from} and rp.verified_at < ${end}) as verified
          from reading_progress rp
          join work_parts p on p.id = rp.part_id
          where p.work_id = ${workId}
          group by rp.part_id`.execute(this.db),
        sql<{ part_id: string; both: string }>`
          select cp.id as part_id, count(*) as both
          from reading_progress prev
          join work_parts pp on pp.id = prev.part_id and pp.work_id = ${workId}
          join work_parts cp on cp.work_id = pp.work_id and cp.part_no = pp.part_no + 1
          join reading_progress cur on cur.part_id = cp.id and cur.account_id = prev.account_id and cur.verified_read
          where prev.verified_read and prev.verified_at >= ${from} and prev.verified_at < ${end}
          group by cp.id`.execute(this.db),
        sql<{
          part_id: string;
          n: string;
          theme: string | null;
          thought: string | null;
          recommend: string | null;
        }>`
          select v.part_id, count(*) as n, avg(v.q_theme) as theme, avg(v.q_thought) as thought,
                 avg(v.q_recommend) as recommend
          from votes v
          where v.work_id = ${workId} and v.kind = 'three_question' and v.status = 'valid'
            and v.created_at >= ${from} and v.created_at < ${end}
          group by v.part_id`.execute(this.db),
        this.db
          .selectFrom('work_daily_scores')
          .select([
            'stat_date',
            'read_score',
            'vote_score',
            'continuation_score',
            'consistency_score',
            'total_score',
          ])
          .where('work_id', '=', workId)
          .where('stat_date', '>=', day(from) as unknown as Date)
          .where('stat_date', '<=', day(to) as unknown as Date)
          .orderBy('stat_date')
          .execute(),
        this.db
          .selectFrom('daily_list_entries as e')
          .innerJoin('daily_lists as l', 'l.id', 'e.list_id')
          .select(['l.list_date', 'l.kind', 'e.rank'])
          .where('e.work_id', '=', workId)
          .where('l.list_date', '>=', day(from) as unknown as Date)
          .where('l.list_date', '<=', day(to) as unknown as Date)
          .orderBy('l.list_date')
          .execute(),
        this.db
          .selectFrom('votes')
          .select((eb) => eb.fn.countAll<string>().as('n'))
          .where('work_id', '=', workId)
          .where('status', '=', 'invalid')
          .executeTakeFirstOrThrow(),
        this.db
          .selectFrom('sanctions')
          .select('id')
          .where('account_id', '=', accountId)
          .where('kind', '=', 'votes_invalidated')
          .where('subject_id', '=', workId)
          .where('lifted_at', 'is', null)
          .orderBy('starts_at', 'desc')
          .limit(1)
          .executeTakeFirst(),
      ]);

    const minVotes = cat?.min_votes ?? 1;
    const rd = new Map(readers.rows.map((r) => [r.part_id, r]));
    const ct = new Map(cont.rows.map((r) => [r.part_id, Number(r.both)]));
    const vt = new Map(votes.rows.map((r) => [r.part_id, r]));

    const perPart = parts.map((p, i) => {
      const r = rd.get(p.id);
      const started = Number(r?.started ?? 0);
      const prev = i > 0 ? rd.get(parts[i - 1]?.id ?? '') : undefined;
      const prevVerified = Number(prev?.verified ?? 0);
      const v = vt.get(p.id);
      const n = Number(v?.n ?? 0);
      const shown = n >= minVotes;
      return {
        partNo: p.part_no,
        title: p.title,
        verifiedReaders: Number(r?.verified ?? 0),
        completionRate: started ? round(Math.min(1, Number(r?.done ?? 0) / started)) : null,
        continuationRate:
          i > 0 && prevVerified ? round(Math.min(1, (ct.get(p.id) ?? 0) / prevVerified)) : null,
        votes: n,
        theme: shown ? round(num(v?.theme), 10) : null,
        thought: shown ? round(num(v?.thought), 10) : null,
        recommend: shown ? round(num(v?.recommend), 10) : null,
      };
    });

    const totalVotes = votes.rows.reduce((a, r) => a + Number(r.n), 0);
    const weighted = (k: 'theme' | 'thought' | 'recommend') =>
      totalVotes >= minVotes && totalVotes > 0
        ? round(
            votes.rows.reduce((a, r) => a + Number(r.n) * Number(r[k] ?? 0), 0) / totalVotes,
            10,
          )
        : null;
    const started = readers.rows.reduce((a, r) => a + Number(r.started), 0);
    const done = readers.rows.reduce((a, r) => a + Number(r.done), 0);
    const contRates = perPart.map((p) => p.continuationRate).filter((x): x is number => x !== null);

    return {
      workId,
      title: w.title,
      from: day(from),
      to: day(to),
      followers: Number(followers.n),
      verifiedReaders: perPart.reduce((a, p) => a + p.verifiedReaders, 0),
      completionRate: started ? round(Math.min(1, done / started)) : null,
      continuationRate: contRates.length
        ? round(contRates.reduce((a, b) => a + b, 0) / contRates.length)
        : null,
      votes: totalVotes,
      minVotes,
      theme: weighted('theme'),
      thought: weighted('thought'),
      recommend: weighted('recommend'),
      parts: perPart,
      scores: scores.map((s) => ({
        date: day(new Date(s.stat_date)),
        read: Number(s.read_score),
        vote: Number(s.vote_score),
        continuation: Number(s.continuation_score),
        consistency: Number(s.consistency_score),
        total: Number(s.total_score),
      })),
      lists: lists.map((l) => ({ date: day(new Date(l.list_date)), kind: l.kind, rank: l.rank })),
      invalidVotes: { count: Number(invalid.n), sanctionId: sanction?.id ?? null },
    };
  }
}
