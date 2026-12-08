import { Injectable, Logger } from '@nestjs/common';
import {
  href,
  lockedNotificationKinds,
  type NotificationItem,
  NotificationKind,
  type NotificationOpened,
  type NotificationSettings,
  type NotificationSettingsBody,
  type NotificationsPage,
} from '@qlm/contracts';
import { asView, type DB, type ReaderView } from '@qlm/db';
import { type Kysely, sql } from 'kysely';
import { InjectDb } from '../../core/db.module';
import { rules } from '../identity/auth.rules';
import { ageOn } from '../identity/identity.util';

@Injectable()
export class NotifyService {
  private readonly log = new Logger('Bildirim');
  constructor(@InjectDb() private readonly db: Kysely<DB>) {}

  // ---- O-13 bildirim merkezi

  /** Bildirimin gideceği ekran; bilinmeyen tür için null (bildirim yalnızca okundu olur). */
  private target(kind: string, p: Record<string, string>): string | null {
    if (kind === 'new_part' && p.workId && p.partNo)
      return href('O-06', { workId: p.workId, partNo: p.partNo });
    if (kind === 'list_entry' && p.workId) return href('O-05', { workId: p.workId });
    if (kind === 'comment_reply' && p.workId && p.partNo)
      return `${href('O-06', { workId: p.workId, partNo: p.partNo })}#yorumlar`;
    if (kind === 'work_ended' && p.workId) return href('O-05', { workId: p.workId });
    if ((kind === 'decision' || kind === 'changes_requested') && p.workId && p.partNo)
      return href('S-06', { workId: p.workId, partNo: p.partNo });
    if (kind === 'appeal_result' && p.workId && p.partNo)
      return href('S-06', { workId: p.workId, partNo: p.partNo });
    if ((kind === 'appeal_result' || kind === 'result') && p.workId)
      return href('S-13', { workId: p.workId });
    if (kind === 'judging') return p.to === 'K-09' ? href('K-09') : href('J-02');
    if (kind === 'workshop') return href('O-17');
    if (kind === 'application') return p.to === 'Y-13' ? href('Y-13') : href('S-12');
    if (kind === 'anthology' && p.invitationId)
      return href('S-14', { invitationId: p.invitationId });
    if (kind === 'little_pens') return href('V-05');
    if (kind === 'shift') return href('Y-11');
    if (kind === 'translation' && p.workId) return href('S-16', { workId: p.workId });
    if (kind === 'critique' && p.workId) return href('O-05', { workId: p.workId });
    // Ortak eser: sorumlu yazara giden haberler (kabul, ret, ayrılma) S-19'a, katkıcıya gidenler S-20'ye
    if (kind === 'co_work' && p.workId && ['accepted', 'declined', 'left'].includes(p.event ?? ''))
      return href('S-19', { workId: p.workId });
    if (kind === 'co_work') return href('S-20');
    if (kind === 'connection') return href('H-17');
    if (kind === 'guardian_request' && p.to === 'V-03') return href('V-03');
    if (kind === 'guardian_request') return href('H-05');
    if (kind === 'announcement') return href('O-01');
    return null;
  }

  async list(accountId: string): Promise<NotificationsPage> {
    const rows = await this.db
      .selectFrom('notifications')
      .select(['id', 'kind', 'payload', 'scheduled_for', 'read_at'])
      .where('account_id', '=', accountId)
      .where('channel', '=', 'in_app')
      .where('scheduled_for', '<=', new Date())
      .orderBy('scheduled_for', 'desc')
      .limit(100)
      .execute();
    const items: NotificationItem[] = rows.map((r) => {
      const params = Object.fromEntries(
        Object.entries((r.payload ?? {}) as Record<string, unknown>).map(([k, v]) => [
          k,
          String(v),
        ]),
      );
      return {
        id: r.id,
        kind: r.kind,
        params,
        createdAt: new Date(r.scheduled_for).toISOString(),
        read: r.read_at !== null,
        href: this.target(r.kind, params),
      };
    });
    return { items, unread: items.filter((i) => !i.read).length };
  }

  async open(accountId: string, id: string): Promise<NotificationOpened> {
    const row = await this.db
      .updateTable('notifications')
      .set({ read_at: new Date() })
      .where('id', '=', id)
      .where('account_id', '=', accountId)
      .where('read_at', 'is', null)
      .returning(['kind', 'payload'])
      .executeTakeFirst();
    if (row) return { href: this.target(row.kind, this.strings(row.payload)) };
    const seen = await this.db
      .selectFrom('notifications')
      .select(['kind', 'payload'])
      .where('id', '=', id)
      .where('account_id', '=', accountId)
      .executeTakeFirst();
    return { href: seen ? this.target(seen.kind, this.strings(seen.payload)) : null };
  }

  async readAll(accountId: string): Promise<void> {
    await this.db
      .updateTable('notifications')
      .set({ read_at: new Date() })
      .where('account_id', '=', accountId)
      .where('channel', '=', 'in_app')
      .where('read_at', 'is', null)
      .execute();
  }

  private strings(payload: unknown): Record<string, string> {
    return Object.fromEntries(
      Object.entries((payload ?? {}) as Record<string, unknown>).map(([k, v]) => [k, String(v)]),
    );
  }

  // ---- D6 üretim ve kuyruk

  /**
   * Yeni bölüm yayımlandığında takipçilere bildirim. Yayın hattı (dilim 5) bölüm yayımlanınca çağırır.
   * Uygulama içi bildirim hemen görünür; anlık bildirim ve e-posta kuyruğa yazılır, sessiz saatlere
   * göre ertelenir ve dispatchDue ile kademeli gönderilir. Tekrar çağrılsa çift bildirim üretmez.
   */
  async notifyNewPart(partId: string): Promise<number> {
    const part = await asView<ReaderView>(this.db)
      .selectFrom('reader_parts')
      .select(['work_id', 'part_no', 'work_title', 'pen_name', 'level_code'])
      .where('part_id', '=', partId)
      .executeTakeFirst();
    if (!part) return 0;
    // Eserin düzeyi sonradan yükseltildiyse (düzey değişikliği kararı) yaşı yetmeyen takipçiye başlık gitmez.
    const level = await this.db
      .selectFrom('levels')
      .select('reader_min_age')
      .where('code', '=', part.level_code as string)
      .executeTakeFirst();
    const minAge = part.level_code === 'adult' ? 18 : (level?.reader_min_age ?? 0);
    const followers = await this.db
      .selectFrom('follows')
      .innerJoin('accounts', 'accounts.id', 'follows.account_id')
      .select(['follows.account_id', 'accounts.timezone'])
      .where('follows.work_id', '=', part.work_id as string)
      .where('follows.notify', '=', true)
      .where('accounts.status', '=', 'active')
      .where(sql<boolean>`date_part('year', age(now(), accounts.birth_date)) >= ${minAge}`)
      .execute();
    if (!followers.length) return 0;
    const ids = followers.map((f) => f.account_id);
    const [prefs, sets] = await Promise.all([
      this.db
        .selectFrom('notification_preferences')
        .selectAll()
        .where('kind', '=', 'new_part')
        .where('account_id', 'in', ids)
        .execute(),
      this.db
        .selectFrom('notification_settings')
        .selectAll()
        .where('account_id', 'in', ids)
        .execute(),
    ]);
    const payload = JSON.stringify({
      workId: part.work_id,
      partNo: part.part_no,
      workTitle: part.work_title,
      penName: part.pen_name,
    });
    const now = new Date();
    const rows = followers.flatMap((f) => {
      const pref = prefs.find((p) => p.account_id === f.account_id);
      const set = sets.find((s) => s.account_id === f.account_id);
      const later = this.afterQuiet(
        now,
        set?.quiet_from as string | null,
        set?.quiet_to as string | null,
        f.timezone,
      );
      const base = {
        account_id: f.account_id,
        kind: 'new_part',
        payload,
        dedupe_key: `part:${partId}`,
      };
      return [
        ...((pref?.in_app ?? true)
          ? [{ ...base, channel: 'in_app' as const, scheduled_for: now, sent_at: now }]
          : []),
        ...((pref?.push ?? true)
          ? [{ ...base, channel: 'push' as const, scheduled_for: later }]
          : []),
        ...((pref?.email ?? false)
          ? [{ ...base, channel: 'email' as const, scheduled_for: later }]
          : []),
      ];
    });
    let n = 0;
    for (let i = 0; i < rows.length; i += 500) {
      const res = await this.db
        .insertInto('notifications')
        .values(rows.slice(i, i + 500))
        .onConflict((oc) => oc.doNothing())
        .executeTakeFirst();
      n += Number(res.numInsertedOrUpdatedRows ?? 0);
    }
    return n;
  }

  /**
   * Yazara karar bildirimi (C3, B4). Kapatılamaz türdür: uygulama içi bildirim hemen görünür;
   * anlık bildirim tercihe ve sessiz saate göre kuyruğa yazılır. Aynı karar için çift bildirim üretmez.
   */
  async notifyDecision(
    accountId: string,
    kind:
      | 'decision'
      | 'changes_requested'
      | 'appeal_result'
      | 'comment_reply'
      | 'report_result'
      | 'result'
      | 'judging'
      | 'workshop'
      | 'application'
      | 'anthology'
      | 'little_pens'
      | 'shift'
      | 'translation'
      | 'critique'
      | 'co_work'
      | 'connection'
      | 'guardian_request',
    payload: Record<string, string | number>,
    dedupeKey: string,
    /** Bildirim bu andan önce görünmez (ör. ileri tarihli sonuç ilanı). */
    notBefore?: Date,
  ): Promise<void> {
    const [acc, set, pref] = await Promise.all([
      this.db
        .selectFrom('accounts')
        .select('timezone')
        .where('id', '=', accountId)
        .executeTakeFirst(),
      this.db
        .selectFrom('notification_settings')
        .selectAll()
        .where('account_id', '=', accountId)
        .executeTakeFirst(),
      this.db
        .selectFrom('notification_preferences')
        .selectAll()
        .where('account_id', '=', accountId)
        .where('kind', '=', kind)
        .executeTakeFirst(),
    ]);
    if (!acc) return;
    const real = new Date();
    const now = notBefore && notBefore.getTime() > real.getTime() ? notBefore : real;
    const later = this.afterQuiet(
      now,
      set?.quiet_from as string | null,
      set?.quiet_to as string | null,
      acc.timezone,
    );
    const base = {
      account_id: accountId,
      kind,
      payload: JSON.stringify(payload),
      dedupe_key: dedupeKey,
    };
    await this.db
      .insertInto('notifications')
      .values([
        { ...base, channel: 'in_app' as const, scheduled_for: now, sent_at: now },
        ...((pref?.push ?? true)
          ? [{ ...base, channel: 'push' as const, scheduled_for: later }]
          : []),
        ...((pref?.email ?? false)
          ? [{ ...base, channel: 'email' as const, scheduled_for: later }]
          : []),
      ])
      .onConflict((oc) => oc.doNothing())
      .execute();
  }

  /**
   * Takip edilen eser tamamlandı, geri çekildi ya da kaldırıldı: tek bilgi bildirimi, takip kapanır.
   * `workTitle` çağıran tarafından verilir (eser artık okur görünümünde olmayabilir).
   */
  async closeFollows(workId: string, workTitle: string, reason: string): Promise<void> {
    await this.db.transaction().execute(async (trx) => {
      const f = await trx
        .selectFrom('follows')
        .select('account_id')
        .where('work_id', '=', workId)
        .execute();
      if (!f.length) return;
      await trx
        .insertInto('notifications')
        .values(
          f.map((x) => ({
            account_id: x.account_id,
            kind: 'work_ended',
            channel: 'in_app' as const,
            payload: JSON.stringify({ workId, workTitle, reason }),
            sent_at: new Date(),
            dedupe_key: `end:${workId}:${reason}`,
          })),
        )
        .onConflict((oc) => oc.doNothing())
        .execute();
      await trx.deleteFrom('follows').where('work_id', '=', workId).execute();
    });
  }

  /** Sessiz saat içindeyse bildirimin gönderileceği an (sessiz saatin bitişi); değilse şimdi. */
  afterQuiet(now: Date, from: string | null, to: string | null, tz: string): Date {
    if (!from || !to) return now;
    const mins = (hhmm: string) => Number(hhmm.slice(0, 2)) * 60 + Number(hhmm.slice(3, 5));
    const parts = new Intl.DateTimeFormat('en-GB', {
      timeZone: tz,
      hour: '2-digit',
      minute: '2-digit',
      hourCycle: 'h23',
    }).formatToParts(now);
    const m =
      Number(parts.find((p) => p.type === 'hour')?.value) * 60 +
      Number(parts.find((p) => p.type === 'minute')?.value);
    const f = mins(from);
    const t = mins(to);
    const quiet = f <= t ? m >= f && m < t : m >= f || m < t;
    if (!quiet) return now;
    const wait = (t - m + 1440) % 1440 || 1440;
    return new Date(Math.floor(now.getTime() / 60_000) * 60_000 + wait * 60_000);
  }

  /**
   * Kuyruktan vadesi gelen anlık bildirim ve e-postaları kademeli gönderir (her çağrıda en çok `limit`).
   * Çocuk hesabında günlük sınır dolmuşsa kalan bildirimler ertesi güne bırakılır; uygulama içi
   * bildirimler zaten birikmiştir. Gerçek push ve e-posta sağlayıcısı bağlanana dek gönderim günlüğe yazılır.
   */
  async dispatchDue(limit = 200): Promise<number> {
    const due = await this.db
      .selectFrom('notifications')
      .select(['id', 'account_id', 'channel', 'kind'])
      .where('sent_at', 'is', null)
      .where('channel', 'in', ['push', 'email'])
      .where('scheduled_for', '<=', new Date())
      .orderBy('scheduled_for')
      .limit(limit)
      .execute();
    let sent = 0;
    const startOfDay = new Date();
    startOfDay.setHours(0, 0, 0, 0);
    for (const n of due) {
      if (n.channel === 'push') {
        const set = await this.db
          .selectFrom('notification_settings')
          .select('daily_push_limit')
          .where('account_id', '=', n.account_id)
          .executeTakeFirst();
        if (set?.daily_push_limit != null) {
          const today = await this.db
            .selectFrom('notifications')
            .select((eb) => eb.fn.countAll<string>().as('c'))
            .where('account_id', '=', n.account_id)
            .where('channel', '=', 'push')
            .where('sent_at', '>=', startOfDay)
            .executeTakeFirstOrThrow();
          if (Number(today.c) >= set.daily_push_limit) {
            await this.db
              .updateTable('notifications')
              .set({ scheduled_for: new Date(startOfDay.getTime() + 86_400_000) })
              .where('id', '=', n.id)
              .execute();
            continue;
          }
        }
      }
      this.log.log(`${n.channel} → ${n.account_id} · ${n.kind}`);
      await this.db
        .updateTable('notifications')
        .set({ sent_at: new Date() })
        .where('id', '=', n.id)
        .execute();
      sent++;
    }
    return sent;
  }

  async settings(accountId: string): Promise<NotificationSettings> {
    const [prefs, set, acc] = await Promise.all([
      this.db
        .selectFrom('notification_preferences')
        .selectAll()
        .where('account_id', '=', accountId)
        .execute(),
      this.db
        .selectFrom('notification_settings')
        .selectAll()
        .where('account_id', '=', accountId)
        .executeTakeFirst(),
      this.db
        .selectFrom('accounts')
        .select('birth_date')
        .where('id', '=', accountId)
        .executeTakeFirstOrThrow(),
    ]);
    const byKind = new Map(prefs.map((p) => [p.kind, p]));
    const isMinor = ageOn(new Date(acc.birth_date)) < 18;
    const hhmm = (t: string | null | undefined) => (t ? String(t).slice(0, 5) : null);
    return {
      kinds: NotificationKind.options.map((kind) => {
        const p = byKind.get(kind);
        const locked = lockedNotificationKinds.includes(kind);
        return {
          kind,
          inApp: locked ? true : (p?.in_app ?? true),
          push: p?.push ?? true,
          email: p?.email ?? false,
          locked,
        };
      }),
      // Çocuk hesabında sessiz saatler dolu gelir (kayıtlı değer yoksa varsayılan).
      quietFrom: set
        ? hhmm(set.quiet_from as string | null)
        : isMinor
          ? rules.childQuietFrom
          : null,
      quietTo: set ? hhmm(set.quiet_to as string | null) : isMinor ? rules.childQuietTo : null,
      dailyPushLimit: set?.daily_push_limit ?? null,
      quietLockedByGuardian: false, // veli kilidi dilim 6'da
    };
  }

  async save(accountId: string, body: NotificationSettingsBody): Promise<void> {
    await this.db.transaction().execute(async (trx) => {
      for (const k of body.kinds) {
        const locked = lockedNotificationKinds.includes(k.kind);
        await trx
          .insertInto('notification_preferences')
          .values({
            account_id: accountId,
            kind: k.kind,
            in_app: locked ? true : k.inApp,
            push: k.push,
            email: k.email,
          })
          .onConflict((oc) =>
            oc
              .columns(['account_id', 'kind'])
              .doUpdateSet({ in_app: locked ? true : k.inApp, push: k.push, email: k.email }),
          )
          .execute();
      }
      // Velisi olan çocukta sessiz saatleri veli belirler (V-02); çocuğun kaydı onları değiştirmez.
      const guarded = await trx
        .selectFrom('guardian_links')
        .select('id')
        .where('child_account_id', '=', accountId)
        .where('status', '=', 'approved')
        .executeTakeFirst();
      const v = guarded
        ? { daily_push_limit: body.dailyPushLimit }
        : {
            quiet_from: body.quietFrom,
            quiet_to: body.quietTo,
            daily_push_limit: body.dailyPushLimit,
          };
      await trx
        .insertInto('notification_settings')
        .values({ account_id: accountId, ...v })
        .onConflict((oc) => oc.column('account_id').doUpdateSet(v))
        .execute();
    });
  }
}
