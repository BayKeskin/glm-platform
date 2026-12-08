import { Injectable, NotFoundException } from '@nestjs/common';
import type {
  BoardCase,
  BoardChoice,
  BoardFinalizeBody,
  BoardFinalizeResponse,
  BoardList,
  BoardListQuery,
  BoardRecuseBody,
  BoardVoteBody,
  Ok,
} from '@qlm/contracts';
import type { DB } from '@qlm/db';
import type { Kysely } from 'kysely';
import { apiError } from '../../core/api-error';
import { InjectDb } from '../../core/db.module';
import { NotifyService } from '../notify/notify.service';
import { AppealReviewService } from './appeal-review.service';
import { ContentActions } from './content-actions';
import { ReviewService } from './review.service';
import { ReviewBase } from './review-base';

type Db = Kysely<DB>;
type Kind = 'submission' | 'appeal' | 'content';
const iso = (d: Date | string) => new Date(d).toISOString();
const OPTIONS: Record<Kind, BoardChoice[]> = {
  submission: ['publish', 'request_changes', 'reject'],
  appeal: ['upheld', 'overturned'],
  content: ['keep', 'remove'],
};
const URGENT_HOURS = 24;

type CaseRow = {
  id: string;
  submission_id: string | null;
  subject_type: string;
  subject_id: string;
  reason: string;
  is_urgent: boolean;
  status: string;
  opened_by: string;
  opened_at: Date;
  decided_at: Date | null;
  outcome: string | null;
  outcome_note: string | null;
};

/**
 * Y-04, Y-05 yayın kurulu (C4). Üç üye (ilmî danışman, edebiyatçı, pedagog) metni ve raporu görür; oy ve görüş yazar.
 * Diğer üyelerin görüşü kendi oyunu kaydettikten sonra açılır. Çoğunluk oluşunca üye kararı kesinleştirir ve sonuç
 * uygulanır: yayın öncesi gönderimde bölüm yayımlanır / düzeltmeye ya da reddedilmeye gider, itirazda
 * `AppealReviewService.applyResult` çalışır, yayındaki içerikte kaldırma uygulanır. Üç farklı görüşte belirleyici
 * üye kuralı (Varsayım, C4): ilmî konuda ilmî danışman, pedagojik konuda pedagog; diğerlerinde ihtiyatlı seçenek.
 */
@Injectable()
export class BoardService {
  constructor(
    private readonly base: ReviewBase,
    private readonly review: ReviewService,
    private readonly appeals: AppealReviewService,
    private readonly actions: ContentActions,
    private readonly notify: NotifyService,
    @InjectDb() private readonly db: Db,
  ) {}

  // ------------------------------------------------------------ yardımcılar
  private kindOf(c: { subject_type: string }): Kind {
    return c.subject_type === 'appeal'
      ? 'appeal'
      : c.subject_type === 'submission'
        ? 'submission'
        : 'content';
  }

  /** Dosyanın yazarı (çıkar çatışması ve kendi eserinde oy kullanma yasağı için). */
  private async authorOf(c: CaseRow): Promise<string | null> {
    switch (c.subject_type) {
      case 'submission': {
        const r = await this.db
          .selectFrom('submissions as s')
          .innerJoin('work_parts as p', 'p.id', 's.part_id')
          .innerJoin('works as w', 'w.id', 'p.work_id')
          .select('w.author_account_id')
          .where('s.id', '=', c.subject_id)
          .executeTakeFirst();
        return r?.author_account_id ?? null;
      }
      case 'appeal': {
        const r = await this.db
          .selectFrom('appeals')
          .select('appellant_account_id')
          .where('id', '=', c.subject_id)
          .executeTakeFirst();
        return r?.appellant_account_id ?? null;
      }
      case 'part': {
        const r = await this.db
          .selectFrom('work_parts as p')
          .innerJoin('works as w', 'w.id', 'p.work_id')
          .select('w.author_account_id')
          .where('p.id', '=', c.subject_id)
          .executeTakeFirst();
        return r?.author_account_id ?? null;
      }
      case 'comment': {
        const r = await this.db
          .selectFrom('comments')
          .select('author_account_id')
          .where('id', '=', c.subject_id)
          .executeTakeFirst();
        return r?.author_account_id ?? null;
      }
      case 'work': {
        const r = await this.db
          .selectFrom('works')
          .select('author_account_id')
          .where('id', '=', c.subject_id)
          .executeTakeFirst();
        return r?.author_account_id ?? null;
      }
      default:
        return null;
    }
  }

  /** Üye bu dosyada oy kullanamaz: yazarın kendisi ya da çıkar çatışması beyan ettiği biri. */
  private async excluded(c: CaseRow, memberId: string): Promise<boolean> {
    // İtirazda ilk kararı (ya da yaptırımı) veren kişi kurul üyesi olsa da itirazı oylayamaz (C5).
    if (c.subject_type === 'appeal') {
      const a = await this.db
        .selectFrom('appeals')
        .select('original_decider_id')
        .where('id', '=', c.subject_id)
        .executeTakeFirst();
      if (a?.original_decider_id === memberId) return true;
    }
    const author = await this.authorOf(c);
    if (!author) return false;
    if (author === memberId) return true;
    const x = await this.db
      .selectFrom('conflict_declarations')
      .select('id')
      .where('declarer_account_id', '=', memberId)
      .where('subject_account_id', '=', author)
      .where('reason', '!=', 'none')
      .executeTakeFirst();
    return !!x;
  }

  private async members() {
    const now = new Date();
    return this.db
      .selectFrom('staff_roles')
      .select(['account_id', 'specialties'])
      .where('role', '=', 'board_member')
      .where('revoked_at', 'is', null)
      .where((eb) => eb.or([eb('valid_until', 'is', null), eb('valid_until', '>', now)]))
      .execute();
  }

  private async load(caseId: string): Promise<CaseRow> {
    const c = await this.db
      .selectFrom('board_cases')
      .select([
        'id',
        'submission_id',
        'subject_type',
        'subject_id',
        'reason',
        'is_urgent',
        'status',
        'opened_by',
        'opened_at',
        'decided_at',
        'outcome',
        'outcome_note',
      ])
      .where('id', '=', caseId)
      .executeTakeFirst();
    if (!c) throw new NotFoundException();
    return c as CaseRow;
  }

  /** Oy durumu: çekilenler dışarıda, çoğunluk ve belirleyici üye kuralı. */
  private async tally(c: CaseRow) {
    const [votes, members] = await Promise.all([
      this.db
        .selectFrom('board_votes')
        .select([
          'member_account_id',
          'vote',
          'note',
          'guide_example',
          'guide_text',
          'sanction_proposal',
        ])
        .where('case_id', '=', c.id)
        .orderBy('voted_at')
        .execute(),
      this.members(),
    ]);
    const recused = new Set(
      votes.filter((v) => v.vote === 'recused').map((v) => v.member_account_id),
    );
    const out: string[] = [];
    for (const m of members)
      if (recused.has(m.account_id) || (await this.excluded(c, m.account_id)))
        out.push(m.account_id);
    const eligible = members.filter((m) => !out.includes(m.account_id));
    const cast = votes.filter(
      (v) => v.vote !== 'recused' && eligible.some((m) => m.account_id === v.member_account_id),
    );
    const kind = this.kindOf(c);
    const counts = new Map<string, number>();
    for (const v of cast) counts.set(v.vote, (counts.get(v.vote) ?? 0) + 1);
    const needed = Math.max(1, Math.floor(eligible.length / 2) + 1);
    let leading: BoardChoice | null = null;
    let tiebreak: 'theology' | 'pedagogy' | 'default' | null = null;
    for (const [k, n] of counts) if (n >= needed) leading = k as BoardChoice;
    if (!leading && eligible.length > 0 && cast.length === eligible.length) {
      // Çoğunluk yok ve herkes oy verdi: belirleyici üye kuralı
      let spec: 'theology' | 'pedagogy' | null = null;
      if (c.reason === 'religious_dispute') spec = 'theology';
      else if (c.submission_id || c.subject_type === 'submission') {
        const s = await this.db
          .selectFrom('submissions')
          .select('required_specialty')
          .where('id', '=', c.submission_id ?? c.subject_id)
          .executeTakeFirst();
        if (s?.required_specialty === 'pedagogy') spec = 'pedagogy';
      }
      const decider = spec
        ? cast.find((v) =>
            eligible.find((m) => m.account_id === v.member_account_id)?.specialties.includes(spec),
          )
        : undefined;
      if (decider && spec) {
        leading = decider.vote as BoardChoice;
        tiebreak = spec;
      } else {
        leading = kind === 'submission' ? 'request_changes' : kind === 'appeal' ? 'upheld' : 'keep';
        tiebreak = 'default';
      }
    }
    return { votes, recused, eligible, cast, needed, leading, tiebreak, counts, kind };
  }

  private subjectTitle = async (c: CaseRow): Promise<string> => {
    switch (c.subject_type) {
      case 'submission': {
        const r = await this.db
          .selectFrom('submissions as s')
          .innerJoin('work_parts as p', 'p.id', 's.part_id')
          .innerJoin('works as w', 'w.id', 'p.work_id')
          .select(['w.title', 'p.part_no'])
          .where('s.id', '=', c.subject_id)
          .executeTakeFirst();
        return r ? `${r.title} · ${r.part_no}` : '';
      }
      case 'appeal': {
        const a = await this.db
          .selectFrom('appeals')
          .select(['subject_type', 'subject_id'])
          .where('id', '=', c.subject_id)
          .executeTakeFirst();
        if (!a) return '';
        if (a.subject_type === 'sanction') return 'İtiraz: yaptırım';
        const r = await this.db
          .selectFrom('review_decisions as d')
          .innerJoin('submissions as s', 's.id', 'd.submission_id')
          .innerJoin('work_parts as p', 'p.id', 's.part_id')
          .innerJoin('works as w', 'w.id', 'p.work_id')
          .select(['w.title', 'p.part_no'])
          .where('d.id', '=', a.subject_id)
          .executeTakeFirst();
        return r ? `İtiraz: ${r.title} · ${r.part_no}` : 'İtiraz';
      }
      case 'part': {
        const r = await this.db
          .selectFrom('work_parts as p')
          .innerJoin('works as w', 'w.id', 'p.work_id')
          .select(['w.title', 'p.part_no'])
          .where('p.id', '=', c.subject_id)
          .executeTakeFirst();
        return r ? `${r.title} · ${r.part_no}` : '';
      }
      case 'comment': {
        const r = await this.db
          .selectFrom('comments as c')
          .innerJoin('work_parts as p', 'p.id', 'c.part_id')
          .innerJoin('works as w', 'w.id', 'p.work_id')
          .select(['w.title', 'p.part_no'])
          .where('c.id', '=', c.subject_id)
          .executeTakeFirst();
        return r ? `Yorum: ${r.title} · ${r.part_no}` : 'Yorum';
      }
      default: {
        const r = await this.db
          .selectFrom('works')
          .select('title')
          .where('id', '=', c.subject_id)
          .executeTakeFirst();
        return r?.title ?? '';
      }
    }
  };

  /** Görev: oy kullanan board_member; koordinatör ve Üstad yalnızca izler. */
  private async role(me: string) {
    const { has } = await this.base.need(me, 'board_member', 'coordinator', 'ustad');
    return { canVote: has('board_member') };
  }

  // ------------------------------------------------------------ Y-04
  async list(me: string, q: BoardListQuery): Promise<BoardList> {
    const { canVote } = await this.role(me);
    let qb = this.db
      .selectFrom('board_cases')
      .select(['id'])
      .orderBy('is_urgent', 'desc')
      .orderBy('opened_at');
    if (q.reason) qb = qb.where('reason', '=', q.reason);
    const ids = await qb.execute();
    const open: BoardList['open'] = [];
    const archive: BoardList['archive'] = [];
    for (const { id } of ids) {
      const c = await this.load(id);
      const t = await this.tally(c);
      // Çekilen üyeye (ve çıkar çatışmasındaki üyeye) dosya görünmez; izleyen görevliye de kendi dosyası görünmez
      if (canVote && (t.recused.has(me) || (await this.excluded(c, me)))) continue;
      if (!canVote && (await this.authorOf(c)) === me) continue;
      const item = {
        caseId: c.id,
        kind: t.kind,
        reason: c.reason as BoardList['open'][number]['reason'],
        urgent: c.is_urgent,
        subject: await this.subjectTitle(c),
        openedAt: iso(c.opened_at),
        dueAt: c.is_urgent
          ? iso(new Date(new Date(c.opened_at).getTime() + URGENT_HOURS * 3_600_000))
          : null,
        status: c.status as 'open' | 'decided',
        outcome: (c.outcome ?? null) as BoardChoice | null,
        decidedAt: c.decided_at ? iso(c.decided_at) : null,
        votesCast: t.cast.length,
        votesNeeded: t.needed,
        mineVoted: t.votes.some((v) => v.member_account_id === me),
      };
      if (c.status === 'open') {
        if (!q.status || q.status === 'open') open.push(item);
      } else if (!q.status || q.status === 'decided') archive.push(item);
    }
    archive.sort((a, b) => (b.decidedAt ?? '').localeCompare(a.decidedAt ?? ''));
    return { canVote, open, archive: archive.slice(0, 50) };
  }

  // ------------------------------------------------------------ Y-05
  async get(me: string, caseId: string): Promise<BoardCase> {
    const { canVote } = await this.role(me);
    const c = await this.load(caseId);
    const t = await this.tally(c);
    if (canVote && (t.recused.has(me) || (await this.excluded(c, me))))
      throw new NotFoundException();
    if (!canVote && (await this.authorOf(c)) === me) throw new NotFoundException();
    const mineVote = t.votes.find((v) => v.member_account_id === me) ?? null;
    const revealed = !canVote || mineVote !== null || c.status === 'decided';

    const names = new Map(
      (
        await this.db
          .selectFrom('profiles')
          .select(['account_id', 'pen_name'])
          .where(
            'account_id',
            'in',
            t.votes.length ? t.votes.map((v) => v.member_account_id) : [me],
          )
          .execute()
      ).map((p) => [p.account_id, p.pen_name]),
    );
    const op = (v: (typeof t.votes)[number]) => ({
      member: v.member_account_id === me ? 'Ben' : (names.get(v.member_account_id) ?? 'Üye'),
      vote: v.vote === 'recused' ? null : (v.vote as BoardChoice),
      recused: v.vote === 'recused',
      opinion: v.note,
      guideExample: v.guide_example,
      guideText: v.guide_text,
      sanctionProposal: v.sanction_proposal,
      mine: v.member_account_id === me,
    });

    const ctx = await this.context(c);
    const guide = await this.db
      .selectFrom('publishing_guide_entries')
      .select(['code', 'title', 'version'])
      .where('language_code', '=', 'tr')
      .where('effective_from', '<=', new Date())
      .orderBy('code')
      .orderBy('version', 'desc')
      .execute();
    const seen = new Set<string>();
    const similar = await this.db
      .selectFrom('board_cases')
      .select(['id', 'subject_type', 'subject_id', 'outcome', 'decided_at'])
      .where('status', '=', 'decided')
      .where('reason', '=', c.reason)
      .where('id', '!=', c.id)
      .where('outcome', 'is not', null)
      .orderBy('decided_at', 'desc')
      .limit(5)
      .execute();

    return {
      caseId: c.id,
      kind: t.kind,
      reason: c.reason as BoardCase['reason'],
      urgent: c.is_urgent,
      dueAt: c.is_urgent
        ? iso(new Date(new Date(c.opened_at).getTime() + URGENT_HOURS * 3_600_000))
        : null,
      status: c.status as 'open' | 'decided',
      outcome: (c.outcome ?? null) as BoardChoice | null,
      decidedAt: c.decided_at ? iso(c.decided_at) : null,
      subject: await this.subjectTitle(c),
      penName: ctx.penName,
      level: ctx.level,
      text: ctx.text,
      report: ctx.report,
      editor: ctx.editor,
      appeal: ctx.appeal,
      reports: ctx.reports,
      options: OPTIONS[t.kind],
      canVote: canVote && c.status === 'open' && mineVote === null,
      opinions: revealed ? t.votes.map(op) : null,
      mine: mineVote ? op(mineVote) : null,
      tally: [...t.counts].map(([choice, count]) => ({ choice: choice as BoardChoice, count })),
      eligible: t.eligible.length,
      needed: t.needed,
      canFinalize: canVote && c.status === 'open' && mineVote !== null && t.leading !== null,
      tiebreak: t.tiebreak,
      leading: t.leading,
      guide: guide
        .filter((g) => {
          if (seen.has(g.code)) return false;
          seen.add(g.code);
          return true;
        })
        .map((g) => ({ code: g.code, title: g.title })),
      similar: await Promise.all(
        similar.map(async (s) => ({
          caseId: s.id,
          subject: await this.subjectTitle({
            subject_type: s.subject_type,
            subject_id: s.subject_id,
          } as CaseRow),
          outcome: (s.outcome ?? null) as BoardChoice | null,
          decidedAt: s.decided_at ? iso(s.decided_at) : null,
        })),
      ),
    };
  }

  /** Dosyanın içeriği: metin, rapor, editörün kararı, itiraz gerekçesi, şikâyetler. */
  private async context(c: CaseRow) {
    const empty = {
      penName: null as string | null,
      level: null as BoardCase['level'],
      text: null as string | null,
      report: null as BoardCase['report'],
      editor: null as BoardCase['editor'],
      appeal: null as BoardCase['appeal'],
      reports: [] as BoardCase['reports'],
    };
    const decisionCtx = async (submissionId: string) => {
      const s = await this.db
        .selectFrom('submissions as s')
        .innerJoin('part_revisions as r', 'r.id', 's.revision_id')
        .innerJoin('work_parts as p', 'p.id', 's.part_id')
        .innerJoin('works as w', 'w.id', 'p.work_id')
        .innerJoin('profiles as pr', 'pr.account_id', 'w.author_account_id')
        .select(['s.revision_id', 'r.body_text', 'w.level_code', 'pr.pen_name'])
        .where('s.id', '=', submissionId)
        .executeTakeFirst();
      if (!s) return null;
      const d = await this.db
        .selectFrom('review_decisions')
        .select([
          'outcome',
          'reason_code',
          'note_to_author',
          'internal_note',
          'created_at',
          'decider_kind',
        ])
        .where('submission_id', '=', submissionId)
        .orderBy('created_at', 'desc')
        .limit(1)
        .executeTakeFirst();
      return {
        penName: s.pen_name,
        level: s.level_code as BoardCase['level'],
        text: s.body_text,
        report: await this.review.reportOf(submissionId, s.revision_id),
        editor: d
          ? {
              outcome: d.outcome,
              reasonCode: d.reason_code,
              noteToAuthor: d.note_to_author,
              boardNote: d.internal_note,
              decidedAt: iso(d.created_at),
            }
          : null,
      };
    };
    if (c.subject_type === 'submission') return { ...empty, ...(await decisionCtx(c.subject_id)) };
    if (c.subject_type === 'appeal') {
      const a = await this.db
        .selectFrom('appeals')
        .selectAll()
        .where('id', '=', c.subject_id)
        .executeTakeFirst();
      if (!a) return empty;
      const base = { ...empty, appeal: { grounds: a.grounds, extra: a.extra } };
      if (a.subject_type !== 'review_decision') return base;
      const d = await this.db
        .selectFrom('review_decisions')
        .select('submission_id')
        .where('id', '=', a.subject_id)
        .executeTakeFirst();
      return { ...base, ...(d ? await decisionCtx(d.submission_id) : {}) };
    }
    // Yayındaki içerik: şikâyetler ve içeriğin metni
    const reports = await this.db
      .selectFrom('reports')
      .select(['reason', 'detail'])
      .where('subject_type', '=', c.subject_type as 'part' | 'comment' | 'work')
      .where('subject_id', '=', c.subject_id)
      .orderBy('created_at')
      .execute();
    const out = { ...empty, reports: reports.map((r) => ({ reason: r.reason, detail: r.detail })) };
    if (c.subject_type === 'part') {
      const p = await this.db
        .selectFrom('work_parts as p')
        .innerJoin('works as w', 'w.id', 'p.work_id')
        .innerJoin('profiles as pr', 'pr.account_id', 'w.author_account_id')
        .innerJoin('part_revisions as r', 'r.id', 'p.published_revision_id')
        .select(['r.body_text', 'w.level_code', 'pr.pen_name'])
        .where('p.id', '=', c.subject_id)
        .executeTakeFirst();
      if (p)
        return {
          ...out,
          text: p.body_text,
          level: p.level_code as BoardCase['level'],
          penName: p.pen_name,
        };
    }
    if (c.subject_type === 'comment') {
      const m = await this.db
        .selectFrom('comments')
        .select(['liked_aspect', 'improvable_aspect', 'reply_body'])
        .where('id', '=', c.subject_id)
        .executeTakeFirst();
      if (m)
        return {
          ...out,
          text: [m.liked_aspect, m.improvable_aspect, m.reply_body].filter(Boolean).join('\n\n'),
        };
    }
    return out;
  }

  // ------------------------------------------------------------ oy, çekilme, kesinleştirme
  private async member(me: string, caseId: string) {
    await this.base.need(me, 'board_member');
    const c = await this.load(caseId);
    if (c.status !== 'open')
      throw apiError(
        409,
        'case_closed',
        'Bu dosya karara bağlanmış. Arşivden sonucu görebilirsiniz.',
      );
    if (await this.excluded(c, me)) throw new NotFoundException();
    return c;
  }

  async vote(me: string, caseId: string, b: BoardVoteBody): Promise<Ok> {
    const c = await this.member(me, caseId);
    if (!OPTIONS[this.kindOf(c)].includes(b.vote))
      throw apiError(
        422,
        'bad_vote',
        'Bu dosya için seçilen oy geçerli değil. Listedeki seçeneklerden birini seçin.',
        {
          vote: 'Geçersiz seçenek.',
        },
      );
    try {
      await this.db
        .insertInto('board_votes')
        .values({
          case_id: caseId,
          member_account_id: me,
          vote: b.vote,
          note: b.opinion,
          guide_example: b.guideExample,
          guide_text: b.guideExample ? b.guideText : null,
          sanction_proposal: b.sanctionProposal,
        })
        .execute();
    } catch (e) {
      if ((e as { code?: string }).code === '23505')
        throw apiError(
          409,
          'already_voted',
          'Bu dosyada oyunuzu zaten kaydettiniz. Oy değiştirilemez.',
        );
      throw e;
    }
    return { ok: true };
  }

  async recuse(me: string, caseId: string, b: BoardRecuseBody): Promise<Ok> {
    const c = await this.member(me, caseId);
    try {
      await this.db
        .insertInto('board_votes')
        .values({ case_id: c.id, member_account_id: me, vote: 'recused', note: b.reason })
        .execute();
    } catch (e) {
      if ((e as { code?: string }).code === '23505')
        throw apiError(
          409,
          'already_voted',
          'Oy verdiğiniz dosyadan çekilemezsiniz. Çekilme oydan önce yapılır.',
        );
      throw e;
    }
    await this.db
      .insertInto('audit_log')
      .values({
        actor_account_id: me,
        actor_role: 'board_member',
        action: 'board.recuse',
        subject_type: 'board_case',
        subject_id: c.id,
        reason: b.reason,
      })
      .execute();
    return { ok: true };
  }

  async finalize(me: string, caseId: string, b: BoardFinalizeBody): Promise<BoardFinalizeResponse> {
    await this.member(me, caseId);
    const done = await this.db.transaction().execute(async (trx) => {
      const locked = await trx
        .selectFrom('board_cases')
        .select('status')
        .where('id', '=', caseId)
        .forUpdate()
        .executeTakeFirstOrThrow();
      if (locked.status !== 'open')
        throw apiError(
          409,
          'case_closed',
          'Bu dosya başka bir üye tarafından kesinleştirildi. Arşivden sonucu görebilirsiniz.',
        );
      const c = await this.load(caseId);
      const t = await this.tally(c);
      if (!t.votes.some((v) => v.member_account_id === me && v.vote !== 'recused'))
        throw apiError(
          409,
          'vote_first',
          'Kesinleştirmeden önce kendi oyunuzu kaydedin. Oy verdikten sonra buraya dönün.',
        );
      if (!t.leading)
        throw apiError(
          409,
          'no_majority',
          'Henüz çoğunluk oluşmadı. Diğer üyelerin oy vermesini bekleyin.',
        );
      const outcome = t.leading;
      const note = (b.noteToAuthor ?? '').trim();
      const needsNote =
        outcome === 'request_changes' ||
        outcome === 'reject' ||
        outcome === 'overturned' ||
        outcome === 'remove';
      if (needsNote && note.length < 3)
        throw apiError(
          422,
          'note_required',
          'Bu sonuç için ilgiliye gidecek gerekçeyi yazın. Gerekçe olmadan karar kesinleşmez.',
          {
            noteToAuthor: 'Gerekçe zorunlu.',
          },
        );
      const now = new Date();
      const after = await this.apply(trx, c, outcome, note, b.reasonCode, me, now);
      const guide = t.votes.find((v) => v.guide_example && v.guide_text);
      await trx
        .updateTable('board_cases')
        .set({
          status: 'decided',
          decided_at: now,
          decided_by: me,
          outcome,
          outcome_note: note || null,
          guide_update_needed: t.votes.some((v) => v.guide_example),
          guide_text: guide?.guide_text ?? null,
        })
        .where('id', '=', caseId)
        .execute();
      await trx
        .insertInto('audit_log')
        .values({
          actor_account_id: me,
          actor_role: 'board_member',
          action: 'board.decide',
          subject_type: 'board_case',
          subject_id: caseId,
          new_data: JSON.stringify({ outcome, tiebreak: t.tiebreak }),
          reason: note || null,
        })
        .execute();
      return { outcome, after };
    });
    await done.after();
    return { outcome: done.outcome };
  }

  /** Sonucu uygular; bildirimler işlem bittikten sonra çalışan geri çağrıdadır. */
  private async apply(
    trx: Db,
    c: CaseRow,
    outcome: BoardChoice,
    note: string,
    reasonCode: string | null,
    me: string,
    now: Date,
  ): Promise<() => Promise<void>> {
    const none = async () => {};
    if (c.subject_type === 'submission') {
      const pre = await trx
        .selectFrom('submissions as s')
        .innerJoin('work_parts as p', 'p.id', 's.part_id')
        .innerJoin('works as w', 'w.id', 'p.work_id')
        .select([
          's.id',
          's.kind',
          's.status',
          's.revision_id',
          's.part_id',
          'p.part_no',
          'p.is_final',
          'w.id as work_id',
          'w.title',
          'w.season_id',
          'w.author_account_id',
        ])
        .where('s.id', '=', c.subject_id)
        .forUpdate()
        .executeTakeFirstOrThrow();
      if (pre.status !== 'at_board')
        throw apiError(
          409,
          'not_at_board',
          'Yazar gönderimi geri aldığı için dosya kapandı. Arşivden bakın.',
        );
      const out = outcome as 'publish' | 'request_changes' | 'reject';
      if (out === 'publish' && pre.part_no > 1) {
        const prev = await trx
          .selectFrom('work_parts')
          .select('status')
          .where('work_id', '=', pre.work_id)
          .where('part_no', '=', pre.part_no - 1)
          .executeTakeFirst();
        if (prev?.status !== 'published')
          throw apiError(
            409,
            'previous_not_published',
            'Önceki bölüm henüz yayımlanmadı. Bölümler sırayla yayımlanır; önce önceki bölümü karara bağlayın.',
          );
      }
      await trx
        .insertInto('review_decisions')
        .values({
          submission_id: pre.id,
          decided_by: me,
          decider_kind: 'board',
          outcome: out,
          reason_code: reasonCode,
          note_to_author: out === 'publish' ? null : note,
        })
        .execute();
      await trx
        .updateTable('submissions')
        .set({ status: 'decided', decided_at: now })
        .where('id', '=', pre.id)
        .execute();
      const applied = await this.review.applyToPart(
        trx,
        pre,
        { id: pre.part_id, is_final: pre.is_final },
        out,
        null,
        now,
      );
      return async () => {
        await this.notify.notifyDecision(
          pre.author_account_id,
          out === 'request_changes' ? 'changes_requested' : 'decision',
          { workId: pre.work_id, partNo: pre.part_no, workTitle: pre.title, outcome: out },
          `decision:${pre.id}:board`,
        );
        if (applied.publishedPartId) await this.notify.notifyNewPart(applied.publishedPartId);
        if (applied.completedWork)
          await this.notify.closeFollows(
            applied.completedWork.id,
            applied.completedWork.title,
            'completed',
          );
      };
    }
    if (c.subject_type === 'appeal') {
      const a = await trx
        .selectFrom('appeals')
        .selectAll()
        .where('id', '=', c.subject_id)
        .forUpdate()
        .executeTakeFirstOrThrow();
      if (!['submitted', 'under_review'].includes(a.status))
        throw apiError(
          409,
          'case_closed',
          'Bu itiraz artık açık değil (geri çekilmiş ya da sonuçlanmış). Arşivden bakın.',
        );
      const result = outcome === 'overturned' ? 'overturned' : 'upheld';
      await this.appeals.applyResult(trx, a, result, note || 'Kurul kararı yerinde buldu.', null);
      return () => this.appeals.afterResult(a.id, result);
    }
    // Yayındaki içerik
    let removal: Awaited<ReturnType<ContentActions['unpublishPart']>> | null = null;
    if (outcome === 'remove') {
      if (c.subject_type === 'part')
        removal = await this.actions.unpublishPart(trx, c.subject_id, note, me);
      else if (c.subject_type === 'comment')
        await this.actions.removeComment(trx, c.subject_id, note, me);
      else if (c.subject_type === 'work')
        await this.actions.removeWork(trx, c.subject_id, note, me);
    }
    await trx
      .updateTable('reports')
      .set({
        status: outcome === 'remove' ? 'actioned' : 'dismissed',
        outcome: outcome === 'remove' ? 'removed' : 'dismissed',
        handled_by: me,
        handled_at: now,
        resolution_note: note || 'Kurul içeriği yerinde buldu.',
      })
      .where('subject_type', '=', c.subject_type as 'part' | 'comment' | 'work')
      .where('subject_id', '=', c.subject_id)
      .where('status', 'in', ['open', 'reviewing'])
      .execute();
    if (!removal) return none;
    const r = removal;
    return () => this.actions.notifyRemoval(r, 'decision', `removal:${c.id}`);
  }
}
