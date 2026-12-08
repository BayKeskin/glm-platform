import { Injectable } from '@nestjs/common';
import type { DB } from '@qlm/db';
import { type Kysely, sql, type Transaction } from 'kysely';
import { config } from '../../core/config';
import { InjectDb } from '../../core/db.module';
import { NotifyService } from '../notify/notify.service';
import { AdminBase } from '../program/admin-base';

type Db = Kysely<DB> | Transaction<DB>;

/** Etkin atama: çekilmiş ya da başkasına aktarılmış olmayan. */
export const ACTIVE = ['assigned', 'in_progress', 'submitted'] as const;

/**
 * Hakemlik modülünün ortak işleri: hakem uygunluğu, beyan, sezon seçimi ve bildirim. Hakemin metne erişimi
 * yalnızca kimliksiz görünümle olur (JudgeService); burada metin okunmaz.
 */
@Injectable()
export class JudgingBase {
  constructor(
    readonly admin: AdminBase,
    @InjectDb() readonly db: Kysely<DB>,
    readonly notify: NotifyService,
  ) {}

  now(): Date {
    return this.admin.now();
  }

  /**
   * Hakemliğin sezonu: okuma, değerlendirme ya da sonuç dönemindeki en yeni sezon; yoksa programın bugünkü
   * sezonu. Yazım dönemi süren bir sonraki sezon hakemliği etkilemez.
   */
  async judgingSeason() {
    const p = await this.admin.program();
    const s = await this.db
      .selectFrom('seasons')
      .selectAll()
      .where('program_id', '=', p.id)
      .where('status', 'in', ['reading', 'judging', 'results'])
      .orderBy('season_year', 'desc')
      .executeTakeFirst();
    return s ?? (await this.admin.currentSeason());
  }

  /** Sezonda hakem görevi olan (süresi dolmamış, kaldırılmamış) hesaplar. */
  async judgesOf(db: Db, seasonId: string, language: string | null = null) {
    const now = new Date();
    let q = db
      .selectFrom('staff_roles as r')
      .innerJoin('profiles as p', 'p.account_id', 'r.account_id')
      .innerJoin('accounts as a', 'a.id', 'r.account_id')
      .select(['r.account_id', 'p.pen_name', 'r.specialties'])
      .where('r.role', '=', 'judge')
      .where('r.revoked_at', 'is', null)
      .where('a.status', '=', 'active')
      .where((eb) => eb.or([eb('r.valid_until', 'is', null), eb('r.valid_until', '>', now)]))
      .where((eb) => eb.or([eb('r.season_id', 'is', null), eb('r.season_id', '=', seasonId)]));
    if (language)
      q = q.where((eb) =>
        eb.or([eb('r.language_code', 'is', null), eb('r.language_code', '=', language)]),
      );
    const rows = await q.execute();
    const seen = new Map<string, (typeof rows)[number]>();
    for (const r of rows) if (!seen.has(r.account_id)) seen.set(r.account_id, r);
    return [...seen.values()];
  }

  /** Beyan imzası: sezonda "başka çatışmam yok" satırı. */
  async signedAt(db: Db, accountId: string, seasonId: string): Promise<Date | null> {
    const r = await db
      .selectFrom('conflict_declarations')
      .select('declared_at')
      .where('declarer_account_id', '=', accountId)
      .where('season_id', '=', seasonId)
      .where('reason', '=', 'none')
      .where('subject_account_id', 'is', null)
      .orderBy('declared_at', 'desc')
      .executeTakeFirst();
    return r ? new Date(r.declared_at) : null;
  }

  async signedSet(db: Db, seasonId: string): Promise<Set<string>> {
    const rows = await db
      .selectFrom('conflict_declarations')
      .select('declarer_account_id')
      .where('season_id', '=', seasonId)
      .where('reason', '=', 'none')
      .where('subject_account_id', 'is', null)
      .execute();
    return new Set(rows.map((r) => r.declarer_account_id));
  }

  /** Hakemin sezondaki etkin atama sayısı (iş yükü). */
  async loads(db: Db, seasonId: string): Promise<Map<string, number>> {
    const rows = await db
      .selectFrom('judge_assignments as a')
      .innerJoin('judging_rounds as r', 'r.id', 'a.round_id')
      .select(['a.judge_account_id', (eb) => eb.fn.countAll<string>().as('n')])
      .where('r.season_id', '=', seasonId)
      .where('a.status', 'in', [...ACTIVE])
      .groupBy('a.judge_account_id')
      .execute();
    return new Map(rows.map((r) => [r.judge_account_id, Number(r.n)]));
  }

  /**
   * Bir eseri değerlendirebilecek hakemler, iş yükü azdan çoğa (eşitlikte tür uzmanlığı önce): beyanı imzalamış,
   * eserin yazarı olmayan, yazarla çatışma beyan etmemiş ve bu eserde zaten ataması olmayan.
   */
  async candidates(
    db: Db,
    o: { roundId: string; seasonId: string; blindCode: string; language: string; genre: string },
  ) {
    const w = await db
      .selectFrom('blind_codes as b')
      .innerJoin('works as w', 'w.id', 'b.work_id')
      .select(['w.id as work_id', 'w.author_account_id'])
      .where('b.blind_code', '=', o.blindCode)
      .executeTakeFirstOrThrow();
    // Ortak eserde bütün katkıcılar eserin yazarı sayılır (hakem olamaz, çatışma beyanı hepsi için bakılır)
    const authors = [
      w.author_account_id,
      ...(
        await db
          .selectFrom('work_contributors')
          .select('account_id')
          .where('work_id', '=', w.work_id)
          .where('status', '=', 'accepted')
          .execute()
      ).map((r) => r.account_id),
    ];
    const [judges, signed, loads] = await Promise.all([
      this.judgesOf(db, o.seasonId, o.language),
      this.signedSet(db, o.seasonId),
      this.loads(db, o.seasonId),
    ]);
    const conflicted = new Set(
      (
        await db
          .selectFrom('conflict_declarations')
          .select('declarer_account_id')
          .where('subject_account_id', 'in', authors)
          .where((eb) => eb.or([eb('season_id', 'is', null), eb('season_id', '=', o.seasonId)]))
          .execute()
      ).map((r) => r.declarer_account_id),
    );
    const already = new Set(
      (
        await db
          .selectFrom('judge_assignments')
          .select('judge_account_id')
          .where('round_id', '=', o.roundId)
          .where('blind_code', '=', o.blindCode)
          .execute()
      ).map((r) => r.judge_account_id),
    );
    return judges
      .filter(
        (j) =>
          signed.has(j.account_id) &&
          !authors.includes(j.account_id) &&
          !conflicted.has(j.account_id) &&
          !already.has(j.account_id),
      )
      .sort(
        (a, b) =>
          (loads.get(a.account_id) ?? 0) - (loads.get(b.account_id) ?? 0) ||
          Number(b.specialties.includes(`genre:${o.genre}`)) -
            Number(a.specialties.includes(`genre:${o.genre}`)) ||
          a.pen_name.localeCompare(b.pen_name, 'tr'),
      );
  }

  /** Koordinatörlere uygulama içi bildirim (çekilme, eksik hakem). */
  async tellCoordinators(payload: Record<string, string>, key: string) {
    const rows = await this.db
      .selectFrom('staff_roles')
      .select('account_id')
      .where('role', '=', 'coordinator')
      .where('revoked_at', 'is', null)
      .execute();
    for (const r of new Set(rows.map((x) => x.account_id)))
      await this.notify.notifyDecision(r, 'judging', { ...payload, to: 'K-09' }, `${key}:${r}`);
  }

  /** Pedagog ya da öğretmen: herhangi bir görevinde `pedagogy` uzmanlığı olan. */
  async pedagogues(db: Db, ids: string[]): Promise<Set<string>> {
    if (!ids.length) return new Set();
    const rows = await db
      .selectFrom('staff_roles')
      .select('account_id')
      .where('account_id', 'in', ids)
      .where('revoked_at', 'is', null)
      .where(sql<boolean>`'pedagogy' = ANY(specialties)`)
      .execute();
    return new Set(rows.map((r) => r.account_id));
  }

  get program() {
    return config.defaultProgram;
  }
}
