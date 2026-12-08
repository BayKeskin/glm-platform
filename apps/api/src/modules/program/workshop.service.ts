import { Injectable, NotFoundException } from '@nestjs/common';
import type {
  AttendanceBody,
  GenreCode,
  Ok,
  RegisterResult,
  WorkshopBody,
  WorkshopItem,
  WorkshopsAdmin,
  WorkshopsPage,
} from '@qlm/contracts';
import { sql } from 'kysely';
import { apiError } from '../../core/api-error';
import { NotifyService } from '../notify/notify.service';
import { type Actor, AdminBase, uuid } from './admin-base';

const iso = (d: Date | string) => new Date(d).toISOString();
const MIN = 60_000;
/** Geçmiş atölyeler bu kadar gün geriye kadar listelenir. */
const PAST_DAYS = 365;

const ageOf = (birth: Date | string, now = new Date()): number => {
  const b = new Date(birth);
  let a = now.getUTCFullYear() - b.getUTCFullYear();
  if (
    now.getUTCMonth() < b.getUTCMonth() ||
    (now.getUTCMonth() === b.getUTCMonth() && now.getUTCDate() < b.getUTCDate())
  )
    a--;
  return a;
};

/** Yaş aralığı (uçlar dahil); alt ya da üst sınır yoksa o yönde açıktır. */
export const fitsAge = (age: number, min: number | null, max: number | null): boolean =>
  (min === null || age >= min) && (max === null || age <= max);

/** Çocukların katılabildiği atölye: alt yaş sınırı yetişkin yaşının altında (ya da yok). */
export const childAllowed = (min: number | null, adultAge = 18): boolean =>
  min === null || min < adultAge;

/**
 * O-17 atölyeler (D8) ve K-18 atölye yönetimi (F9). Yalnızca grup atölyesi vardır; bire bir görüşme sunulmaz.
 * Yürütücü mentor görevi olan ya da bir dalda Usta olan hesaptır. Kontenjan dolunca bekleme listesi; kayıt
 * iptal edilince listedeki ilk kişi kayda geçer. Çocuk hesabı yalnızca yaşına uygun atölyeleri görür, kaydında
 * veliye bilgi gider. Çocukların katılabildiği atölye kayıt yüklenmeden "tamamlandı" olmaz (veritabanı kuralı).
 */
@Injectable()
export class WorkshopService {
  constructor(
    private readonly base: AdminBase,
    private readonly notify: NotifyService,
  ) {}

  private get db() {
    return this.base.db;
  }

  private async viewer(id: string | null) {
    if (!id) return null;
    const a = await this.db
      .selectFrom('accounts')
      .innerJoin('regions', 'regions.code', 'accounts.region_code')
      .select([
        'accounts.id',
        'accounts.status',
        'accounts.birth_date',
        'regions.guardian_until_age',
      ])
      .where('accounts.id', '=', id)
      .executeTakeFirst();
    if (!a) return null;
    return { ...a, age: ageOf(a.birth_date), adultAge: a.guardian_until_age };
  }

  private rows() {
    return this.db
      .selectFrom('workshops as w')
      .innerJoin('profiles as h', 'h.account_id', 'w.host_account_id')
      .select([
        'w.id',
        'w.title',
        'w.description',
        'w.starts_at',
        'w.duration_minutes',
        'w.genre_code',
        'w.min_age',
        'w.max_age',
        'w.capacity',
        'w.status',
        'w.join_url',
        'w.recording_url',
        'h.pen_name as host',
        sql<string>`(SELECT count(*) FROM workshop_registrations r WHERE r.workshop_id = w.id AND r.status = 'registered')`.as(
          'registered',
        ),
      ]);
  }

  async list(viewerId: string | null): Promise<WorkshopsPage> {
    const v = await this.viewer(viewerId);
    const now = this.base.now();
    const rows = await this.rows()
      .where('w.starts_at', '>', new Date(now.getTime() - PAST_DAYS * 86_400_000))
      .orderBy('w.starts_at')
      .execute();
    const mine = v
      ? new Map(
          (
            await this.db
              .selectFrom('workshop_registrations')
              .select(['workshop_id', 'status'])
              .where('account_id', '=', v.id)
              .where('status', 'in', ['registered', 'waitlisted'])
              .execute()
          ).map((r) => [r.workshop_id, r.status as 'registered' | 'waitlisted']),
        )
      : new Map<string, 'registered' | 'waitlisted'>();
    const child = !!v && v.age < v.adultAge;
    const items = rows
      // Giriş yapan yalnızca yaşına uygun atölyeleri görür; çocukta kayda alınan (çocuklu) atölyeler.
      .filter((r) => !v || fitsAge(v.age, r.min_age, r.max_age))
      .map((r): WorkshopItem & { endsAt: number } => {
        const m = mine.get(r.id) ?? null;
        return {
          id: r.id,
          title: r.title,
          description: r.description,
          host: r.host,
          startsAt: iso(r.starts_at),
          durationMinutes: r.duration_minutes,
          genre: (r.genre_code as GenreCode | null) ?? null,
          minAge: r.min_age,
          maxAge: r.max_age,
          capacity: r.capacity,
          registered: Number(r.registered),
          status: r.status as WorkshopItem['status'],
          mine: m,
          joinUrl: m === 'registered' && r.status === 'scheduled' ? r.join_url : null,
          recordingUrl: m === 'registered' ? r.recording_url : null,
          endsAt: new Date(r.starts_at).getTime() + r.duration_minutes * MIN,
        };
      });
    const strip = ({ endsAt: _e, ...w }: WorkshopItem & { endsAt: number }): WorkshopItem => w;
    return {
      signedIn: !!v,
      child,
      upcoming: items
        .filter((w) => w.status !== 'completed' && w.endsAt > now.getTime())
        .map(strip),
      past: items
        .filter(
          (w) =>
            w.status === 'completed' || (w.status === 'scheduled' && w.endsAt <= now.getTime()),
        )
        .reverse()
        .map(strip),
    };
  }

  async register(me: string, workshopId: string): Promise<RegisterResult> {
    const v = await this.viewer(me);
    if (v?.status !== 'active')
      throw apiError(
        403,
        'account_inactive',
        'Hesabınız şu an atölyeye kaydolamıyor. Hesap durumunuzu Hesap ayarlarından görebilirsiniz.',
      );
    const res = await this.db.transaction().execute(async (trx) => {
      const w = await trx
        .selectFrom('workshops')
        .selectAll()
        .where('id', '=', uuid(workshopId))
        .forUpdate()
        .executeTakeFirst();
      if (!w || !fitsAge(v.age, w.min_age, w.max_age)) throw new NotFoundException();
      if (w.status !== 'scheduled' || new Date(w.starts_at) <= this.base.now())
        throw apiError(
          409,
          'workshop_closed',
          'Bu atölyeye kayıt kapandı. Yaklaşan diğer atölyelere bakabilirsiniz.',
        );
      const prev = await trx
        .selectFrom('workshop_registrations')
        .select('status')
        .where('workshop_id', '=', w.id)
        .where('account_id', '=', me)
        .executeTakeFirst();
      if (prev && prev.status !== 'cancelled')
        return { status: prev.status as RegisterResult['status'], title: w.title, fresh: false };
      const n = await trx
        .selectFrom('workshop_registrations')
        .select(sql<string>`count(*)`.as('n'))
        .where('workshop_id', '=', w.id)
        .where('status', '=', 'registered')
        .executeTakeFirstOrThrow();
      const status: RegisterResult['status'] =
        w.capacity !== null && Number(n.n) >= w.capacity ? 'waitlisted' : 'registered';
      await trx
        .insertInto('workshop_registrations')
        .values({ workshop_id: w.id, account_id: me, status })
        .onConflict((oc) =>
          oc
            .columns(['workshop_id', 'account_id'])
            .doUpdateSet({ status, registered_at: new Date(), cancelled_at: null }),
        )
        .execute();
      return { status, title: w.title, fresh: true };
    });
    if (res.fresh && v.age < v.adultAge) await this.tellGuardians(me, workshopId, res.title);
    return { status: res.status };
  }

  /** Çocuğun kaydında velisine bilgi (onay değil, D8). */
  private async tellGuardians(childId: string, workshopId: string, title: string) {
    const links = await this.db
      .selectFrom('guardian_links as l')
      .innerJoin('profiles as p', 'p.account_id', 'l.child_account_id')
      .select(['l.guardian_account_id', 'p.pen_name'])
      .where('l.child_account_id', '=', childId)
      .where('l.status', '=', 'approved')
      .where('l.guardian_account_id', 'is not', null)
      .execute();
    for (const l of links)
      await this.notify.notifyDecision(
        l.guardian_account_id as string,
        'workshop',
        { title, childPenName: l.pen_name },
        `workshop:${workshopId}:${childId}:guardian`,
      );
  }

  async unregister(me: string, workshopId: string): Promise<Ok> {
    const promoted = await this.db.transaction().execute(async (trx) => {
      const w = await trx
        .selectFrom('workshops')
        .select(['id', 'title', 'status', 'starts_at'])
        .where('id', '=', uuid(workshopId))
        .forUpdate()
        .executeTakeFirst();
      if (!w) throw new NotFoundException();
      const r = await trx
        .updateTable('workshop_registrations')
        .set({ status: 'cancelled', cancelled_at: new Date() })
        .where('workshop_id', '=', w.id)
        .where('account_id', '=', me)
        .where('status', 'in', ['registered', 'waitlisted'])
        .returning('status')
        .executeTakeFirst();
      if (!r) return null;
      if (w.status !== 'scheduled' || new Date(w.starts_at) <= this.base.now()) return null;
      // Boşalan yer bekleme listesindeki ilk kişiye geçer.
      const next = await trx
        .selectFrom('workshop_registrations')
        .select('account_id')
        .where('workshop_id', '=', w.id)
        .where('status', '=', 'waitlisted')
        .orderBy('registered_at')
        .limit(1)
        .executeTakeFirst();
      if (!next) return null;
      const room = await trx
        .selectFrom('workshops as w')
        .select([
          'w.capacity',
          sql<string>`(SELECT count(*) FROM workshop_registrations r WHERE r.workshop_id = w.id AND r.status = 'registered')`.as(
            'n',
          ),
        ])
        .where('w.id', '=', w.id)
        .executeTakeFirstOrThrow();
      if (room.capacity !== null && Number(room.n) >= room.capacity) return null;
      await trx
        .updateTable('workshop_registrations')
        .set({ status: 'registered' })
        .where('workshop_id', '=', w.id)
        .where('account_id', '=', next.account_id)
        .execute();
      return { accountId: next.account_id, title: w.title };
    });
    if (promoted)
      await this.notify.notifyDecision(
        promoted.accountId,
        'workshop',
        { title: promoted.title, change: 'promoted' },
        `workshop:${workshopId}:${promoted.accountId}:promoted`,
      );
    return { ok: true };
  }

  // ---------------------------------------------------------------- K-18
  private async coord(me: string): Promise<Actor> {
    const r = await this.base.need(me, 'coordinator');
    return { accountId: me, role: r.role };
  }

  /** Yürütücü olabilecekler: etkin mentor görevi ya da süresi dolmamış Usta basamağı. */
  private async hosts() {
    const now = new Date();
    return this.db
      .selectFrom('profiles as p')
      .innerJoin('accounts as a', 'a.id', 'p.account_id')
      .select(['p.account_id', 'p.pen_name'])
      .where('a.status', '=', 'active')
      .where((eb) =>
        eb.or([
          eb.exists(
            eb
              .selectFrom('staff_roles as r')
              .select('r.id')
              .whereRef('r.account_id', '=', 'p.account_id')
              .where('r.role', '=', 'mentor')
              .where('r.revoked_at', 'is', null)
              .where((x) => x.or([x('r.valid_until', 'is', null), x('r.valid_until', '>', now)])),
          ),
          eb.exists(
            eb
              .selectFrom('account_crafts as c')
              .select('c.account_id')
              .whereRef('c.account_id', '=', 'p.account_id')
              .where('c.rank', '=', 'master')
              .where((x) => x.or([x('c.valid_until', 'is', null), x('c.valid_until', '>', now)])),
          ),
        ]),
      )
      .orderBy('p.pen_name')
      .execute();
  }

  async admin(me: string): Promise<WorkshopsAdmin> {
    await this.coord(me);
    const [rows, regs, hosts, langs] = await Promise.all([
      this.rows()
        .select(
          sql<string>`(SELECT count(*) FROM workshop_registrations r WHERE r.workshop_id = w.id AND r.status = 'waitlisted')`.as(
            'waitlisted',
          ),
        )
        .orderBy('w.starts_at', 'desc')
        .limit(200)
        .execute(),
      this.db
        .selectFrom('workshop_registrations as r')
        .innerJoin('profiles as p', 'p.account_id', 'r.account_id')
        .select(['r.workshop_id', 'r.account_id', 'r.attended', 'p.pen_name'])
        .where('r.status', '=', 'registered')
        .orderBy('p.pen_name')
        .execute(),
      this.hosts(),
      this.db.selectFrom('languages').select(['code', 'name_native']).orderBy('code').execute(),
    ]);
    return {
      items: rows.map((r) => ({
        id: r.id,
        title: r.title,
        host: r.host,
        startsAt: iso(r.starts_at),
        status: r.status as WorkshopsAdmin['items'][number]['status'],
        registered: Number(r.registered),
        waitlisted: Number(r.waitlisted),
        capacity: r.capacity,
        childAllowed: childAllowed(r.min_age),
        recordingUrl: r.recording_url,
        attendees: regs
          .filter((x) => x.workshop_id === r.id)
          .map((x) => ({ accountId: x.account_id, penName: x.pen_name, attended: x.attended })),
      })),
      hosts: hosts.map((h) => ({ accountId: h.account_id, penName: h.pen_name })),
      languages: langs.map((l) => ({ code: l.code, name: l.name_native })),
    };
  }

  async create(me: string, b: WorkshopBody): Promise<Ok> {
    const actor = await this.coord(me);
    if (!(await this.hosts()).some((h) => h.account_id === b.hostId))
      throw apiError(
        400,
        'validation',
        'Yürütücü mentor ya da Usta olmalı. Listeden bir yürütücü seçin.',
        { hostId: 'Mentor ya da Usta olan birini seçin.' },
      );
    if (b.maxAge !== null && b.maxAge < b.minAge)
      throw apiError(400, 'validation', 'Yaş aralığı geçersiz. Üst yaşı alt yaştan büyük girin.', {
        maxAge: 'Üst yaş alt yaştan küçük olamaz.',
      });
    if (new Date(b.startsAt) <= this.base.now())
      throw apiError(400, 'validation', 'Atölye tarihi geçmişte. İleri bir tarih seçin.', {
        startsAt: 'İleri bir tarih seçin.',
      });
    const season = await this.base.currentSeason();
    if (!season) throw apiError(409, 'no_season', 'Açık bir sezon yok. Önce sezonu kurun (K-02).');
    const lang = await this.db
      .selectFrom('languages')
      .select('code')
      .where('code', '=', b.language)
      .executeTakeFirst();
    if (!lang)
      throw apiError(400, 'validation', 'Dil bulunamadı. Listeden bir dil seçin.', {
        language: 'Listeden seçin.',
      });
    await this.db.transaction().execute(async (trx) => {
      const w = await trx
        .insertInto('workshops')
        .values({
          season_id: season.id,
          title: b.title,
          description: b.description,
          language_code: b.language,
          genre_code: b.genre,
          min_age: b.minAge,
          max_age: b.maxAge,
          host_account_id: b.hostId,
          starts_at: new Date(b.startsAt),
          duration_minutes: b.durationMinutes,
          capacity: b.capacity,
          join_url: b.joinUrl,
          created_by: me,
        })
        .returning('id')
        .executeTakeFirstOrThrow();
      await this.base.audit(trx, actor, 'workshop.create', 'workshop', w.id, {
        new: { title: b.title, startsAt: b.startsAt, hostId: b.hostId },
      });
    });
    return { ok: true };
  }

  private async load(id: string) {
    const w = await this.db
      .selectFrom('workshops')
      .selectAll()
      .where('id', '=', uuid(id))
      .executeTakeFirst();
    if (!w) throw new NotFoundException();
    return w;
  }

  async cancel(me: string, id: string, reason: string): Promise<Ok> {
    const actor = await this.coord(me);
    const w = await this.load(id);
    if (w.status !== 'scheduled')
      throw apiError(409, 'workshop_closed', 'Atölye zaten iptal edilmiş ya da tamamlanmış.');
    const regs = await this.db.transaction().execute(async (trx) => {
      await trx
        .updateTable('workshops')
        .set({ status: 'cancelled', cancelled_at: new Date(), cancel_reason: reason })
        .where('id', '=', w.id)
        .where('status', '=', 'scheduled')
        .execute();
      await this.base.audit(trx, actor, 'workshop.cancel', 'workshop', w.id, { reason });
      return trx
        .selectFrom('workshop_registrations')
        .select('account_id')
        .where('workshop_id', '=', w.id)
        .where('status', 'in', ['registered', 'waitlisted'])
        .execute();
    });
    for (const r of regs)
      await this.notify.notifyDecision(
        r.account_id,
        'workshop',
        { title: w.title, change: 'cancelled' },
        `workshop:${w.id}:${r.account_id}:cancelled`,
      );
    return { ok: true };
  }

  async recording(me: string, id: string, url: string): Promise<Ok> {
    const actor = await this.coord(me);
    const w = await this.load(id);
    if (w.status === 'cancelled')
      throw apiError(409, 'workshop_closed', 'İptal edilen atölyeye kayıt yüklenmez.');
    await this.db.transaction().execute(async (trx) => {
      await trx
        .updateTable('workshops')
        .set({ recording_url: url })
        .where('id', '=', w.id)
        .execute();
      await this.base.audit(trx, actor, 'workshop.recording', 'workshop', w.id, {
        old: { url: w.recording_url },
        new: { url },
      });
    });
    return { ok: true };
  }

  async attendance(me: string, id: string, b: AttendanceBody): Promise<Ok> {
    await this.coord(me);
    const w = await this.load(id);
    if (new Date(w.starts_at) > this.base.now())
      throw apiError(
        409,
        'not_started',
        'Atölye henüz başlamadı. Katılımı atölyeden sonra işaretleyin.',
      );
    const r = await this.db
      .updateTable('workshop_registrations')
      .set({ attended: b.attended })
      .where('workshop_id', '=', w.id)
      .where('account_id', '=', b.accountId)
      .where('status', '=', 'registered')
      .returning('account_id')
      .executeTakeFirst();
    if (!r) throw new NotFoundException();
    return { ok: true };
  }

  async complete(me: string, id: string): Promise<Ok> {
    const actor = await this.coord(me);
    const w = await this.load(id);
    if (w.status !== 'scheduled')
      throw apiError(409, 'workshop_closed', 'Atölye zaten iptal edilmiş ya da tamamlanmış.');
    if (new Date(w.starts_at) > this.base.now())
      throw apiError(409, 'not_started', 'Atölye henüz yapılmadı. Atölyeden sonra tamamlayın.');
    if (childAllowed(w.min_age) && !w.recording_url && !w.recording_media_id)
      throw apiError(
        409,
        'recording_required',
        'Çocukların katılabildiği atölye kayıt yüklenmeden tamamlanamaz. Önce kaydı yükleyin.',
      );
    await this.db.transaction().execute(async (trx) => {
      await trx
        .updateTable('workshops')
        .set({ status: 'completed', completed_at: new Date() })
        .where('id', '=', w.id)
        .execute();
      await this.base.audit(trx, actor, 'workshop.complete', 'workshop', w.id);
    });
    return { ok: true };
  }
}
