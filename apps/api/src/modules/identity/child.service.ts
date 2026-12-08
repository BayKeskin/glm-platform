import { Injectable } from '@nestjs/common';
import type { ChildPage, ChildSettingsBody, Ok } from '@qlm/contracts';
import type { DB } from '@qlm/db';
import { type Kysely, sql } from 'kysely';
import { apiError } from '../../core/api-error';
import { InjectDb } from '../../core/db.module';
import { GuardianService } from './guardian.service';

const iso = (d: Date | string) => new Date(d).toISOString();
const short = (s: string | null, n = 280) => (s && s.length > n ? `${s.slice(0, n)}…` : (s ?? ''));

const ageGroup = (birth: Date | string): string => {
  const b = new Date(birth);
  const now = new Date();
  let a = now.getUTCFullYear() - b.getUTCFullYear();
  if (now < new Date(Date.UTC(now.getUTCFullYear(), b.getUTCMonth(), b.getUTCDate()))) a--;
  return a < 14 ? '10-13' : a < 18 ? '14-17' : '18+';
};

/**
 * V-02 çocuk etkinliği. Veli yalnızca gönderilmiş metinleri görür, taslağı görmez (Varsayım). Ayarlar: günlük okuma
 * süresi, sessiz saatler, yorum yazma izni. Veli hesabı dondurabilir (askı; okuma açık, yazma kapalı) ve dondurmayı
 * kaldırabilir; yaptırımla askıya alınmış hesap veli eliyle açılmaz. Onayın geri alınması V-03'teki akıştır.
 */
@Injectable()
export class ChildService {
  constructor(
    @InjectDb() private readonly db: Kysely<DB>,
    private readonly guardian: GuardianService,
  ) {}

  async page(me: string, linkId: string): Promise<ChildPage> {
    const l = await this.guardian.ownedLink(me, linkId);
    const child = l.child_account_id;
    const [acc, link, works, received, written, reading, workshops, sanctions, settings] =
      await Promise.all([
        this.db
          .selectFrom('accounts')
          .innerJoin('regions', 'regions.code', 'accounts.region_code')
          .select(['accounts.status', 'accounts.birth_date', 'regions.child_daily_read_minutes'])
          .where('accounts.id', '=', child)
          .executeTakeFirstOrThrow(),
        this.db
          .selectFrom('guardian_links')
          .select('frozen_at')
          .where('id', '=', l.id)
          .executeTakeFirstOrThrow(),
        this.db
          .selectFrom('works as w')
          .innerJoin('work_parts as p', 'p.work_id', 'w.id')
          .select([
            'w.id',
            'w.title',
            'p.id as part_id',
            'p.part_no',
            'p.status',
            sql<
              string | null
            >`(SELECT d.note_to_author FROM review_decisions d JOIN submissions s ON s.id = d.submission_id
              WHERE s.part_id = p.id ORDER BY d.created_at DESC LIMIT 1)`.as('note'),
          ])
          .where('w.author_account_id', '=', child)
          // Taslak ve zamanlanmış (henüz gönderilmemiş) bölümler veliye görünmez.
          .where('p.status', 'not in', ['draft', 'scheduled'])
          .orderBy('w.created_at', 'desc')
          .orderBy('p.part_no')
          .execute(),
        this.db
          .selectFrom('comments as c')
          .innerJoin('work_parts as p', 'p.id', 'c.part_id')
          .innerJoin('works as w', 'w.id', 'p.work_id')
          .select(['w.title', 'c.liked_aspect', 'c.improvable_aspect', 'c.created_at'])
          .where('w.author_account_id', '=', child)
          .where('c.status', '=', 'published')
          .orderBy('c.created_at', 'desc')
          .limit(20)
          .execute(),
        this.db
          .selectFrom('comments as c')
          .innerJoin('work_parts as p', 'p.id', 'c.part_id')
          .innerJoin('works as w', 'w.id', 'p.work_id')
          .select(['w.title', 'c.liked_aspect', 'c.improvable_aspect', 'c.status', 'c.created_at'])
          .where('c.author_account_id', '=', child)
          .orderBy('c.created_at', 'desc')
          .limit(20)
          .execute(),
        this.db
          .selectFrom('reader_daily_activity')
          .select([
            sql<string>`coalesce(sum(active_seconds) FILTER (WHERE activity_date >= current_date - 6), 0)`.as(
              's7',
            ),
            sql<string>`coalesce(sum(active_seconds) FILTER (WHERE activity_date >= current_date - 29), 0)`.as(
              's30',
            ),
            sql<string>`count(*) FILTER (WHERE activity_date >= current_date - 29 AND active_seconds > 0)`.as(
              'd30',
            ),
          ])
          .where('account_id', '=', child)
          .executeTakeFirstOrThrow(),
        this.db
          .selectFrom('workshop_registrations as r')
          .innerJoin('workshops as w', 'w.id', 'r.workshop_id')
          .select(['w.title', 'w.starts_at', 'w.status', 'r.status as reg'])
          .where('r.account_id', '=', child)
          .where('r.status', '!=', 'cancelled')
          .orderBy('w.starts_at', 'desc')
          .limit(20)
          .execute(),
        this.db
          .selectFrom('sanctions')
          .select(['kind', 'note_to_account', 'starts_at', 'ends_at'])
          .where('account_id', '=', child)
          .where('lifted_at', 'is', null)
          .orderBy('starts_at', 'desc')
          .execute(),
        this.db
          .selectFrom('notification_settings')
          .selectAll()
          .where('account_id', '=', child)
          .executeTakeFirst(),
      ]);
    const byWork = new Map<string, ChildPage['works'][number]>();
    for (const r of works) {
      const w = byWork.get(r.id) ?? { workId: r.id, title: r.title, parts: [] };
      w.parts.push({ partNo: r.part_no, status: r.status, editorNote: r.note });
      byWork.set(r.id, w);
    }
    const text = (c: { liked_aspect: string | null; improvable_aspect: string | null }) =>
      short([c.liked_aspect, c.improvable_aspect].filter(Boolean).join(' · '));
    const hhmm = (t: unknown) => (typeof t === 'string' ? t.slice(0, 5) : null);
    return {
      linkId: l.id,
      penName: l.pen_name,
      ageGroup: ageGroup(acc.birth_date),
      status:
        acc.status === 'active'
          ? 'active'
          : acc.status === 'suspended'
            ? 'suspended'
            : 'setting_up',
      frozen: !!link.frozen_at,
      works: [...byWork.values()],
      commentsReceived: received.map((c) => ({
        workTitle: c.title,
        body: text(c),
        createdAt: iso(c.created_at),
      })),
      commentsWritten: written.map((c) => ({
        workTitle: c.title,
        body: text(c),
        status: c.status,
        createdAt: iso(c.created_at),
      })),
      reading: {
        minutesLast7Days: Math.round(Number(reading.s7) / 60),
        minutesLast30Days: Math.round(Number(reading.s30) / 60),
        daysLast30: Number(reading.d30),
      },
      workshops: workshops.map((w) => ({
        title: w.title,
        startsAt: iso(w.starts_at),
        status: w.status === 'scheduled' ? w.reg : w.status,
      })),
      sanctions: sanctions.map((s) => ({
        kind: s.kind,
        note: s.note_to_account,
        startsAt: iso(s.starts_at),
        endsAt: s.ends_at ? iso(s.ends_at) : null,
      })),
      settings: {
        dailyMinutes: settings?.daily_read_minutes ?? null,
        regionDailyMinutes: acc.child_daily_read_minutes,
        quietFrom: hhmm(settings?.quiet_from),
        quietTo: hhmm(settings?.quiet_to),
        commentsAllowed: settings?.comments_allowed ?? true,
      },
    };
  }

  async saveSettings(me: string, linkId: string, b: ChildSettingsBody): Promise<Ok> {
    const l = await this.guardian.ownedLink(me, linkId);
    const values = {
      daily_read_minutes: b.dailyMinutes,
      quiet_from: b.quietFrom,
      quiet_to: b.quietTo,
      comments_allowed: b.commentsAllowed,
    };
    await this.db
      .insertInto('notification_settings')
      .values({ account_id: l.child_account_id, ...values })
      .onConflict((oc) => oc.column('account_id').doUpdateSet(values))
      .execute();
    return { ok: true };
  }

  async freeze(me: string, linkId: string, frozen: boolean): Promise<Ok> {
    const l = await this.guardian.ownedLink(me, linkId);
    await this.db.transaction().execute(async (trx) => {
      // Aynı çocuğun bütün veli bağları kilitlenir: iki velinin eşzamanlı dondurma/açma işlemi sırayla işlenir.
      const links = await trx
        .selectFrom('guardian_links')
        .select(['id', 'frozen_at', 'status'])
        .where('child_account_id', '=', l.child_account_id)
        .orderBy('id')
        .forUpdate()
        .execute();
      const mine = links.find((x) => x.id === l.id);
      if (!frozen && !mine?.frozen_at) return; // bu veli dondurmadıysa açacağı bir şey yok
      await trx
        .updateTable('guardian_links')
        .set({ frozen_at: frozen ? new Date() : null })
        .where('id', '=', l.id)
        .execute();
      if (frozen) {
        await trx
          .updateTable('accounts')
          .set({ status: 'suspended' })
          .where('id', '=', l.child_account_id)
          .where('status', '=', 'active')
          .execute();
        return;
      }
      // Öbür veli de dondurduysa hesap askıda kalır; dondurma ancak her veli açınca kalkar.
      if (links.some((x) => x.id !== l.id && x.status === 'approved' && x.frozen_at)) return;
      // Yaptırımla askıya alınmış hesap veli eliyle açılmaz.
      const now = new Date();
      const sanctioned = await trx
        .selectFrom('sanctions')
        .select('id')
        .where('account_id', '=', l.child_account_id)
        .where('kind', '=', 'suspension')
        .where('lifted_at', 'is', null)
        .where((eb) => eb.or([eb('ends_at', 'is', null), eb('ends_at', '>', now)]))
        .executeTakeFirst();
      if (sanctioned)
        throw apiError(
          409,
          'sanctioned',
          'Hesap bir yaptırım nedeniyle askıda; dondurmayı kaldırmak hesabı açmaz. Yaptırım bitince hesap kendiliğinden açılır.',
        );
      await trx
        .updateTable('accounts')
        .set({ status: 'active' })
        .where('id', '=', l.child_account_id)
        .where('status', '=', 'suspended')
        .execute();
    });
    return { ok: true };
  }
}
