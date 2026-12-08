import { Injectable, Optional } from '@nestjs/common';
import {
  COMMENT_MAX,
  type CommentBody,
  type CommentGate,
  type CommentItem,
  type CommentsPage,
  type Ok,
} from '@qlm/contracts';
import { apiError } from '../../core/api-error';
import { CommentScreener } from '../ai/comment-screener';
import { isChildLevel, ReaderBase, toDate } from './reader-base';

type PartCtx = Awaited<ReturnType<ReaderBase['partContext']>>;

const GATE_MESSAGE: Partial<Record<CommentGate, string>> = {
  guest:
    'Yorum yazmak için giriş yapmanız gerekir. Giriş yaptıktan sonra bu bölüme dönebilirsiniz.',
  suspended:
    'Hesabınız askıda olduğu için yorum yazamazsınız. Ayrıntı için hesap ayarlarınıza bakın.',
  own_work: 'Kendi eserinize yorum yazamazsınız. Okurların yorumlarına buradan bakabilirsiniz.',
  needs_read:
    'Yorum yazmak için bölümü sonuna kadar okumanız gerekir. Okuduktan sonra form açılır.',
  banned: 'Yorum yazma hakkınız şu an kaldırılmış durumda. Süre dolunca yeniden yazabilirsiniz.',
  not_available: 'Bu eserde yorum kapalı. Oy da kapalıdır.',
  judge: 'Hakem olarak bu sezon yarışan eserlere yorum yazamazsınız.',
  guardian_off: 'Veliniz yorum yazmayı kapattı. Yorumları okumaya devam edebilirsiniz.',
};

/**
 * D4 yorum yazma, O-08 yorum listesi. Yorum her zaman denetimden geçer: ön tarama (C9) yeşil ve iki taraf yetişkinse
 * yayımlar, aksi hâlde moderatör kuyruğuna (Y-07, dilim 7) bırakır. Ön tarama kapalıysa hepsi bekler.
 */
@Injectable()
export class CommentService {
  constructor(
    private readonly base: ReaderBase,
    @Optional() private readonly screener?: CommentScreener,
  ) {}

  private async ban(viewerId: string) {
    const now = new Date();
    return this.base.db
      .selectFrom('sanctions')
      .select('ends_at')
      .where('account_id', '=', viewerId)
      .where('kind', '=', 'comment_ban')
      .where('lifted_at', 'is', null)
      .where('starts_at', '<=', now)
      .where((eb) => eb.or([eb('ends_at', 'is', null), eb('ends_at', '>', now)]))
      .orderBy('ends_at', 'desc')
      .executeTakeFirst();
  }

  private async gate(
    ctx: PartCtx,
    viewerId: string | null,
  ): Promise<{ gate: CommentGate; bannedUntil: string | null }> {
    const done = (gate: CommentGate, bannedUntil: string | null = null) => ({ gate, bannedUntil });
    if (ctx.section === 'little_pens') return done('not_available');
    if (!viewerId) return done('guest');
    if (
      ctx.author_account_id === viewerId ||
      (await this.base.isContributor(ctx.work_id, viewerId))
    )
      return done('own_work');
    const facts = await this.base.viewerFacts(viewerId, ctx.season_id);
    if (!facts) return done('guest');
    if (facts.suspended) return done('suspended');
    if (facts.isJudge && !ctx.is_noncompeting) return done('judge');
    if (!facts.commentsAllowed) return done('guardian_off');
    const ban = await this.ban(viewerId);
    if (ban) return done('banned', ban.ends_at ? toDate(ban.ends_at as Date) : null);
    const verified = await this.base.db
      .selectFrom('reading_progress')
      .select('part_id')
      .where('account_id', '=', viewerId)
      .where('part_id', '=', ctx.part_id)
      .where('verified_read', '=', true)
      .executeTakeFirst();
    if (!verified) return done('needs_read');
    return done('open');
  }

  async list(partId: string, viewerId: string | null): Promise<CommentsPage> {
    const { db } = this.base;
    const ctx = await this.base.partContext(partId);
    await this.base.requireLevel(ctx.level_code, viewerId);

    const blocked = viewerId
      ? (
          await db
            .selectFrom('account_blocks')
            .select('blocked_account_id')
            .where('blocker_account_id', '=', viewerId)
            .execute()
        ).map((b) => b.blocked_account_id)
      : [];

    const rows = await db
      .selectFrom('comments as c')
      .innerJoin('reader_profiles as p', 'p.account_id', 'c.author_account_id')
      .select([
        'c.id',
        'c.author_account_id',
        'c.liked_aspect',
        'c.improvable_aspect',
        'c.status',
        'c.moderation_reason',
        'c.created_at',
        'p.pen_name',
      ])
      .where('c.part_id', '=', partId)
      .where('c.parent_comment_id', 'is', null)
      .where((eb) =>
        viewerId
          ? eb.or([
              eb('c.status', '=', 'published'),
              eb.and([
                eb('c.author_account_id', '=', viewerId),
                eb('c.status', 'in', ['pending', 'rejected']),
              ]),
            ])
          : eb('c.status', '=', 'published'),
      )
      .orderBy('c.created_at', 'desc')
      .limit(200)
      .execute();
    const visible = rows.filter(
      (r) => r.author_account_id === viewerId || !blocked.includes(r.author_account_id),
    );

    const replies = visible.length
      ? await db
          .selectFrom('comments as c')
          .innerJoin('reader_profiles as p', 'p.account_id', 'c.author_account_id')
          .select(['c.parent_comment_id', 'c.reply_body', 'c.created_at', 'p.pen_name'])
          .where(
            'c.parent_comment_id',
            'in',
            visible.map((r) => r.id),
          )
          .where('c.status', '=', 'published')
          .execute()
      : [];

    const items: CommentItem[] = visible.map((r) => {
      const reply = replies.find((x) => x.parent_comment_id === r.id);
      const rejected = r.status === 'rejected';
      return {
        id: r.id,
        penName: r.pen_name as string,
        createdAt: toDate(r.created_at as Date),
        liked: r.liked_aspect,
        improvable: r.improvable_aspect,
        mine: r.author_account_id === viewerId,
        status: r.status as 'published' | 'pending' | 'rejected',
        reason: rejected ? r.moderation_reason : null,
        reply: reply
          ? {
              penName: reply.pen_name as string,
              body: reply.reply_body ?? '',
              createdAt: toDate(reply.created_at as Date),
            }
          : null,
      };
    });

    const g = await this.gate(ctx, viewerId);
    const authorAge = await this.base.viewerAge(ctx.author_account_id);
    return {
      items,
      gate: g.gate,
      bannedUntil: g.bannedUntil,
      childWork: (authorAge !== null && authorAge < 18) || isChildLevel(ctx.level_code),
      maxChars: COMMENT_MAX,
    };
  }

  async write(partId: string, viewerId: string, body: CommentBody): Promise<Ok> {
    const ctx = await this.base.partContext(partId);
    await this.base.requireLevel(ctx.level_code, viewerId);
    const g = await this.gate(ctx, viewerId);
    if (g.gate !== 'open')
      throw apiError(403, 'comment_closed', GATE_MESSAGE[g.gate] ?? 'Şu an yorum yazamazsınız.');

    const [viewerAge, authorAge] = await Promise.all([
      this.base.viewerAge(viewerId),
      this.base.viewerAge(ctx.author_account_id),
    ]);
    const premoderated = (viewerAge ?? 18) < 18 || (authorAge ?? 18) < 18;
    const values = {
      liked_aspect: body.liked || null,
      improvable_aspect: body.improvable || null,
      // Hiçbir yorum denetimsiz yayımlanmaz: önce beklemede girer, ön tarama (C9) yeşil verirse ve iki taraf
      // yetişkinse yayımlar; aksi hâlde moderatör kuyruğuna (Y-07) düşer.
      status: 'pending' as const,
      premoderated,
      screening_flag: 'unscanned' as const,
      moderated_by: null,
      moderated_at: null,
      moderation_reason: null,
    };

    const prev = await this.base.db
      .selectFrom('comments')
      .select(['id', 'version'])
      .where('part_id', '=', partId)
      .where('author_account_id', '=', viewerId)
      .where('parent_comment_id', 'is', null)
      .where('status', '!=', 'removed')
      .executeTakeFirst();
    let id: string;
    let version = 1;
    if (prev) {
      // Düzenleme yeniden denetlenir; yazarın önceki yanıtı yeni metne uymayabileceği için görünmez kalır.
      // Sürüm artar: önceki metin için süren tarama ya da moderatör kararı bu metne uygulanmaz.
      const r = await this.base.db
        .updateTable('comments')
        .set((eb) => ({ ...values, version: eb('version', '+', 1) }))
        .where('id', '=', prev.id)
        .returning('version')
        .executeTakeFirstOrThrow();
      id = prev.id;
      version = r.version;
    } else {
      id = (
        await this.base.db
          .insertInto('comments')
          .values({ part_id: partId, author_account_id: viewerId, ...values })
          .returning('id')
          .executeTakeFirstOrThrow()
      ).id;
    }
    // Ön tarama hata verirse yorum beklemede kalır; yazma işlemi başarısız sayılmaz.
    await this.screener
      ?.screen(
        id,
        [
          body.liked && `Beğendiğim yön: ${body.liked}`,
          body.improvable && `Geliştirilebilecek yön: ${body.improvable}`,
        ]
          .filter(Boolean)
          .join('\n'),
        premoderated,
        version,
        (await this.base.rules()).commentScreensPerHour,
      )
      .catch(() => undefined);
    return { ok: true };
  }

  async remove(partId: string, viewerId: string): Promise<Ok> {
    await this.base.db
      .updateTable('comments')
      .set({ status: 'removed' })
      .where('part_id', '=', partId)
      .where('author_account_id', '=', viewerId)
      .where('parent_comment_id', 'is', null)
      .where('status', '!=', 'removed')
      .execute();
    return { ok: true };
  }
}
