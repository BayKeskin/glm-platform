import { ForbiddenException, Injectable, NotFoundException } from '@nestjs/common';
import type { SeasonStatus, StaffRole } from '@qlm/contracts';
import type { DB } from '@qlm/db';
import type { Kysely, Transaction } from 'kysely';
import { sql } from 'kysely';
import { config } from '../../core/config';
import { InjectDb } from '../../core/db.module';

export const SEQUENCE: SeasonStatus[] = [
  'draft',
  'announced',
  'writing',
  'completion',
  'reading',
  'judging',
  'results',
  'archived',
];
export const nextOf = (s: SeasonStatus): SeasonStatus | null =>
  SEQUENCE[SEQUENCE.indexOf(s) + 1] ?? null;
/** Geçişin tarih alanı: dönem bu alandaki ana ulaşınca takvim bir sonrakine geçirir. */
export const boundaryOf: Partial<Record<SeasonStatus, string>> = {
  draft: 'announce_at',
  announced: 'writing_starts_at',
  writing: 'writing_ends_at',
  completion: 'completion_ends_at',
  reading: 'reading_ends_at',
  judging: 'judging_ends_at',
  results: 'results_at',
};

export type Actor = { accountId: string; role: StaffRole };

const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;
/** Geçersiz kimlik veritabanına gitmeden 404 olur. */
export const uuid = (v: string): string => {
  if (!UUID.test(v)) throw new NotFoundException();
  return v;
};

export const tr = (i18n: unknown, lang = 'tr'): string => {
  const o = (i18n ?? {}) as Record<string, string>;
  return o[lang] ?? Object.values(o)[0] ?? '';
};

type Db = Kysely<DB> | Transaction<DB>;

/** Yönetim servislerinin ortak işleri: görev denetimi, denetim kaydı, program ve sezon. */
@Injectable()
export class AdminBase {
  constructor(@InjectDb() readonly db: Kysely<DB>) {}

  now(): Date {
    return config.devNow ? new Date(config.devNow + (Date.now() - bootAt)) : new Date();
  }

  /**
   * Hesabın geçerli görevleri. Askıdaki hesap okur olarak oturum açabilir ama yönetim yetkisi
   * kullanamaz: görevler yalnızca etkin hesapta sayılır.
   */
  async roles(accountId: string) {
    const now = new Date();
    return this.db
      .selectFrom('staff_roles')
      .innerJoin('accounts', 'accounts.id', 'staff_roles.account_id')
      .select([
        'staff_roles.id',
        'staff_roles.role',
        'staff_roles.language_code',
        'staff_roles.specialties',
        'staff_roles.season_id',
      ])
      .where('staff_roles.account_id', '=', accountId)
      .where('accounts.status', '=', 'active')
      .where('staff_roles.revoked_at', 'is', null)
      .where((eb) =>
        eb.or([eb('staff_roles.valid_until', 'is', null), eb('staff_roles.valid_until', '>', now)]),
      )
      .execute();
  }

  /** Görev yoksa 403. `role` verilen görevlerden en yetkilisi (Üstad ve koordinatör önce). */
  async need(accountId: string, ...allowed: StaffRole[]) {
    const rows = (await this.roles(accountId)).filter((r) =>
      (allowed as string[]).includes(r.role),
    );
    if (!rows.length) throw new ForbiddenException();
    const order = ['coordinator', 'ustad', ...allowed];
    const role = [...rows]
      .sort((a, b) => order.indexOf(a.role as string) - order.indexOf(b.role as string))
      .at(0)?.role as StaffRole;
    return {
      role,
      has: (r: StaffRole) => rows.some((x) => x.role === r),
      /** İlmî ekip: ilahiyat uzmanlığı olan kurul üyesi. */
      theology: rows.some((x) => x.role === 'board_member' && x.specialties.includes('theology')),
    };
  }

  async audit(
    db: Db,
    actor: Actor,
    action: string,
    subjectType: string,
    subjectId: string | null,
    o: { old?: unknown; new?: unknown; reason?: string | null } = {},
  ) {
    await db
      .insertInto('audit_log')
      .values({
        actor_account_id: actor.accountId,
        actor_role: actor.role,
        action,
        subject_type: subjectType,
        subject_id: subjectId,
        old_data: o.old === undefined ? null : JSON.stringify(o.old),
        new_data: o.new === undefined ? null : JSON.stringify(o.new),
        reason: o.reason ?? null,
      })
      .execute();
  }

  async program() {
    return this.db
      .selectFrom('programs')
      .selectAll()
      .where('slug', '=', config.defaultProgram)
      .executeTakeFirstOrThrow();
  }

  async season(id: string) {
    const s = await this.db
      .selectFrom('seasons')
      .innerJoin('programs', 'programs.id', 'seasons.program_id')
      .selectAll('seasons')
      .select('programs.timezone as tz')
      .where('seasons.id', '=', uuid(id))
      .where('programs.slug', '=', config.defaultProgram)
      .executeTakeFirst();
    if (!s) throw new NotFoundException();
    return s;
  }

  /**
   * Programın bugünkü sezonu: sürmekte olan (yazım … sonuç), yoksa ilan edilmiş, yoksa hazırlıktaki;
   * hepsi arşivdeyse en yenisi. Aynı durumda en yeni yıl.
   */
  async currentSeason() {
    const p = await this.program();
    const rows = await this.db
      .selectFrom('seasons')
      .selectAll()
      .where('program_id', '=', p.id)
      .orderBy('season_year', 'desc')
      .execute();
    const rank = ['writing', 'completion', 'reading', 'judging', 'results', 'announced', 'draft'];
    for (const st of rank) {
      const hit = rows.find((s) => s.status === st);
      if (hit) return hit;
    }
    return rows[0] ?? null;
  }
}
const bootAt = Date.now();

export { sql };
