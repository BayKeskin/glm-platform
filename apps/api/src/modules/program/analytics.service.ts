import { Injectable } from '@nestjs/common';
import type { AnalyticsBy, AnalyticsPage, AnalyticsQuery, DataExportFile } from '@qlm/contracts';
import { DocSchema, docToText } from '@qlm/contracts';
import { sql } from 'kysely';
import { type Actor, AdminBase, uuid } from './admin-base';

/**
 * Analiz kuralları (F10). Sezona bağlı değildir; sayı değişirse yalnızca burası değişir.
 */
export const analyticsRules = {
  /** Bir kırılımda bu sayının altında kişi varsa değerler gösterilmez (kişi düzeyinde veri yok). */
  minGroup: 5,
  /** Tarih aralığı verilmezse geriye doğru gün. */
  defaultDays: 90,
};

const DAY = 86_400_000;
const day = (d: Date) => d.toISOString().slice(0, 10);
const hide = (n: number, min = analyticsRules.minGroup): number | null => (n < min ? null : n);
const pct = (part: number, whole: number) =>
  whole > 0 ? Math.round((part / whole) * 1000) / 10 : null;

const GROUP: Record<AnalyticsBy, ReturnType<typeof sql.raw>> = {
  level: sql.raw('w.level_code'),
  genre: sql.raw('w.genre_code'),
  language: sql.raw('w.language_code'),
  region: sql.raw('a.region_code'),
};

/**
 * K-16 analiz paneli (F10). Yalnızca toplu sayılar; kişi adı ya da kimliği dönmez. Küçük gruplar gizlenir.
 * Konular ve sorular yalnızca yayımlanmış eserlerden sayılır. Soru yazılarının Doğru Soru'ya aktarımı yalnızca
 * yazarın `question_reuse` izni olan eserlerdir ve her aktarım kaydedilir (Varsayım: dış sisteme bağlantı yok,
 * aktarım dosyası verilir).
 */
@Injectable()
export class AnalyticsService {
  constructor(private readonly base: AdminBase) {}

  private get db() {
    return this.base.db;
  }

  private async coord(me: string): Promise<Actor> {
    const r = await this.base.need(me, 'coordinator');
    return { accountId: me, role: r.role };
  }

  private range(q: AnalyticsQuery) {
    const now = this.base.now();
    const to = q.to ? new Date(`${q.to}T23:59:59Z`) : now;
    const from = q.from
      ? new Date(`${q.from}T00:00:00Z`)
      : new Date(to.getTime() - analyticsRules.defaultDays * DAY);
    return { from, to };
  }

  async page(me: string, q: AnalyticsQuery): Promise<AnalyticsPage> {
    await this.coord(me);
    return this.compute(q);
  }

  async compute(q: AnalyticsQuery): Promise<AnalyticsPage> {
    const { from, to } = this.range(q);
    const by: AnalyticsBy = q.by ?? 'level';
    const seasonId = q.sezon ? uuid(q.sezon) : ((await this.base.currentSeason())?.id ?? null);
    const seasonCond = seasonId ? sql`w.season_id = ${seasonId}` : sql`TRUE`;
    const min = analyticsRules.minGroup;

    const part = await sql<{ accounts: string; writers: string; readers: string }>`
      SELECT
        (SELECT count(*) FROM accounts WHERE status IN ('active', 'suspended') AND created_at <= ${to}) AS accounts,
        (SELECT count(DISTINCT w.author_account_id) FROM works w
           JOIN work_parts p ON p.work_id = w.id
           WHERE ${seasonCond} AND p.first_submitted_at BETWEEN ${from} AND ${to}) AS writers,
        (SELECT count(DISTINCT account_id) FROM reader_daily_activity
           WHERE activity_date BETWEEN ${day(from)}::date AND ${day(to)}::date AND parts_read > 0) AS readers
    `.execute(this.db);
    const p0 = part.rows[0];

    const groups = await sql<{
      key: string;
      writers: string;
      works: string;
      parts: string;
      completed: string;
      ended: string;
    }>`
      SELECT ${GROUP[by]} AS key,
        count(DISTINCT w.author_account_id) AS writers,
        count(DISTINCT w.id) AS works,
        count(p.id) FILTER (WHERE p.status = 'published') AS parts,
        count(DISTINCT w.id) FILTER (WHERE w.status = 'completed') AS completed,
        count(DISTINCT w.id) FILTER (WHERE w.status IN ('completed', 'incomplete', 'active')) AS ended
      FROM works w
      JOIN accounts a ON a.id = w.author_account_id
      LEFT JOIN work_parts p ON p.work_id = w.id
      WHERE ${seasonCond} AND w.section <> 'little_pens' AND w.created_at <= ${to}
      GROUP BY 1 ORDER BY 1
    `.execute(this.db);

    const follow = await sql<{ n: string; avg: string | null }>`
      SELECT count(*) AS n,
        avg(extract(epoch FROM (least(${to}::timestamptz, now()) - f.created_at)) / 86400) AS avg
      FROM follows f JOIN works w ON w.id = f.work_id
      WHERE ${seasonCond} AND f.created_at BETWEEN ${from} AND ${to}
    `.execute(this.db);

    const rev = await sql<{
      n: string;
      median: string | null;
      changes: string;
      rejects: string;
    }>`
      SELECT count(*) AS n,
        percentile_cont(0.5) WITHIN GROUP (ORDER BY extract(epoch FROM (d.created_at - s.submitted_at)) / 3600) AS median,
        count(*) FILTER (WHERE d.outcome = 'request_changes') AS changes,
        count(*) FILTER (WHERE d.outcome = 'reject') AS rejects
      FROM review_decisions d
      JOIN submissions s ON s.id = d.submission_id
      JOIN work_parts p ON p.id = s.part_id
      JOIN works w ON w.id = p.work_id
      WHERE d.decider_kind = 'editor' AND ${seasonCond} AND d.created_at BETWEEN ${from} AND ${to}
    `.execute(this.db);

    const extra = await sql<{ fraud: string; cost: string | null; subs: string }>`
      SELECT
        (SELECT count(*) FROM fraud_flags WHERE created_at BETWEEN ${from} AND ${to}) AS fraud,
        (SELECT sum(cost_micros) FROM ai_calls WHERE purpose = 'screening' AND created_at BETWEEN ${from} AND ${to}) AS cost,
        (SELECT count(*) FROM submissions WHERE submitted_at BETWEEN ${from} AND ${to}) AS subs
    `.execute(this.db);

    const topics = await sql<{ label: string; works: string }>`
      SELECT c.genre_code || '/' || c.level_code AS label, count(DISTINCT w.id) AS works
      FROM works w JOIN categories c ON c.id = w.category_id
      JOIN work_parts p ON p.work_id = w.id AND p.status = 'published'
      WHERE ${seasonCond}
      GROUP BY 1 HAVING count(DISTINCT w.id) >= ${min}
      ORDER BY 2 DESC LIMIT 10
    `.execute(this.db);

    const questions = await sql<{ published: string; licensed: string }>`
      SELECT count(DISTINCT w.id) AS published,
        count(DISTINCT w.id) FILTER (WHERE l.id IS NOT NULL) AS licensed
      FROM works w
      JOIN work_parts p ON p.work_id = w.id AND p.status = 'published'
      LEFT JOIN content_licenses l ON l.work_id = w.id AND l.kind = 'question_reuse' AND l.revoked_at IS NULL
      WHERE w.genre_code = 'question' AND ${seasonCond}
    `.execute(this.db);

    const r0 = rev.rows[0];
    const n = Number(r0?.n ?? 0);
    const x0 = extra.rows[0];
    const subs = Number(x0?.subs ?? 0);
    const f0 = follow.rows[0];
    return {
      seasonId,
      from: day(from),
      to: day(to),
      by,
      minGroup: min,
      participation: {
        accounts: hide(Number(p0?.accounts ?? 0)),
        writers: hide(Number(p0?.writers ?? 0)),
        readers: hide(Number(p0?.readers ?? 0)),
      },
      breakdown: groups.rows.map((g) => {
        const small = Number(g.writers) < min;
        return {
          key: g.key,
          writers: small ? null : Number(g.writers),
          works: small ? null : Number(g.works),
          parts: small ? null : Number(g.parts),
          completionPct: small ? null : pct(Number(g.completed), Number(g.ended)),
        };
      }),
      followDaysAvg:
        f0 && Number(f0.n) >= min && f0.avg !== null ? Math.round(Number(f0.avg) * 10) / 10 : null,
      review: {
        decisions: hide(n),
        medianHours:
          n >= min && r0?.median !== null && r0?.median !== undefined
            ? Math.round(Number(r0.median) * 10) / 10
            : null,
        changesPct: n >= min ? pct(Number(r0?.changes ?? 0), n) : null,
        rejectPct: n >= min ? pct(Number(r0?.rejects ?? 0), n) : null,
      },
      fraudAttempts: Number(x0?.fraud ?? 0),
      aiCostPerPartMicros:
        subs > 0 && x0?.cost !== null && x0?.cost !== undefined
          ? Math.round(Number(x0.cost) / subs)
          : null,
      topics: topics.rows.map((t) => ({ label: t.label, works: Number(t.works) })),
      questions: {
        published: hide(Number(questions.rows[0]?.published ?? 0)),
        licensed: Number(questions.rows[0]?.licensed ?? 0),
      },
    };
  }

  async export(me: string, q: AnalyticsQuery): Promise<DataExportFile> {
    const actor = await this.coord(me);
    const a = await this.compute(q);
    const v = (x: number | null) => (x === null ? 'gizli' : String(x));
    const lines = [
      'gosterge,kirilim,deger',
      `hesap,,${v(a.participation.accounts)}`,
      `yazar,,${v(a.participation.writers)}`,
      `okur,,${v(a.participation.readers)}`,
      ...a.breakdown.flatMap((b) => [
        `eser,${b.key},${v(b.works)}`,
        `bolum,${b.key},${v(b.parts)}`,
        `tamamlanma_yuzde,${b.key},${b.completionPct ?? 'gizli'}`,
      ]),
      `takip_gun_ort,,${a.followDaysAvg ?? 'gizli'}`,
      `denetim_ortanca_saat,,${a.review.medianHours ?? 'gizli'}`,
      `duzeltme_yuzde,,${a.review.changesPct ?? 'gizli'}`,
      `ret_yuzde,,${a.review.rejectPct ?? 'gizli'}`,
      `hile_isareti,,${a.fraudAttempts}`,
      `yz_maliyet_bolum_mikro,,${a.aiCostPerPartMicros ?? ''}`,
    ];
    await this.base.audit(this.db, actor, 'analytics.export', 'analytics', null, {
      new: { from: a.from, to: a.to, by: a.by, seasonId: a.seasonId },
    });
    return { filename: `qlm-analiz-${a.from}-${a.to}.csv`, content: `${lines.join('\n')}\n` };
  }

  /** İzinli soru yazılarını aktarım dosyasına yazar; her eser için aktarım kaydı tutulur. */
  async exportQuestions(me: string): Promise<DataExportFile> {
    const actor = await this.coord(me);
    const rows = await this.db
      .selectFrom('works as w')
      .innerJoin('work_parts as p', (j) =>
        j.onRef('p.work_id', '=', 'w.id').on('p.status', '=', 'published'),
      )
      .innerJoin('part_revisions as r', 'r.id', 'p.published_revision_id')
      .innerJoin('content_licenses as l', (j) =>
        j
          .onRef('l.work_id', '=', 'w.id')
          .on('l.kind', '=', 'question_reuse')
          .on('l.revoked_at', 'is', null),
      )
      .select(['w.id', 'w.title', 'w.language_code', 'l.id as license_id', 'r.body', 'p.part_no'])
      .where('w.genre_code', '=', 'question')
      .where('w.status', 'in', ['active', 'completed'])
      .orderBy('w.id')
      .orderBy('p.part_no')
      .execute();
    // Hücre tırnaklanır; =, +, -, @ ile başlayan metin tabloda formül olarak çalışmasın diye ' ile başlatılır.
    const csv = (s: string) => `"${(/^[=+\-@\t\r]/.test(s) ? `'${s}` : s).replaceAll('"', '""')}"`;
    const seen = new Set<string>();
    const lines = ['eser,dil,baslik,metin'];
    await this.db.transaction().execute(async (trx) => {
      for (const r of rows) {
        const parsed = DocSchema.safeParse(r.body);
        lines.push(
          [
            r.id,
            r.language_code,
            csv(r.title),
            csv(parsed.success ? docToText(parsed.data) : ''),
          ].join(','),
        );
        if (seen.has(r.id)) continue;
        seen.add(r.id);
        await trx
          .insertInto('question_exports')
          .values({ work_id: r.id, license_id: r.license_id, exported_by: me })
          .execute();
      }
      await this.base.audit(trx, actor, 'analytics.question_export', 'analytics', null, {
        new: { works: seen.size },
      });
    });
    return {
      filename: `dogru-soru-aktarim-${day(this.base.now())}.csv`,
      content: `${lines.join('\n')}\n`,
    };
  }
}
