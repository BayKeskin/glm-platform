import { Injectable } from '@nestjs/common';
import type { Metrics, MetricsQuery } from '@qlm/contracts';
import type { DB } from '@qlm/db';
import { type Kysely, sql } from 'kysely';
import { InjectDb } from '../../core/db.module';
import { ReviewBase } from './review-base';

const TZ = 'Europe/Istanbul';
const day = (d: Date) => new Intl.DateTimeFormat('en-CA', { timeZone: TZ }).format(d);
const round = (n: number | null, p = 10) => (n === null ? null : Math.round(n * p) / p);

/** Y-12 kuyruk göstergeleri. Yalnızca koordinatör ve Üstad görür; tek editörün baskı aracı olarak kullanılmaz. */
@Injectable()
export class MetricsService {
  constructor(
    private readonly base: ReviewBase,
    @InjectDb() private readonly db: Kysely<DB>,
  ) {}

  async metrics(accountId: string, q: MetricsQuery): Promise<Metrics> {
    await this.base.need(accountId, 'coordinator', 'ustad');
    const { rules } = await this.base.season();
    const now = new Date();
    const to = q.to ?? day(now);
    const from = q.from ?? day(new Date(now.getTime() - 29 * 86_400_000));
    const start = new Date(`${from}T00:00:00+03:00`);
    const end = new Date(new Date(`${to}T00:00:00+03:00`).getTime() + 86_400_000);

    const filtered = <T extends { where: (...a: never[]) => T }>(qb: T) => qb;
    void filtered;

    // Bekleyenler (anlık)
    let wq = this.db
      .selectFrom('editor_queue as e')
      .select(['e.submitted_at', 'e.due_at'])
      .where('e.status', 'in', ['queued_review', 'in_review']);
    if (q.language) wq = wq.where('e.language_code', '=', q.language);
    if (q.level) wq = wq.where('e.level_code', '=', q.level);
    const waiting = await wq.execute();
    const waits = waiting.map(
      (w) => (now.getTime() - new Date(w.submitted_at as Date).getTime()) / 60_000,
    );

    // Aralıktaki kararlar
    let dq = this.db
      .selectFrom('review_decisions as d')
      .innerJoin('submissions as s', 's.id', 'd.submission_id')
      .innerJoin('work_parts as p', 'p.id', 's.part_id')
      .innerJoin('works as w', 'w.id', 'p.work_id')
      .select([
        'd.decided_by',
        'd.outcome',
        'd.read_seconds',
        'd.created_at',
        's.target_at',
        sql<
          string | null
        >`(SELECT sr.flag FROM screening_reports sr WHERE sr.submission_id = s.id ORDER BY sr.created_at DESC LIMIT 1)`.as(
          'flag',
        ),
      ])
      .where('d.decider_kind', '=', 'editor')
      .where('d.created_at', '>=', start)
      .where('d.created_at', '<', end);
    if (q.language) dq = dq.where('s.language_code', '=', q.language);
    if (q.level) dq = dq.where('w.level_code', '=', q.level);
    const decided = await dq.execute();

    const decisions = { publish: 0, request_changes: 0, change_level: 0, reject: 0, escalate: 0 };
    for (const d of decided) decisions[d.outcome]++;
    const inTarget = decided.filter(
      (d) => new Date(d.created_at as Date) <= new Date(d.target_at as Date),
    ).length;
    const targetRate = decided.length ? inTarget / decided.length : null;

    const ed = new Map<string, { n: number; secs: number; withSecs: number }>();
    for (const d of decided) {
      const e = ed.get(d.decided_by) ?? { n: 0, secs: 0, withSecs: 0 };
      e.n++;
      if (d.read_seconds !== null) {
        e.secs += d.read_seconds;
        e.withSecs++;
      }
      ed.set(d.decided_by, e);
    }
    const names = ed.size
      ? await this.db
          .selectFrom('profiles')
          .select(['account_id', 'pen_name'])
          .where('account_id', 'in', [...ed.keys()])
          .execute()
      : [];

    const judged = decided.filter((d) => d.flag === 'green' || d.flag === 'red');
    const agree = judged.filter((d) =>
      d.flag === 'green'
        ? d.outcome === 'publish' || d.outcome === 'change_level'
        : d.outcome === 'reject' || d.outcome === 'escalate',
    ).length;

    // Günlük gelen bölüm
    let sq = this.db
      .selectFrom('submissions as s')
      .innerJoin('work_parts as p', 'p.id', 's.part_id')
      .innerJoin('works as w', 'w.id', 'p.work_id')
      .select(['s.submitted_at'])
      .where('s.submitted_at', '>=', start)
      .where('s.submitted_at', '<', end)
      .where('s.kind', '!=', 'typo_fix');
    if (q.language) sq = sq.where('s.language_code', '=', q.language);
    if (q.level) sq = sq.where('w.level_code', '=', q.level);
    const perDay = new Map<string, number>();
    for (const r of await sq.execute()) {
      const k = day(new Date(r.submitted_at as Date));
      perDay.set(k, (perDay.get(k) ?? 0) + 1);
    }

    const comments = await this.db
      .selectFrom('comments')
      .select((eb) => eb.fn.countAll<string>().as('n'))
      .where('status', '=', 'pending')
      .executeTakeFirst();

    const overDue = waiting.filter((w) => new Date(w.due_at as Date) < now).length;
    const nearDue = waiting.filter(
      (w) => new Date(w.due_at as Date).getTime() - now.getTime() < rules.nearDueHours * 3_600_000,
    ).length;
    return {
      from,
      to,
      waiting: waiting.length,
      avgWaitMinutes: waits.length
        ? round(waits.reduce((a, b) => a + b, 0) / waits.length, 1)
        : null,
      maxWaitMinutes: waits.length ? round(Math.max(...waits), 1) : null,
      targetRate: round(targetRate, 100),
      overDue,
      nearDue,
      perDay: [...perDay.entries()].sort().map(([d, count]) => ({ day: d, count })),
      decisions,
      perEditor: [...ed.entries()].map(([id, v]) => ({
        editor: names.find((n) => n.account_id === id)?.pen_name ?? '—',
        decisions: v.n,
        avgReadMinutes: v.withSecs ? round(v.secs / v.withSecs / 60, 10) : null,
      })),
      flagAgreement: judged.length ? round(agree / judged.length, 100) : null,
      commentQueue: Number(comments?.n ?? 0),
      secondReviewMismatch: null,
      thresholds: {
        waitingWarn: waiting.length > rules.metricsWaitingWarn,
        overDueWarn: overDue > 0,
        targetWarn: targetRate !== null && targetRate < rules.metricsTargetRateWarn,
      },
    };
  }

  /** CSV: göstergeler iki sütunlu (ad, değer) satırlar. */
  async csv(accountId: string, q: MetricsQuery): Promise<string> {
    const m = await this.metrics(accountId, q);
    const esc = (v: string | number | null) => {
      const s = v === null ? '' : String(v);
      return /[",\n]/.test(s) ? `"${s.replace(/"/g, '""')}"` : s;
    };
    const rows: (string | number | null)[][] = [
      ['gosterge', 'deger'],
      ['baslangic', m.from],
      ['bitis', m.to],
      ['bekleyen', m.waiting],
      ['ortalama_bekleme_dk', m.avgWaitMinutes],
      ['en_uzun_bekleme_dk', m.maxWaitMinutes],
      ['hedef_orani', m.targetRate],
      ['sinir_asan', m.overDue],
      ['sinira_yaklasan', m.nearDue],
      ...Object.entries(m.decisions).map(([k, v]) => [`karar_${k}`, v]),
      ['isaret_karar_uyumu', m.flagAgreement],
      ['yorum_kuyrugu', m.commentQueue],
      ...m.perDay.map((d) => [`gelen_${d.day}`, d.count]),
      ...m.perEditor.map((e) => [`editor_${e.editor}_karar`, e.decisions]),
      ...m.perEditor.map((e) => [`editor_${e.editor}_ort_okuma_dk`, e.avgReadMinutes]),
    ];
    return `${rows.map((r) => r.map(esc).join(',')).join('\n')}\n`;
  }
}
