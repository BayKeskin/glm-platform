import { Injectable } from '@nestjs/common';
import type { AlertKind, Dashboard } from '@qlm/contracts';
import type { DB } from '@qlm/db';
import { type Kysely, sql } from 'kysely';
import { InjectDb } from '../../core/db.module';
import { addDays, dayIn, dayStart } from '../works/rules';
import { AdminBase, boundaryOf, nextOf } from './admin-base';
import { categoryExperts } from './experts';

const n = (r: { n: string | number | bigint } | undefined) => Number(r?.n ?? 0);
/** Denetim kaydında yönetim işlemi sayılan eylem önekleri. */
const ADMIN_PREFIXES = [
  'season.',
  'theme.',
  'category.',
  'role.',
  'legal.',
  'scripture.',
  'fraud.',
  'list.',
  'program.',
  'vote.',
  'account.',
  'institution.',
  'teacher.',
  'ranking.',
];

/** K-01: yönetim ana sayfası. Görünüm göreve göre sınırlıdır; koruma vakasının yalnızca sayısı görünür. */
@Injectable()
export class DashboardService {
  constructor(
    private readonly base: AdminBase,
    @InjectDb() private readonly db: Kysely<DB>,
  ) {}

  async get(accountId: string): Promise<Dashboard> {
    const r = await this.base.need(
      accountId,
      'coordinator',
      'ustad',
      'data_officer',
      'safeguarding_officer',
      'legal_officer',
    );
    const wide = r.has('coordinator') || r.has('ustad') || r.has('data_officer');
    const season = await this.base.currentSeason();
    const p = await this.base.program();
    const now = this.base.now();
    const tz = p.timezone;
    const today = dayIn(tz, now);
    const from = dayStart(today, tz);
    const to = dayStart(addDays(today, 1), tz);

    const safeguardingOpen = n(
      await this.db
        .selectFrom('safeguarding_cases')
        .select((eb) => eb.fn.countAll<string>().as('n'))
        .where('status', 'in', ['open', 'in_progress'])
        .executeTakeFirst(),
    );

    const alerts: { kind: AlertKind; count: number }[] = [];
    const add = (kind: AlertKind, count: number) => count > 0 && alerts.push({ kind, count });
    if (safeguardingOpen) add('safeguarding', safeguardingOpen);
    // Yükseltilmiş acil vaka (1 saat üstlenilmedi): koordinatör yalnızca sayıyı görür, ayrıntıyı görmez.
    add(
      'safeguarding_overdue',
      n(
        await this.db
          .selectFrom('safeguarding_cases')
          .select((eb) => eb.fn.countAll<string>().as('n'))
          .where('status', '=', 'open')
          .where('assigned_to', 'is', null)
          .where('escalated_at', 'is not', null)
          .executeTakeFirst(),
      ),
    );

    // Yasal süresi yaklaşan veri talebi: son tarihe 5 gün ya da daha az.
    if (r.has('coordinator') || r.has('ustad') || r.has('legal_officer') || r.has('data_officer'))
      add(
        'data_deadline',
        n(
          await this.db
            .selectFrom('data_requests')
            .select((eb) => eb.fn.countAll<string>().as('n'))
            .where('status', 'in', ['open', 'in_progress'])
            .where('due_at', '<', new Date(now.getTime() + 5 * 86_400_000))
            .executeTakeFirst(),
        ),
      );

    let today_: Dashboard['today'] = null;
    let queue: Dashboard['queue'] = null;
    if (wide) {
      const c = (q: Promise<{ n: string } | undefined>) => q.then((x) => n(x));
      today_ = {
        newAccounts: await c(
          this.db
            .selectFrom('accounts')
            .select((eb) => eb.fn.countAll<string>().as('n'))
            .where('created_at', '>=', from)
            .where('created_at', '<', to)
            .executeTakeFirst(),
        ),
        incomingParts: await c(
          this.db
            .selectFrom('work_parts')
            .select((eb) => eb.fn.countAll<string>().as('n'))
            .where('first_submitted_at', '>=', from)
            .where('first_submitted_at', '<', to)
            .executeTakeFirst(),
        ),
        publishedParts: await c(
          this.db
            .selectFrom('work_parts')
            .select((eb) => eb.fn.countAll<string>().as('n'))
            .where('published_at', '>=', from)
            .where('published_at', '<', to)
            .executeTakeFirst(),
        ),
        activeReaders: await c(
          this.db
            .selectFrom('reader_daily_activity')
            .select((eb) => eb.fn.countAll<string>().as('n'))
            .where('activity_date', '=', new Date(`${today}T00:00:00Z`))
            .executeTakeFirst(),
        ),
      };
      const q = await this.db
        .selectFrom('editor_queue')
        .select(['status', 'due_at'])
        .where('status', 'in', ['queued_review', 'in_review'])
        .execute();
      const overdue = q.filter((x) => x.due_at && new Date(x.due_at) < now).length;
      queue = { waiting: q.length, overdue };
      add('overdue', overdue);

      if (season) {
        const cats = await this.db
          .selectFrom('categories')
          .select(['id', 'level_code', 'language_code'])
          .where('season_id', '=', season.id)
          .where('is_open', '=', true)
          .execute();
        const ex = await categoryExperts(this.db, season.id, cats);
        add('empty_category', [...ex.values()].filter((e) => e.missing.length).length);
      }
      add(
        'fraud',
        n(
          await this.db
            .selectFrom('fraud_flags')
            .select((eb) => eb.fn.countAll<string>().as('n'))
            .where('status', '=', 'open')
            .executeTakeFirst(),
        ),
      );
      const since = new Date(now.getTime() - 86_400_000);
      add(
        'ai_budget',
        n(
          await this.db
            .selectFrom('audit_log')
            .select((eb) => eb.fn.countAll<string>().as('n'))
            .where('action', '=', 'ai.budget_exceeded')
            .where('created_at', '>', since)
            .executeTakeFirst(),
        ),
      );
      add(
        'list_failed',
        n(
          await this.db
            .selectFrom('list_runs')
            .select((eb) => eb.fn.countAll<string>().as('n'))
            .where('status', '=', 'failed')
            .where('started_at', '>', new Date(now.getTime() - 2 * 86_400_000))
            .executeTakeFirst(),
        ),
      );
    }

    const recent = wide
      ? await this.db
          .selectFrom('audit_log as a')
          .leftJoin('profiles as p', 'p.account_id', 'a.actor_account_id')
          .select(['a.created_at', 'a.action', 'a.reason', 'p.pen_name'])
          .where((eb) => eb.or(ADMIN_PREFIXES.map((x) => eb('a.action', 'like', `${x}%`))))
          .orderBy('a.id', 'desc')
          .limit(10)
          .execute()
      : [];

    let nextAt: Date | null = null;
    const to_ = season ? nextOf(season.status) : null;
    if (season && to_) {
      const col = boundaryOf[season.status];
      nextAt = col ? ((season[col as keyof typeof season] as Date | null) ?? null) : null;
    }
    void sql;
    return {
      limited: !wide,
      season: season
        ? {
            id: season.id,
            name: ((season.name_i18n as Record<string, string>).tr ??
              Object.values(season.name_i18n as object)[0] ??
              '') as string,
            status: season.status,
            nextStatus: to_,
            nextAt: nextAt ? new Date(nextAt).toISOString() : null,
          }
        : null,
      today: today_,
      queue,
      safeguardingOpen,
      alerts,
      recent: recent.map((x) => ({
        at: new Date(x.created_at).toISOString(),
        actor: x.pen_name ?? 'Sistem',
        action: x.action,
        reason: x.reason,
      })),
    };
  }
}
