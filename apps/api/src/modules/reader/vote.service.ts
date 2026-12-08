import { Injectable } from '@nestjs/common';
import type { Ok, VoteBody, VoteGate, VoteView } from '@qlm/contracts';
import { sql } from 'kysely';
import { apiError } from '../../core/api-error';
import { ReaderBase } from './reader-base';

type PartCtx = Awaited<ReturnType<ReaderBase['partContext']>>;

const GATE_MESSAGE: Partial<Record<VoteGate, string>> = {
  guest: 'Oy vermek için giriş yapmanız gerekir. Giriş yaptıktan sonra bu bölüme dönebilirsiniz.',
  suspended: 'Hesabınız askıda olduğu için oy veremezsiniz. Ayrıntı için hesap ayarlarınıza bakın.',
  own_work: 'Kendi eserinize oy veremezsiniz. Başka eserlerin oy formunu kullanabilirsiniz.',
  needs_read: 'Oy vermek için bölümü sonuna kadar okumanız gerekir. Okuduktan sonra form açılır.',
  closed: 'Oylama sona erdi. Yeni oy kabul edilmiyor.',
  category_full:
    'Bu kategoride oy sınırına ulaştınız. Yeni oy için önceki oylarınızdan birini geri alın.',
  adults_only: 'İlkokul düzeyindeki eserlere yalnızca veli ve öğretmen hesapları oy verebilir.',
  not_available: 'Bu eserde oy kapalı. Yorum da kapalıdır.',
  judge: 'Hakem olarak bu sezon yarışan eserlere oy veremezsiniz.',
};

/** D3 oy verme ve O-07 oy formunun durumu. */
@Injectable()
export class VoteService {
  constructor(private readonly base: ReaderBase) {}

  private async existing(partId: string, viewerId: string) {
    return this.base.db
      .selectFrom('votes')
      .select(['id', 'kind', 'q_theme', 'q_thought', 'q_recommend', 'created_at'])
      .where('account_id', '=', viewerId)
      .where('part_id', '=', partId)
      .executeTakeFirst();
  }

  /** Formun açık olup olmadığı. `hasVote`: okur bu bölüme zaten oy verdiyse kategori sınırı sayılmaz. */
  private async gate(
    ctx: PartCtx,
    viewerId: string | null,
    hasVote: boolean,
  ): Promise<{ gate: VoteGate; limit: number | null; age: number | null }> {
    const { db } = this.base;
    const cat = ctx.category_id
      ? await db
          .selectFrom('categories')
          .select('max_votes_per_reader')
          .where('id', '=', ctx.category_id)
          .executeTakeFirst()
      : undefined;
    const limit = cat?.max_votes_per_reader ?? null;
    const done = (gate: VoteGate, age: number | null = null) => ({ gate, limit, age });

    if (ctx.section === 'little_pens') return done('not_available');
    if (!viewerId) return done('guest');
    if (
      ctx.author_account_id === viewerId ||
      (await this.base.isContributor(ctx.work_id, viewerId))
    )
      return done('own_work');
    const facts = await this.base.viewerFacts(viewerId, ctx.season_id);
    if (!facts) return done('guest');
    if (facts.suspended) return done('suspended', facts.age);
    if (facts.isJudge && !ctx.is_noncompeting) return done('judge', facts.age);
    if (ctx.level_code === 'primary' && !facts.guardianOrTeacher)
      return done('adults_only', facts.age);

    const season = await this.base.season();
    if (season?.reading_ends_at && new Date(season.reading_ends_at) < new Date())
      return done('closed', facts.age);

    const verified = await db
      .selectFrom('reading_progress')
      .select('part_id')
      .where('account_id', '=', viewerId)
      .where('part_id', '=', ctx.part_id)
      .where('verified_read', '=', true)
      .executeTakeFirst();
    if (!verified && !hasVote) return done('needs_read', facts.age);

    if (limit !== null && ctx.category_id && !hasVote) {
      const n = await db
        .selectFrom('votes')
        .innerJoin('reader_parts', 'reader_parts.part_id', 'votes.part_id')
        .select((eb) => eb.fn.count<string>('votes.id').as('n'))
        .where('votes.account_id', '=', viewerId)
        .where('reader_parts.category_id', '=', ctx.category_id)
        .where('votes.status', '!=', 'invalid')
        .executeTakeFirstOrThrow();
      if (Number(n.n) >= limit) return done('category_full', facts.age);
    }
    return done('open', facts.age);
  }

  async view(partId: string, viewerId: string | null): Promise<VoteView> {
    const ctx = await this.base.partContext(partId);
    await this.base.requireLevel(ctx.level_code, viewerId);
    const [rules, mine] = await Promise.all([
      this.base.rules(),
      viewerId ? this.existing(partId, viewerId) : Promise.resolve(undefined),
    ]);
    const g = await this.gate(ctx, viewerId, !!mine);
    const until = mine
      ? new Date(new Date(mine.created_at).getTime() + rules.voteChangeHours * 3_600_000)
      : null;

    let previous: VoteView['previous'] = [];
    if (g.gate === 'category_full' && viewerId && ctx.category_id) {
      previous = (
        await this.base.db
          .selectFrom('votes')
          .innerJoin('reader_parts', 'reader_parts.part_id', 'votes.part_id')
          .select([
            'votes.part_id',
            'reader_parts.work_id',
            'reader_parts.work_title',
            'reader_parts.part_no',
          ])
          .where('votes.account_id', '=', viewerId)
          .where('reader_parts.category_id', '=', ctx.category_id)
          .orderBy('votes.created_at', 'desc')
          .execute()
      ).map((r) => ({
        partId: r.part_id as string,
        workId: r.work_id as string,
        workTitle: r.work_title as string,
        partNo: r.part_no as number,
      }));
    }
    return {
      mode: g.age !== null && g.age < 14 ? 'like' : 'three',
      gate: g.gate,
      mine: mine
        ? {
            theme: mine.q_theme,
            thought: mine.q_thought,
            recommend: mine.q_recommend,
            like: mine.kind === 'like',
            changeableUntil: until && until > new Date() ? until.toISOString() : null,
          }
        : null,
      previous,
      limit: g.limit,
    };
  }

  async submit(partId: string, viewerId: string, body: VoteBody): Promise<Ok> {
    const ctx = await this.base.partContext(partId);
    await this.base.requireLevel(ctx.level_code, viewerId);
    const [rules, prev] = await Promise.all([this.base.rules(), this.existing(partId, viewerId)]);
    const g = await this.gate(ctx, viewerId, !!prev);
    if (g.gate !== 'open')
      throw apiError(403, 'vote_closed', GATE_MESSAGE[g.gate] ?? 'Şu an oy veremezsiniz.');

    const like = g.age !== null && g.age < 14;
    if (like !== (body.like === true))
      throw apiError(
        400,
        'validation',
        like
          ? 'Bu yaşta yalnızca "Beğendim" ile oy verilir. Düğmeye basarak oyunuzu verin.'
          : 'Üç soruyu da 1 ile 5 arasında yanıtlayın. Sonra oyu gönderin.',
        { theme: 'Üç soruyu da yanıtlayın.' },
      );

    if (prev) {
      const until = new Date(prev.created_at).getTime() + rules.voteChangeHours * 3_600_000;
      if (Date.now() > until)
        throw apiError(
          409,
          'vote_locked',
          'Oyunuzu değiştirme süresi doldu. Verdiğiniz oy sabittir.',
        );
    }

    const weight = like ? rules.voteChildWeight : await this.badgeWeight(viewerId);
    const values = {
      kind: like ? ('like' as const) : ('three_question' as const),
      q_theme: like ? null : (body.theme ?? null),
      q_thought: like ? null : (body.thought ?? null),
      q_recommend: like ? null : (body.recommend ?? null),
      weight,
    };

    if (prev) {
      await this.base.db.updateTable('votes').set(values).where('id', '=', prev.id).execute();
      return { ok: true };
    }

    const since = new Date(Date.now() - rules.voteBurstMinutes * 60_000);
    const recent = await this.base.db
      .selectFrom('votes')
      .select((eb) => eb.fn.count<string>('id').as('n'))
      .where('account_id', '=', viewerId)
      .where('created_at', '>', since)
      .executeTakeFirstOrThrow();
    const suspicious = Number(recent.n) + 1 >= rules.voteBurstCount;

    const inserted = await this.base.db
      .insertInto('votes')
      .values({
        account_id: viewerId,
        part_id: partId,
        work_id: ctx.work_id,
        status: suspicious ? 'suspicious' : 'valid',
        ...values,
      })
      .returning('id')
      .executeTakeFirstOrThrow();
    // Şüpheli oy kabul edilir ve işaretlenir (E2); okura bir şey gösterilmez.
    if (suspicious)
      await this.base.flagVote(inserted.id, ctx.work_id, {
        votes: Number(recent.n) + 1,
        minutes: rules.voteBurstMinutes,
      });
    return { ok: true };
  }

  /**
   * Oyu geri alma (kategori sınırı dolunca yer açmak için). Okur dönemi bittiyse oylar sabittir (sonuçlar bunlarla
   * hesaplanır); geçersiz sayılmış oy da geri alınamaz, yoksa silinip yeniden verilerek temize çıkarılabilirdi.
   */
  async withdraw(partId: string, viewerId: string): Promise<Ok> {
    const season = await this.base.season();
    if (season?.reading_ends_at && new Date(season.reading_ends_at) < new Date())
      throw apiError(403, 'vote_closed', GATE_MESSAGE.closed as string);
    const res = await this.base.db
      .deleteFrom('votes')
      .where('account_id', '=', viewerId)
      .where('part_id', '=', partId)
      .where('status', '!=', 'invalid')
      .executeTakeFirst();
    if (!Number(res.numDeletedRows)) {
      const left = await this.existing(partId, viewerId);
      if (left)
        throw apiError(
          409,
          'vote_locked',
          'Bu oy geri alınamaz. Başka eserlere oy vermeye devam edebilirsiniz.',
        );
    }
    return { ok: true };
  }

  /** Rozetlerin en yükseği; yoksa 1. Ağırlık oy anında sabitlenir, sonradan değişmez. */
  private async badgeWeight(viewerId: string): Promise<number> {
    const season = await this.base.season();
    if (!season) return 1;
    if (await this.base.fraudSanctioned(viewerId)) return 1;
    const r = await this.base.db
      .selectFrom('account_badges')
      .innerJoin('badges', 'badges.code', 'account_badges.badge_code')
      .select(sql<string>`max(badges.vote_weight)`.as('w'))
      .where('account_badges.account_id', '=', viewerId)
      .where('account_badges.season_id', '=', season.id)
      .executeTakeFirst();
    return r?.w ? Number(r.w) : 1;
  }
}
