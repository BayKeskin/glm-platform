import { Injectable, Logger } from '@nestjs/common';
import type {
  CopyrightAdminItem,
  CopyrightDecideBody,
  CopyrightExplanationBody,
  CopyrightForwardBody,
  Ok,
} from '@qlm/contracts';
import type { DB } from '@qlm/db';
import type { Kysely } from 'kysely';
import { apiError } from '../../core/api-error';
import { InjectDb } from '../../core/db.module';
import { Mailer } from '../../core/mailer';
import { NotifyService } from '../notify/notify.service';
import { AdminBase, uuid } from '../program/admin-base';
import { ContentActions } from '../review/content-actions';
import { DataRequestsService } from './data-requests.service';

const iso = (d: Date | string) => new Date(d).toISOString();

/** K-13 (telif tarafı): üçüncü kişi şikâyeti, yazarın açıklaması, karar ve kurula aktarma (F7, C7). */
@Injectable()
export class CopyrightService {
  private readonly log = new Logger('Telif');
  constructor(
    private readonly base: AdminBase,
    @InjectDb() private readonly db: Kysely<DB>,
    private readonly data: DataRequestsService,
    private readonly actions: ContentActions,
    private readonly notify: NotifyService,
    private readonly mailer: Mailer,
  ) {}

  async list(): Promise<CopyrightAdminItem[]> {
    const rows = await this.db
      .selectFrom('copyright_claims as c')
      .innerJoin('works as w', 'w.id', 'c.work_id')
      .innerJoin('profiles as p', 'p.account_id', 'w.author_account_id')
      .select([
        'c.id',
        'c.claimant_name',
        'c.claimant_email',
        'c.work_id',
        'c.original_ref',
        'c.detail',
        'c.status',
        'c.created_at',
        'c.explanation_requested_at',
        'c.author_explanation',
        'c.decision_note',
        'c.board_case_id',
        'c.claimant_notified_at',
        'w.title',
        'w.status as work_status',
        'p.pen_name',
      ])
      .orderBy('c.created_at')
      .limit(200)
      .execute();
    const done = (s: string) => s === 'upheld' || s === 'rejected';
    return rows
      .map(
        (r): CopyrightAdminItem => ({
          id: r.id,
          claimantName: r.claimant_name,
          claimantEmail: r.claimant_email,
          workId: r.work_id,
          workTitle: r.title,
          workStatus: r.work_status,
          authorPenName: r.pen_name,
          originalRef: r.original_ref,
          detail: r.detail,
          status: r.status as CopyrightAdminItem['status'],
          createdAt: iso(r.created_at),
          explanationRequestedAt: r.explanation_requested_at
            ? iso(r.explanation_requested_at)
            : null,
          authorExplanation: r.author_explanation,
          decisionNote: r.decision_note,
          boardCaseId: r.board_case_id,
          claimantNotified: r.claimant_notified_at !== null,
        }),
      )
      .sort((a, b) => Number(done(a.status)) - Number(done(b.status)));
  }

  private async open(id: string) {
    const c = await this.db
      .selectFrom('copyright_claims as c')
      .innerJoin('works as w', 'w.id', 'c.work_id')
      .innerJoin('accounts as a', 'a.id', 'w.author_account_id')
      .select([
        'c.id',
        'c.status',
        'c.work_id',
        'c.claimant_email',
        'c.explanation_requested_at',
        'c.board_case_id',
        'w.title',
        'w.status as work_status',
        'a.email as author_email',
      ])
      .where('c.id', '=', uuid(id))
      .executeTakeFirst();
    if (!c)
      throw apiError(404, 'not_found', 'Şikâyet bulunamadı. Listeyi yenileyip yeniden deneyin.');
    if (c.status === 'upheld' || c.status === 'rejected')
      throw apiError(
        409,
        'claim_closed',
        'Bu şikâyet sonuçlandı. Yeni bir bilgi için yeni şikâyet gerekir.',
      );
    return c;
  }

  /** E-posta sağlayıcısı bağlanana dek gönderim günlüğe düşer; başarısızlık işlemi durdurmaz. */
  private async mail(to: string | null, subject: string, body: string): Promise<boolean> {
    if (!to) return false;
    try {
      await this.mailer.send({ channel: 'email', to, subject, body });
      return true;
    } catch (e) {
      this.log.warn(`E-posta gönderilemedi: ${e}`);
      return false;
    }
  }

  async askAuthor(me: string, id: string): Promise<Ok> {
    const actor = await this.data.actor(me);
    const c = await this.open(id);
    await this.db.transaction().execute(async (trx) => {
      await trx
        .updateTable('copyright_claims')
        .set({ status: 'reviewing', explanation_requested_at: this.base.now(), handled_by: me })
        .where('id', '=', c.id)
        .execute();
      await this.base.audit(trx, actor, 'copyright.ask_author', 'copyright_claim', c.id);
    });
    await this.mail(
      c.author_email,
      'Eseriniz hakkında telif şikâyeti',
      `“${c.title}” adlı eseriniz hakkında telif şikâyeti geldi. Lütfen asıl kaynağa ilişkin açıklamanızı hukuk sorumlusuna iletin.`,
    );
    return { ok: true };
  }

  async explanation(me: string, id: string, b: CopyrightExplanationBody): Promise<Ok> {
    const actor = await this.data.actor(me);
    const c = await this.open(id);
    if (!c.explanation_requested_at)
      throw apiError(
        409,
        'ask_author_first',
        'Önce yazardan açıklama isteyin. Sonra gelen açıklamayı buraya kaydedin.',
      );
    await this.db.transaction().execute(async (trx) => {
      await trx
        .updateTable('copyright_claims')
        .set({ author_explanation: b.text })
        .where('id', '=', c.id)
        .execute();
      await this.base.audit(trx, actor, 'copyright.explanation', 'copyright_claim', c.id);
    });
    return { ok: true };
  }

  async decide(me: string, id: string, b: CopyrightDecideBody): Promise<Ok> {
    const actor = await this.data.actor(me);
    const c = await this.open(id);
    if (b.decision === 'upheld' && !c.explanation_requested_at)
      throw apiError(
        409,
        'ask_author_first',
        'Eseri kaldırmadan önce yazardan açıklama isteyin. Yazar dinlenmeden karar verilmez.',
      );
    const now = this.base.now();
    await this.db.transaction().execute(async (trx) => {
      if (b.decision === 'upheld' && ['active', 'completed', 'incomplete'].includes(c.work_status))
        await this.actions.removeWork(trx, c.work_id, b.note, me);
      await trx
        .updateTable('copyright_claims')
        .set({ status: b.decision, decided_at: now, handled_by: me, decision_note: b.note })
        .where('id', '=', c.id)
        .execute();
      await this.base.audit(trx, actor, `copyright.${b.decision}`, 'copyright_claim', c.id, {
        old: { status: c.status },
        new: { status: b.decision, workId: c.work_id },
        reason: b.note,
      });
    });
    if (b.decision === 'upheld') await this.notify.closeFollows(c.work_id, c.title, 'removed');
    const sent = await this.mail(
      c.claimant_email,
      'Telif şikâyetiniz sonuçlandı',
      b.decision === 'upheld'
        ? `Şikâyetiniz haklı bulundu; eser yayından kaldırıldı. ${b.note}`
        : `Şikâyetiniz incelendi ve asılsız bulundu. Gerekçe: ${b.note}`,
    );
    if (sent)
      await this.db
        .updateTable('copyright_claims')
        .set({ claimant_notified_at: now })
        .where('id', '=', c.id)
        .execute();
    return { ok: true };
  }

  /** İntihal şüphesi: kurul dosyası açılır. Karar kurulundur; yaptırım K-14'ten kurul kararıyla uygulanır. */
  async forward(me: string, id: string, b: CopyrightForwardBody): Promise<Ok> {
    const actor = await this.data.actor(me);
    const c = await this.open(id);
    if (c.board_case_id)
      throw apiError(
        409,
        'already_escalated',
        'Bu şikâyet zaten kurula aktarıldı. Kurulun kararını bekleyin.',
      );
    await this.db.transaction().execute(async (trx) => {
      let caseId: string;
      try {
        const r = await trx
          .insertInto('board_cases')
          .values({
            subject_type: 'work',
            subject_id: c.work_id,
            reason: 'other',
            is_urgent: false,
            opened_by: me,
            outcome_note: b.note,
          })
          .returning('id')
          .executeTakeFirstOrThrow();
        caseId = r.id;
      } catch (e) {
        if ((e as { code?: string }).code === '23505')
          throw apiError(
            409,
            'already_escalated',
            'Bu eser için açık bir kurul dosyası var. Kurulun kararını bekleyin.',
          );
        throw e;
      }
      await trx
        .updateTable('copyright_claims')
        .set({ board_case_id: caseId, status: 'reviewing', handled_by: me })
        .where('id', '=', c.id)
        .execute();
      await this.base.audit(trx, actor, 'copyright.forward', 'copyright_claim', c.id, {
        new: { boardCaseId: caseId },
        reason: b.note,
      });
    });
    return { ok: true };
  }
}
