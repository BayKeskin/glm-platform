import { Injectable } from '@nestjs/common';
import type { DB } from '@qlm/db';
import { type Kysely, sql, type Transaction } from 'kysely';
import { apiError } from '../../core/api-error';
import { SUPERSEDED, syncAwards } from '../judging/award-sync';
import { NotifyService } from '../notify/notify.service';

type Db = Kysely<DB>;

/**
 * Yayındaki içeriğe uygulanan kaldırma işlemleri (C6, C7). Şikâyet kuyruğu (Y-08) ve kurul (Y-05) aynı yolu kullanır.
 * Kaldırma kayıt bırakır: bölüm `unpublished`, yorum `removed`, eser `removed`; hiçbir şey silinmez.
 */
@Injectable()
export class ContentActions {
  constructor(private readonly notify: NotifyService) {}

  /**
   * Yayındaki bölümü kaldırır ya da düzeltmeye açar (`changes_requested`: yazar düzeltip yeniden gönderir).
   * Bölümü onaylayan karar ikinci incelemeye alınır (C6 kriz satırı).
   */
  async unpublishPart(
    trx: Db,
    partId: string,
    reason: string,
    actorId: string,
    mode: 'unpublished' | 'changes_requested' = 'unpublished',
  ) {
    const p = await trx
      .selectFrom('work_parts as p')
      .innerJoin('works as w', 'w.id', 'p.work_id')
      .select([
        'p.id',
        'p.part_no',
        'p.status',
        'p.published_revision_id',
        'w.id as work_id',
        'w.title',
        'w.author_account_id',
      ])
      .where('p.id', '=', partId)
      .forUpdate()
      .executeTakeFirst();
    if (p?.status !== 'published')
      throw apiError(
        409,
        'not_published',
        'Bu bölüm artık yayında değil. Şikâyet dosyasını kapatıp başka bir içeriğe geçin.',
      );
    await trx
      .updateTable('work_parts')
      .set({
        status: mode,
        unpublished_at: new Date(),
        unpublish_reason: reason,
        ...(mode === 'changes_requested' ? { published_revision_id: null } : {}),
      })
      .where('id', '=', partId)
      .execute();
    // Yayımlama kararı yeniden bakılsın
    if (p.published_revision_id) {
      const d = await trx
        .selectFrom('review_decisions as d')
        .innerJoin('submissions as s', 's.id', 'd.submission_id')
        .select('d.id')
        .where('s.revision_id', '=', p.published_revision_id)
        .where('d.outcome', 'in', ['publish', 'change_level'])
        .orderBy('d.created_at', 'desc')
        .limit(1)
        .executeTakeFirst();
      if (d)
        await trx
          .insertInto('second_reviews')
          .values({ decision_id: d.id })
          .onConflict((oc) => oc.doNothing())
          .execute();
    }
    await trx
      .insertInto('audit_log')
      .values({
        actor_account_id: actorId,
        actor_role: 'editor',
        action: mode === 'unpublished' ? 'content.unpublish' : 'content.request_changes',
        subject_type: 'part',
        subject_id: partId,
        reason,
      })
      .execute();
    return {
      authorId: p.author_account_id,
      workId: p.work_id,
      workTitle: p.title,
      partNo: p.part_no,
    };
  }

  /** Kaldırma sonrası yazara bildirim (işlem dışında çağrılır). */
  async notifyRemoval(
    r: { authorId: string; workId: string; workTitle: string; partNo: number },
    kind: 'decision' | 'changes_requested',
    key: string,
  ) {
    await this.notify.notifyDecision(
      r.authorId,
      kind,
      { workId: r.workId, partNo: r.partNo, workTitle: r.workTitle, outcome: 'removed' },
      key,
    );
  }

  async removeComment(trx: Db, commentId: string, reason: string, actorId: string) {
    const res = await trx
      .updateTable('comments')
      .set({
        status: 'removed',
        moderated_by: actorId,
        moderated_at: new Date(),
        moderation_reason: reason,
      })
      .where('id', '=', commentId)
      .where('status', '=', 'published')
      .executeTakeFirst();
    if (!Number(res.numUpdatedRows))
      throw apiError(
        409,
        'not_published',
        'Bu yorum artık yayında değil. Şikâyet dosyasını kapatın.',
      );
    await trx
      .insertInto('audit_log')
      .values({
        actor_account_id: actorId,
        actor_role: 'editor',
        action: 'comment.remove',
        subject_type: 'comment',
        subject_id: commentId,
        reason,
      })
      .execute();
  }

  async removeWork(trx: Db, workId: string, reason: string, actorId: string) {
    const res = await trx
      .updateTable('works')
      .set({ status: 'removed' })
      .where('id', '=', workId)
      .where('status', 'in', ['active', 'completed', 'incomplete'])
      .executeTakeFirst();
    if (!Number(res.numUpdatedRows))
      throw apiError(
        409,
        'not_published',
        'Bu eser artık yayında değil. Şikâyet dosyasını kapatın.',
      );
    await trx
      .insertInto('audit_log')
      .values({
        actor_account_id: actorId,
        actor_role: 'editor',
        action: 'content.remove_work',
        subject_type: 'work',
        subject_id: workId,
        reason,
      })
      .execute();
  }

  /** Yaptırım kaldırılırken eşlik eden geri yüklemeler (C7); yaptırımın kendisi çağıranda kapatılır. */
  async restoreForSanction(
    trx: Db,
    s: { kind: string; account_id: string; subject_type: string | null; subject_id: string | null },
  ) {
    if (s.kind === 'suspension') {
      const other = await trx
        .selectFrom('sanctions')
        .select('id')
        .where('account_id', '=', s.account_id)
        .where('kind', '=', 'suspension')
        .where('lifted_at', 'is', null)
        .executeTakeFirst();
      // Velinin dondurduğu çocuk hesabı yaptırım kalkınca da askıda kalır (V-02).
      const frozen = await trx
        .selectFrom('guardian_links')
        .select('id')
        .where('child_account_id', '=', s.account_id)
        .where('status', '=', 'approved')
        .where('frozen_at', 'is not', null)
        .executeTakeFirst();
      if (!other && !frozen)
        await trx
          .updateTable('accounts')
          .set({ status: 'active' })
          .where('id', '=', s.account_id)
          .where('status', '=', 'suspended')
          .execute();
    }
    if (s.subject_type === 'work' && s.subject_id) {
      if (s.kind === 'disqualification')
        await trx
          .updateTable('works')
          .set({
            status: sql`(case when completed_at is null then 'active' else 'completed' end)::work_status`,
          })
          .where('id', '=', s.subject_id)
          .where('status', '=', 'disqualified')
          .execute();
      if (s.kind === 'disqualification') {
        // Çıkarma kalkınca ilan edilmiş kategorinin ödülleri yeniden türetilir; eser hakkı olan yerine döner
        const cats = await trx
          .selectFrom('work_results as r')
          .innerJoin('category_results as c', 'c.category_id', 'r.category_id')
          .select('r.category_id')
          .where('r.work_id', '=', s.subject_id)
          .where('c.announced_at', 'is not', null)
          .execute();
        for (const c of cats)
          await syncAwards(trx as Transaction<DB>, c.category_id, new Date(), new Date());
      }
      if (s.kind === 'votes_invalidated')
        await trx
          .updateTable('votes')
          .set({ status: 'valid' })
          .where('work_id', '=', s.subject_id)
          .where('status', '=', 'invalid')
          .execute();
      if (s.kind === 'award_revoked') {
        // Kurulca geri alınan ödül geri gelir; yerine yükselen ödül sıra yeniden türetilince kapanır (E6)
        const back = await trx
          .updateTable('awards')
          .set({ revoked_at: null, revoke_reason: null })
          .where('work_id', '=', s.subject_id)
          .where('revoked_at', 'is not', null)
          .where('revoke_reason', '!=', SUPERSEDED)
          .returning(['category_id', 'announced_at'])
          .execute();
        for (const c of back)
          if (c.category_id)
            await syncAwards(
              trx as Transaction<DB>,
              c.category_id,
              new Date(),
              c.announced_at ? new Date() : null,
            );
      }
    }
  }
}
