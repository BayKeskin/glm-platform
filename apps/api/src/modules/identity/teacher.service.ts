import { Injectable } from '@nestjs/common';
import type {
  InstitutionResults,
  MembershipStatus,
  Ok,
  TeacherApplyBody,
  TeacherPage,
} from '@qlm/contracts';
import type { DB } from '@qlm/db';
import type { Kysely } from 'kysely';
import { apiError } from '../../core/api-error';
import { InjectDb } from '../../core/db.module';
import { ageOn } from './identity.util';

const iso = (d: Date | string) => new Date(d).toISOString();

export const membershipStatus = (m: {
  approved_at: Date | null;
  rejected_at: Date | null;
  ended_at: Date | null;
}): MembershipStatus =>
  m.ended_at ? 'ended' : m.rejected_at ? 'rejected' : m.approved_at ? 'approved' : 'pending';

/**
 * V-04 öğretmen: kurum doğrulama (A6). Yetişkin kullanıcı okulunu bulur ya da ekler, kurum e-postası ya da görev
 * belgesiyle başvurur; koordinatör K-06'da doğrular. Listede olmayan okul koordinatör doğrulayana kadar bekler.
 * Belge yüklemesi dosya deposu bağlanınca gelir; şimdilik belgenin bağlantısı ya da açıklaması yazılır (Varsayım).
 */
@Injectable()
export class TeacherService {
  constructor(@InjectDb() private readonly db: Kysely<DB>) {}

  private async me(me: string) {
    const a = await this.db
      .selectFrom('accounts')
      .select(['status', 'birth_date', 'region_code'])
      .where('id', '=', me)
      .executeTakeFirstOrThrow();
    return { ...a, adult: ageOn(new Date(a.birth_date)) >= 18 };
  }

  private latest(me: string) {
    return this.db
      .selectFrom('institution_members as m')
      .innerJoin('institutions as i', 'i.id', 'm.institution_id')
      .select([
        'm.institution_id',
        'm.position',
        'm.approved_at',
        'm.rejected_at',
        'm.reject_reason',
        'm.ended_at',
        'm.requested_at',
        'i.name',
        'i.city',
        'i.verified_at',
      ])
      .where('m.account_id', '=', me)
      .where('m.member_role', '=', 'teacher')
      .orderBy('m.requested_at', 'desc')
      .limit(1)
      .executeTakeFirst();
  }

  async page(me: string): Promise<TeacherPage> {
    const [a, m] = await Promise.all([this.me(me), this.latest(me)]);
    return {
      adult: a.adult,
      membership: m
        ? {
            institutionName: m.name,
            city: m.city,
            institutionVerified: !!m.verified_at,
            position: m.position,
            status: membershipStatus(m),
            rejectReason: m.rejected_at ? m.reject_reason : null,
            requestedAt: iso(m.requested_at),
          }
        : null,
    };
  }

  async search(q: string): Promise<InstitutionResults> {
    const like = `%${q.replace(/[%_\\]/g, (c) => `\\${c}`)}%`;
    const rows = await this.db
      .selectFrom('institutions')
      .select(['id', 'name', 'city', 'verified_at'])
      .where('kind', '=', 'school')
      .where('name', 'ilike', like)
      .orderBy('name')
      .limit(20)
      .execute();
    return {
      items: rows.map((r) => ({ id: r.id, name: r.name, city: r.city, verified: !!r.verified_at })),
    };
  }

  async apply(me: string, b: TeacherApplyBody): Promise<Ok> {
    const a = await this.me(me);
    if (!a.adult || a.status !== 'active')
      throw apiError(403, 'forbidden', 'Öğretmen doğrulaması yetişkin ve etkin hesaplar içindir.');
    const m = await this.latest(me);
    const st = m ? membershipStatus(m) : null;
    if (st === 'pending' || st === 'approved')
      throw apiError(
        409,
        st === 'pending' ? 'pending' : 'already_verified',
        st === 'pending'
          ? 'Başvurunuz değerlendiriliyor. Sonuç bu sayfada görünür.'
          : 'Kurum doğrulamanız zaten tamam. Küçük Kalemler gönderimi yapabilirsiniz.',
      );
    await this.db.transaction().execute(async (trx) => {
      let institutionId = b.institutionId;
      if (institutionId) {
        const i = await trx
          .selectFrom('institutions')
          .select('id')
          .where('id', '=', institutionId)
          .where('kind', '=', 'school')
          .executeTakeFirst();
        if (!i)
          throw apiError(
            400,
            'validation',
            'Okul bulunamadı. Yeniden arayın ya da yeni okul ekleyin.',
            {
              institutionId: 'Listeden seçin.',
            },
          );
      } else if (b.newInstitution) {
        institutionId = (
          await trx
            .insertInto('institutions')
            .values({
              kind: 'school',
              name: b.newInstitution.name,
              city: b.newInstitution.city,
              region_code: a.region_code,
              created_by: me,
            })
            .returning('id')
            .executeTakeFirstOrThrow()
        ).id;
      }
      if (!institutionId) throw apiError(400, 'validation', 'Okul seçin.');
      const values = {
        position: b.position,
        evidence_kind: b.evidenceKind,
        evidence: b.evidence,
        requested_at: new Date(),
        approved_at: null,
        rejected_at: null,
        reject_reason: null,
        ended_at: null,
        decided_by: null,
      };
      await trx
        .insertInto('institution_members')
        .values({
          institution_id: institutionId,
          account_id: me,
          member_role: 'teacher',
          ...values,
        })
        .onConflict((oc) => oc.columns(['institution_id', 'account_id']).doUpdateSet(values))
        .execute();
    });
    return { ok: true };
  }
}
