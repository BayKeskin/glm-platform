import { Injectable, NotFoundException } from '@nestjs/common';
import {
  type AssignShiftBody,
  localToInstant,
  type Ok,
  type ShiftSlot,
  type ShiftsPage,
} from '@qlm/contracts';
import { sql } from 'kysely';
import { apiError } from '../../core/api-error';
import { type Phase2Rules, phase2Rules } from '../../core/phase2-rules';
import { NotifyService } from '../notify/notify.service';
import { addDays, dayIn, weekday, weekStart } from '../works/rules';
import { ReviewBase } from './review-base';

const iso = (d: Date | string) => new Date(d).toISOString();
const SLOTS: ShiftSlot[] = ['morning', 'noon', 'evening'];
const toDay = (d: Date | string) =>
  typeof d === 'string' ? d.slice(0, 10) : d.toISOString().slice(0, 10);

export const slotSpan = (r: Phase2Rules, s: ShiftSlot): [string, string] =>
  s === 'morning' ? r.shiftMorning : s === 'noon' ? r.shiftNoon : r.shiftEvening;

/**
 * Y-11 vardiya çizelgesi (F3). Koordinatör haftalık çizelgeyi girer (sabah, öğle, akşam; saatler sezon kuralında).
 * Boş vardiya uyarıdır, çizelge yine geçerlidir; hafta sonu hiç editör yoksa kırmızı uyarı. Editör hasta ya da izinliyse
 * devir talebi yazar; koordinatör yedek çağırır. Vardiyası başlayan editörde belirli süre işlem yoksa koordinatöre
 * bildirim gider (çalışan). Çizelge kuyruğu kısıtlamaz: kuyruk her editöre açık kalır.
 */
@Injectable()
export class ShiftsService {
  private lastTick = 0;
  constructor(
    private readonly base: ReviewBase,
    private readonly notify: NotifyService,
  ) {}

  private get db() {
    return this.base.db;
  }

  private async ctx() {
    const [p, season] = await Promise.all([
      this.db.selectFrom('programs').select('timezone').limit(1).executeTakeFirst(),
      this.base.season(),
    ]);
    const raw = season.id
      ? (
          await this.db
            .selectFrom('seasons')
            .select('rules')
            .where('id', '=', season.id)
            .executeTakeFirst()
        )?.rules
      : {};
    return { tz: p?.timezone ?? 'Europe/Istanbul', rules: phase2Rules(raw) };
  }

  /** Etkin editörler ve dil kapsamları (boş kapsam bütün diller). */
  private async editors() {
    const now = new Date();
    const rows = await this.db
      .selectFrom('staff_roles as r')
      .innerJoin('accounts as a', 'a.id', 'r.account_id')
      .innerJoin('profiles as p', 'p.account_id', 'r.account_id')
      .select(['r.account_id', 'r.language_code', 'r.specialties', 'p.pen_name'])
      .where('r.role', '=', 'editor')
      .where('r.revoked_at', 'is', null)
      .where('a.status', '=', 'active')
      .where((eb) => eb.or([eb('r.valid_until', 'is', null), eb('r.valid_until', '>', now)]))
      .orderBy('p.pen_name')
      .execute();
    const by = new Map<
      string,
      { penName: string; languages: string[]; specialties: Set<string> }
    >();
    for (const r of rows) {
      const e = by.get(r.account_id) ?? {
        penName: r.pen_name,
        languages: [],
        specialties: new Set(),
      };
      e.languages.push(r.language_code ?? '*');
      for (const s of r.specialties) e.specialties.add(s);
      by.set(r.account_id, e);
    }
    return by;
  }

  async page(me: string, hafta?: string): Promise<ShiftsPage> {
    const { has } = await this.base.need(me, 'editor', 'coordinator');
    const { tz, rules } = await this.ctx();
    const start = weekStart(hafta ?? dayIn(tz, new Date()));
    const end = addDays(start, 6);
    const [rows, eds] = await Promise.all([
      this.db
        .selectFrom('editor_shifts as s')
        .innerJoin('profiles as p', 'p.account_id', 's.account_id')
        .select([
          's.id',
          's.account_id',
          's.shift_date',
          's.slot',
          's.language_code',
          's.handover_reason',
          's.backup_called_at',
          'p.pen_name',
        ])
        .where('s.cancelled_at', 'is', null)
        .where('s.shift_date', '>=', sql<Date>`${start}::date`)
        .where('s.shift_date', '<=', sql<Date>`${end}::date`)
        .orderBy('p.pen_name')
        .execute(),
      this.editors(),
    ]);
    let empty = 0;
    let weekendEmpty = false;
    const days = [0, 1, 2, 3, 4, 5, 6].map((i) => {
      const date = addDays(start, i);
      const weekend = weekday(date) >= 5;
      const today = rows.filter((r) => r.shift_date && toDay(r.shift_date) === date);
      if (weekend && today.length === 0) weekendEmpty = true;
      const slots = SLOTS.map((slot) => {
        const shifts = today
          .filter((r) => r.slot === slot)
          .map((r) => ({
            id: r.id,
            penName: r.pen_name,
            language: r.language_code,
            specialties: [...(eds.get(r.account_id)?.specialties ?? [])],
            // Devir gerekçesi (hastalık, izin) kişiseldir: yalnızca koordinatör ve vardiyanın sahibi görür.
            handoverReason: has('coordinator') || r.account_id === me ? r.handover_reason : null,
            backupCalledAt: r.backup_called_at ? iso(r.backup_called_at) : null,
            mine: r.account_id === me,
          }));
        if (!shifts.length) empty++;
        return { slot, shifts };
      });
      return {
        date,
        weekend,
        noSpecialist: !today.some((r) => eds.get(r.account_id)?.specialties.has('pedagogy')),
        slots,
      };
    });
    return {
      weekStart: start,
      canAssign: has('coordinator'),
      slots: SLOTS.map((slot) => {
        const [from, to] = slotSpan(rules, slot);
        return { slot, from, to };
      }),
      days,
      weekendEmpty,
      emptySlots: empty,
      editors: has('coordinator')
        ? [...eds.entries()].map(([accountId, e]) => ({
            accountId,
            penName: e.penName,
            languages: e.languages,
          }))
        : [],
    };
  }

  async assign(me: string, b: AssignShiftBody): Promise<Ok> {
    await this.base.need(me, 'coordinator');
    const { tz, rules } = await this.ctx();
    const e = (await this.editors()).get(b.accountId);
    if (!e || !(e.languages.includes('*') || e.languages.includes(b.language)))
      throw apiError(
        400,
        'validation',
        'Bu kişi bu dilde etkin editör değil. Listeden bir editör seçin.',
        {
          accountId: 'Bu dilde editör seçin.',
        },
      );
    const [from, to] = slotSpan(rules, b.slot);
    const starts = localToInstant(`${b.date}T${from}`, tz);
    const ends = localToInstant(`${b.date}T${to}`, tz);
    if (!starts || !ends) throw apiError(400, 'validation', 'Tarih okunamadı. Takvimden seçin.');
    try {
      await this.db.transaction().execute(async (trx) => {
        const s = await trx
          .insertInto('editor_shifts')
          .values({
            account_id: b.accountId,
            language_code: b.language,
            shift_date: sql<Date>`${b.date}::date`,
            slot: b.slot,
            starts_at: new Date(starts),
            ends_at: new Date(ends),
            assigned_by: me,
          })
          .returning('id')
          .executeTakeFirstOrThrow();
        await trx
          .insertInto('audit_log')
          .values({
            actor_account_id: me,
            actor_role: 'coordinator',
            action: 'shift.assign',
            subject_type: 'editor_shift',
            subject_id: s.id,
            new_data: JSON.stringify(b),
          })
          .execute();
      });
    } catch (err) {
      if ((err as { code?: string }).code === '23505')
        throw apiError(409, 'already_assigned', 'Bu editör bu vardiyada zaten var.');
      throw err;
    }
    await this.notify.notifyDecision(
      b.accountId,
      'shift',
      { date: b.date, slot: b.slot },
      `shift:${b.accountId}:${b.date}:${b.slot}`,
    );
    return { ok: true };
  }

  private async shift(id: string) {
    if (!/^[0-9a-f-]{36}$/i.test(id)) throw new NotFoundException();
    const s = await this.db
      .selectFrom('editor_shifts')
      .selectAll()
      .where('id', '=', id)
      .where('cancelled_at', 'is', null)
      .executeTakeFirst();
    if (!s) throw new NotFoundException();
    return s;
  }

  async cancel(me: string, id: string): Promise<Ok> {
    await this.base.need(me, 'coordinator');
    const s = await this.shift(id);
    await this.db.transaction().execute(async (trx) => {
      await trx
        .updateTable('editor_shifts')
        .set({ cancelled_at: new Date() })
        .where('id', '=', s.id)
        .execute();
      await trx
        .insertInto('audit_log')
        .values({
          actor_account_id: me,
          actor_role: 'coordinator',
          action: 'shift.cancel',
          subject_type: 'editor_shift',
          subject_id: s.id,
        })
        .execute();
    });
    return { ok: true };
  }

  private async coordinators(): Promise<string[]> {
    const rows = await this.db
      .selectFrom('staff_roles')
      .select('account_id')
      .distinct()
      .where('role', '=', 'coordinator')
      .where('revoked_at', 'is', null)
      .execute();
    return rows.map((r) => r.account_id);
  }

  async handover(me: string, id: string, reason: string): Promise<Ok> {
    await this.base.need(me, 'editor');
    const s = await this.shift(id);
    if (s.account_id !== me) throw new NotFoundException();
    if (new Date(s.ends_at) <= new Date())
      throw apiError(409, 'shift_over', 'Bu vardiya bitti; devir talebi açılamaz.');
    await this.db
      .updateTable('editor_shifts')
      .set({ handover_reason: reason, handover_requested_at: new Date() })
      .where('id', '=', s.id)
      .execute();
    for (const c of await this.coordinators())
      await this.notify.notifyDecision(
        c,
        'shift',
        { change: 'handover', date: s.shift_date ? toDay(s.shift_date) : '', slot: s.slot ?? '' },
        `shift:${s.id}:handover:${c}`,
      );
    return { ok: true };
  }

  async backup(me: string, id: string): Promise<Ok> {
    await this.base.need(me, 'coordinator');
    const s = await this.shift(id);
    await this.db
      .updateTable('editor_shifts')
      .set({ backup_called_at: new Date() })
      .where('id', '=', s.id)
      .execute();
    // Yedek çağrısı: aynı dili kapsayan ve bu vardiyada olmayan editörlere bildirim
    for (const [accountId, e] of await this.editors())
      if (
        accountId !== s.account_id &&
        (e.languages.includes('*') || e.languages.includes(s.language_code))
      )
        await this.notify.notifyDecision(
          accountId,
          'shift',
          { change: 'backup', date: s.shift_date ? toDay(s.shift_date) : '', slot: s.slot ?? '' },
          `shift:${s.id}:backup:${accountId}`,
        );
    return { ok: true };
  }

  /** Çalışan: vardiyası başlamış ama belirli süredir işlem yapmamış editörü koordinatöre bildirir. */
  async noShowTick(now = new Date()): Promise<number> {
    if (now.getTime() - this.lastTick < 300_000) return 0;
    this.lastTick = now.getTime();
    const { rules } = await this.ctx();
    const limit = new Date(now.getTime() - rules.shiftNoShowMinutes * 60_000);
    const rows = await this.db
      .selectFrom('editor_shifts as s')
      .innerJoin('profiles as p', 'p.account_id', 's.account_id')
      .select(['s.id', 's.account_id', 's.starts_at', 's.slot', 's.shift_date', 'p.pen_name'])
      .where('s.cancelled_at', 'is', null)
      .where('s.no_show_notified_at', 'is', null)
      .where('s.starts_at', '<=', limit)
      .where('s.ends_at', '>', now)
      .where(({ not, exists, selectFrom }) =>
        not(
          exists(
            selectFrom('submissions as x')
              .select('x.id')
              .whereRef('x.assigned_editor_id', '=', 's.account_id')
              .whereRef('x.assigned_at', '>=', 's.starts_at'),
          ),
        ),
      )
      .execute();
    for (const r of rows) {
      await this.db
        .updateTable('editor_shifts')
        .set({ no_show_notified_at: now })
        .where('id', '=', r.id)
        .execute();
      for (const c of await this.coordinators())
        await this.notify.notifyDecision(
          c,
          'shift',
          { change: 'no_show', penName: r.pen_name, slot: r.slot ?? '' },
          `shift:${r.id}:noshow:${c}`,
        );
    }
    return rows.length;
  }
}
