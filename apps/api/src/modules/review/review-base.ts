import { ForbiddenException, Injectable } from '@nestjs/common';
import type { DB } from '@qlm/db';
import type { Kysely } from 'kysely';
import { config } from '../../core/config';
import { InjectDb } from '../../core/db.module';
import { type ReviewRules, reviewRules } from './rules';

export type StaffRoleName =
  | 'editor'
  | 'coordinator'
  | 'ustad'
  | 'board_member'
  | 'data_officer'
  | 'comment_moderator';

/** Yayın denetimi servislerinin ortak sorguları: görev kontrolü, kurallar, süresi dolan kilitler. */
@Injectable()
export class ReviewBase {
  constructor(@InjectDb() readonly db: Kysely<DB>) {}

  /** Programın bugünkü sezonu ve denetim kuralları (hazırlıktaki ve arşivlenen hariç). */
  async season(): Promise<{ id: string | null; rules: ReviewRules; endsAt: Date | null }> {
    const s = await this.db
      .selectFrom('seasons')
      .innerJoin('programs', 'programs.id', 'seasons.program_id')
      .select([
        'seasons.id',
        'seasons.rules',
        'seasons.writing_ends_at',
        'seasons.completion_ends_at',
      ])
      .where('programs.slug', '=', config.defaultProgram)
      .where('seasons.status', 'not in', ['draft', 'archived'])
      .orderBy('seasons.season_year', 'desc')
      .executeTakeFirst();
    return {
      id: s?.id ?? null,
      rules: reviewRules(s?.rules),
      endsAt: s ? ((s.completion_ends_at ?? s.writing_ends_at) as Date | null) : null,
    };
  }

  /** Hesabın geçerli görevleri (süresi dolmamış, geri alınmamış); askıdaki hesapta görev sayılmaz. */
  async roles(accountId: string) {
    const now = new Date();
    return this.db
      .selectFrom('staff_roles')
      .innerJoin('accounts', 'accounts.id', 'staff_roles.account_id')
      .select([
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

  /**
   * Görev yoksa 403. Dönen satır editörün dil ve uzmanlık kapsamını verir. Askıdaki hesabın oturumu okumaya açıktır
   * ama görev yetkisi kullanılamaz: hesap etkin değilse görev de yok sayılır.
   */
  async need(accountId: string, ...allowed: StaffRoleName[]) {
    const acc = await this.db
      .selectFrom('accounts')
      .select('status')
      .where('id', '=', accountId)
      .executeTakeFirst();
    if (acc?.status !== 'active') throw new ForbiddenException();
    const rows = await this.roles(accountId);
    const hit = rows.filter((r) => (allowed as string[]).includes(r.role));
    if (!hit.length) throw new ForbiddenException();
    return { rows: hit, has: (r: StaffRoleName) => hit.some((x) => x.role === r) };
  }

  /**
   * C2: 60 dakika işlem olmayan kilit düşer, gönderim kuyruğa döner. Süre sezon kuralından gelir.
   * Yazar geri almış (cancelled) kayıtlara dokunulmaz.
   */
  async releaseStale(): Promise<number> {
    const { rules } = await this.season();
    const cutoff = new Date(Date.now() - rules.lockMinutes * 60_000);
    const res = await this.db
      .updateTable('submissions')
      .set({ status: 'queued_review', assigned_editor_id: null, assigned_at: null })
      .where('status', '=', 'in_review')
      .where('last_activity_at', '<', cutoff)
      .executeTakeFirst();
    return Number(res.numUpdatedRows ?? 0);
  }
}
