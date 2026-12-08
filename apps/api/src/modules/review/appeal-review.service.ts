import { Injectable, NotFoundException } from '@nestjs/common';
import type {
  AppealEscalateBody,
  AppealList,
  AppealResult,
  AppealResultBody,
  AppealReview,
  Ok,
} from '@qlm/contracts';
import type { DB } from '@qlm/db';
import type { Kysely } from 'kysely';
import { apiError } from '../../core/api-error';
import { InjectDb } from '../../core/db.module';
import { NotifyService } from '../notify/notify.service';
import { ContentActions } from './content-actions';
import { moveLevel } from './level-move';
import { ReviewService } from './review.service';
import { ReviewBase } from './review-base';

type Db = Kysely<DB>;
const iso = (d: Date | string) => new Date(d).toISOString();
const OPEN = ['submitted', 'under_review'];

/**
 * Y-06 itiraz inceleme (C5). İlk kararı veren kişi ekranı açamaz; itiraz, ilk kararı vermemiş bir editöre
 * ya da kurula gider. Sonuç burada uygulanır: ret kaldırıldıysa bölüm başka editörün kuyruğuna döner (ilk gönderim
 * saati korunur), yaptırım kaldırıldıysa haklar geri yüklenir. Kurul da sonucu aynı `applyResult` ile uygular.
 */
@Injectable()
export class AppealReviewService {
  constructor(
    private readonly base: ReviewBase,
    private readonly review: ReviewService,
    private readonly actions: ContentActions,
    private readonly notify: NotifyService,
    @InjectDb() private readonly db: Db,
  ) {}

  private async open(me: string, appealId: string) {
    await this.base.need(me, 'editor', 'coordinator');
    const a = await this.db
      .selectFrom('appeals')
      .selectAll()
      .where('id', '=', appealId)
      .executeTakeFirst();
    if (!a || a.subject_type === 'work_result') throw new NotFoundException();
    if (a.original_decider_id === me || a.appellant_account_id === me)
      throw apiError(
        403,
        'conflict_of_interest',
        'İlk kararı veren kişi bu itirazı inceleyemez. Başka bir editörün kuyruğundan devam edin.',
      );
    const conflicts = await this.db
      .selectFrom('conflict_declarations')
      .select('id')
      .where('declarer_account_id', '=', me)
      .where('reason', '!=', 'none')
      .where('subject_account_id', '=', a.appellant_account_id)
      .executeTakeFirst();
    if (conflicts)
      throw apiError(
        403,
        'conflict_of_interest',
        'Bu yazarla çıkar çatışması beyan ettiniz. Başka bir itiraz seçin.',
      );
    return a;
  }

  /** İtirazın konusu: karar ve gönderimi ya da yaptırım. */
  private async subject(a: { subject_type: string; subject_id: string }) {
    if (a.subject_type === 'review_decision') {
      const d = await this.db
        .selectFrom('review_decisions as d')
        .innerJoin('submissions as s', 's.id', 'd.submission_id')
        .innerJoin('work_parts as p', 'p.id', 's.part_id')
        .innerJoin('works as w', 'w.id', 'p.work_id')
        .innerJoin('profiles as pr', 'pr.account_id', 'w.author_account_id')
        .innerJoin('part_revisions as r', 'r.id', 's.revision_id')
        .select([
          'd.id',
          'd.outcome',
          'd.reason_code',
          'd.note_to_author',
          'd.created_at',
          'd.decider_kind',
          'd.new_level_code',
          'd.previous_level_code',
          'd.decided_by',
          's.id as submission_id',
          's.revision_id',
          's.part_id',
          'r.body_text',
          'p.part_no',
          'p.work_id',
          'w.title',
          'w.author_account_id',
          'pr.pen_name',
        ])
        .where('d.id', '=', a.subject_id)
        .executeTakeFirst();
      if (!d) throw new NotFoundException();
      return { kind: 'decision' as const, d };
    }
    const s = await this.db
      .selectFrom('sanctions')
      .selectAll()
      .where('id', '=', a.subject_id)
      .executeTakeFirst();
    if (!s) throw new NotFoundException();
    return { kind: 'sanction' as const, s };
  }

  private async title(a: { subject_type: string; subject_id: string }): Promise<string> {
    const x = await this.subject(a);
    return x.kind === 'decision' ? `${x.d.title} · ${x.d.part_no}` : `Yaptırım: ${x.s.kind}`;
  }

  async list(me: string): Promise<AppealList> {
    await this.base.need(me, 'editor', 'coordinator');
    const rows = await this.db
      .selectFrom('appeals as a')
      .select(['a.id', 'a.subject_type', 'a.subject_id', 'a.status', 'a.submitted_at'])
      .where('a.status', 'in', OPEN as never)
      // Sonuç itirazı yayın panelinde değil, sonuç ekranında (K-10) incelenir
      .where('a.subject_type', 'in', ['review_decision', 'sanction'])
      .where((eb) =>
        eb.or([eb('a.original_decider_id', 'is', null), eb('a.original_decider_id', '!=', me)]),
      )
      .where('a.appellant_account_id', '!=', me)
      .where((eb) =>
        eb.not(
          eb.exists(
            eb
              .selectFrom('board_cases as c')
              .select('c.id')
              .whereRef('c.subject_id', '=', 'a.id')
              .where('c.subject_type', '=', 'appeal')
              .where('c.status', '=', 'open'),
          ),
        ),
      )
      .orderBy('a.submitted_at')
      .execute();
    const items = [];
    for (const r of rows)
      items.push({
        appealId: r.id,
        subjectType: r.subject_type as 'review_decision' | 'sanction',
        title: await this.title(r),
        submittedAt: iso(r.submitted_at),
        status: r.status,
      });
    return { items };
  }

  async get(me: string, appealId: string): Promise<AppealReview> {
    const a = await this.open(me, appealId);
    const x = await this.subject(a);
    const base = {
      appealId: a.id,
      subjectType: a.subject_type as 'review_decision' | 'sanction',
      status: a.status,
      submittedAt: iso(a.submitted_at),
      grounds: a.grounds,
      extra: a.extra,
      result: a.decided_at ? { note: a.decision_note ?? '', decidedAt: iso(a.decided_at) } : null,
      closed: !OPEN.includes(a.status),
    };
    if (x.kind === 'sanction')
      return {
        ...base,
        title: `Yaptırım: ${x.s.kind}`,
        penName: null,
        decision: {
          outcome: x.s.kind,
          reasonCode: x.s.reason_code,
          note: x.s.note_to_account,
          decidedAt: iso(x.s.starts_at),
          byBoard: false,
        },
        text: null,
        report: null,
        canEscalate: true,
      };
    return {
      ...base,
      title: `${x.d.title} · ${x.d.part_no}`,
      penName: x.d.pen_name,
      decision: {
        outcome: x.d.outcome,
        reasonCode: x.d.reason_code,
        note: x.d.note_to_author,
        decidedAt: iso(x.d.created_at),
        byBoard: x.d.decider_kind === 'board',
      },
      text: x.d.body_text,
      report: await this.review.reportOf(x.d.submission_id, x.d.revision_id),
      canEscalate: x.d.decider_kind !== 'board',
    };
  }

  async result(me: string, appealId: string, b: AppealResultBody): Promise<Ok> {
    await this.open(me, appealId);
    await this.db.transaction().execute(async (trx) => {
      const a = await trx
        .selectFrom('appeals')
        .selectAll()
        .where('id', '=', appealId)
        .forUpdate()
        .executeTakeFirstOrThrow();
      const hasBoard = await trx
        .selectFrom('board_cases')
        .select('id')
        .where('subject_type', '=', 'appeal')
        .where('subject_id', '=', appealId)
        .where('status', '=', 'open')
        .executeTakeFirst();
      if (!OPEN.includes(a.status) || hasBoard)
        throw apiError(
          409,
          'not_open',
          'Bu itiraz sonuçlanmış ya da kurula aktarılmış. Açık itirazlar listesine dönün.',
        );
      await this.applyResult(trx, a, b.result, b.reason, me);
    });
    await this.afterResult(appealId, b.result);
    return { ok: true };
  }

  async escalate(me: string, appealId: string, b: AppealEscalateBody): Promise<Ok> {
    await this.open(me, appealId);
    try {
      await this.db.transaction().execute(async (trx) => {
        const a = await trx
          .selectFrom('appeals')
          .select(['id', 'status'])
          .where('id', '=', appealId)
          .forUpdate()
          .executeTakeFirstOrThrow();
        if (!OPEN.includes(a.status))
          throw apiError(
            409,
            'not_open',
            'Bu itiraz zaten sonuçlanmış. Açık itirazlar listesine dönün.',
          );
        await trx
          .insertInto('board_cases')
          .values({
            subject_type: 'appeal',
            subject_id: appealId,
            reason: 'appeal',
            is_urgent: false,
            opened_by: me,
            outcome_note: b.note,
          })
          .execute();
        await trx
          .updateTable('appeals')
          .set({ status: 'under_review' })
          .where('id', '=', appealId)
          .execute();
        await trx
          .insertInto('audit_log')
          .values({
            actor_account_id: me,
            actor_role: 'editor',
            action: 'appeal.escalate',
            subject_type: 'appeal',
            subject_id: appealId,
            reason: b.note,
          })
          .execute();
      });
    } catch (e) {
      if ((e as { code?: string }).code === '23505')
        throw apiError(
          409,
          'already_escalated',
          'Bu itiraz zaten kurula aktarılmış. Kurulun kararını bekleyin.',
        );
      throw e;
    }
    return { ok: true };
  }

  /**
   * Sonucun yazarın durumuna etkisi (C5, C7). İşlem içinde çağrılır; ardından `afterResult` bildirimi gönderir.
   * `reviewerId` kurul kararında null'dır (kurul son mercidir).
   */
  async applyResult(
    trx: Db,
    a: { id: string; subject_type: string; subject_id: string; original_decider_id: string | null },
    result: AppealResult,
    note: string,
    reviewerId: string | null,
  ) {
    await trx
      .updateTable('appeals')
      .set({
        status: result,
        decided_at: new Date(),
        decision_note: note,
        reviewer_account_id: reviewerId && reviewerId !== a.original_decider_id ? reviewerId : null,
      })
      .where('id', '=', a.id)
      .execute();
    await trx
      .insertInto('audit_log')
      .values({
        actor_account_id: reviewerId,
        actor_role: reviewerId ? 'editor' : 'board',
        action: `appeal.${result}`,
        subject_type: 'appeal',
        subject_id: a.id,
        reason: note,
      })
      .execute();
    if (result === 'upheld') return;

    if (a.subject_type === 'sanction') {
      if (result !== 'overturned') return; // kısmen: gerekçede yazılan düzenleme elle uygulanır (docs/kararlar.md)
      const s = await trx
        .updateTable('sanctions')
        .set({ lifted_at: new Date() })
        .where('id', '=', a.subject_id)
        .where('lifted_at', 'is', null)
        .returning(['kind', 'account_id', 'subject_type', 'subject_id'])
        .executeTakeFirst();
      if (s) await this.actions.restoreForSanction(trx, s);
      return;
    }

    const d = await trx
      .selectFrom('review_decisions as d')
      .innerJoin('submissions as s', 's.id', 'd.submission_id')
      .select([
        'd.outcome',
        'd.decided_by',
        'd.new_level_code',
        'd.previous_level_code',
        's.id as submission_id',
        's.part_id',
      ])
      .where('d.id', '=', a.subject_id)
      .executeTakeFirstOrThrow();
    const part = await trx
      .selectFrom('work_parts')
      .select(['id', 'work_id'])
      .where('id', '=', d.part_id)
      .forUpdate()
      .executeTakeFirstOrThrow();

    if (result === 'partially_overturned') {
      // Kısmen: ret düzeltme istenmesine döner; diğer sonuçlarda gerekçe yeterlidir.
      if (d.outcome === 'reject')
        await trx
          .updateTable('work_parts')
          .set({ status: 'changes_requested' })
          .where('id', '=', part.id)
          .execute();
      return;
    }
    if (d.outcome === 'change_level') {
      if (d.previous_level_code && d.new_level_code)
        await moveLevel(trx, part.work_id, d.previous_level_code, d.new_level_code);
      return;
    }
    // Ret ya da düzeltme isteği kaldırıldı: başka bir editörün incelemesine girer, ilk gönderim saati geçerlidir.
    await trx
      .updateTable('submissions')
      .set({
        status: 'queued_review',
        decided_at: null,
        assigned_editor_id: null,
        assigned_at: null,
        read_end_at: null,
        last_activity_at: null,
      })
      .where('id', '=', d.submission_id)
      .execute();
    await trx
      .updateTable('work_parts')
      .set({ status: 'in_review' })
      .where('id', '=', part.id)
      .execute();
    // İlk kararı veren aynı gönderimi yeniden görmesin (kuyruk bu kaydı süzgeç olarak okur)
    if (d.decided_by)
      await trx
        .insertInto('audit_log')
        .values({
          actor_account_id: d.decided_by,
          actor_role: 'editor',
          action: 'review.handoff',
          subject_type: 'submission',
          subject_id: d.submission_id,
          reason: 'İtiraz kabul edildi; ilk kararı veren yeniden incelemez.',
        })
        .execute();
  }

  /** Sonuç yazara bildirilir (kapatılamaz tür). */
  async afterResult(appealId: string, result: AppealResult) {
    const a = await this.db
      .selectFrom('appeals')
      .select(['appellant_account_id', 'subject_type', 'subject_id'])
      .where('id', '=', appealId)
      .executeTakeFirstOrThrow();
    let payload: Record<string, string | number> = { outcome: result, workTitle: '' };
    if (a.subject_type === 'review_decision') {
      const w = await this.db
        .selectFrom('review_decisions as d')
        .innerJoin('submissions as s', 's.id', 'd.submission_id')
        .innerJoin('work_parts as p', 'p.id', 's.part_id')
        .innerJoin('works as w', 'w.id', 'p.work_id')
        .select(['w.id', 'w.title', 'p.part_no'])
        .where('d.id', '=', a.subject_id)
        .executeTakeFirst();
      if (w) payload = { outcome: result, workId: w.id, partNo: w.part_no, workTitle: w.title };
    }
    await this.notify.notifyDecision(
      a.appellant_account_id,
      'appeal_result',
      payload,
      `appeal:${appealId}`,
    );
  }
}
