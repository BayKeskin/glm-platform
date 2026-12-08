import { Injectable } from '@nestjs/common';
import type { TeacherDecisionBody, TeachersAdmin } from '@qlm/contracts';
import type { DB } from '@qlm/db';
import type { Kysely } from 'kysely';
import { apiError } from '../../core/api-error';
import { InjectDb } from '../../core/db.module';
import { membershipStatus } from '../identity/teacher.service';
import { AdminBase, uuid } from '../program/admin-base';

const iso = (d: Date | string) => new Date(d).toISOString();

/**
 * K-06 öğretmen doğrulama (A6): bekleyen ve etkin öğretmen kayıtları. Onay kurumu da doğrular (kurum henüz
 * doğrulanmamışsa); ret gerekçe ister; görev sona erdirilebilir. Her karar denetim kaydına yazılır.
 */
@Injectable()
export class TeachersAdminService {
  constructor(
    private readonly base: AdminBase,
    @InjectDb() private readonly db: Kysely<DB>,
  ) {}

  async page(accountId: string): Promise<TeachersAdmin> {
    await this.base.need(accountId, 'coordinator', 'ustad');
    const rows = await this.db
      .selectFrom('institution_members as m')
      .innerJoin('institutions as i', 'i.id', 'm.institution_id')
      .innerJoin('profiles as p', 'p.account_id', 'm.account_id')
      .select([
        'm.institution_id',
        'm.account_id',
        'p.pen_name',
        'i.name',
        'i.city',
        'i.verified_at',
        'm.position',
        'm.evidence_kind',
        'm.evidence',
        'm.approved_at',
        'm.rejected_at',
        'm.ended_at',
        'm.requested_at',
      ])
      .where('m.ended_at', 'is', null)
      .where('m.rejected_at', 'is', null)
      .orderBy('m.approved_at', 'desc')
      .orderBy('m.requested_at')
      .limit(200)
      .execute();
    return {
      items: rows.map((r) => ({
        institutionId: r.institution_id,
        accountId: r.account_id,
        penName: r.pen_name,
        institutionName: r.name,
        city: r.city,
        institutionVerified: !!r.verified_at,
        position: r.position,
        evidenceKind: (r.evidence_kind as 'email' | 'document' | null) ?? null,
        evidence: r.evidence,
        status: membershipStatus(r),
        requestedAt: iso(r.requested_at),
      })),
    };
  }

  async decide(accountId: string, institutionId: string, memberId: string, b: TeacherDecisionBody) {
    const r = await this.base.need(accountId, 'coordinator', 'ustad');
    const actor = { accountId, role: r.role };
    const inst = uuid(institutionId);
    const acc = uuid(memberId);
    // Görevli kendi öğretmen kaydına karar veremez (doğrulama başka bir görevliye kalır).
    if (acc === accountId)
      throw apiError(
        403,
        'own_record',
        'Kendi öğretmen kaydınız için karar veremezsiniz. Başka bir koordinatör ya da Üstad karar verir.',
      );
    await this.db.transaction().execute(async (trx) => {
      const m = await trx
        .selectFrom('institution_members')
        .select(['approved_at', 'rejected_at', 'ended_at'])
        .where('institution_id', '=', inst)
        .where('account_id', '=', acc)
        .forUpdate()
        .executeTakeFirst();
      const st = m ? membershipStatus(m) : null;
      const allowed = b.action === 'end' ? st === 'approved' : st === 'pending';
      if (!allowed)
        throw apiError(
          409,
          'conflict',
          'Bu öğretmen kaydı bu işlem için uygun durumda değil. Listeyi yenileyin.',
        );
      const now = new Date();
      if (b.action === 'approve') {
        await trx
          .updateTable('institution_members')
          .set({ approved_at: now, decided_by: accountId })
          .where('institution_id', '=', inst)
          .where('account_id', '=', acc)
          .execute();
        const v = await trx
          .updateTable('institutions')
          .set({ verified_at: now, verified_by: accountId })
          .where('id', '=', inst)
          .where('verified_at', 'is', null)
          .executeTakeFirst();
        if (Number(v.numUpdatedRows))
          await this.base.audit(trx, actor, 'institution.verify', 'institution', inst);
      } else if (b.action === 'reject') {
        await trx
          .updateTable('institution_members')
          .set({ rejected_at: now, reject_reason: b.reason, decided_by: accountId })
          .where('institution_id', '=', inst)
          .where('account_id', '=', acc)
          .execute();
      } else {
        await trx
          .updateTable('institution_members')
          .set({ ended_at: now, decided_by: accountId })
          .where('institution_id', '=', inst)
          .where('account_id', '=', acc)
          .execute();
      }
      await this.base.audit(trx, actor, `teacher.${b.action}`, 'account', acc, {
        new: { institution: inst, reason: b.reason },
      });
    });
    return { ok: true as const };
  }
}
