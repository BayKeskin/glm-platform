import { Injectable, NotFoundException } from '@nestjs/common';
import {
  type AuthorReviewStatus,
  changeStats,
  type Doc,
  diffWords,
  docPlainText,
  docToText,
  docWordCount,
  type LevelCode,
  type Ok,
  type TypoFixBody,
  type TypoFixState,
  textToDoc,
} from '@qlm/contracts';
import type { DB } from '@qlm/db';
import type { Kysely } from 'kysely';
import { apiError } from '../../core/api-error';
import { appealWindow } from '../../core/appeal-window';
import { InjectDb } from '../../core/db.module';
import { reviewRules } from '../review/rules';
import { hashDoc } from './draft.service';
import { WorksBase } from './works-base';

const iso = (d: Date | string | null) => (d ? new Date(d).toISOString() : null);

/**
 * Yazarın denetim görünümü (S-06) ve yayımlanmış bölümde yazım düzeltmesi (S-07, B5).
 * Editörün kimliği, iç notu ve yapay zekâ raporunun ham hâli yazara hiçbir yanıtta dönmez.
 */
@Injectable()
export class ReviewStatusService {
  constructor(
    private readonly base: WorksBase,
    @InjectDb() private readonly db: Kysely<DB>,
  ) {}

  private async ctx(accountId: string, workId: string, partNo: number) {
    const w = await this.base.ownWork(accountId, workId);
    const part = await this.db
      .selectFrom('work_parts')
      .selectAll()
      .where('work_id', '=', workId)
      .where('part_no', '=', partNo)
      .executeTakeFirst();
    if (!part) throw new NotFoundException();
    const season = await this.base.seasonOf(w.season_id);
    return { w, part, rules: reviewRules(season?.season.rules), studio: season?.rules };
  }

  // ------------------------------------------------------------ S-06
  async status(accountId: string, workId: string, partNo: number): Promise<AuthorReviewStatus> {
    const { w, part } = await this.ctx(accountId, workId, partNo);
    const sub = await this.db
      .selectFrom('submissions')
      .selectAll()
      .where('part_id', '=', part.id)
      .where('kind', '!=', 'typo_fix')
      .where('status', '!=', 'cancelled')
      .orderBy('submitted_at', 'desc')
      .limit(1)
      .executeTakeFirst();
    if (!sub) throw new NotFoundException();
    const d = await this.db
      .selectFrom('review_decisions')
      .select(['id', 'outcome', 'created_at', 'note_to_author', 'reason_code', 'new_level_code'])
      .where('submission_id', '=', sub.id)
      .orderBy('created_at', 'desc')
      .limit(1)
      .executeTakeFirst();
    const guide = d?.reason_code
      ? await this.db
          .selectFrom('publishing_guide_entries')
          .select(['code', 'title'])
          .where('code', '=', d.reason_code)
          .orderBy('version', 'desc')
          .limit(1)
          .executeTakeFirst()
      : null;
    const now = this.base.now();
    const stage =
      sub.status === 'queued_screening'
        ? 'sent'
        : sub.status === 'screening'
          ? 'screening'
          : sub.status === 'decided'
            ? 'decided'
            : 'review';
    const atBoard = sub.status === 'at_board';
    const showNote = d && ['request_changes', 'reject'].includes(d.outcome);
    const passages = showNote
      ? await this.db
          .selectFrom('submission_passages')
          .select(['excerpt', 'note'])
          .where('submission_id', '=', sub.id)
          .orderBy('start_pos')
          .execute()
      : [];
    const appealable = d && ['request_changes', 'reject', 'change_level'].includes(d.outcome);
    const withdrawable = ['queued_screening', 'screening', 'queued_review'].includes(sub.status);
    return {
      workId,
      workTitle: w.title,
      partNo,
      partTitle: part.title,
      partStatus: part.status,
      kind: sub.kind as AuthorReviewStatus['kind'],
      stage: atBoard ? 'review' : stage,
      submittedAt: new Date(sub.submitted_at).toISOString(),
      estimatedAt: atBoard || stage === 'decided' ? null : iso(sub.target_at),
      overdue: stage !== 'decided' && !atBoard && new Date(sub.due_at) < now,
      atBoard,
      decision: d
        ? {
            decisionId: d.id,
            outcome: d.outcome,
            decidedAt: new Date(d.created_at).toISOString(),
            note: d.outcome === 'escalate' ? null : d.note_to_author,
            guide: guide ?? null,
            newLevel: (d.new_level_code ?? null) as LevelCode | null,
            levelReason: d.outcome === 'change_level' ? d.note_to_author : null,
            publishedAt: ['publish', 'change_level'].includes(d.outcome)
              ? iso(part.published_at)
              : null,
          }
        : null,
      passages: passages.map((p) => ({ excerpt: p.excerpt, note: p.note })),
      appealUntil: appealable
        ? (await appealWindow(this.db, w.season_id, new Date(d.created_at))).until.toISOString()
        : null,
      typoFixUntil: part.status === 'published' ? iso(part.typo_fix_until) : null,
      canWithdraw: withdrawable && ['submitted', 'screening', 'in_review'].includes(part.status),
      canResubmit: part.status === 'changes_requested',
    };
  }

  // ------------------------------------------------------------ S-07
  private async typoState(accountId: string, workId: string, partNo: number) {
    const c = await this.ctx(accountId, workId, partNo);
    const me = await this.base.author(accountId);
    const subs = await this.db
      .selectFrom('submissions as s')
      .leftJoin('review_decisions as d', 'd.submission_id', 's.id')
      .select(['s.id', 's.status', 'd.outcome', 'd.note_to_author'])
      .where('s.part_id', '=', c.part.id)
      .where('s.kind', '=', 'typo_fix')
      .where('s.status', '!=', 'cancelled')
      .orderBy('s.submitted_at', 'desc')
      .execute();
    const published =
      c.part.status === 'published' && c.part.published_revision_id
        ? await this.db
            .selectFrom('part_revisions')
            .select('body')
            .where('id', '=', c.part.published_revision_id)
            .executeTakeFirst()
        : null;
    const now = this.base.now();
    const until = c.part.typo_fix_until ? new Date(c.part.typo_fix_until) : null;
    let blocker: TypoFixState['blocker'] = null;
    if (!published) blocker = 'not_published';
    else if (me.status === 'suspended') blocker = 'suspended';
    else if (subs.some((s) => s.status !== 'decided' && s.status !== 'at_board'))
      blocker = 'pending';
    else if (subs.length) blocker = 'already_used';
    else if (!until || until <= now) blocker = 'expired';
    const rejected = subs.find((s) => s.outcome === 'reject');
    return { c, published, until, blocker, rejectedNote: rejected?.note_to_author ?? null };
  }

  async typoFix(accountId: string, workId: string, partNo: number): Promise<TypoFixState> {
    const { c, published, until, blocker, rejectedNote } = await this.typoState(
      accountId,
      workId,
      partNo,
    );
    return {
      workId,
      workTitle: c.w.title,
      partNo,
      publishedText: published ? docToText(published.body as unknown as Doc) : '',
      until: iso(until),
      maxChangePct: c.rules.typoFixMaxChangePct,
      blocker,
      rejectedNote,
    };
  }

  async submitTypoFix(
    accountId: string,
    workId: string,
    partNo: number,
    b: TypoFixBody,
  ): Promise<Ok> {
    const st = await this.typoState(accountId, workId, partNo);
    if (st.blocker || !st.published)
      throw apiError(
        409,
        st.blocker ?? 'not_published',
        st.blocker === 'expired'
          ? 'Yazım düzeltme süresi geçti. Bölüm olduğu gibi kalır.'
          : st.blocker === 'pending'
            ? 'Bir düzeltmeniz zaten denetimde. Sonucu bekleyin.'
            : 'Bu bölüm için yazım düzeltmesi gönderilemez. Bölümün durumunu denetim ekranından görebilirsiniz.',
      );
    const genre = await this.db
      .selectFrom('genres')
      .select('editor_mode')
      .where('code', '=', st.c.w.genre_code)
      .executeTakeFirstOrThrow();
    const mode = genre.editor_mode === 'poetry' ? 'poetry' : 'prose';
    const before = docToText(st.published.body as unknown as Doc);
    const doc = textToDoc(b.text, mode);
    const after = docToText(doc);
    const ops = diffWords(before, after);
    const stats = changeStats(ops);
    if (stats.changed === 0 && before === after)
      throw apiError(
        422,
        'no_change',
        'Metinde değişiklik yok. Düzeltme yaptıktan sonra gönderin.',
      );
    if (stats.ratio * 100 > st.c.rules.typoFixMaxChangePct)
      throw apiError(
        422,
        'typo_fix_too_big',
        `Yalnızca yazım hatası düzeltilebilir; değişiklik çok büyük (en çok %${st.c.rules.typoFixMaxChangePct}). Anlamı değiştiren düzeltmeler için yeni bölüm sürecini kullanın.`,
      );
    const at = this.base.now();
    await this.db.transaction().execute(async (trx) => {
      const last = await trx
        .selectFrom('part_revisions')
        .select((eb) => eb.fn.max('revision_no').as('m'))
        .where('part_id', '=', st.c.part.id)
        .executeTakeFirst();
      const rev = await trx
        .insertInto('part_revisions')
        .values({
          part_id: st.c.part.id,
          revision_no: Number(last?.m ?? 0) + 1,
          kind: 'typo_fix',
          body: JSON.stringify(doc),
          body_text: docPlainText(doc),
          word_count: docWordCount(doc),
          content_hash: hashDoc(doc),
          created_by: accountId,
        })
        .returning('id')
        .executeTakeFirstOrThrow();
      const cites = doc.content.flatMap((x) => (x.type === 'scripture' ? [x] : []));
      for (const [i, x] of cites.entries())
        await trx
          .insertInto('scripture_citations')
          .values({
            revision_id: rev.id,
            source_id: x.sourceId,
            quoted_text: x.meaning,
            cited_ref: x.ref || null,
            origin: 'author_block',
            match_status: x.sourceId ? 'matched' : 'unverified',
            position_no: i + 1,
          })
          .execute();
      const hours = (h: number) => new Date(at.getTime() + h * 3_600_000);
      await trx
        .insertInto('submissions')
        .values({
          part_id: st.c.part.id,
          revision_id: rev.id,
          kind: 'typo_fix',
          language_code: st.c.w.language_code,
          required_specialty: cites.length ? 'theology' : null,
          submitted_at: at,
          target_at: hours(st.c.studio?.reviewTargetHours ?? 6),
          due_at: hours(st.c.studio?.reviewDueHours ?? 24),
        })
        .execute();
    });
    return { ok: true };
  }
}
