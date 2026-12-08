import { Injectable, NotFoundException } from '@nestjs/common';
import type {
  CommentBanBody,
  CommentDecisionBody,
  CommentQueue,
  Ok,
  SafeguardingNoticeBody,
} from '@qlm/contracts';
import type { DB } from '@qlm/db';
import type { Kysely } from 'kysely';
import { apiError } from '../../core/api-error';
import { InjectDb } from '../../core/db.module';
import { ageOn } from '../identity/identity.util';
import { NotifyService } from '../notify/notify.service';
import { ReviewBase } from './review-base';

const DAY_MS = 86_400_000;

/**
 * Y-07 yorum denetim kuyruğu (C9). Ön tarama yeşil ve iki taraf yetişkinse yorum zaten yayımlanır; kuyruğa yalnızca
 * sarı/kırmızı/taranmamış ve 18 yaş altı tarafı olan yorumlar (ve yanıtlar) düşer. Moderatör ya da ortak havuzdan
 * destek veren editör karar verir. Çocukla ilgili yorumlar üstte durur; ret gerekçesi yorumcuya gösterilir.
 */
@Injectable()
export class CommentModerationService {
  constructor(
    private readonly base: ReviewBase,
    private readonly notify: NotifyService,
    @InjectDb() private readonly db: Kysely<DB>,
  ) {}

  private async staff(me: string) {
    await this.base.need(me, 'comment_moderator', 'editor');
  }

  async queue(me: string): Promise<CommentQueue> {
    await this.staff(me);
    const { rules } = await this.base.season();
    const rows = await this.db
      .selectFrom('comments as c')
      .innerJoin('work_parts as p', 'p.id', 'c.part_id')
      .innerJoin('works as w', 'w.id', 'p.work_id')
      .innerJoin('profiles as pr', 'pr.account_id', 'c.author_account_id')
      .innerJoin('accounts as ca', 'ca.id', 'c.author_account_id')
      .innerJoin('accounts as wa', 'wa.id', 'w.author_account_id')
      .select([
        'c.id',
        'c.parent_comment_id',
        'c.liked_aspect',
        'c.improvable_aspect',
        'c.reply_body',
        'c.screening_flag',
        'c.created_at',
        'c.author_account_id',
        'c.version',
        'w.author_account_id as work_author',
        'p.part_no',
        'w.title',
        'pr.pen_name',
        'ca.birth_date as commenter_birth',
        'wa.birth_date as author_birth',
      ])
      .where('c.status', '=', 'pending')
      // Kendi yorumu ve kendi eserine yazılan yorum moderatöre gösterilmez (karar da veremez)
      .where('c.author_account_id', '!=', me)
      .where('w.author_account_id', '!=', me)
      .orderBy('c.created_at')
      .limit(200)
      .execute();
    const ids = [...new Set(rows.map((r) => r.author_account_id))];
    const prior = ids.length
      ? await this.db
          .selectFrom('comments')
          .select(['author_account_id', (eb) => eb.fn.countAll<string>().as('n')])
          .where('author_account_id', 'in', ids)
          // Okurun kendi sildiği yorum ihlal sayılmaz; yalnızca moderatörün reddettiği ya da kaldırdığı
          .where('status', 'in', ['rejected', 'removed'])
          .where('moderated_by', 'is not', null)
          .groupBy('author_account_id')
          .execute()
      : [];
    const pm = new Map(prior.map((p) => [p.author_account_id, Number(p.n)]));
    const items = rows
      .map((r) => ({
        commentId: r.id,
        kind: (r.parent_comment_id ? 'reply' : 'comment') as 'reply' | 'comment',
        likedAspect: r.liked_aspect,
        improvableAspect: r.improvable_aspect,
        replyBody: r.reply_body,
        workTitle: r.title,
        partNo: r.part_no,
        flag: (r.screening_flag ?? 'unscanned') as 'green' | 'yellow' | 'red' | 'unscanned',
        commenter: r.pen_name,
        commenterMinor: ageOn(new Date(r.commenter_birth)) < 18,
        authorMinor: ageOn(new Date(r.author_birth)) < 18,
        priorViolations: pm.get(r.author_account_id) ?? 0,
        createdAt: new Date(r.created_at).toISOString(),
        version: r.version,
      }))
      // Çocukla ilgili olanlar üstte, kendi içinde en eski önce
      .sort(
        (a, b) =>
          Number(b.commenterMinor || b.authorMinor) - Number(a.commenterMinor || a.authorMinor),
      );
    return {
      size: items.length,
      backlog: items.length >= rules.commentQueueWarn,
      items,
    };
  }

  private async find(commentId: string) {
    const c = await this.db
      .selectFrom('comments as c')
      .innerJoin('work_parts as p', 'p.id', 'c.part_id')
      .innerJoin('works as w', 'w.id', 'p.work_id')
      .select([
        'c.id',
        'c.status',
        'c.author_account_id',
        'c.parent_comment_id',
        'c.version',
        'p.part_no',
        'w.id as work_id',
        'w.title',
        'w.author_account_id as work_author',
      ])
      .where('c.id', '=', commentId)
      .executeTakeFirst();
    if (!c) throw new NotFoundException();
    return c;
  }

  /**
   * Çıkar çatışması: görevli kendi yorumuna, kendi eserine yazılan yoruma ya da çatışma beyan ettiği kişinin
   * (yorumcu ya da eser sahibi) yorumuna karar veremez, hak kaldıramaz.
   */
  private async conflicted(me: string, c: { author_account_id: string; work_author: string }) {
    if (c.author_account_id === me || c.work_author === me) return true;
    const x = await this.db
      .selectFrom('conflict_declarations')
      .select('id')
      .where('declarer_account_id', '=', me)
      .where('reason', '!=', 'none')
      .where('subject_account_id', 'in', [c.author_account_id, c.work_author])
      .executeTakeFirst();
    return !!x;
  }

  private async findFor(me: string, commentId: string) {
    const c = await this.find(commentId);
    if (await this.conflicted(me, c))
      throw apiError(
        403,
        'conflict_of_interest',
        'Kendi yorumunuz, kendi eserinize yazılan ya da çıkar çatışması beyan ettiğiniz kişinin yorumu hakkında karar veremezsiniz. Başka bir yorum seçin.',
      );
    return c;
  }

  async decide(me: string, commentId: string, b: CommentDecisionBody): Promise<Ok> {
    await this.staff(me);
    const c = await this.findFor(me, commentId);
    if (c.status === 'pending' && c.version !== b.version)
      throw apiError(
        409,
        'comment_edited',
        'Okur yorumu siz bakarken düzenledi; karar kaydedilmedi. Kuyruğu yenileyip yeni metne bakın.',
      );
    const now = new Date();
    const res = await this.db.transaction().execute(async (trx) => {
      const r = await trx
        .updateTable('comments')
        .set({
          status: b.decision === 'publish' ? 'published' : 'rejected',
          moderated_by: me,
          moderated_at: now,
          moderation_reason: b.decision === 'reject' ? b.reason : null,
        })
        .where('id', '=', commentId)
        .where('status', '=', 'pending')
        .where('version', '=', b.version)
        .executeTakeFirst();
      if (!Number(r.numUpdatedRows)) return false;
      await trx
        .insertInto('audit_log')
        .values({
          actor_account_id: me,
          actor_role: 'comment_moderator',
          action: `comment.${b.decision}`,
          subject_type: 'comment',
          subject_id: commentId,
          reason: b.reason,
        })
        .execute();
      return true;
    });
    if (!res && (await this.find(commentId)).status === 'pending')
      throw apiError(
        409,
        'comment_edited',
        'Okur yorumu siz bakarken düzenledi; karar kaydedilmedi. Kuyruğu yenileyip yeni metne bakın.',
      );
    if (!res)
      throw apiError(
        409,
        'already_decided',
        'Bu yorum için başka bir moderatör karar vermiş. Kuyruğu yenileyip sıradakine geçin.',
      );
    // Yayımlanan yanıt, yorumu yazan okura bildirilir
    if (b.decision === 'publish' && c.parent_comment_id) {
      const parent = await this.db
        .selectFrom('comments')
        .select('author_account_id')
        .where('id', '=', c.parent_comment_id)
        .executeTakeFirst();
      if (parent)
        await this.notify.notifyDecision(
          parent.author_account_id,
          'comment_reply',
          { workId: c.work_id, partNo: c.part_no, workTitle: c.title, outcome: 'reply' },
          `reply:${c.parent_comment_id}`,
        );
    }
    return { ok: true };
  }

  /** Yorum hakkını kaldırır (C7: tekrarında süreli ya da süresiz). Yorumcu bu yorumun yazarıdır. */
  async ban(me: string, commentId: string, b: CommentBanBody): Promise<Ok> {
    await this.staff(me);
    const c = await this.findFor(me, commentId);
    const until = b.days === null ? null : new Date(Date.now() + b.days * DAY_MS);
    await this.db.transaction().execute(async (trx) => {
      await trx
        .insertInto('sanctions')
        .values({
          account_id: c.author_account_id,
          kind: 'comment_ban',
          reason_code: 'harmful_comment',
          subject_type: 'comment',
          subject_id: commentId,
          note_to_account:
            b.days === null
              ? 'Uygunsuz yorum nedeniyle yorum yazma hakkınız kaldırıldı. İtiraz hakkınız saklıdır.'
              : `Uygunsuz yorum nedeniyle yorum yazma hakkınız ${b.days} gün süreyle kaldırıldı. İtiraz hakkınız saklıdır.`,
          imposed_by: me,
          ends_at: until,
        })
        .execute();
      await trx
        .insertInto('audit_log')
        .values({
          actor_account_id: me,
          actor_role: 'comment_moderator',
          action: 'comment.ban',
          subject_type: 'comment',
          subject_id: commentId,
          reason: b.days === null ? 'süresiz' : `${b.days} gün`,
        })
        .execute();
    });
    return { ok: true };
  }

  async safeguarding(me: string, commentId: string, b: SafeguardingNoticeBody): Promise<Ok> {
    await this.staff(me);
    const c = await this.find(commentId);
    await this.db
      .insertInto('safeguarding_cases')
      .values({
        subject_account_id: c.author_account_id,
        source: 'moderator',
        source_ref_type: 'comment',
        source_ref_id: commentId,
        concern: b.concern,
        severity: b.severity,
        notes: b.note,
      })
      .execute();
    return { ok: true };
  }
}
