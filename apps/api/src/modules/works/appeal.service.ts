import { Injectable, NotFoundException } from '@nestjs/common';
import type { AppealBody, AppealForm, Ok } from '@qlm/contracts';
import type { DB } from '@qlm/db';
import type { Kysely } from 'kysely';
import { apiError } from '../../core/api-error';
import { appealWindow, DAY_MS, sanctionSeasonId } from '../../core/appeal-window';
import { InjectDb } from '../../core/db.module';

const iso = (d: Date | string) => new Date(d).toISOString();
const APPEALABLE = ['request_changes', 'reject', 'change_level'];

type Subject = {
  type: 'review_decision' | 'sanction' | 'work_result';
  id: string;
  title: string;
  outcome: string;
  reasonCode: string | null;
  note: string | null;
  decidedAt: Date;
  deciderId: string | null;
  byBoard: boolean;
  seasonId: string | null;
  workId: string | null;
  partNo: number | null;
  /** Karar sonradan yenilendi, yaptırım kaldırıldı ya da karar itiraz edilebilir türde değil. */
  appealable: boolean;
};

/**
 * S-11 itiraz formu (C5), yazar tarafı. Karar ya da yaptırım kimliği her çağrıda oturum sahibine aitliği ve
 * süresi açısından sunucuda yeniden denetlenir: bağlantıdaki kimliğe güvenilmez (H-15 ve S-06 bağlantıları).
 * İtirazın incelenmesi ve sonucun uygulanması yayın paneli tarafındadır (Y-06, Y-05).
 */
@Injectable()
export class AppealService {
  constructor(@InjectDb() private readonly db: Kysely<DB>) {}

  /** Kimlik oturum sahibine ait bir karar ya da yaptırım değilse 404 (varlığı sızmaz). */
  private async subject(me: string, id: string): Promise<Subject> {
    const d = await this.db
      .selectFrom('review_decisions as d')
      .innerJoin('submissions as s', 's.id', 'd.submission_id')
      .innerJoin('work_parts as p', 'p.id', 's.part_id')
      .innerJoin('works as w', 'w.id', 'p.work_id')
      .select([
        'd.id',
        'd.outcome',
        'd.reason_code',
        'd.note_to_author',
        'd.created_at',
        'd.decided_by',
        'd.decider_kind',
        'd.submission_id',
        's.part_id',
        'p.part_no',
        'w.id as work_id',
        'w.title',
        'w.season_id',
      ])
      .where('d.id', '=', id)
      .where('w.author_account_id', '=', me)
      .executeTakeFirst();
    if (d) {
      const newer = await this.db
        .selectFrom('submissions')
        .select('id')
        .where('part_id', '=', d.part_id)
        .where('id', '!=', d.submission_id)
        .where('submitted_at', '>', (eb) =>
          eb.selectFrom('submissions').select('submitted_at').where('id', '=', d.submission_id),
        )
        .executeTakeFirst();
      const later = await this.db
        .selectFrom('review_decisions')
        .select('id')
        .where('submission_id', '=', d.submission_id)
        // Zaman damgasını veritabanında karşılaştır: istemcide milisaniyeye yuvarlanır, kayıt kendinden "sonra" sayılırdı
        .where('created_at', '>', (eb) =>
          eb.selectFrom('review_decisions').select('created_at').where('id', '=', d.id),
        )
        .executeTakeFirst();
      return {
        type: 'review_decision',
        id: d.id,
        title: `${d.title} · ${d.part_no}`,
        outcome: d.outcome,
        reasonCode: d.reason_code,
        note: d.note_to_author,
        decidedAt: new Date(d.created_at),
        deciderId: d.decided_by,
        byBoard: d.decider_kind === 'board',
        seasonId: d.season_id,
        workId: d.work_id,
        partNo: d.part_no,
        appealable: APPEALABLE.includes(d.outcome) && !newer && !later,
      };
    }
    const sn = await this.db
      .selectFrom('sanctions')
      .select([
        'id',
        'kind',
        'reason_code',
        'note_to_account',
        'starts_at',
        'imposed_by',
        'subject_type',
        'subject_id',
        'lifted_at',
      ])
      .where('id', '=', id)
      .where('account_id', '=', me)
      .executeTakeFirst();
    if (!sn) return this.result(me, id);
    const w =
      sn.subject_type === 'work' && sn.subject_id
        ? await this.db
            .selectFrom('works')
            .select(['id', 'title'])
            .where('id', '=', sn.subject_id)
            .executeTakeFirst()
        : undefined;
    return {
      type: 'sanction',
      id: sn.id,
      title: w?.title ?? '',
      outcome: sn.kind,
      reasonCode: sn.reason_code,
      note: sn.note_to_account,
      decidedAt: new Date(sn.starts_at),
      deciderId: sn.imposed_by,
      byBoard: false,
      seasonId: await sanctionSeasonId(this.db, sn),
      workId: w?.id ?? null,
      partNo: null,
      appealable: sn.lifted_at === null,
    };
  }

  /**
   * Sonuç itirazı (E6): konu eserin kendisidir (S-13'ten). Yalnızca ilan edilmiş sonuca, ilan tarihinden
   * başlayan sezon süresi içinde. Hesap hatası düzeltilir; hakem takdiri yeniden puanlanmaz (K-10).
   */
  private async result(me: string, id: string): Promise<Subject> {
    const r = await this.db
      .selectFrom('work_results as r')
      .innerJoin('works as w', 'w.id', 'r.work_id')
      .select([
        'w.id',
        'w.title',
        'r.season_id',
        'r.published_at',
        'r.rank',
        'r.eligible',
        'r.ineligible_reason',
      ])
      .where('r.work_id', '=', id)
      .where('w.author_account_id', '=', me)
      .executeTakeFirst();
    const published = !!r?.published_at && new Date(r.published_at).getTime() <= Date.now();
    if (!r || !published) throw new NotFoundException();
    return {
      type: 'work_result',
      id: r.id,
      title: r.title,
      outcome: r.eligible ? 'result' : 'result_ineligible',
      reasonCode: null,
      note: r.ineligible_reason,
      decidedAt: new Date(r.published_at as Date),
      deciderId: null,
      byBoard: false,
      seasonId: r.season_id,
      workId: r.id,
      partNo: null,
      appealable: true,
    };
  }

  private async existing(type: string, id: string) {
    return this.db
      .selectFrom('appeals')
      .selectAll()
      .where('subject_type', '=', type as Subject['type'])
      .where('subject_id', '=', id)
      .executeTakeFirst();
  }

  async form(me: string, id: string): Promise<AppealForm> {
    const s = await this.subject(me, id);
    const win = await appealWindow(this.db, s.seasonId, s.decidedAt);
    const a = await this.existing(s.type, s.id);
    const state: AppealForm['state'] = a
      ? a.status === 'withdrawn'
        ? 'withdrawn'
        : a.status === 'submitted' || a.status === 'under_review'
          ? 'filed'
          : 'resolved'
      : !s.appealable
        ? 'not_appealable'
        : win.until.getTime() <= Date.now()
          ? 'closed_late'
          : 'open';
    const guide = s.reasonCode
      ? await this.db
          .selectFrom('publishing_guide_entries')
          .select('title')
          .where('code', '=', s.reasonCode)
          .orderBy('version', 'desc')
          .limit(1)
          .executeTakeFirst()
      : undefined;
    return {
      subjectId: s.id,
      subjectType: s.type,
      state,
      title: s.title,
      outcome: s.outcome,
      reasonTitle: guide?.title ?? null,
      note: s.note,
      decidedAt: iso(s.decidedAt),
      deadlineAt: iso(win.until),
      daysLeft: Math.max(0, Math.ceil((win.until.getTime() - Date.now()) / DAY_MS)),
      workId: s.workId,
      partNo: s.partNo,
      filed: a
        ? {
            grounds: a.grounds,
            extra: a.extra,
            submittedAt: iso(a.submitted_at),
            resultStatus: ['submitted', 'under_review'].includes(a.status) ? null : a.status,
            resultNote: a.decision_note,
          }
        : null,
    };
  }

  async file(me: string, id: string, b: AppealBody): Promise<Ok> {
    const s = await this.subject(me, id);
    if (!s.appealable)
      throw apiError(
        409,
        'not_appealable',
        'Bu karara itiraz edilemez; karar yenilenmiş ya da itiraz edilebilir türde değil. Bölüm ekranından güncel duruma bakın.',
      );
    const win = await appealWindow(this.db, s.seasonId, s.decidedAt);
    if (win.until.getTime() <= Date.now())
      throw apiError(
        409,
        'appeal_closed',
        'İtiraz süresi doldu; karar kesinleşti. Yeni bir bölüm göndererek devam edebilirsiniz.',
      );
    try {
      await this.db.transaction().execute(async (trx) => {
        const row = await trx
          .insertInto('appeals')
          .values({
            appellant_account_id: me,
            subject_type: s.type,
            subject_id: s.id,
            grounds: b.grounds,
            extra: b.extra,
            deadline_at: win.until,
            original_decider_id: s.deciderId,
          })
          .returning('id')
          .executeTakeFirstOrThrow();
        // Kurul kararına itiraz kurula döner; ilk kararı vermemiş editör kalmadıysa da kurula gider.
        // Sonuç itirazını koordinatör K-10'da inceler; yayın paneline ve kurula gitmez
        if (s.type === 'work_result') return;
        const editors = s.byBoard
          ? 0
          : Number(
              (
                await trx
                  .selectFrom('staff_roles')
                  .select((eb) => eb.fn.count<string>('account_id').distinct().as('n'))
                  .where('role', '=', 'editor')
                  .where('revoked_at', 'is', null)
                  .where((eb) =>
                    eb.or([eb('valid_until', 'is', null), eb('valid_until', '>', new Date())]),
                  )
                  .where('account_id', '!=', s.deciderId ?? me)
                  .where('account_id', '!=', me)
                  .executeTakeFirstOrThrow()
              ).n,
            );
        if (editors === 0) {
          await trx
            .insertInto('board_cases')
            .values({
              submission_id: null,
              subject_type: 'appeal',
              subject_id: row.id,
              reason: 'appeal',
              is_urgent: false,
              opened_by: me,
            })
            .execute();
          await trx
            .updateTable('appeals')
            .set({ status: 'under_review' })
            .where('id', '=', row.id)
            .execute();
        }
      });
    } catch (e) {
      if ((e as { code?: string }).code === '23505')
        throw apiError(
          409,
          'already_appealed',
          'Bu karara zaten itiraz ettiniz. İkinci itiraz açılamaz.',
        );
      throw e;
    }
    return { ok: true };
  }

  async withdraw(me: string, id: string): Promise<Ok> {
    const s = await this.subject(me, id);
    await this.db.transaction().execute(async (trx) => {
      const a = await trx
        .selectFrom('appeals')
        .select(['id', 'status'])
        .where('subject_type', '=', s.type)
        .where('subject_id', '=', s.id)
        .where('appellant_account_id', '=', me)
        .forUpdate()
        .executeTakeFirst();
      if (!a || !['submitted', 'under_review'].includes(a.status))
        throw apiError(
          409,
          'not_open',
          'Geri çekilecek açık bir itiraz yok. Sonuçlanmış itiraz geri çekilemez.',
        );
      await trx
        .updateTable('appeals')
        .set({
          status: 'withdrawn',
          decided_at: new Date(),
          decision_note: 'Yazar itirazı geri çekti.',
        })
        .where('id', '=', a.id)
        .execute();
      await trx
        .updateTable('board_cases')
        .set({
          status: 'decided',
          decided_at: new Date(),
          outcome_note: 'Yazar itirazı geri çekti.',
        })
        .where('subject_type', '=', 'appeal')
        .where('subject_id', '=', a.id)
        .where('status', '=', 'open')
        .execute();
    });
    return { ok: true };
  }
}
