import { Injectable, NotFoundException } from '@nestjs/common';
import type { CritiqueDecisionBody, CritiqueQueue, Ok } from '@qlm/contracts';
import { apiError } from '../../core/api-error';
import { NotifyService } from '../notify/notify.service';
import { ReviewBase } from './review-base';

/**
 * Y-02 ailesi: eleştirmen yazılarının denetimi (G4). Editör yazıyı yayımlar ya da gerekçeyle reddeder; kendi yazısını
 * denetleyemez. Yayımlanan yazı imzalı (eleştirmenin rumuzuyla) çıkar, eserin yazarına bildirim gider.
 */
@Injectable()
export class CritiqueReviewService {
  constructor(
    private readonly base: ReviewBase,
    private readonly notify: NotifyService,
  ) {}

  private get db() {
    return this.base.db;
  }

  async queue(accountId: string): Promise<CritiqueQueue> {
    await this.base.need(accountId, 'editor', 'coordinator');
    const rows = await this.db
      .selectFrom('critiques as c')
      .innerJoin('works as w', 'w.id', 'c.work_id')
      .innerJoin('profiles as p', 'p.account_id', 'c.critic_account_id')
      .select([
        'c.id',
        'w.title as work_title',
        'p.pen_name',
        'c.title',
        'c.body',
        'c.submitted_at',
      ])
      .where('c.status', '=', 'in_review')
      .where('c.critic_account_id', '<>', accountId)
      .orderBy('c.submitted_at')
      .limit(100)
      .execute();
    return {
      items: rows.map((r) => ({
        id: r.id,
        workTitle: r.work_title,
        critic: String(r.pen_name),
        title: r.title,
        body: r.body,
        submittedAt: r.submitted_at ? new Date(r.submitted_at).toISOString() : null,
      })),
    };
  }

  async decide(accountId: string, id: string, b: CritiqueDecisionBody): Promise<Ok> {
    await this.base.need(accountId, 'editor', 'coordinator');
    if (b.decision === 'reject' && !b.note)
      throw apiError(
        422,
        'validation',
        'Reddederken gerekçe yazın. Eleştirmen yazısını buna göre düzeltir.',
        {
          note: 'Gerekçe yazın.',
        },
      );
    const c = await this.db
      .selectFrom('critiques as c')
      .innerJoin('works as w', 'w.id', 'c.work_id')
      .select(['c.id', 'c.critic_account_id', 'w.id as work_id', 'w.title', 'w.author_account_id'])
      .where('c.id', '=', id)
      .where('c.status', '=', 'in_review')
      .executeTakeFirst();
    if (!c || c.critic_account_id === accountId) throw new NotFoundException();
    const now = new Date();
    const upd = await this.db
      .updateTable('critiques')
      .set(
        b.decision === 'publish'
          ? {
              status: 'published',
              reviewed_by: accountId,
              published_at: now,
              review_note: b.note,
              updated_at: now,
            }
          : { status: 'rejected', reviewed_by: accountId, review_note: b.note, updated_at: now },
      )
      .where('id', '=', id)
      .where('status', '=', 'in_review')
      .returning('id')
      .executeTakeFirst();
    if (!upd)
      throw apiError(
        409,
        'already_decided',
        'Bu yazıya başka bir editör karar vermiş. Kuyruğu yenileyin.',
      );
    const p = {
      workId: c.work_id,
      title: c.title,
      event: b.decision === 'publish' ? 'published' : 'rejected',
    };
    await this.notify.notifyDecision(
      c.critic_account_id,
      'critique',
      p,
      `crit-${id}-${b.decision}`,
    );
    if (b.decision === 'publish')
      await this.notify.notifyDecision(
        c.author_account_id,
        'critique',
        { ...p, event: 'about_you' },
        `crit-${id}-author`,
      );
    return { ok: true };
  }
}
