import { Injectable } from '@nestjs/common';
import type {
  GrantRoleBody,
  NoncompetingBody,
  RevokeRoleBody,
  RolesPage,
  RoleVerifyBody,
  StaffItem,
  StaffRole,
} from '@qlm/contracts';
import type { DB } from '@qlm/db';
import type { Kysely, Transaction } from 'kysely';
import { apiError } from '../../core/api-error';
import { InjectDb } from '../../core/db.module';
import { ageOn } from '../identity/identity.util';
import { AdminBase, uuid } from '../program/admin-base';

const ADULT_AGE = 18;

/** Bu görevi alan hesap yarışma dışı işaretlenir ve iki adımlı doğrulama beklenir (F2). */
const NONCOMPETING: StaffRole[] = [
  'editor',
  'judge',
  'coordinator',
  'ustad',
  'board_member',
  'data_officer',
];
const CONTEST_STATUSES = ['draft', 'active', 'completed', 'incomplete'] as const;

/** K-06: roller ve görevler (F2). Her değişiklik denetim kaydına yazılır. */
@Injectable()
export class RolesService {
  constructor(
    private readonly base: AdminBase,
    @InjectDb() private readonly db: Kysely<DB>,
  ) {}

  async page(accountId: string): Promise<RolesPage> {
    const r = await this.base.need(accountId, 'coordinator', 'ustad');
    const now = new Date();
    const rows = await this.db
      .selectFrom('staff_roles as sr')
      .innerJoin('profiles as p', 'p.account_id', 'sr.account_id')
      .innerJoin('accounts as a', 'a.id', 'sr.account_id')
      .leftJoin('seasons as s', 's.id', 'sr.season_id')
      .select([
        'sr.id',
        'sr.account_id',
        'p.pen_name',
        'sr.role',
        'sr.language_code',
        'sr.craft_code',
        'sr.specialties',
        'sr.valid_from',
        'sr.valid_until',
        'a.two_factor_enabled',
        'a.is_noncompeting',
        's.season_year',
      ])
      .where('sr.revoked_at', 'is', null)
      .where((eb) => eb.or([eb('sr.valid_until', 'is', null), eb('sr.valid_until', '>', now)]))
      .orderBy('sr.role')
      .orderBy('p.pen_name')
      .execute();
    const teachers = await this.db
      .selectFrom('institution_members as m')
      .innerJoin('institutions as i', 'i.id', 'm.institution_id')
      .innerJoin('profiles as p', 'p.account_id', 'm.account_id')
      .select(['m.institution_id', 'm.account_id', 'p.pen_name', 'i.name'])
      .where('m.member_role', '=', 'teacher')
      .where('m.approved_at', 'is', null)
      .execute();
    const insts = await this.db
      .selectFrom('institutions')
      .select(['id', 'name'])
      .where('verified_at', 'is', null)
      .execute();
    const season = await this.base.currentSeason();
    return {
      items: rows.map(
        (x): StaffItem => ({
          id: x.id,
          accountId: x.account_id,
          penName: x.pen_name,
          role: x.role as StaffRole,
          languageCode: x.language_code,
          craftCode: x.craft_code,
          seasonYear: x.season_year,
          specialties: x.specialties,
          validFrom: new Date(x.valid_from).toISOString(),
          validUntil: x.valid_until ? new Date(x.valid_until).toISOString() : null,
          twoFactor: x.two_factor_enabled,
          noncompeting: x.is_noncompeting,
        }),
      ),
      pending: [
        ...teachers.map((t) => ({
          kind: 'teacher' as const,
          id: `${t.institution_id}:${t.account_id}`,
          name: t.pen_name,
          who: t.name,
        })),
        ...insts.map((i) => ({ kind: 'institution' as const, id: i.id, name: i.name, who: null })),
      ],
      canGrantUstad: r.has('coordinator'),
      seasonId: season?.id ?? null,
    };
  }

  private async account(penName: string) {
    const a = await this.db
      .selectFrom('profiles as p')
      .innerJoin('accounts as a', 'a.id', 'p.account_id')
      .select(['a.id', 'a.status', 'a.is_noncompeting', 'a.birth_date'])
      .where('p.pen_name', '=', penName)
      .executeTakeFirst();
    if (a?.status !== 'active')
      throw apiError(
        404,
        'not_found',
        'Bu rumuzla etkin bir hesap bulunamadı. Rumuzu denetleyip yeniden deneyin.',
        {
          penName: 'Hesap bulunamadı.',
        },
      );
    return a;
  }

  async grant(accountId: string, b: GrantRoleBody) {
    const r = await this.base.need(accountId, 'coordinator', 'ustad');
    const actor = { accountId, role: r.role };
    if (b.role === 'ustad' && !r.has('coordinator'))
      throw apiError(
        403,
        'forbidden',
        'Üstad ataması yalnızca koordinatörün yetkisindedir. Koordinatöre başvurun.',
      );
    // Koordinatör, Üstad'ı atayan üst görevdir; Üstad kendine ya da başkasına koordinatörlük veremez.
    if (b.role === 'coordinator' && !r.has('coordinator'))
      throw apiError(
        403,
        'forbidden',
        'Koordinatör ataması yalnızca koordinatörün yetkisindedir. Koordinatöre başvurun.',
      );
    const target = await this.account(b.penName);
    // Karar (Hocam): görevli kendine görev veremez; görev başka bir görevlinin onayıyla gelir.
    if (target.id === accountId)
      throw apiError(
        403,
        'self_grant',
        'Kendinize görev veremezsiniz. Görevi başka bir koordinatör ya da Üstad vermelidir.',
      );
    // Karar (Hocam): 18 yaş altındaki hesaba görev verilmez.
    if (ageOn(new Date(target.birth_date)) < ADULT_AGE)
      throw apiError(
        409,
        'minor_account',
        '18 yaşından küçük hesaplara görev verilemez. Başka bir hesap seçin.',
        { penName: '18 yaşından küçük.' },
      );
    const season = await this.base.currentSeason();
    const seasonId = b.seasonScoped && season ? season.id : null;
    const program = await this.base.program();

    // Aynı sezonda editör ve hakem birlikte olamaz (veritabanı da engeller).
    const other = b.role === 'editor' ? 'judge' : b.role === 'judge' ? 'editor' : null;
    if (other) {
      const clash = await this.db
        .selectFrom('staff_roles')
        .select('id')
        .where('account_id', '=', target.id)
        .where('role', '=', other)
        .where('revoked_at', 'is', null)
        .where((eb) =>
          seasonId
            ? eb.or([eb('season_id', 'is', null), eb('season_id', '=', seasonId)])
            : eb.val(true),
        )
        .executeTakeFirst();
      if (clash)
        throw apiError(
          409,
          'role_conflict',
          'Aynı sezonda hem yayın editörü hem hakem olunamaz. Önce diğer görevi sonlandırın.',
        );
    }

    // Yarışan eseri olan kişi: eser yarışma dışına alınmadan görev verilmez.
    const noncomp = NONCOMPETING.includes(b.role);
    const mine = noncomp
      ? await this.db
          .selectFrom('works')
          .select(['id', 'title'])
          .where('author_account_id', '=', target.id)
          .where('is_noncompeting', '=', false)
          .where('status', 'in', [...CONTEST_STATUSES])
          .where((eb) => (season ? eb('season_id', '=', season.id) : eb.val(false)))
          .execute()
      : [];
    if (mine.length && !b.moveWorksOutOfContest)
      throw apiError(
        409,
        'has_competing_work',
        `Bu kişinin bu sezon yarışan ${mine.length} eseri var. Eserleri yarışma dışına almayı onaylayın ya da görev vermeyin.`,
        { moveWorksOutOfContest: 'Onay gerekli.' },
      );

    // İlk görevini alan hesabın açık oturumları ikinci adım olmadan açılmıştı (F2: görevliye iki adımlı
    // doğrulama zorunlu). Bu oturumlar kapatılır; görevli yeniden girerken ikinci adımı geçer.
    const wasStaff = (await this.base.roles(target.id)).length > 0;
    try {
      await this.db.transaction().execute(async (trx) => {
        if (!wasStaff)
          await trx
            .updateTable('sessions')
            .set({ revoked_at: new Date() })
            .where('account_id', '=', target.id)
            .where('revoked_at', 'is', null)
            .execute();
        const row = await trx
          .insertInto('staff_roles')
          .values({
            account_id: target.id,
            role: b.role,
            program_id: program.id,
            season_id: seasonId,
            language_code: b.languageCode,
            craft_code: b.craftCode,
            specialties: b.specialties,
            valid_until: b.validUntil ? new Date(b.validUntil) : null,
            granted_by: accountId,
          })
          .returning('id')
          .executeTakeFirstOrThrow();
        if (noncomp) {
          await trx
            .updateTable('accounts')
            .set({ is_noncompeting: true, noncompeting_reason: `Görev: ${b.role}` })
            .where('id', '=', target.id)
            .execute();
          if (mine.length)
            await trx
              .updateTable('works')
              .set({ is_noncompeting: true })
              .where(
                'id',
                'in',
                mine.map((m) => m.id),
              )
              .execute();
        }
        await this.base.audit(trx, actor, 'role.grant', 'account', target.id, {
          new: {
            role: b.role,
            season: seasonId,
            language: b.languageCode,
            specialties: b.specialties,
            roleId: row.id,
          },
        });
      });
    } catch (e) {
      if (String((e as Error).message).includes('yayın editörü ile hakem'))
        throw apiError(
          409,
          'role_conflict',
          'Aynı sezonda hem yayın editörü hem hakem olunamaz. Önce diğer görevi sonlandırın.',
        );
      throw e;
    }
    return { ok: true as const };
  }

  async revoke(accountId: string, roleId: string, b: RevokeRoleBody) {
    const r = await this.base.need(accountId, 'coordinator', 'ustad');
    const actor = { accountId, role: r.role };
    const row = await this.db
      .selectFrom('staff_roles')
      .select(['id', 'account_id', 'role'])
      .where('id', '=', uuid(roleId))
      .where('revoked_at', 'is', null)
      .executeTakeFirst();
    if (!row)
      throw apiError(
        404,
        'not_found',
        'Görev bulunamadı ya da zaten sona ermiş. Listeyi yenileyin.',
      );
    if ((row.role === 'ustad' || row.role === 'coordinator') && !r.has('coordinator'))
      throw apiError(
        403,
        'forbidden',
        row.role === 'ustad'
          ? 'Üstad görevini yalnızca koordinatör kaldırır. Koordinatöre başvurun.'
          : 'Koordinatör görevini yalnızca koordinatör kaldırır. Koordinatöre başvurun.',
      );
    await this.db.transaction().execute(async (trx) => {
      if (row.role === 'coordinator') {
        // Etkin koordinatör satırları kilitlenir: eşzamanlı iki kaldırma son koordinatörü de düşüremez.
        const live = await trx
          .selectFrom('staff_roles')
          .select('id')
          .where('role', '=', 'coordinator')
          .where('revoked_at', 'is', null)
          .where((eb) => eb.or([eb('valid_until', 'is', null), eb('valid_until', '>', new Date())]))
          .forUpdate()
          .execute();
        if (live.filter((x) => x.id !== row.id).length < 1)
          throw apiError(
            409,
            'last_coordinator',
            'Son koordinatörün görevi kaldırılamaz. Önce başka bir koordinatör atayın.',
          );
      }
      const done = await trx
        .updateTable('staff_roles')
        .set({ revoked_at: new Date(), revoke_reason: b.reason })
        .where('id', '=', row.id)
        .where('revoked_at', 'is', null)
        .executeTakeFirst();
      if (!Number(done.numUpdatedRows))
        throw apiError(
          404,
          'not_found',
          'Görev bulunamadı ya da zaten sona ermiş. Listeyi yenileyin.',
        );
      await this.releaseQueue(trx, row.account_id, row.role);
      await this.base.audit(trx, actor, 'role.revoke', 'account', row.account_id, {
        old: { role: row.role, roleId: row.id },
        reason: b.reason,
      });
    });
    return { ok: true as const };
  }

  /** Görevden alınan editörün açık kuyruğu boşaltılır; gönderimler yeniden sıraya girer (F2). */
  private async releaseQueue(trx: Transaction<DB>, accountId: string, role: string) {
    if (role !== 'editor') return;
    await trx
      .updateTable('submissions')
      .set({ status: 'queued_review', assigned_editor_id: null, assigned_at: null })
      .where('assigned_editor_id', '=', accountId)
      .where('status', '=', 'in_review')
      .execute();
  }

  async verify(accountId: string, b: RoleVerifyBody) {
    const r = await this.base.need(accountId, 'coordinator', 'ustad');
    const actor = { accountId, role: r.role };
    await this.db.transaction().execute(async (trx) => {
      if (b.kind === 'institution') {
        const x = await trx
          .updateTable('institutions')
          .set({ verified_at: new Date(), verified_by: accountId })
          .where('id', '=', uuid(b.id))
          .where('verified_at', 'is', null)
          .executeTakeFirst();
        if (!Number(x.numUpdatedRows))
          throw apiError(
            404,
            'not_found',
            'Kurum bulunamadı ya da doğrulanmış. Listeyi yenileyin.',
          );
        await this.base.audit(trx, actor, 'institution.verify', 'institution', b.id);
      } else {
        const [inst, acc] = b.id.split(':');
        const x = await trx
          .updateTable('institution_members')
          .set({ approved_at: new Date() })
          .where('institution_id', '=', uuid(inst ?? ''))
          .where('account_id', '=', uuid(acc ?? ''))
          .where('approved_at', 'is', null)
          .executeTakeFirst();
        if (!Number(x.numUpdatedRows))
          throw apiError(
            404,
            'not_found',
            'Öğretmen kaydı bulunamadı ya da doğrulanmış. Listeyi yenileyin.',
          );
        await this.base.audit(trx, actor, 'teacher.verify', 'account', acc ?? null, {
          new: { institution: inst },
        });
      }
    });
    return { ok: true as const };
  }

  async noncompeting(accountId: string, b: NoncompetingBody) {
    const r = await this.base.need(accountId, 'coordinator', 'ustad');
    const target = await this.account(b.penName);
    await this.db.transaction().execute(async (trx) => {
      await trx
        .updateTable('accounts')
        .set({ is_noncompeting: true, noncompeting_reason: b.reason })
        .where('id', '=', target.id)
        .execute();
      await this.base.audit(
        trx,
        { accountId, role: r.role },
        'account.noncompeting',
        'account',
        target.id,
        { reason: b.reason },
      );
    });
    return { ok: true as const };
  }
}
