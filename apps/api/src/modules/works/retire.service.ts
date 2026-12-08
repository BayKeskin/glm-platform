import { Injectable } from '@nestjs/common';
import type { RetireBody, RetireContext, RetireResponse } from '@qlm/contracts';
import type { DB } from '@qlm/db';
import type { Kysely } from 'kysely';
import { apiError } from '../../core/api-error';
import { InjectDb } from '../../core/db.module';
import { sha256, verifyPassword } from '../../core/secrets';
import { AuthService } from '../identity/auth.service';
import { NotifyService } from '../notify/notify.service';
import { type WorkRow, WorksBase } from './works-base';

export const GONE = ['withdrawn', 'removed', 'disqualified'];
export const OPEN_SUBMISSIONS = [
  'queued_screening',
  'screening',
  'queued_review',
  'in_review',
  'at_board',
];
const DAY_MS = 86_400_000;

/**
 * S-15 eseri geri çekme (B8). Geri alınamaz: eser okumadan ve listelerden kalkar, bekleyen gönderimler iptal olur,
 * oylar ve yorumlar okur görünümünden düşer (silinmez). Yarışma bittikten sonra eser hemen kalkmaz; kaldırma talebi
 * olarak veri sorumlusuna gider. Onay: eser adı ve şifre; şifre girişteki bekleme kuralıyla denetlenir.
 */
@Injectable()
export class RetireService {
  constructor(
    private readonly base: WorksBase,
    private readonly auth: AuthService,
    private readonly notify: NotifyService,
    @InjectDb() private readonly db: Kysely<DB>,
  ) {}

  private async ctx(w: WorkRow) {
    const season = w.season_id
      ? await this.db
          .selectFrom('seasons')
          .select('status')
          .where('id', '=', w.season_id)
          .executeTakeFirst()
      : undefined;
    const awarded = await this.db
      .selectFrom('awards')
      .select('id')
      .where('work_id', '=', w.id)
      .where('revoked_at', 'is', null)
      .executeTakeFirst();
    return {
      judging: season?.status === 'judging',
      requestOnly: season?.status === 'results' || season?.status === 'archived',
      awarded: !!awarded,
    };
  }

  async context(me: string, workId: string): Promise<RetireContext> {
    const w = await this.base.ownWork(me, workId);
    const c = await this.ctx(w);
    return {
      workId,
      title: w.title,
      judging: c.judging,
      awarded: c.awarded,
      requestOnly: c.requestOnly,
      alreadyGone: GONE.includes(w.status),
    };
  }

  async retire(me: string, workId: string, b: RetireBody): Promise<RetireResponse> {
    const w = await this.base.ownWork(me, workId);
    if (GONE.includes(w.status))
      throw apiError(
        409,
        'already_gone',
        'Bu eser zaten okumadan kalkmış. Yapılacak bir işlem yok.',
      );
    if (b.titleConfirm.trim() !== w.title.trim())
      throw apiError(
        422,
        'title_mismatch',
        'Yazdığınız ad eserin adıyla aynı değil. Eser adını olduğu gibi yazın.',
        { titleConfirm: 'Eser adı eşleşmiyor.' },
      );
    const acc = await this.db
      .selectFrom('accounts')
      .select('password_hash')
      .where('id', '=', me)
      .executeTakeFirstOrThrow();
    const attempt = await this.auth.beginAttempt(sha256(`password:${me}`));
    if (!(await verifyPassword(b.password, acc.password_hash)))
      throw apiError(
        400,
        'bad_credentials',
        'Şifre yanlış. Şifrenizi kontrol edip yeniden deneyin.',
        {
          password: 'Şifre yanlış.',
        },
      );
    await this.auth.settleAttempt(attempt);

    const c = await this.ctx(w);
    if (c.requestOnly) return this.request(me, w, b.reason);

    const now = new Date();
    await this.db.transaction().execute(async (trx) => {
      const cur = await trx
        .selectFrom('works')
        .select('status')
        .where('id', '=', workId)
        .forUpdate()
        .executeTakeFirstOrThrow();
      if (GONE.includes(cur.status))
        throw apiError(
          409,
          'already_gone',
          'Bu eser zaten okumadan kalkmış. Yapılacak bir işlem yok.',
        );
      await trx
        .updateTable('works')
        .set({ status: 'withdrawn', withdrawn_at: now, withdraw_reason: b.reason })
        .where('id', '=', workId)
        .execute();
      // Bekleyen gönderimler iptal; zamanlanmış ve taslak bölümler taslağa döner
      const pending = await trx
        .selectFrom('submissions as s')
        .innerJoin('work_parts as p', 'p.id', 's.part_id')
        .select('s.id')
        .where('p.work_id', '=', workId)
        .where('s.status', 'in', OPEN_SUBMISSIONS as never)
        .execute();
      if (pending.length) {
        const ids = pending.map((x) => x.id);
        await trx
          .updateTable('submissions')
          .set({ status: 'cancelled' })
          .where('id', 'in', ids)
          .execute();
        await trx
          .updateTable('board_cases')
          .set({ status: 'decided', decided_at: now, outcome_note: 'Yazar eseri geri çekti.' })
          .where('submission_id', 'in', ids)
          .where('status', '=', 'open')
          .execute();
      }
      await trx
        .updateTable('work_parts')
        .set({ status: 'draft', scheduled_for: null })
        .where('work_id', '=', workId)
        .where('status', 'in', ['scheduled', 'submitted', 'screening', 'in_review', 'at_board'])
        .execute();
      await trx
        .insertInto('audit_log')
        .values({
          actor_account_id: me,
          actor_role: 'author',
          action: 'work.withdraw',
          subject_type: 'work',
          subject_id: workId,
          reason: b.reason,
        })
        .execute();
    });
    await this.notify.closeFollows(workId, w.title, 'withdrawn');
    return { mode: 'withdrawn' };
  }

  /** Yarışma bittikten sonra: eser listede kalır, talep veri sorumlusuna gider (B8). */
  private async request(me: string, w: WorkRow, reason: string | null): Promise<RetireResponse> {
    const dupe = await this.db
      .selectFrom('data_requests')
      .select('id')
      .where('account_id', '=', me)
      .where('work_id', '=', w.id)
      .where('kind', '=', 'work_removal')
      .where('status', 'in', ['open', 'in_progress'])
      .executeTakeFirst();
    if (dupe)
      throw apiError(
        409,
        'conflict',
        'Bu eser için açık bir kaldırma talebiniz zaten var. Sonuçlanmasını bekleyin.',
      );
    await this.db
      .insertInto('data_requests')
      .values({
        account_id: me,
        kind: 'work_removal',
        work_id: w.id,
        detail: reason,
        due_at: new Date(Date.now() + 30 * DAY_MS),
      })
      .execute();
    return { mode: 'requested' };
  }
}
