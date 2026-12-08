import { Injectable, NotFoundException } from '@nestjs/common';
import {
  DocSchema,
  type GenreCode,
  type LevelCode,
  type Ok,
  type SampleResult,
  type SecondOutcome,
  type SecondReviewBody,
  type SecondReviewPage,
} from '@qlm/contracts';
import { sql } from 'kysely';
import { apiError } from '../../core/api-error';
import { phase2Rules } from '../../core/phase2-rules';
import { dayIn, weekStart } from '../works/rules';
import { ReviewService } from './review.service';
import { ReviewBase } from './review-base';

const iso = (d: Date | string) => new Date(d).toISOString();
const DAY = 86_400_000;
/** İlk kararın ikinci incelemedeki karşılığı: düzey değişikliğiyle yayın da "yayınla"dır. */
export const asSecond = (o: string): SecondOutcome | null =>
  o === 'publish' || o === 'change_level'
    ? 'publish'
    : o === 'request_changes' || o === 'reject'
      ? o
      : null;

/**
 * Ağırlıklı örneklem (yerine koymadan): her kararın anahtarı u^(1/w); en büyük n anahtar seçilir.
 * Kısa okuma süreli ve yeni editör kararları daha ağırdır (C8).
 */
export function weightedSample<T>(
  items: { item: T; weight: number }[],
  n: number,
  rnd = Math.random,
): T[] {
  return items
    .map((x) => ({ item: x.item, key: rnd() ** (1 / Math.max(x.weight, 0.0001)) }))
    .sort((a, b) => b.key - a.key)
    .slice(0, n)
    .map((x) => x.item);
}

/**
 * Y-09 ikinci inceleme (C8). Her hafta editör kararlarının bir yüzdesi örneklenir; ikinci editör ilk kararı görmeden
 * kendi kararını verir, kayıttan sonra karşılaştırma açılır. Kararlar farklıysa kurul dosyası açılır: yayımlanmış
 * bölümde içerik dosyası (kaldır ya da kalsın), yayımlanmamışta gönderim kurula döner (yayınla, düzeltme, ret).
 * Koordinatör editör başına uyuşmazlığı görür.
 */
@Injectable()
export class SecondReviewService {
  private lastCheck = 0;
  constructor(
    private readonly base: ReviewBase,
    private readonly review: ReviewService,
  ) {}

  private get db() {
    return this.base.db;
  }

  private async tz(): Promise<string> {
    const p = await this.db.selectFrom('programs').select('timezone').limit(1).executeTakeFirst();
    return p?.timezone ?? 'Europe/Istanbul';
  }

  /** Çalışan saatte bir bakar: bu haftanın örneklemi alınmadıysa alır. */
  async sampleIfDue(now = new Date()): Promise<number> {
    if (now.getTime() - this.lastCheck < 3_600_000) return 0;
    this.lastCheck = now.getTime();
    const week = weekStart(dayIn(await this.tz(), now));
    const done = await this.db
      .selectFrom('second_reviews')
      .select('id')
      .where('origin', '=', 'weekly')
      .where('sample_week', '=', sql<Date>`${week}::date`)
      .limit(1)
      .executeTakeFirst();
    if (done) return 0;
    return this.sampleWeek(now);
  }

  async sampleNow(me: string): Promise<SampleResult> {
    await this.base.need(me, 'coordinator');
    return { sampled: await this.sampleWeek(new Date()) };
  }

  /** Son yedi günün editör kararlarından örneklem (daha önce örneklenmemiş olanlar). */
  async sampleWeek(now: Date, rnd = Math.random): Promise<number> {
    const season = await this.base.season();
    const rules = phase2Rules(
      season.id
        ? (
            await this.db
              .selectFrom('seasons')
              .select('rules')
              .where('id', '=', season.id)
              .executeTakeFirst()
          )?.rules
        : {},
    );
    const week = weekStart(dayIn(await this.tz(), now));
    const rows = await this.db
      .selectFrom('review_decisions as d')
      .leftJoin('second_reviews as r', 'r.decision_id', 'd.id')
      .select([
        'd.id',
        'd.read_seconds',
        sql<Date | null>`(SELECT min(valid_from) FROM staff_roles s WHERE s.account_id = d.decided_by AND s.role = 'editor')`.as(
          'editor_since',
        ),
      ])
      .where('d.decider_kind', '=', 'editor')
      .where('d.outcome', 'in', ['publish', 'change_level', 'request_changes', 'reject'])
      .where('d.created_at', '>', new Date(now.getTime() - 7 * DAY))
      .where('r.id', 'is', null)
      .execute();
    if (!rows.length) return 0;
    const n = Math.max(1, Math.ceil((rows.length * rules.secondReviewPct) / 100));
    const pick = weightedSample(
      rows.map((r) => ({
        item: r.id,
        weight:
          1 +
          (r.read_seconds !== null && r.read_seconds < rules.secondReviewShortReadSeconds ? 2 : 0) +
          (r.editor_since &&
          now.getTime() - new Date(r.editor_since).getTime() < rules.secondReviewNewEditorDays * DAY
            ? 2
            : 0),
      })),
      n,
      rnd,
    );
    await this.db
      .insertInto('second_reviews')
      .values(
        pick.map((id) => ({
          decision_id: id,
          origin: 'weekly',
          sample_week: sql<Date>`${week}::date`,
        })),
      )
      .onConflict((oc) => oc.doNothing())
      .execute();
    return pick.length;
  }

  private rowQuery() {
    return this.db
      .selectFrom('second_reviews as r')
      .innerJoin('review_decisions as d', 'd.id', 'r.decision_id')
      .innerJoin('submissions as s', 's.id', 'd.submission_id')
      .innerJoin('part_revisions as v', 'v.id', 's.revision_id')
      .innerJoin('work_parts as p', 'p.id', 's.part_id')
      .innerJoin('works as w', 'w.id', 'p.work_id')
      .select([
        'r.id',
        'r.origin',
        'r.sampled_at',
        'r.reviewer_account_id',
        'r.second_outcome',
        'r.note',
        'r.agrees',
        'r.reviewed_at',
        'r.board_case_id',
        'd.id as decision_id',
        'd.outcome as first_outcome',
        'd.note_to_author as first_note',
        'd.decided_by',
        's.id as submission_id',
        's.revision_id',
        's.part_id',
        's.status as submission_status',
        'v.body',
        'p.part_no',
        'p.status as part_status',
        'w.title',
        'w.genre_code',
        'w.level_code',
        'w.author_account_id',
        'w.section',
      ]);
  }

  /**
   * Çıkar çatışması (C8): ikinci inceleyen, ilk kararı veren ya da yazar olamaz; yazarla çatışma beyan ettiyse de
   * alamaz. Küçük Kalemler ikinci incelemesi de pedagoji uzmanı editöre kalır (B9).
   */
  private async limits(me: string) {
    const [roles, conflicts] = await Promise.all([
      this.base.roles(me),
      this.db
        .selectFrom('conflict_declarations')
        .select('subject_account_id')
        .where('declarer_account_id', '=', me)
        .where('reason', '!=', 'none')
        .where('subject_account_id', 'is not', null)
        .execute(),
    ]);
    return {
      pedagogue: roles.some((r) => r.role === 'editor' && r.specialties.includes('pedagogy')),
      conflicted: conflicts.map((c) => c.subject_account_id as string),
    };
  }

  async page(me: string, id?: string): Promise<SecondReviewPage> {
    const { has } = await this.base.need(me, 'editor', 'coordinator');
    const editor = has('editor');
    const lim = editor ? await this.limits(me) : null;
    const open = lim
      ? await this.rowQuery()
          .where('r.reviewed_at', 'is', null)
          .where('d.decided_by', '!=', me)
          .where('w.author_account_id', '!=', me)
          .$if(lim.conflicted.length > 0, (qb) =>
            qb.where('w.author_account_id', 'not in', lim.conflicted),
          )
          .$if(!lim.pedagogue, (qb) => qb.where('w.section', '!=', 'little_pens'))
          .where((eb) =>
            eb.or([eb('r.reviewer_account_id', 'is', null), eb('r.reviewer_account_id', '=', me)]),
          )
          .orderBy('r.sampled_at')
          .limit(100)
          .execute()
      : [];
    let current: SecondReviewPage['current'] = null;
    if (id && editor) {
      const r = await this.claim(me, id);
      const doc = DocSchema.parse(r.body);
      const mine = r.reviewer_account_id === me && r.reviewed_at !== null;
      current = {
        id: r.id,
        workTitle: r.title,
        partNo: r.part_no,
        genre: r.genre_code as GenreCode,
        level: r.level_code as LevelCode,
        text: doc,
        report: await this.review.reportOf(r.submission_id, r.revision_id),
        // İlk karar yalnızca kendi kararı kaydedildikten sonra görünür.
        result: mine
          ? {
              mine: r.second_outcome as SecondOutcome,
              myNote: r.note,
              first: r.first_outcome,
              firstNote: r.first_note,
              agrees: !!r.agrees,
              boardCaseOpened: !!r.board_case_id,
            }
          : null,
      };
    }
    let editors: SecondReviewPage['editors'] = null;
    if (has('coordinator')) {
      const rows = await this.db
        .selectFrom('second_reviews as r')
        .innerJoin('review_decisions as d', 'd.id', 'r.decision_id')
        .innerJoin('profiles as p', 'p.account_id', 'd.decided_by')
        .select([
          'p.pen_name',
          sql<string>`count(*)`.as('n'),
          sql<string>`count(*) FILTER (WHERE r.agrees = false)`.as('bad'),
        ])
        .where('r.reviewed_at', 'is not', null)
        .groupBy('p.pen_name')
        .orderBy('p.pen_name')
        .execute();
      editors = rows.map((r) => ({
        penName: r.pen_name,
        reviewed: Number(r.n),
        disagreements: Number(r.bad),
      }));
    }
    return {
      items: open.map((r) => ({
        id: r.id,
        workTitle: r.title,
        partNo: r.part_no,
        origin: r.origin as 'removal' | 'weekly',
        sampledAt: iso(r.sampled_at),
        mine: r.reviewer_account_id === me,
      })),
      current,
      editors,
    };
  }

  /** İncelemeyi üstlenir; ilk karar veren ve yazar alamaz. Başkası üstlendiyse 404. */
  private async claim(me: string, id: string) {
    if (!/^[0-9a-f-]{36}$/i.test(id)) throw new NotFoundException();
    const r = await this.rowQuery().where('r.id', '=', id).executeTakeFirst();
    if (!r || r.decided_by === me || r.author_account_id === me) throw new NotFoundException();
    const lim = await this.limits(me);
    if (lim.conflicted.includes(r.author_account_id))
      throw apiError(
        403,
        'conflict_of_interest',
        'Bu yazarla çıkar çatışması beyan ettiniz. Listeden başka bir inceleme seçin.',
      );
    if (r.section === 'little_pens' && !lim.pedagogue)
      throw apiError(
        403,
        'pedagogy_required',
        'Küçük Kalemler eserlerini pedagoji uzmanlığı olan editör inceler. Listeden başka bir inceleme seçin.',
      );
    if (r.reviewer_account_id && r.reviewer_account_id !== me) throw new NotFoundException();
    if (!r.reviewer_account_id) {
      const ok = await this.db
        .updateTable('second_reviews')
        .set({ reviewer_account_id: me })
        .where('id', '=', r.id)
        .where('reviewer_account_id', 'is', null)
        .returning('id')
        .executeTakeFirst();
      if (!ok) throw new NotFoundException();
      r.reviewer_account_id = me;
    }
    return r;
  }

  async save(me: string, id: string, b: SecondReviewBody): Promise<Ok> {
    await this.base.need(me, 'editor');
    const r = await this.claim(me, id);
    if (r.reviewed_at)
      throw apiError(
        409,
        'already_reviewed',
        'Bu incelemeyi kaydettiniz. Karşılaştırmayı sayfada görebilirsiniz.',
      );
    const first = asSecond(r.first_outcome);
    const agrees = first === b.outcome;
    await this.db.transaction().execute(async (trx) => {
      const claimed = await trx
        .updateTable('second_reviews')
        .set({ second_outcome: b.outcome, note: b.note, agrees, reviewed_at: new Date() })
        .where('id', '=', r.id)
        .where('reviewed_at', 'is', null)
        .returning('id')
        .executeTakeFirst();
      if (!claimed)
        throw apiError(409, 'already_reviewed', 'Bu inceleme kaydedilmiş. Sayfayı yenileyin.');
      if (agrees) return;
      const note =
        `İkinci inceleme: ilk karar "${r.first_outcome}", ikinci karar "${b.outcome}". ${b.note ?? ''}`.trim();
      let caseId: string | null = null;
      if (first === 'publish' && r.part_status === 'published') {
        // Yayındaki bölüm: kurul kaldırır ya da yerinde bırakır.
        const open = await trx
          .selectFrom('board_cases')
          .select('id')
          .where('subject_type', '=', 'part')
          .where('subject_id', '=', r.part_id)
          .where('status', '=', 'open')
          .executeTakeFirst();
        caseId =
          open?.id ??
          (
            await trx
              .insertInto('board_cases')
              .values({
                submission_id: r.submission_id,
                subject_type: 'part',
                subject_id: r.part_id,
                reason: 'second_review_mismatch',
                opened_by: me,
                outcome_note: note,
              })
              .returning('id')
              .executeTakeFirstOrThrow()
          ).id;
      } else if (first !== 'publish') {
        // Yayımlanmamış gönderim: bölüm o gönderimde duruyorsa kurula döner (yazar sonradan düzeltip
        // göndermediyse). Kurul yayımlarsa ilk gönderim saati geçerlidir (work_parts.first_submitted_at).
        const newer = await trx
          .selectFrom('submissions')
          .select('id')
          .where('part_id', '=', r.part_id)
          .where('submitted_at', '>', (eb) =>
            eb.selectFrom('submissions').select('submitted_at').where('id', '=', r.submission_id),
          )
          .limit(1)
          .executeTakeFirst();
        if (
          !newer &&
          r.submission_status === 'decided' &&
          ['changes_requested', 'rejected'].includes(r.part_status)
        ) {
          await trx
            .updateTable('submissions')
            .set({ status: 'at_board' })
            .where('id', '=', r.submission_id)
            .execute();
          await trx
            .updateTable('work_parts')
            .set({ status: 'at_board' })
            .where('id', '=', r.part_id)
            .execute();
          caseId = (
            await trx
              .insertInto('board_cases')
              .values({
                submission_id: r.submission_id,
                subject_type: 'submission',
                subject_id: r.submission_id,
                reason: 'second_review_mismatch',
                opened_by: me,
                outcome_note: note,
              })
              .returning('id')
              .executeTakeFirstOrThrow()
          ).id;
        }
      }
      if (caseId)
        await trx
          .updateTable('second_reviews')
          .set({ board_case_id: caseId })
          .where('id', '=', r.id)
          .execute();
    });
    return { ok: true };
  }
}
