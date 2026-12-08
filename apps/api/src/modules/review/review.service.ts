import { ForbiddenException, Injectable, NotFoundException } from '@nestjs/common';
import {
  type DecisionBody,
  type DecisionContext,
  type DecisionResponse,
  diffWords,
  type Finding,
  type HandoffBody,
  type Ok,
  type PassagesBody,
  type QueueItem,
  type QueuePage,
  type QueueQuery,
  type ReviewReport,
  type ReviewSubmission,
  type SafeguardingNoticeBody,
  type TakeResponse,
} from '@qlm/contracts';
import type { DB } from '@qlm/db';
import { type Kysely, sql } from 'kysely';
import { apiError } from '../../core/api-error';
import { InjectDb } from '../../core/db.module';
import { NotifyService } from '../notify/notify.service';
import { moveLevel } from './level-move';
import { ReviewBase } from './review-base';

const iso = (d: Date | string) => new Date(d).toISOString();
const LEVELS = ['primary', 'middle', 'high', 'adult'] as const;

/** C2 atama ve inceleme, C3 karar. Yazarın kimliği yerine yalnızca rumuz döner. */
@Injectable()
export class ReviewService {
  constructor(
    private readonly base: ReviewBase,
    @InjectDb() private readonly db: Kysely<DB>,
    private readonly notify: NotifyService,
  ) {}

  // ------------------------------------------------------------ yardımcılar
  /** Editörün aktif gönderimde görmemesi gereken yazarlar: kendisi ve çıkar çatışması beyan ettikleri. */
  private async conflicted(editorId: string): Promise<string[]> {
    const r = await this.db
      .selectFrom('conflict_declarations')
      .select('subject_account_id')
      .where('declarer_account_id', '=', editorId)
      .where('reason', '!=', 'none')
      .where('subject_account_id', 'is not', null)
      .execute();
    return [editorId, ...r.map((x) => x.subject_account_id as string)];
  }

  private async handedOff(editorId: string): Promise<string[]> {
    const r = await this.db
      .selectFrom('audit_log')
      .select('subject_id')
      .where('action', '=', 'review.handoff')
      .where('actor_account_id', '=', editorId)
      .execute();
    return r.map((x) => x.subject_id as string);
  }

  /** Editör rehberin yürürlükteki sürümünü onayladı mı. Rehber boşsa kilit yoktur. */
  async guideLocked(editorId: string, language = 'tr'): Promise<boolean> {
    const v = await this.db
      .selectFrom('publishing_guide_entries')
      .select((eb) => eb.fn.max('version').as('v'))
      .where('language_code', '=', language)
      .where('effective_from', '<=', new Date())
      .executeTakeFirst();
    const cur = Number(v?.v ?? 0);
    if (cur === 0) return false;
    const ack = await this.db
      .selectFrom('guide_acknowledgements')
      .select('version')
      .where('account_id', '=', editorId)
      .where('language_code', '=', language)
      .where('version', '>=', cur)
      .executeTakeFirst();
    return !ack;
  }

  // ------------------------------------------------------------ Y-01
  /** Küçük Kalemler (B9) yalnızca pedagoji uzmanlığı olan editöre görünür ve alınabilir. */
  private async pedagogue(editorId: string): Promise<boolean> {
    return (await this.base.roles(editorId)).some(
      (r) => r.role === 'editor' && r.specialties.includes('pedagogy'),
    );
  }

  async queue(editorId: string, q: QueueQuery): Promise<QueuePage> {
    await this.base.need(editorId, 'editor');
    const pedagogue = await this.pedagogue(editorId);
    await this.base.releaseStale();
    const { rules } = await this.base.season();
    const locked = await this.guideLocked(editorId);
    if (locked) return { guideLocked: true, stats: { size: 0, nearDue: 0, mine: 0 }, items: [] };
    const [hide, off] = await Promise.all([this.conflicted(editorId), this.handedOff(editorId)]);
    let qb = this.db
      .selectFrom('editor_queue as e')
      .innerJoin('works as w', 'w.id', 'e.work_id')
      .innerJoin('profiles as pr', 'pr.account_id', 'w.author_account_id')
      .innerJoin('submissions as s', 's.id', 'e.submission_id')
      .select([
        'e.submission_id',
        'e.kind',
        'e.status',
        'e.language_code',
        'e.required_specialty',
        'e.submitted_at',
        'e.target_at',
        'e.due_at',
        'e.assigned_editor_id',
        'e.genre_code',
        'e.level_code',
        'e.part_no',
        'e.word_count',
        'e.flag',
        'w.title',
        'pr.pen_name',
        's.last_activity_at',
      ])
      .where((eb) =>
        eb.or([eb('e.assigned_editor_id', 'is', null), eb('e.assigned_editor_id', '=', editorId)]),
      )
      .where('e.author_account_id', 'not in', hide)
      .orderBy('e.due_at');
    if (!pedagogue) qb = qb.where('w.section', '!=', 'little_pens');
    if (off.length) qb = qb.where('e.submission_id', 'not in', off);
    if (q.language) qb = qb.where('e.language_code', '=', q.language);
    if (q.level) qb = qb.where('e.level_code', '=', q.level);
    if (q.genre) qb = qb.where('e.genre_code', '=', q.genre);
    if (q.specialty) qb = qb.where('e.required_specialty', '=', q.specialty);
    if (q.kind) qb = qb.where('e.kind', '=', q.kind);
    const rows = await qb.limit(300).execute();
    const now = Date.now();
    const items: QueueItem[] = rows
      .filter((r) => !q.flag || (r.flag ?? 'unscanned') === q.flag)
      .map((r) => {
        const mine = r.assigned_editor_id === editorId;
        const left =
          mine && r.last_activity_at
            ? Math.max(
                0,
                Math.ceil(
                  (new Date(r.last_activity_at).getTime() + rules.lockMinutes * 60_000 - now) /
                    60_000,
                ),
              )
            : null;
        return {
          submissionId: r.submission_id as string,
          workTitle: r.title,
          partNo: r.part_no as number,
          genre: r.genre_code as QueueItem['genre'],
          level: r.level_code as QueueItem['level'],
          language: r.language_code as string,
          words: r.word_count as number,
          flag: (r.flag ?? 'unscanned') as QueueItem['flag'],
          specialty: (r.required_specialty ?? null) as QueueItem['specialty'],
          kind: r.kind as QueueItem['kind'],
          penName: r.pen_name,
          submittedAt: iso(r.submitted_at as Date),
          targetAt: iso(r.target_at as Date),
          dueAt: iso(r.due_at as Date),
          pastTarget: new Date(r.target_at as Date).getTime() < now,
          nearDue: new Date(r.due_at as Date).getTime() - now < rules.nearDueHours * 3_600_000,
          mine,
          lockMinutesLeft: left,
        };
      });
    return {
      guideLocked: false,
      stats: {
        size: items.filter((i) => !i.mine).length,
        nearDue: items.filter((i) => i.nearDue).length,
        mine: items.filter((i) => i.mine).length,
      },
      items,
    };
  }

  /** "Sıradakini ver": sınırı en yakın, bu editöre görünür gönderimi kilitler. */
  async next(editorId: string): Promise<TakeResponse> {
    const page = await this.queue(editorId, {});
    const mine = page.items.find((i) => i.mine);
    if (mine) return { submissionId: mine.submissionId };
    for (const it of page.items) {
      try {
        await this.take(editorId, it.submissionId);
        return { submissionId: it.submissionId };
      } catch (e) {
        if ((e as { getStatus?: () => number }).getStatus?.() !== 409) throw e;
      }
    }
    return { submissionId: null };
  }

  /** İncelemeye al: atomik; başkası aldıysa ya da yazar geri aldıysa 409. */
  async take(editorId: string, id: string): Promise<Ok> {
    await this.base.need(editorId, 'editor');
    if (await this.guideLocked(editorId))
      throw apiError(
        409,
        'guide_unread',
        'Yayın Rehberi’nin yeni sürümünü henüz onaylamadınız. Önce rehberi okuyup onaylayın.',
      );
    await this.db.transaction().execute(async (trx) => {
      const s = await trx
        .selectFrom('submissions as s')
        .innerJoin('work_parts as p', 'p.id', 's.part_id')
        .innerJoin('works as w', 'w.id', 'p.work_id')
        .select(['s.id', 's.status', 's.assigned_editor_id', 'w.author_account_id', 'w.section'])
        .where('s.id', '=', id)
        .forUpdate('s')
        .executeTakeFirst();
      if (!s) throw new NotFoundException();
      if (s.section === 'little_pens' && !(await this.pedagogue(editorId)))
        throw apiError(
          403,
          'pedagogy_required',
          'Küçük Kalemler eserlerini pedagoji uzmanlığı olan editör inceler. Kuyruktan başka bir gönderim seçin.',
        );
      if (s.status === 'in_review' && s.assigned_editor_id === editorId) return;
      if ((await this.conflicted(editorId)).includes(s.author_account_id))
        throw new ForbiddenException();
      // Devreden editör ve itirazı kabul edilen ilk karar verici aynı gönderimi doğrudan bağlantıyla da alamaz
      // (kuyruk bu kayıtları yalnızca gizliyordu).
      if ((await this.handedOff(editorId)).includes(id))
        throw apiError(
          403,
          'handed_off',
          'Bu gönderimi devrettiniz ya da ilk kararını siz verdiniz; başka bir editör inceleyecek. Kuyruktan başka bir gönderim seçin.',
        );
      if (s.status !== 'queued_review')
        throw apiError(
          409,
          'not_available',
          'Bu gönderim artık alınamaz; geri alınmış ya da başka bir editörde olabilir. Kuyruktan başka bir gönderim seçin.',
        );
      const now = new Date();
      await trx
        .updateTable('submissions')
        .set({
          status: 'in_review',
          assigned_editor_id: editorId,
          assigned_at: now,
          last_activity_at: now,
          read_started_at: now,
          read_end_at: null,
        })
        .where('id', '=', id)
        .execute();
    });
    return { ok: true };
  }

  // ------------------------------------------------------------ Y-02
  private async load(editorId: string, id: string) {
    const s = await this.db
      .selectFrom('submissions as s')
      .innerJoin('part_revisions as r', 'r.id', 's.revision_id')
      .innerJoin('work_parts as p', 'p.id', 's.part_id')
      .innerJoin('works as w', 'w.id', 'p.work_id')
      .innerJoin('profiles as pr', 'pr.account_id', 'w.author_account_id')
      // Küçük Kalemler: sergide görünecek olan çocuğun rumuzudur; editör gerçek ad olup olmadığına bakar.
      .leftJoin('little_pen_entries as lp', 'lp.work_id', 'w.id')
      .select([
        'lp.child_pen_name',
        's.id',
        's.status',
        's.kind',
        's.part_id',
        's.revision_id',
        's.submitted_at',
        's.target_at',
        's.due_at',
        's.required_specialty',
        's.assigned_editor_id',
        's.last_activity_at',
        's.read_end_at',
        's.read_started_at',
        's.language_code',
        'r.body_text',
        'r.word_count',
        'r.revision_no',
        'p.part_no',
        'p.title as part_title',
        'p.published_revision_id',
        'w.id as work_id',
        'w.title as work_title',
        'w.synopsis',
        'w.pending_synopsis',
        'w.pending_synopsis_at',
        'w.first_published_at',
        'w.genre_code',
        'w.level_code',
        'w.season_id',
        'w.author_account_id',
        'pr.pen_name',
      ])
      .where('s.id', '=', id)
      .executeTakeFirst();
    if (!s) throw new NotFoundException();
    if ((await this.conflicted(editorId)).includes(s.author_account_id))
      throw new ForbiddenException();
    return s;
  }

  /** Kilit editörde değilse işlem yapılamaz; iş yapıldıkça kilit tazelenir. */
  private async mine(editorId: string, id: string, touch = true) {
    await this.base.need(editorId, 'editor');
    const s = await this.load(editorId, id);
    if (s.status !== 'in_review' || s.assigned_editor_id !== editorId)
      throw apiError(
        409,
        'not_yours',
        'Bu gönderim sizde kilitli değil; süresi dolmuş ya da yazar geri almış olabilir. Kuyruğa dönüp yeniden alın.',
      );
    if (touch)
      await this.db
        .updateTable('submissions')
        .set({ last_activity_at: new Date() })
        .where('id', '=', id)
        .execute();
    return s;
  }

  async detail(editorId: string, id: string): Promise<ReviewSubmission> {
    await this.base.need(editorId, 'editor');
    const s = await this.load(editorId, id);
    const { rules } = await this.base.season();
    const mine = s.status === 'in_review' && s.assigned_editor_id === editorId;
    if (!mine && s.status === 'in_review')
      throw apiError(
        409,
        'not_yours',
        'Bu gönderim başka bir editörde. Kuyruktan başka bir gönderim seçin.',
      );
    if (s.status === 'cancelled')
      throw apiError(
        410,
        'withdrawn',
        'Yazar bu gönderimi geri aldı. Kuyruktan başka bir gönderim seçin.',
      );
    if (mine)
      await this.db
        .updateTable('submissions')
        .set({ last_activity_at: new Date() })
        .where('id', '=', id)
        .execute();

    const [report, passages, prevParts, history, ai] = await Promise.all([
      this.reportOf(id, s.revision_id),
      this.db
        .selectFrom('submission_passages')
        .select(['id', 'start_pos', 'end_pos', 'excerpt', 'note'])
        .where('submission_id', '=', id)
        .orderBy('start_pos')
        .execute(),
      this.db
        .selectFrom('work_parts')
        .select(['part_no', 'title', 'status'])
        .where('work_id', '=', s.work_id)
        .where('part_no', '<', s.part_no)
        .orderBy('part_no')
        .execute(),
      this.db
        .selectFrom('review_decisions as d')
        .innerJoin('submissions as x', 'x.id', 'd.submission_id')
        .innerJoin('work_parts as p', 'p.id', 'x.part_id')
        .innerJoin('works as w', 'w.id', 'p.work_id')
        .select(['w.title', 'p.part_no', 'd.outcome', 'd.created_at'])
        .where('w.author_account_id', '=', s.author_account_id)
        .orderBy('d.created_at', 'desc')
        .limit(10)
        .execute(),
      this.db
        .selectFrom('ai_declarations')
        .selectAll()
        .where('work_id', '=', s.work_id)
        .executeTakeFirst(),
    ]);

    // Fark: yeniden gönderimde önceki sürümle, yazım düzeltmesinde yayındaki sürümle
    let diff: ReviewSubmission['diff'] = null;
    const against =
      s.kind === 'typo_fix'
        ? s.published_revision_id
        : s.kind === 'resubmission'
          ? (
              await this.db
                .selectFrom('part_revisions')
                .select('id')
                .where('part_id', '=', s.part_id)
                .where('revision_no', '<', s.revision_no)
                .orderBy('revision_no', 'desc')
                .limit(1)
                .executeTakeFirst()
            )?.id
          : null;
    if (against) {
      const prev = await this.db
        .selectFrom('part_revisions')
        .select('body_text')
        .where('id', '=', against)
        .executeTakeFirst();
      if (prev) diff = diffWords(prev.body_text, s.body_text);
    }

    const left = s.last_activity_at
      ? Math.max(
          0,
          Math.ceil(
            (new Date(s.last_activity_at).getTime() + rules.lockMinutes * 60_000 - Date.now()) /
              60_000,
          ),
        )
      : rules.lockMinutes;
    return {
      submissionId: s.id,
      status: s.status as ReviewSubmission['status'],
      mine,
      kind: s.kind as ReviewSubmission['kind'],
      workId: s.work_id,
      workTitle: s.work_title,
      synopsis: s.pending_synopsis ?? s.synopsis,
      synopsisNew: !s.first_published_at || s.pending_synopsis !== null,
      penName: s.child_pen_name ?? s.pen_name,
      partNo: s.part_no,
      partTitle: s.part_title,
      genre: s.genre_code as ReviewSubmission['genre'],
      level: s.level_code as ReviewSubmission['level'],
      language: s.language_code,
      words: s.word_count,
      specialty: (s.required_specialty ?? null) as ReviewSubmission['specialty'],
      text: s.kind === 'typo_fix' ? null : s.body_text,
      diff,
      report,
      passages: passages.map((p) => ({
        id: p.id,
        start: p.start_pos,
        end: p.end_pos,
        excerpt: p.excerpt,
        note: p.note,
      })),
      ai: {
        none: ai?.used_none ?? true,
        spellcheck: ai?.used_spellcheck ?? false,
        ideation: ai?.used_ideation ?? false,
        other: ai?.used_other ?? false,
        detail: ai?.detail ?? null,
      },
      previousParts: prevParts.map((p) => ({
        partNo: p.part_no,
        title: p.title,
        status: p.status as ReviewSubmission['previousParts'][number]['status'],
      })),
      authorHistory: history.map((h) => ({
        workTitle: h.title,
        partNo: h.part_no,
        outcome: h.outcome,
        decidedAt: iso(h.created_at as Date),
      })),
      submittedAt: iso(s.submitted_at as Date),
      targetAt: iso(s.target_at as Date),
      dueAt: iso(s.due_at as Date),
      lock: mine ? { minutesLeft: left, warn: left <= rules.lockWarnMinutes } : null,
      readEnded: s.read_end_at !== null,
    };
  }

  /** Gönderimin son tarama raporu ve ayet denetimi (Y-02, Y-05, Y-06). Rapor yoksa null. */
  async reportOf(submissionId: string, revisionId: string): Promise<ReviewReport | null> {
    const [report, cites] = await Promise.all([
      this.db
        .selectFrom('screening_reports')
        .selectAll()
        .where('submission_id', '=', submissionId)
        .orderBy('created_at', 'desc')
        .limit(1)
        .executeTakeFirst(),
      this.db
        .selectFrom('scripture_citations')
        .select(['cited_ref', 'quoted_text', 'match_status'])
        .where('revision_id', '=', revisionId)
        .orderBy('position_no')
        .execute(),
    ]);
    if (!report) return null;
    return {
      flag: report.flag as 'green' | 'yellow' | 'red' | 'unscanned',
      note: report.editor_note,
      findings: report.findings as unknown as Finding[],
      similarityMax: report.similarity_max === null ? null : Number(report.similarity_max),
      aiLikelihood: report.ai_likelihood === null ? null : Number(report.ai_likelihood),
      suggestedLevel: (report.suggested_level ?? null) as ReviewReport['suggestedLevel'],
      scripture: cites.map((c) => ({
        ref: c.cited_ref,
        quoted: c.quoted_text,
        status:
          c.match_status === 'matched'
            ? ('matched' as const)
            : c.match_status === 'altered'
              ? ('text_differs' as const)
              : ('unverified' as const),
      })),
    };
  }

  async readEnd(editorId: string, id: string): Promise<Ok> {
    await this.mine(editorId, id);
    await this.db
      .updateTable('submissions')
      .set({ read_end_at: new Date() })
      .where('id', '=', id)
      .where('read_end_at', 'is', null)
      .execute();
    return { ok: true };
  }

  async passages(editorId: string, id: string, b: PassagesBody): Promise<Ok> {
    const s = await this.mine(editorId, id);
    if (s.kind === 'typo_fix')
      throw apiError(
        422,
        'typo_fix',
        'Yazım düzeltmesinde pasaj işaretlenmez. Yalnızca farkı onaylayın ya da reddedin.',
      );
    const text = s.body_text;
    const rows = b.passages.map((p) => {
      if (p.end > text.length || p.end <= p.start)
        throw apiError(
          422,
          'bad_range',
          'İşaretlenen aralık metnin dışında. Pasajı yeniden seçin.',
        );
      return {
        submission_id: id,
        start_pos: p.start,
        end_pos: p.end,
        excerpt: text.slice(p.start, p.end).slice(0, 600),
        note: p.note,
        created_by: editorId,
      };
    });
    await this.db.transaction().execute(async (trx) => {
      await trx.deleteFrom('submission_passages').where('submission_id', '=', id).execute();
      if (rows.length) await trx.insertInto('submission_passages').values(rows).execute();
    });
    return { ok: true };
  }

  /** Devret: kilit düşer, gönderim kuyruğa döner ve bu editöre bir daha verilmez. */
  async handoff(editorId: string, id: string, b: HandoffBody): Promise<Ok> {
    const s = await this.mine(editorId, id, false);
    await this.db.transaction().execute(async (trx) => {
      await trx
        .updateTable('submissions')
        .set({
          status: 'queued_review',
          assigned_editor_id: null,
          assigned_at: null,
          read_end_at: null,
        })
        .where('id', '=', id)
        .execute();
      await trx
        .insertInto('audit_log')
        .values({
          actor_account_id: editorId,
          actor_role: 'editor',
          action: 'review.handoff',
          subject_type: 'submission',
          subject_id: id,
          reason: b.reason,
        })
        .execute();
    });
    void s;
    return { ok: true };
  }

  /** Koruma bildirimi: editör kuyruğundan bağımsız, koruma sorumlusuna vaka açar (F6). */
  async safeguarding(editorId: string, id: string, b: SafeguardingNoticeBody): Promise<Ok> {
    const s = await this.mine(editorId, id);
    await this.db
      .insertInto('safeguarding_cases')
      .values({
        subject_account_id: s.author_account_id,
        source: 'editor',
        source_ref_type: 'submission',
        source_ref_id: id,
        concern: b.concern,
        severity: b.severity,
        notes: b.note,
      })
      .execute();
    return { ok: true };
  }

  // ------------------------------------------------------------ Y-03
  async decisionContext(editorId: string, id: string): Promise<DecisionContext> {
    const s = await this.mine(editorId, id);
    const { rules } = await this.base.season();
    const [guide, rejects, changes, open] = await Promise.all([
      this.guideList(),
      this.rejectsInSeason(s.author_account_id, s.season_id),
      this.changeRequests(s.part_id),
      this.openLevels(s.work_id),
    ]);
    const typo = s.kind === 'typo_fix';
    return {
      submissionId: id,
      kind: s.kind as DecisionContext['kind'],
      workTitle: s.work_title,
      partNo: s.part_no,
      level: s.level_code as DecisionContext['level'],
      outcomes: typo
        ? ['publish', 'reject']
        : ['publish', 'request_changes', 'change_level', 'reject', 'escalate'],
      levels: LEVELS.map((code) => ({ code, open: code !== s.level_code && open.has(code) })),
      guide,
      rejectsInSeason: rejects,
      changeRequests: changes,
      willEscalate: rejects + 1 >= rules.rejectsToBoard,
      readEnded: s.read_end_at !== null,
    };
  }

  private async guideList() {
    const rows = await this.db
      .selectFrom('publishing_guide_entries')
      .select(['code', 'title', 'version'])
      .where('language_code', '=', 'tr')
      .where('effective_from', '<=', new Date())
      .orderBy('code')
      .orderBy('version', 'desc')
      .execute();
    const seen = new Set<string>();
    return rows
      .filter((r) => {
        if (seen.has(r.code)) return false;
        seen.add(r.code);
        return true;
      })
      .map((r) => ({ code: r.code, title: r.title }));
  }

  private async rejectsInSeason(authorId: string, seasonId: string | null): Promise<number> {
    if (!seasonId) return 0;
    const r = await this.db
      .selectFrom('review_decisions as d')
      .innerJoin('submissions as s', 's.id', 'd.submission_id')
      .innerJoin('work_parts as p', 'p.id', 's.part_id')
      .innerJoin('works as w', 'w.id', 'p.work_id')
      .select((eb) => eb.fn.countAll<string>().as('n'))
      .where('w.author_account_id', '=', authorId)
      .where('w.season_id', '=', seasonId)
      .where('d.outcome', '=', 'reject')
      .where('s.kind', '!=', 'typo_fix')
      .executeTakeFirst();
    return Number(r?.n ?? 0);
  }

  private async changeRequests(partId: string): Promise<number> {
    const r = await this.db
      .selectFrom('review_decisions as d')
      .innerJoin('submissions as s', 's.id', 'd.submission_id')
      .select((eb) => eb.fn.countAll<string>().as('n'))
      .where('s.part_id', '=', partId)
      .where('d.outcome', '=', 'request_changes')
      .executeTakeFirst();
    return Number(r?.n ?? 0);
  }

  /** Eserin kategorisiyle aynı tür, bölüm ve dilde bu sezon açık olan düzeyler. */
  private async openLevels(workId: string): Promise<Set<string>> {
    const w = await this.db
      .selectFrom('works')
      .select(['season_id', 'genre_code', 'section', 'language_code'])
      .where('id', '=', workId)
      .executeTakeFirstOrThrow();
    if (!w.season_id) return new Set(LEVELS);
    const c = await this.db
      .selectFrom('categories')
      .select('level_code')
      .where('season_id', '=', w.season_id)
      .where('genre_code', '=', w.genre_code)
      .where('section', '=', w.section)
      .where('language_code', '=', w.language_code)
      .where('is_open', '=', true)
      .execute();
    return new Set(c.map((x) => x.level_code));
  }

  async decide(editorId: string, id: string, b: DecisionBody): Promise<DecisionResponse> {
    const pre = await this.mine(editorId, id, false);
    if (pre.read_end_at === null)
      throw apiError(
        409,
        'read_required',
        'Karar vermek için metnin sonuna kadar okumanız gerekir. Metni sonuna kadar kaydırın.',
      );
    if (pre.kind === 'typo_fix' && b.outcome !== 'publish' && b.outcome !== 'reject')
      throw apiError(
        422,
        'typo_fix_outcome',
        'Yazım düzeltmesinde yalnızca yayınla ya da reddet seçilebilir. Farkı yeniden değerlendirin.',
      );
    const { rules } = await this.base.season();
    let outcome = b.outcome;
    let escalatedAutomatically = false;
    let boardReason: 'religious_dispute' | 'borderline' | 'repeat_violation' | 'other' | null =
      b.escalateReason ?? null;
    let boardNote = b.boardNote ?? null;
    const newLevel = b.newLevel ?? null;

    if (outcome === 'change_level') {
      const open = await this.openLevels(pre.work_id);
      if (!newLevel || newLevel === pre.level_code || !open.has(newLevel))
        throw apiError(
          409,
          'level_closed',
          'Seçilen düzey bu sezon kapalı ya da eserin düzeyiyle aynı. Düzeltme isteyin ya da kurula aktarın.',
          { newLevel: 'Bu düzey seçilemez.' },
        );
    }
    // Üçüncü ret ve üçüncü düzeltme isteği kendiliğinden kurula gider (varsayım)
    if (pre.kind !== 'typo_fix') {
      if (outcome === 'reject') {
        const n = await this.rejectsInSeason(pre.author_account_id, pre.season_id);
        if (n + 1 >= rules.rejectsToBoard) {
          outcome = 'escalate';
          escalatedAutomatically = true;
          boardReason = 'repeat_violation';
          boardNote = `Tekrarlayan ihlal: bu sezonun ${n + 1}. reddi. Editörün gerekçesi: ${b.noteToAuthor}`;
        }
      } else if (outcome === 'request_changes') {
        const n = await this.changeRequests(pre.part_id);
        if (n + 1 >= rules.changeRequestsToBoard) {
          outcome = 'escalate';
          escalatedAutomatically = true;
          boardReason = 'other';
          boardNote = `${n + 1}. düzeltme isteği; kurula aktarıldı. Editörün notu: ${b.noteToAuthor}`;
        }
      }
    }

    let publishedPartId = null as string | null;
    let completedWork = null as { id: string; title: string } | null;
    await this.db.transaction().execute(async (trx) => {
      // Karar anında yeniden kilitle: yazar bu arada geri aldıysa (cancelled) karar kaydedilmez
      const s = await trx
        .selectFrom('submissions')
        .select(['status', 'assigned_editor_id', 'read_started_at', 'read_end_at'])
        .where('id', '=', id)
        .forUpdate()
        .executeTakeFirstOrThrow();
      if (s.status !== 'in_review' || s.assigned_editor_id !== editorId)
        throw apiError(
          409,
          'not_yours',
          'Bu gönderim artık sizde değil; yazar geri almış ya da kilit düşmüş olabilir. Karar kaydedilmedi.',
        );
      const part = await trx
        .selectFrom('work_parts')
        .select([
          'id',
          'part_no',
          'work_id',
          'is_final',
          'status',
          'published_at',
          'typo_fix_until',
        ])
        .where('id', '=', pre.part_id)
        .forUpdate()
        .executeTakeFirstOrThrow();
      const now = new Date();
      const publishing = outcome === 'publish' || outcome === 'change_level';
      if (publishing && pre.kind !== 'typo_fix' && part.part_no > 1) {
        const prev = await trx
          .selectFrom('work_parts')
          .select('status')
          .where('work_id', '=', part.work_id)
          .where('part_no', '=', part.part_no - 1)
          .executeTakeFirst();
        if (prev?.status !== 'published')
          throw apiError(
            409,
            'previous_not_published',
            'Önceki bölüm henüz yayımlanmadı. Bölümler sırayla yayımlanır; önce önceki bölümü karara bağlayın.',
          );
      }

      const readSeconds = s.read_started_at
        ? Math.max(0, Math.round((now.getTime() - new Date(s.read_started_at).getTime()) / 1000))
        : null;
      await trx
        .insertInto('review_decisions')
        .values({
          submission_id: id,
          decided_by: editorId,
          decider_kind: 'editor',
          outcome,
          new_level_code: outcome === 'change_level' ? newLevel : null,
          previous_level_code: outcome === 'change_level' ? pre.level_code : null,
          reason_code: b.reasonCode ?? null,
          note_to_author:
            outcome === 'change_level'
              ? (b.levelReason ?? null)
              : outcome === 'escalate'
                ? null
                : (b.noteToAuthor ?? null),
          internal_note:
            outcome === 'escalate'
              ? [boardNote, b.internalNote].filter(Boolean).join('\n\n') || null
              : (b.internalNote ?? null),
          read_seconds: readSeconds,
        })
        .execute();

      await trx
        .updateTable('submissions')
        .set(
          outcome === 'escalate' ? { status: 'at_board' } : { status: 'decided', decided_at: now },
        )
        .where('id', '=', id)
        .execute();

      const applied = await this.applyToPart(
        trx,
        pre,
        part,
        outcome,
        newLevel,
        now,
        pre.read_started_at ? new Date(pre.read_started_at) : null,
      );
      publishedPartId = applied.publishedPartId;
      completedWork = applied.completedWork;

      if (outcome === 'escalate') {
        await trx
          .insertInto('board_cases')
          .values({
            submission_id: id,
            subject_type: 'submission',
            subject_id: id,
            reason: boardReason ?? 'other',
            is_urgent: b.urgent,
            opened_by: editorId,
            outcome_note: null,
          })
          .execute();
      }
    });

    // Bildirimler işlem dışında: yazar kararı S-06'da görür, takipçiler yeni bölümü.
    const work = { workId: pre.work_id, partNo: pre.part_no, workTitle: pre.work_title };
    await this.notify.notifyDecision(
      pre.author_account_id,
      outcome === 'request_changes' ? 'changes_requested' : 'decision',
      { ...work, outcome },
      `decision:${id}`,
    );
    if (publishedPartId) await this.notify.notifyNewPart(publishedPartId);
    if (completedWork)
      await this.notify.closeFollows(completedWork.id, completedWork.title, 'completed');
    return { outcome, escalatedAutomatically };
  }

  /**
   * Kararın bölüme etkisi (C3): yayımlama, düzeltme isteği, ret ya da kurula aktarma. Editör kararı ve kurul
   * kararı aynı yolu kullanır; yayın durumunu korumak veritabanı tetikleyicisinin işidir (yayın kararı şart).
   */
  async applyToPart(
    trx: Kysely<DB>,
    pre: {
      kind: string;
      revision_id: string;
      work_id: string;
      part_id: string;
      season_id: string | null;
    },
    part: { id: string; is_final: boolean },
    outcome: 'publish' | 'request_changes' | 'change_level' | 'reject' | 'escalate',
    newLevel: string | null,
    now: Date,
    /** Editörün gönderimi incelemeye aldığı an; bekleyen tanıtım bundan önce yazıldıysa editör görmüştür. */
    seenAt: Date | null = null,
  ): Promise<{
    publishedPartId: string | null;
    completedWork: { id: string; title: string } | null;
  }> {
    let publishedPartId = null as string | null;
    let completedWork = null as { id: string; title: string } | null;
    const publishing = outcome === 'publish' || outcome === 'change_level';
    if (publishing) {
      if (pre.kind === 'typo_fix') {
        await trx
          .updateTable('work_parts')
          .set({ published_revision_id: pre.revision_id })
          .where('id', '=', part.id)
          .execute();
      } else {
        const hours = await this.typoHours(pre.season_id);
        await trx
          .updateTable('work_parts')
          .set({
            status: 'published',
            published_revision_id: pre.revision_id,
            published_at: now,
            typo_fix_until: new Date(now.getTime() + hours * 3_600_000),
          })
          .where('id', '=', part.id)
          .execute();
        if (outcome === 'change_level' && newLevel) await moveLevel(trx, pre.work_id, newLevel);
        const w = await trx
          .selectFrom('works')
          .select(['status', 'first_published_at', 'is_serial', 'title'])
          .where('id', '=', pre.work_id)
          .executeTakeFirstOrThrow();
        const done = part.is_final || !w.is_serial;
        // Yayından sonra değiştirilen tanıtım bu bölümle birlikte denetlendi (Y-02'de gösterildi).
        // Editör incelemeye aldıktan sonra değiştiyse editör görmemiştir: sonraki bölüme kalır.
        await trx
          .updateTable('works')
          .set({
            status: done ? 'completed' : w.status === 'draft' ? 'active' : w.status,
            first_published_at: w.first_published_at ?? now,
            ...(done ? { completed_at: now } : {}),
          })
          .where('id', '=', pre.work_id)
          .execute();
        // Kurul kararında (seenAt yok) bekleyen tanıtım sonraki bölüme kalır.
        if (seenAt)
          await trx
            .updateTable('works')
            .set((eb) => ({
              synopsis: eb.ref('pending_synopsis'),
              pending_synopsis: null,
              pending_synopsis_at: null,
            }))
            .where('id', '=', pre.work_id)
            .where('pending_synopsis', 'is not', null)
            .where('pending_synopsis_at', '<=', seenAt)
            .execute();
        publishedPartId = part.id;
        if (done) completedWork = { id: pre.work_id, title: w.title };
      }
    } else if (pre.kind !== 'typo_fix') {
      await trx
        .updateTable('work_parts')
        .set({
          status:
            outcome === 'request_changes'
              ? 'changes_requested'
              : outcome === 'reject'
                ? 'rejected'
                : 'at_board',
        })
        .where('id', '=', part.id)
        .execute();
    }
    return { publishedPartId, completedWork };
  }

  private async typoHours(seasonId: string | null): Promise<number> {
    if (!seasonId) return 24;
    const r = await this.db
      .selectFrom('seasons')
      .select(sql<number>`COALESCE((rules->>'typo_fix_hours')::numeric, 24)`.as('h'))
      .where('id', '=', seasonId)
      .executeTakeFirst();
    return Number(r?.h ?? 24);
  }
}
