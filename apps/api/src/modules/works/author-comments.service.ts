import { Injectable, NotFoundException, Optional } from '@nestjs/common';
import type { AuthorComments, AuthorCommentsQuery, Ok, ReplyBody } from '@qlm/contracts';
import type { DB } from '@qlm/db';
import type { Kysely } from 'kysely';
import { apiError } from '../../core/api-error';
import { InjectDb } from '../../core/db.module';
import { CommentScreener } from '../ai/comment-screener';
import { ageOn } from '../identity/identity.util';
import { NotifyService } from '../notify/notify.service';
import { WorksBase } from './works-base';

/**
 * S-10 yazarın yorum ekranı (B12). Yazar yalnızca kendi eserinin yayımlanmış yorumlarını görür ve yanıtlar;
 * yorum silemez. Yanıt da yorum gibi denetlenir (değişmez kural 1, C9): beklemede girer, ön tarama yeşil ve iki taraf
 * yetişkinse yayımlanır; aksi hâlde (18 yaş altı taraf, sarı/kırmızı, taranmadı) moderatör onayına (Y-07) düşer.
 * "Yorumcunun yorumlarını gizle" yalnızca yazarın kendi görünümünü süzer, yorum okura görünmeye devam eder.
 */
@Injectable()
export class AuthorCommentsService {
  constructor(
    private readonly base: WorksBase,
    private readonly notify: NotifyService,
    @InjectDb() private readonly db: Kysely<DB>,
    @Optional() private readonly screener?: CommentScreener,
  ) {}

  async list(accountId: string, q: AuthorCommentsQuery): Promise<AuthorComments> {
    const works = await this.db
      .selectFrom('works')
      .select(['id', 'title'])
      .where('author_account_id', '=', accountId)
      .where('status', 'in', ['active', 'completed', 'incomplete'])
      .orderBy('created_at', 'desc')
      .execute();
    const chosen = q.workId ?? works[0]?.id ?? null;
    if (q.workId) await this.base.ownWork(accountId, q.workId);
    const empty = {
      works: works.map((w) => ({ workId: w.id, title: w.title })),
      workId: chosen,
      unanswered: 0,
      parts: [],
    };
    if (!chosen) return empty;

    const rows = await this.db
      .selectFrom('comments as c')
      .innerJoin('work_parts as p', 'p.id', 'c.part_id')
      .innerJoin('profiles as pr', 'pr.account_id', 'c.author_account_id')
      .select([
        'c.id',
        'c.liked_aspect',
        'c.improvable_aspect',
        'c.created_at',
        'p.part_no',
        'p.title as part_title',
        'pr.pen_name',
      ])
      .where('p.work_id', '=', chosen)
      .where('c.parent_comment_id', 'is', null)
      .where('c.status', '=', 'published')
      .where((eb) =>
        eb.not(
          eb.exists(
            eb
              .selectFrom('author_hidden_commenters as h')
              .select('h.commenter_account_id')
              .whereRef('h.commenter_account_id', '=', 'c.author_account_id')
              .where('h.author_account_id', '=', accountId),
          ),
        ),
      )
      .orderBy('p.part_no')
      .orderBy('c.created_at', 'desc')
      .execute();
    const ids = rows.map((r) => r.id);
    const replies = ids.length
      ? await this.db
          .selectFrom('comments')
          .select(['parent_comment_id', 'reply_body', 'status'])
          .where('parent_comment_id', 'in', ids)
          .where('author_account_id', '=', accountId)
          .execute()
      : [];
    const byParent = new Map(replies.map((r) => [r.parent_comment_id, r]));
    const parts = new Map<number, AuthorComments['parts'][number]>();
    let unanswered = 0;
    for (const r of rows) {
      const rep = byParent.get(r.id);
      if (!rep) unanswered++;
      let g = parts.get(r.part_no);
      if (!g) {
        g = { partNo: r.part_no, title: r.part_title, comments: [] };
        parts.set(r.part_no, g);
      }
      g.comments.push({
        id: r.id,
        likedAspect: r.liked_aspect,
        improvableAspect: r.improvable_aspect,
        commenter: r.pen_name,
        createdAt: new Date(r.created_at).toISOString(),
        reply: rep
          ? {
              body: rep.reply_body ?? '',
              status:
                rep.status === 'published'
                  ? 'published'
                  : rep.status === 'pending'
                    ? 'pending'
                    : 'rejected',
            }
          : null,
      });
    }
    return { ...empty, unanswered, parts: [...parts.values()] };
  }

  /** Yazarın kendi eserindeki, yayımlanmış ve ilk düzey bir yorum; değilse 404. */
  private async mine(accountId: string, commentId: string) {
    const c = await this.db
      .selectFrom('comments as c')
      .innerJoin('work_parts as p', 'p.id', 'c.part_id')
      .innerJoin('works as w', 'w.id', 'p.work_id')
      .select([
        'c.id',
        'c.part_id',
        'c.author_account_id as commenter',
        'p.part_no',
        'p.work_id',
        'w.title',
      ])
      .where('c.id', '=', commentId)
      .where('c.parent_comment_id', 'is', null)
      .where('c.status', '=', 'published')
      .where('w.author_account_id', '=', accountId)
      .executeTakeFirst();
    if (!c) throw new NotFoundException();
    return c;
  }

  async reply(accountId: string, commentId: string, b: ReplyBody): Promise<Ok> {
    const c = await this.mine(accountId, commentId);
    const dupe = await this.db
      .selectFrom('comments')
      .select('id')
      .where('parent_comment_id', '=', commentId)
      .executeTakeFirst();
    if (dupe)
      throw apiError(
        409,
        'already_replied',
        'Bu yoruma zaten yanıt verdiniz. Yorum başına tek yanıt yazılabilir.',
      );
    const [me, other] = await Promise.all([
      this.base.author(accountId),
      this.db
        .selectFrom('accounts')
        .select('birth_date')
        .where('id', '=', c.commenter)
        .executeTakeFirstOrThrow(),
    ]);
    // Askıdaki ya da yorum hakkı kaldırılmış hesap yanıt da yazamaz.
    const now = new Date();
    const ban = await this.db
      .selectFrom('sanctions')
      .select('id')
      .where('account_id', '=', accountId)
      .where('kind', 'in', ['comment_ban', 'suspension'])
      .where('lifted_at', 'is', null)
      .where('starts_at', '<=', now)
      .where((eb) => eb.or([eb('ends_at', 'is', null), eb('ends_at', '>', now)]))
      .executeTakeFirst();
    // Veli yorum yazmayı kapattıysa (V-02) çocuk kendi eserindeki yoruma da yanıt yazamaz.
    const guardianOff = await this.db
      .selectFrom('notification_settings')
      .select('comments_allowed')
      .where('account_id', '=', accountId)
      .where('comments_allowed', '=', false)
      .executeTakeFirst();
    if (guardianOff)
      throw apiError(
        403,
        'guardian_off',
        'Veliniz yorum yazmayı kapattı; yanıt da yazılamaz. Yorumları okumaya devam edebilirsiniz.',
      );
    if (me.status !== 'active' || ban)
      throw apiError(
        403,
        'reply_closed',
        'Hesabınız askıda ya da yorum hakkınız kaldırılmış olduğu için yanıt yazamazsınız. Ayrıntı için hesap ayarlarınıza bakın.',
      );
    const premoderated = me.age < 18 || ageOn(new Date(other.birth_date)) < 18;
    let id: string;
    try {
      id = (
        await this.db
          .insertInto('comments')
          .values({
            part_id: c.part_id,
            author_account_id: accountId,
            parent_comment_id: commentId,
            reply_body: b.body,
            status: 'pending',
            premoderated,
            screening_flag: 'unscanned',
          })
          .returning('id')
          .executeTakeFirstOrThrow()
      ).id;
    } catch (e) {
      if ((e as { code?: string }).code === '23505')
        throw apiError(
          409,
          'already_replied',
          'Bu yoruma zaten yanıt verdiniz. Yorum başına tek yanıt yazılabilir.',
        );
      throw e;
    }
    // Ön tarama hata verirse yanıt beklemede kalır; yazma işlemi başarısız sayılmaz.
    await this.screener
      ?.screen(id, `Yazarın yanıtı: ${b.body}`, premoderated)
      .catch(() => undefined);
    const after = await this.db
      .selectFrom('comments')
      .select('status')
      .where('id', '=', id)
      .executeTakeFirst();
    if (after?.status === 'published')
      await this.notify.notifyDecision(
        c.commenter,
        'comment_reply',
        { workId: c.work_id, partNo: c.part_no, workTitle: c.title, outcome: 'reply' },
        `reply:${commentId}`,
      );
    return { ok: true };
  }

  async hideCommenter(accountId: string, commentId: string): Promise<Ok> {
    const c = await this.mine(accountId, commentId);
    await this.db
      .insertInto('author_hidden_commenters')
      .values({ author_account_id: accountId, commenter_account_id: c.commenter })
      .onConflict((oc) => oc.doNothing())
      .execute();
    return { ok: true };
  }
}
