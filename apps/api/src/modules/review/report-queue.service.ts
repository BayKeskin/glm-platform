import { Injectable } from '@nestjs/common';
import type { Ok, ReportQueue, ReportResolveBody } from '@qlm/contracts';
import type { DB } from '@qlm/db';
import type { Kysely } from 'kysely';
import { apiError } from '../../core/api-error';
import { InjectDb } from '../../core/db.module';
import { NotifyService } from '../notify/notify.service';
import { ContentActions } from './content-actions';
import { ReviewBase } from './review-base';

type Subject = 'part' | 'comment' | 'work' | 'profile' | 'critique';
const PRIORITY = { child_safety: 0, high: 1, normal: 2 } as const;

/**
 * Y-08 şikâyet kuyruğu (C6). Aynı içeriğe gelen açık şikâyetler tek dosyada birleşir; eşik aşılırsa öncelik yükselir
 * ama içerik kendiliğinden kaldırılmaz (toplu şikâyet kampanyasına karşı). Çocuk güvenliği şikâyetleri en üsttedir ve
 * koruma sorumlusuna da gider (şikâyet anında). Şikâyet edenin kimliği ekranda yoktur; yalnızca kötüye kullanım
 * ipucu (reddedilmiş şikâyet sayısı) görünür. Sonuç, birleşik dosyadaki bütün açık şikâyetlere birlikte uygulanır.
 */
@Injectable()
export class ReportQueueService {
  constructor(
    private readonly base: ReviewBase,
    private readonly actions: ContentActions,
    private readonly notify: NotifyService,
    @InjectDb() private readonly db: Kysely<DB>,
  ) {}

  async queue(me: string): Promise<ReportQueue> {
    await this.base.need(me, 'editor', 'coordinator');
    const { rules } = await this.base.season();
    const rows = await this.db
      .selectFrom('reports')
      .select([
        'subject_type',
        'subject_id',
        'reason',
        'detail',
        'created_at',
        'reporter_account_id',
      ])
      .where('status', 'in', ['open', 'reviewing'])
      .where('outcome', 'is', null)
      .orderBy('created_at')
      .limit(1000)
      .execute();
    const groups = new Map<string, typeof rows>();
    for (const r of rows) {
      const k = `${r.subject_type}:${r.subject_id}`;
      groups.set(k, [...(groups.get(k) ?? []), r]);
    }
    const reporters = [
      ...new Set(rows.map((r) => r.reporter_account_id).filter((x): x is string => !!x)),
    ];
    const dismissed = reporters.length
      ? await this.db
          .selectFrom('reports')
          .select(['reporter_account_id', (eb) => eb.fn.countAll<string>().as('n')])
          .where('reporter_account_id', 'in', reporters)
          .where('status', '=', 'dismissed')
          .groupBy('reporter_account_id')
          .execute()
      : [];
    const dm = new Map(dismissed.map((d) => [d.reporter_account_id, Number(d.n)]));

    const items: ReportQueue['items'] = [];
    for (const g of groups.values()) {
      const first = g[0] as (typeof rows)[number];
      const type = first.subject_type as Subject;
      if (await this.conflicted(me, await this.ownerOf(type, first.subject_id))) continue;
      const child = g.some((r) => r.reason === 'child_safety');
      const reasonCount = new Map<string, number>();
      for (const r of g) reasonCount.set(r.reason, (reasonCount.get(r.reason) ?? 0) + 1);
      const top = [...reasonCount].sort((a, b) => b[1] - a[1])[0]?.[0] ?? first.reason;
      const flagged = [
        ...new Set(g.map((r) => r.reporter_account_id).filter((x): x is string => !!x)),
      ]
        .map((id) => dm.get(id) ?? 0)
        .filter((n) => n >= rules.reportAbuseDismissed);
      const info = await this.describe(type, first.subject_id);
      items.push({
        subjectType: type,
        subjectId: first.subject_id,
        reason: child ? 'child_safety' : top,
        count: g.length,
        firstAt: new Date(first.created_at).toISOString(),
        priority: child
          ? 'child_safety'
          : g.length >= rules.reportPriorityCount
            ? 'high'
            : 'normal',
        subject: info.subject,
        excerpt: info.excerpt,
        submissionId: info.submissionId,
        details: g.map((r) => r.detail).filter((d): d is string => !!d),
        abuseHint: flagged.length
          ? { reporters: flagged.length, dismissed: Math.max(...flagged) }
          : null,
      });
    }
    items.sort(
      (a, b) => PRIORITY[a.priority] - PRIORITY[b.priority] || a.firstAt.localeCompare(b.firstAt),
    );
    return { items };
  }

  /** Dosyanın başlığı, kısa alıntısı ve (bölümse) Y-02'de açılacak gönderim. */
  private async describe(type: Subject, id: string) {
    const clip = (t: string | null) => (t ? (t.length > 240 ? `${t.slice(0, 240)}…` : t) : null);
    if (type === 'part') {
      const p = await this.db
        .selectFrom('work_parts as p')
        .innerJoin('works as w', 'w.id', 'p.work_id')
        .leftJoin('part_revisions as r', 'r.id', 'p.published_revision_id')
        .select(['w.title', 'p.part_no', 'p.published_revision_id', 'r.body_text'])
        .where('p.id', '=', id)
        .executeTakeFirst();
      const sub = p?.published_revision_id
        ? await this.db
            .selectFrom('submissions')
            .select('id')
            .where('revision_id', '=', p.published_revision_id)
            .executeTakeFirst()
        : undefined;
      return {
        subject: p ? `${p.title} · ${p.part_no}` : '',
        excerpt: clip(p?.body_text ?? null),
        submissionId: sub?.id ?? null,
      };
    }
    if (type === 'comment') {
      const c = await this.db
        .selectFrom('comments as c')
        .innerJoin('work_parts as p', 'p.id', 'c.part_id')
        .innerJoin('works as w', 'w.id', 'p.work_id')
        .select(['w.title', 'p.part_no', 'c.liked_aspect', 'c.improvable_aspect', 'c.reply_body'])
        .where('c.id', '=', id)
        .executeTakeFirst();
      return {
        subject: c ? `${c.title} · ${c.part_no}` : '',
        excerpt: clip(
          [c?.liked_aspect, c?.improvable_aspect, c?.reply_body].filter(Boolean).join(' / '),
        ),
        submissionId: null,
      };
    }
    if (type === 'work') {
      const w = await this.db
        .selectFrom('works')
        .select('title')
        .where('id', '=', id)
        .executeTakeFirst();
      return { subject: w?.title ?? '', excerpt: null, submissionId: null };
    }
    const pr = await this.db
      .selectFrom('profiles')
      .select('pen_name')
      .where('account_id', '=', id)
      .executeTakeFirst();
    return { subject: pr?.pen_name ?? '', excerpt: null, submissionId: null };
  }

  /** Şikâyet edilen içeriğin sahibi (bölüm, eser, yorum yazarı ya da profil). */
  private async ownerOf(type: Subject, id: string): Promise<string | null> {
    if (type === 'part') {
      const r = await this.db
        .selectFrom('work_parts as p')
        .innerJoin('works as w', 'w.id', 'p.work_id')
        .select('w.author_account_id as id')
        .where('p.id', '=', id)
        .executeTakeFirst();
      return r?.id ?? null;
    }
    if (type === 'work') {
      const r = await this.db
        .selectFrom('works')
        .select('author_account_id as id')
        .where('id', '=', id)
        .executeTakeFirst();
      return r?.id ?? null;
    }
    if (type === 'comment') {
      const r = await this.db
        .selectFrom('comments')
        .select('author_account_id as id')
        .where('id', '=', id)
        .executeTakeFirst();
      return r?.id ?? null;
    }
    if (type === 'profile') return id;
    return null;
  }

  /** Görevli kendi içeriği ya da çıkar çatışması beyan ettiği kişinin içeriği hakkındaki şikâyeti sonuçlandıramaz. */
  private async conflicted(me: string, owner: string | null): Promise<boolean> {
    if (!owner) return false;
    if (owner === me) return true;
    const x = await this.db
      .selectFrom('conflict_declarations')
      .select('id')
      .where('declarer_account_id', '=', me)
      .where('reason', '!=', 'none')
      .where('subject_account_id', '=', owner)
      .executeTakeFirst();
    return !!x;
  }

  async resolve(me: string, b: ReportResolveBody): Promise<Ok> {
    await this.base.need(me, 'editor', 'coordinator');
    if (await this.conflicted(me, await this.ownerOf(b.subjectType as Subject, b.subjectId)))
      throw apiError(
        403,
        'conflict_of_interest',
        'Kendi içeriğiniz ya da çıkar çatışması beyan ettiğiniz kişinin içeriği hakkındaki şikâyeti sonuçlandıramazsınız. Başka bir dosya seçin.',
      );
    const now = new Date();
    const after: Array<() => Promise<void>> = [];
    await this.db.transaction().execute(async (trx) => {
      const open = await trx
        .selectFrom('reports')
        .select(['id', 'reporter_account_id', 'reason'])
        .where('subject_type', '=', b.subjectType)
        .where('subject_id', '=', b.subjectId)
        .where('status', 'in', ['open', 'reviewing'])
        .forUpdate()
        .execute();
      if (!open.length)
        throw apiError(
          409,
          'already_resolved',
          'Bu dosya için açık şikâyet kalmadı; başka bir editör sonuçlandırmış olabilir. Kuyruğu yenileyin.',
        );
      const ids = open.map((r) => r.id);
      const status =
        b.outcome === 'dismissed'
          ? 'dismissed'
          : b.outcome === 'board' || b.outcome === 'legal'
            ? 'reviewing'
            : 'actioned';

      if (b.outcome === 'removed' || b.outcome === 'changes_requested') {
        if (b.outcome === 'changes_requested' && b.subjectType !== 'part')
          throw apiError(
            422,
            'unsupported',
            'Düzeltme yalnızca bölümlerde istenebilir. Yorum ve eserde yayından kaldırmayı seçin.',
          );
        if (b.subjectType === 'part') {
          const r = await this.actions.unpublishPart(
            trx,
            b.subjectId,
            b.reason,
            me,
            b.outcome === 'changes_requested' ? 'changes_requested' : 'unpublished',
          );
          after.push(() =>
            this.actions.notifyRemoval(
              r,
              b.outcome === 'changes_requested' ? 'changes_requested' : 'decision',
              `report:${b.subjectId}:${now.getTime()}`,
            ),
          );
        } else if (b.subjectType === 'comment')
          await this.actions.removeComment(trx, b.subjectId, b.reason, me);
        else if (b.subjectType === 'work')
          await this.actions.removeWork(trx, b.subjectId, b.reason, me);
        else
          throw apiError(
            422,
            'unsupported',
            'Bu içerik türü buradan kaldırılamaz. Kurula aktarın ya da hukuk sorumlusuna yönlendirin.',
          );
      }
      if (b.outcome === 'board') {
        const child = open.some((r) => r.reason === 'child_safety');
        try {
          await trx
            .insertInto('board_cases')
            .values({
              subject_type: b.subjectType,
              subject_id: b.subjectId,
              reason: 'other',
              is_urgent: child,
              opened_by: me,
              outcome_note: b.reason,
            })
            .execute();
        } catch (e) {
          if ((e as { code?: string }).code === '23505')
            throw apiError(
              409,
              'already_escalated',
              'Bu içerik için kurul dosyası zaten açık. Kurulun kararını bekleyin.',
            );
          throw e;
        }
      }
      await trx
        .updateTable('reports')
        .set({
          status,
          outcome: b.outcome,
          handled_by: me,
          handled_at: now,
          resolution_note: b.reason,
          reply_to_reporter: b.replyToReporter,
        })
        .where('id', 'in', ids)
        .execute();
      await trx
        .insertInto('audit_log')
        .values({
          actor_account_id: me,
          actor_role: 'editor',
          action: `report.${b.outcome}`,
          subject_type: b.subjectType,
          subject_id: b.subjectId,
          reason: b.reason,
        })
        .execute();
      // Şikâyet edene sonuç gider (nihai sonuçlarda; kurul ve hukuk yönlendirmesinde karar sonradan bildirilir)
      if (b.outcome !== 'board' && b.outcome !== 'legal')
        for (const r of open)
          if (r.reporter_account_id)
            after.push(() =>
              this.notify.notifyDecision(
                r.reporter_account_id as string,
                'report_result',
                { outcome: b.outcome, reply: b.replyToReporter ?? '' },
                `report:${r.id}`,
              ),
            );
    });
    for (const f of after) await f();
    return { ok: true };
  }
}
