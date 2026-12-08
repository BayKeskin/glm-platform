import { Injectable } from '@nestjs/common';
import {
  boardOnlySanctions,
  type Ok,
  type SanctionAdminItem,
  type SanctionApplyBody,
  type SanctionLiftBody,
  type SanctionsPage,
} from '@qlm/contracts';
import type { DB } from '@qlm/db';
import { type Kysely, sql, type Transaction } from 'kysely';
import { apiError } from '../../core/api-error';
import { InjectDb } from '../../core/db.module';
import { syncAwards } from '../judging/award-sync';
import { type Actor, AdminBase, uuid } from '../program/admin-base';
import { ContentActions } from '../review/content-actions';
import { DAY_MS } from './rules';

const iso = (d: Date | string) => new Date(d).toISOString();
type Trx = Transaction<DB>;
/** Kurul sonucu: yaptırımı dayandırabilecek kararlar. */
const SANCTIONING = ['remove', 'reject', 'upheld'];

/** K-14: yaptırımlar (C7). Kurul türleri yalnızca sonuçlanmış kurul dosyasıyla; veritabanı da denetler. */
@Injectable()
export class SanctionsService {
  constructor(
    private readonly base: AdminBase,
    @InjectDb() private readonly db: Kysely<DB>,
    private readonly actions: ContentActions,
  ) {}

  private async access(me: string) {
    const r = await this.base.need(me, 'coordinator', 'ustad', 'data_officer', 'legal_officer');
    const broad = r.has('coordinator') || r.has('ustad');
    const apply = broad || r.has('data_officer');
    return { actor: { accountId: me, role: r.role } as Actor, broad, apply };
  }

  private async items(accountId?: string, limit = 100): Promise<SanctionAdminItem[]> {
    const now = this.base.now();
    let q = this.db
      .selectFrom('sanctions as s')
      .innerJoin('profiles as p', 'p.account_id', 's.account_id')
      .leftJoin('profiles as i', 'i.account_id', 's.imposed_by')
      .leftJoin('works as w', (j) =>
        j.on('s.subject_type', '=', 'work').onRef('w.id', '=', 's.subject_id'),
      )
      .select([
        's.id',
        's.kind',
        's.reason_code',
        's.note_to_account',
        's.starts_at',
        's.ends_at',
        's.lifted_at',
        's.lift_reason',
        's.board_case_id',
        's.subject_type',
        'p.pen_name',
        'i.pen_name as imposer',
        'w.title as work_title',
        sql<
          string | null
        >`(select a.status::text from appeals a where a.subject_type = 'sanction' and a.subject_id = s.id limit 1)`.as(
          'appeal',
        ),
      ])
      .orderBy('s.starts_at', 'desc')
      .limit(limit);
    if (accountId) q = q.where('s.account_id', '=', accountId);
    const rows = await q.execute();
    return rows.map((r) => ({
      id: r.id,
      penName: r.pen_name,
      kind: r.kind,
      reasonCode: r.reason_code,
      reason: r.note_to_account,
      startsAt: iso(r.starts_at),
      endsAt: r.ends_at ? iso(r.ends_at) : null,
      liftedAt: r.lifted_at ? iso(r.lifted_at) : null,
      liftReason: r.lift_reason,
      imposedBy: r.imposer ?? 'Sistem',
      subjectLabel: r.work_title ?? (r.subject_type === 'account' ? null : r.subject_type),
      boardCaseId: r.board_case_id,
      appeal: r.appeal,
      active: r.lifted_at === null && (r.ends_at === null || new Date(r.ends_at) > now),
    }));
  }

  async page(me: string, hesap?: string): Promise<SanctionsPage> {
    const a = await this.access(me);
    const all = await this.items();
    let account: SanctionsPage['account'] = null;
    if (hesap) {
      const p = await this.db
        .selectFrom('profiles')
        .select(['account_id', 'pen_name'])
        .where('pen_name', '=', hesap)
        .executeTakeFirst();
      if (!p)
        throw apiError(
          404,
          'not_found',
          'Bu rumuzda bir hesap yok. Rumuzu kontrol edip yeniden arayın.',
        );
      const works = await this.db
        .selectFrom('works')
        .select(['id', 'title', 'status'])
        .where('author_account_id', '=', p.account_id)
        .orderBy('created_at', 'desc')
        .execute();
      const cases = await this.db
        .selectFrom('board_cases as c')
        .select(['c.id', 'c.subject_type', 'c.subject_id', 'c.outcome', 'c.decided_at', 'c.reason'])
        .where('c.status', '=', 'decided')
        .where('c.outcome', 'in', SANCTIONING)
        .where((eb) =>
          eb.or([
            eb.and([eb('c.subject_type', '=', 'account'), eb('c.subject_id', '=', p.account_id)]),
            ...(works.length
              ? [
                  eb.and([
                    eb('c.subject_type', '=', 'work'),
                    eb(
                      'c.subject_id',
                      'in',
                      works.map((w) => w.id),
                    ),
                  ]),
                ]
              : []),
          ]),
        )
        .orderBy('c.decided_at', 'desc')
        .execute();
      account = {
        penName: p.pen_name,
        works,
        boardCases: cases.map((c) => ({
          id: c.id,
          label:
            c.subject_type === 'work'
              ? (works.find((w) => w.id === c.subject_id)?.title ?? 'eser')
              : 'hesap',
          outcome: c.outcome,
          decidedAt: iso(c.decided_at as Date),
        })),
        history: await this.items(p.account_id, 200),
      };
      await this.base.audit(this.db, a.actor, 'sanction.view_account', 'account', p.account_id);
    }
    return {
      active: all.filter((x) => x.active),
      recent: all.filter((x) => !x.active).slice(0, 20),
      account,
      canApplyBoard: a.broad,
    };
  }

  /** Kurul dosyası yaptırımı dayandırıyor mu: sonuçlanmış, sonucu uygun, konusu bu hesap ya da eseri. */
  private async boardOk(trx: Trx, caseId: string, accountId: string, workId: string | null) {
    const c = await trx
      .selectFrom('board_cases')
      .select(['id', 'status', 'outcome', 'subject_type', 'subject_id'])
      .where('id', '=', uuid(caseId))
      .executeTakeFirst();
    if (c?.status !== 'decided' || !SANCTIONING.includes(c.outcome ?? ''))
      throw apiError(
        422,
        'board_case_invalid',
        'Seçilen kurul dosyası sonuçlanmamış ya da yaptırımı gerektirmiyor. Kurulun karar verdiği bir dosya seçin.',
        { boardCaseId: 'Uygun kurul dosyası seçin.' },
      );
    const match =
      (c.subject_type === 'account' && c.subject_id === accountId) ||
      (c.subject_type === 'work' && !!workId && c.subject_id === workId);
    if (!match)
      throw apiError(
        422,
        'board_case_mismatch',
        'Kurul dosyası bu hesap ya da eserle ilgili değil. Doğru dosyayı seçin.',
        { boardCaseId: 'Dosya bu hesapla ilgili değil.' },
      );
  }

  async apply(me: string, b: SanctionApplyBody): Promise<Ok> {
    const a = await this.access(me);
    const boardKind = boardOnlySanctions.includes(b.kind);
    if (!a.apply || (boardKind && !a.broad))
      throw apiError(
        403,
        'forbidden',
        "Bu yaptırımı uygulama yetkiniz yok. Koordinatöre ya da Üstad'a başvurun.",
      );
    const p = await this.db
      .selectFrom('profiles')
      .select(['account_id', 'pen_name'])
      .where('pen_name', '=', b.penName)
      .executeTakeFirst();
    if (!p)
      throw apiError(
        404,
        'not_found',
        'Bu rumuzda bir hesap yok. Rumuzu kontrol edip yeniden deneyin.',
        { penName: 'Hesap bulunamadı.' },
      );
    if (p.account_id === me)
      throw apiError(
        409,
        'self',
        'Kendi hesabınıza yaptırım uygulayamazsınız. Başka bir yetkiliye başvurun.',
      );
    if (b.workId) {
      const w = await this.db
        .selectFrom('works')
        .select('author_account_id')
        .where('id', '=', b.workId)
        .executeTakeFirst();
      if (!w || w.author_account_id !== p.account_id)
        throw apiError(
          422,
          'work_mismatch',
          'Seçilen eser bu hesabın değil. Hesabın eserlerinden birini seçin.',
          {
            workId: 'Eser bu hesabın değil.',
          },
        );
    }
    const now = this.base.now();
    const ends = b.days ? new Date(now.getTime() + b.days * DAY_MS) : null;
    await this.db.transaction().execute(async (trx) => {
      if (boardKind) await this.boardOk(trx, b.boardCaseId ?? '', p.account_id, b.workId);
      const dupe = await trx
        .selectFrom('sanctions')
        .select('id')
        .where('account_id', '=', p.account_id)
        .where('kind', '=', b.kind)
        .where('lifted_at', 'is', null)
        .where('subject_id', b.workId ? '=' : 'is', b.workId)
        .where((eb) => eb.or([eb('ends_at', 'is', null), eb('ends_at', '>', now)]))
        .executeTakeFirst();
      if (dupe)
        throw apiError(
          409,
          'conflict',
          'Aynı yaptırım zaten yürürlükte. Önce onu kaldırın ya da gerekçeyi güncelleyin.',
        );
      const s = await trx
        .insertInto('sanctions')
        .values({
          account_id: p.account_id,
          kind: b.kind,
          reason_code: b.reasonCode,
          subject_type: b.workId ? 'work' : 'account',
          subject_id: b.workId ?? p.account_id,
          note_to_account: b.reason,
          imposed_by: me,
          starts_at: now,
          ends_at: ends,
          board_case_id: boardKind ? b.boardCaseId : null,
        })
        .returning('id')
        .executeTakeFirstOrThrow();
      await this.effect(trx, b, p.account_id, now);
      await this.base.audit(trx, a.actor, `sanction.${b.kind}`, 'sanction', s.id, {
        new: {
          accountId: p.account_id,
          workId: b.workId,
          boardCaseId: b.boardCaseId,
          endsAt: ends,
        },
        reason: b.reason,
      });
    });
    return { ok: true };
  }

  /** Türe bağlı etki. Yarışmadan çıkarılan eser okunmaya devam eder mi sorusu kurulundur (C7). */
  private async effect(trx: Trx, b: SanctionApplyBody, accountId: string, now: Date) {
    if (b.kind === 'suspension')
      await trx
        .updateTable('accounts')
        .set({ status: 'suspended' })
        .where('id', '=', accountId)
        .where('status', 'in', ['active', 'pending_guardian'])
        .execute();
    if (b.kind === 'disqualification') {
      await trx
        .updateTable('works')
        .set({ status: 'disqualified', listed: false })
        .where('id', '=', b.workId as string)
        .where('status', 'in', ['active', 'completed', 'incomplete', 'draft'])
        .execute();
      // Yarışmadan çıkarılan eserin ilan edilmiş ödülü düşer, sıradaki eser yükselir (E6)
      const cats = await trx
        .selectFrom('awards')
        .select(['category_id', 'announced_at'])
        .distinct()
        .where('work_id', '=', b.workId as string)
        .where('revoked_at', 'is', null)
        .execute();
      for (const c of cats)
        if (c.category_id) {
          await syncAwards(trx, c.category_id, now, c.announced_at ? now : null);
          await trx
            .updateTable('category_results')
            .set({ update_note: 'Bir eser yarışmadan çıkarıldı; sıradaki eser yükseldi.' })
            .where('category_id', '=', c.category_id)
            .where('announced_at', 'is not', null)
            .execute();
        }
    }
    if (b.kind === 'award_revoked') {
      const cats = await trx
        .updateTable('awards')
        .set({ revoked_at: now, revoke_reason: b.reason })
        .where('work_id', '=', b.workId as string)
        .where('revoked_at', 'is', null)
        .returning(['category_id', 'announced_at'])
        .execute();
      // Sıradaki eser yükselir (E6); ilan edilmiş kategoride yeni ödül hemen ilan edilir
      for (const c of cats)
        if (c.category_id) {
          await syncAwards(trx, c.category_id, now, c.announced_at ? now : null);
          await trx
            .updateTable('category_results')
            .set({ update_note: 'Bir ödül kurul kararıyla geri alındı; sıradaki eser yükseldi.' })
            .where('category_id', '=', c.category_id)
            .where('announced_at', 'is not', null)
            .execute();
        }
    }
    if (b.kind === 'votes_invalidated')
      await trx
        .updateTable('votes')
        .set({ status: 'invalid' })
        .where('work_id', '=', b.workId as string)
        .where('status', '!=', 'invalid')
        .execute();
  }

  async lift(me: string, id: string, b: SanctionLiftBody): Promise<Ok> {
    const a = await this.access(me);
    if (!a.apply)
      throw apiError(403, 'forbidden', 'Yaptırım kaldırma yetkiniz yok. Koordinatöre başvurun.');
    await this.db.transaction().execute(async (trx) => {
      const s = await trx
        .selectFrom('sanctions')
        .select([
          'id',
          'kind',
          'account_id',
          'subject_type',
          'subject_id',
          'lifted_at',
          'board_case_id',
        ])
        .where('id', '=', uuid(id))
        .forUpdate()
        .executeTakeFirst();
      if (!s) throw apiError(404, 'not_found', 'Yaptırım bulunamadı. Listeyi yenileyin.');
      if (s.lifted_at)
        throw apiError(409, 'conflict', 'Bu yaptırım zaten kaldırıldı. Listeyi yenileyin.');
      // Kurul kararına dayanan yaptırımı yalnızca koordinatör ve Üstad kaldırır.
      if (!a.broad && (s.board_case_id || boardOnlySanctions.includes(s.kind as never)))
        throw apiError(
          403,
          'forbidden',
          'Kurul kararına bağlı yaptırımı yalnızca koordinatör kaldırır. Ona başvurun.',
        );
      await trx
        .updateTable('sanctions')
        .set({ lifted_at: this.base.now(), lifted_by: me, lift_reason: b.reason })
        .where('id', '=', s.id)
        .execute();
      await this.actions.restoreForSanction(trx, s);
      await this.base.audit(trx, a.actor, 'sanction.lift', 'sanction', s.id, {
        old: { kind: s.kind },
        reason: b.reason,
      });
    });
    return { ok: true };
  }

  /** Süresi biten askıyı kaldırır: hesap başka geçerli askı yoksa yeniden etkinleşir (çalışan). */
  async expireDue(): Promise<number> {
    const now = this.base.now();
    const r = await sql<{ id: string }>`
      UPDATE accounts a SET status = 'active'
       WHERE a.status = 'suspended'
         AND NOT EXISTS (
           SELECT 1 FROM sanctions s
            WHERE s.account_id = a.id AND s.kind = 'suspension' AND s.lifted_at IS NULL
              AND (s.ends_at IS NULL OR s.ends_at > ${now}))
         AND EXISTS (SELECT 1 FROM sanctions s WHERE s.account_id = a.id AND s.kind = 'suspension')
         -- Velinin dondurduğu çocuk hesabı yaptırım bitince de askıda kalır (V-02).
         AND NOT EXISTS (
           SELECT 1 FROM guardian_links g
            WHERE g.child_account_id = a.id AND g.status = 'approved' AND g.frozen_at IS NOT NULL)
       RETURNING a.id`.execute(this.db);
    return r.rows.length;
  }
}
