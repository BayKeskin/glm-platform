import { ForbiddenException, Injectable, NotFoundException } from '@nestjs/common';
import {
  type AssignmentState,
  type FinalPage,
  isChildLevelCode,
  type JudgeHome,
  type JudgeWork,
  type MinutesBody,
  type Ok,
  type RecuseBody,
  type RecuseResponse,
  type ScoreBody,
  type ScoreDraftBody,
  weightedTotal,
} from '@qlm/contracts';
import { asView, type JudgeView } from '@qlm/db';
import type { Kysely } from 'kysely';
import { apiError } from '../../core/api-error';
import { uuid } from '../program/admin-base';
import { ACTIVE, JudgingBase } from './judging-base';
import { combineJudges, r3, readCriteriaWeights } from './results';
import { RoundsService } from './rounds.service';

const iso = (d: Date | string) => new Date(d).toISOString();
const num = (v: unknown) => Number(v);

type Stage = 'preliminary' | 'final';

/**
 * Hakem paneli (J-02…J-05). Metin, kod ve puanlar yalnızca kimliksiz görünümden (`JudgeView`) okunur:
 * yazar, rumuz, okur puanı, liste geçmişi ve yorum bu servise hiç gelmez. Beyan ve görev denetimi
 * (`conflict_declarations`, `staff_roles`) metin içermez ve ortak tabandan yapılır.
 */
@Injectable()
export class JudgeService {
  private readonly v: Kysely<JudgeView>;
  constructor(
    private readonly base: JudgingBase,
    private readonly rounds: RoundsService,
  ) {
    this.v = asView<JudgeView>(base.db);
  }

  private async gate(me: string) {
    const roles = await this.base.admin.roles(me);
    if (!roles.some((r) => r.role === 'judge')) throw new ForbiddenException();
    const s = await this.base.judgingSeason();
    const signed = s ? !!(await this.base.signedAt(this.base.db, me, s.id)) : false;
    return { season: s, signed };
  }

  private state(status: string, locked: boolean, recusal: boolean): AssignmentState {
    if (recusal) return 'recusal_pending';
    if (status === 'submitted' && locked) return 'submitted';
    if (status === 'assigned') return 'not_started';
    return 'in_progress';
  }

  private closed(r: { status: string; closes_at: Date | string | null }) {
    return (
      r.status === 'locked' ||
      r.status === 'closed' ||
      (!!r.closes_at && new Date(r.closes_at).getTime() < this.base.now().getTime())
    );
  }

  /** Oturum sahibinin bu koddaki etkin ataması; yoksa 404 (kodun varlığı sızmaz). */
  private async mine(me: string, code: string, stage?: Stage) {
    let q = this.v
      .selectFrom('judge_assignments as a')
      .innerJoin('judging_rounds as r', 'r.id', 'a.round_id')
      .innerJoin('categories as c', 'c.id', 'r.category_id')
      .leftJoin('judge_scores as s', 's.assignment_id', 'a.id')
      .select([
        'a.id',
        'a.status',
        'a.is_tiebreak',
        'a.recusal_requested_at',
        'a.committee_note',
        'a.submitted_at',
        'a.round_id',
        'r.stage',
        'r.status as round_status',
        'r.closes_at',
        'r.divergence_threshold',
        'r.season_id',
        'c.genre_code',
        'c.level_code',
        's.locked_at',
      ])
      .where('a.judge_account_id', '=', me)
      .where('a.blind_code', '=', code)
      .where('a.status', 'in', [...ACTIVE])
      .where('r.status', '!=', 'planned');
    if (stage) q = q.where('r.stage', '=', stage);
    const rows = await q.orderBy('r.stage', 'desc').execute();
    // Açık tur önce; ön eleme ile final aynı hakemdeyse ön eleme önce (final J-05'ten açılır)
    const row =
      rows.find((r) => r.round_status === 'open' && r.stage === 'preliminary') ??
      rows.find((r) => r.round_status === 'open') ??
      rows[0];
    if (!row) throw new NotFoundException();
    return row;
  }

  private async weights(seasonId: string) {
    const s = await this.base.db
      .selectFrom('seasons')
      .select('rules')
      .where('id', '=', seasonId)
      .executeTakeFirstOrThrow();
    return readCriteriaWeights(s.rules);
  }

  // ---------------------------------------------------------------- J-02
  async home(me: string): Promise<JudgeHome> {
    const g = await this.gate(me);
    if (!g.signed || !g.season) return { signed: g.signed, rounds: [] };
    const rows = await this.v
      .selectFrom('judge_assignments as a')
      .innerJoin('judging_rounds as r', 'r.id', 'a.round_id')
      .innerJoin('categories as c', 'c.id', 'r.category_id')
      .leftJoin('judge_scores as s', 's.assignment_id', 'a.id')
      .select([
        'a.blind_code',
        'a.status',
        'a.recusal_requested_at',
        'r.id as round_id',
        'r.stage',
        'r.status as round_status',
        'r.closes_at',
        'c.genre_code',
        'c.level_code',
        's.locked_at',
      ])
      .where('a.judge_account_id', '=', me)
      .where('a.status', 'in', [...ACTIVE])
      .where('r.status', '!=', 'planned')
      .where('r.season_id', '=', g.season.id)
      .where('r.stage', '=', 'preliminary')
      .orderBy('a.blind_code')
      .execute();
    const codes = [...new Set(rows.map((r) => r.blind_code))];
    const sizes = codes.length
      ? await this.v
          .selectFrom('judge_blind_parts')
          .select([
            'blind_code',
            (eb) => eb.fn.countAll<string>().as('parts'),
            (eb) => eb.fn.sum<string>('word_count').as('words'),
          ])
          .where('blind_code', 'in', codes)
          .groupBy('blind_code')
          .execute()
      : [];
    const size = new Map(sizes.map((s) => [s.blind_code, s]));
    const byRound = new Map<string, JudgeHome['rounds'][number]>();
    for (const r of rows) {
      let x = byRound.get(r.round_id);
      if (!x) {
        x = {
          roundId: r.round_id,
          stage: r.stage as Stage,
          genre: r.genre_code as JudgeHome['rounds'][number]['genre'],
          level: r.level_code as JudgeHome['rounds'][number]['level'],
          closesAt: r.closes_at ? iso(r.closes_at) : null,
          readOnly: this.closed({ status: r.round_status, closes_at: r.closes_at }),
          total: 0,
          submitted: 0,
          inProgress: 0,
          items: [],
        };
        byRound.set(r.round_id, x);
      }
      const st = this.state(r.status, !!r.locked_at, !!r.recusal_requested_at);
      x.total++;
      if (st === 'submitted' || st === 'recusal_pending') x.submitted++;
      if (st === 'in_progress') x.inProgress++;
      const sz = size.get(r.blind_code);
      x.items.push({
        blindCode: r.blind_code,
        parts: Number(sz?.parts ?? 0),
        words: Number(sz?.words ?? 0),
        state: st,
      });
    }
    return { signed: true, rounds: [...byRound.values()] };
  }

  // ---------------------------------------------------------------- J-03
  async work(me: string, code: string, stage?: Stage): Promise<JudgeWork> {
    const g = await this.gate(me);
    if (!g.signed) throw new NotFoundException();
    const a = await this.mine(me, code, stage);
    const [parts, cites, score, draft, weights] = await Promise.all([
      this.v
        .selectFrom('judge_blind_parts')
        .select(['work_title', 'part_no', 'part_title', 'body'])
        .where('blind_code', '=', code)
        .orderBy('part_no')
        .execute(),
      this.v
        .selectFrom('judge_blind_citations')
        .select('match_status')
        .where('blind_code', '=', code)
        .execute(),
      this.v
        .selectFrom('judge_scores')
        .selectAll()
        .where('assignment_id', '=', a.id)
        .executeTakeFirst(),
      this.v
        .selectFrom('judge_score_drafts')
        .select('data')
        .where('assignment_id', '=', a.id)
        .executeTakeFirst(),
      this.weights(a.season_id),
    ]);
    const values: ScoreDraftBody | null = score
      ? {
          themeFit: num(score.theme_fit),
          accuracy: num(score.accuracy),
          literaryValue: num(score.literary_value),
          originality: num(score.originality),
          readerImpact: num(score.reader_impact),
          seriousAccuracyError: score.serious_accuracy_error,
          accuracyErrorNote: score.accuracy_error_note,
          rationale: score.rationale,
          shareWithAuthor: score.share_with_author,
          committeeNote: a.committee_note,
        }
      : ((draft?.data as ScoreDraftBody | undefined) ?? null);
    const st = this.state(a.status, !!a.locked_at, !!a.recusal_requested_at);
    return {
      blindCode: code,
      roundId: a.round_id,
      stage: a.stage as Stage,
      genre: a.genre_code as JudgeWork['genre'],
      level: a.level_code as JudgeWork['level'],
      title: parts[0]?.work_title ?? '',
      closesAt: a.closes_at ? iso(a.closes_at) : null,
      parts: parts.map((p) => ({
        partNo: p.part_no as number,
        title: p.part_title,
        body: p.body as JudgeWork['parts'][number]['body'],
      })),
      citations: {
        total: cites.length,
        matched: cites.filter((c) => c.match_status === 'matched').length,
      },
      weights,
      state: st,
      readOnly:
        st === 'submitted' ||
        st === 'recusal_pending' ||
        this.closed({ status: a.round_status, closes_at: a.closes_at }),
      values,
      submittedAt: a.submitted_at && a.locked_at ? iso(a.submitted_at) : null,
    };
  }

  private async writable(me: string, code: string, stage?: Stage) {
    const g = await this.gate(me);
    if (!g.signed) throw new NotFoundException();
    const a = await this.mine(me, code, stage);
    if (
      a.round_status !== 'open' ||
      this.closed({ status: a.round_status, closes_at: a.closes_at })
    )
      throw apiError(
        409,
        'round_closed',
        'Bu tur puanlamaya kapalı. Süre uzatılması için koordinatöre başvurun.',
      );
    if (a.recusal_requested_at)
      throw apiError(
        409,
        'recusal_pending',
        'Çekilme isteğiniz koordinatör onayı bekliyor. Sonuçlanınca bu ekran güncellenir.',
      );
    if (a.status === 'submitted' && a.locked_at)
      throw apiError(
        409,
        'locked',
        'Gönderilen puan değiştirilemez. Kilidin açılması için koordinatöre başvurun.',
      );
    return a;
  }

  async draft(me: string, code: string, b: ScoreDraftBody, stage?: Stage): Promise<Ok> {
    const a = await this.writable(me, code, stage);
    await this.base.db.transaction().execute(async (trx) => {
      await trx
        .insertInto('judge_score_drafts')
        .values({ assignment_id: a.id, data: JSON.stringify(b), saved_at: this.base.now() })
        .onConflict((oc) =>
          oc
            .column('assignment_id')
            .doUpdateSet({ data: JSON.stringify(b), saved_at: this.base.now() }),
        )
        .execute();
      await trx
        .updateTable('judge_assignments')
        .set({ status: 'in_progress' })
        .where('id', '=', a.id)
        .where('status', '=', 'assigned')
        .execute();
    });
    return { ok: true };
  }

  async submit(me: string, code: string, b: ScoreBody, stage?: Stage): Promise<Ok> {
    const a = await this.writable(me, code, stage);
    const w = await this.weights(a.season_id);
    const total = weightedTotal(b, w);
    const now = this.base.now();
    const row = {
      theme_fit: b.themeFit,
      accuracy: b.accuracy,
      literary_value: b.literaryValue,
      originality: b.originality,
      reader_impact: b.readerImpact,
      weighted_total: total,
      serious_accuracy_error: b.seriousAccuracyError,
      accuracy_error_note: b.seriousAccuracyError ? b.accuracyErrorNote : null,
      rationale: b.rationale,
      share_with_author: b.shareWithAuthor,
      locked_at: now,
      accuracy_verdict: null,
      accuracy_verified_by: null,
      accuracy_verified_at: null,
    };
    await this.base.db.transaction().execute(async (trx) => {
      const had = await trx
        .selectFrom('judge_scores')
        .select('assignment_id')
        .where('assignment_id', '=', a.id)
        .forUpdate()
        .executeTakeFirst();
      if (had)
        await trx
          .updateTable('judge_scores')
          .set(row)
          .where('assignment_id', '=', a.id)
          .where('locked_at', 'is', null)
          .execute();
      else
        await trx
          .insertInto('judge_scores')
          .values({ assignment_id: a.id, ...row })
          .execute();
      await trx
        .updateTable('judge_assignments')
        .set({
          status: 'submitted',
          submitted_at: now,
          committee_note: a.stage === 'final' ? b.committeeNote : null,
        })
        .where('id', '=', a.id)
        .execute();
      await trx.deleteFrom('judge_score_drafts').where('assignment_id', '=', a.id).execute();
    });
    if (a.stage === 'preliminary' && !a.is_tiebreak)
      await this.rounds.checkDivergence(a.round_id, code, Number(a.divergence_threshold));
    return { ok: true };
  }

  // ---------------------------------------------------------------- J-04
  async recuse(me: string, code: string, b: RecuseBody): Promise<RecuseResponse> {
    const g = await this.gate(me);
    if (!g.signed) throw new NotFoundException();
    const a = await this.mine(me, code);
    if (a.round_status === 'locked')
      throw apiError(
        409,
        'round_locked',
        'Tur kilitlendi; çekilme artık işlenmez. Koordinatöre yazın.',
      );
    if (a.recusal_requested_at) return { pending: true };
    const submitted = a.status === 'submitted' && !!a.locked_at;
    await this.base.db
      .updateTable('judge_assignments')
      .set(
        submitted
          ? {
              recusal_reason: b.reason,
              recusal_note: b.note,
              recusal_requested_at: this.base.now(),
            }
          : { status: 'recused', recusal_reason: b.reason, recusal_note: b.note },
      )
      .where('id', '=', a.id)
      .execute();
    await this.base.admin.audit(
      this.base.db,
      { accountId: me, role: 'judge' },
      submitted ? 'judging.recusal_request' : 'judging.recuse',
      'judge_assignment',
      a.id,
      { new: { reason: b.reason } },
    );
    // Eser başka hakeme atanır ve kurula (koordinatörlere) bildirilir
    if (!submitted) await this.rounds.replace(a.id, null);
    await this.base.tellCoordinators({ blindCode: code, event: 'recusal' }, `recusal:${a.id}`);
    return { pending: submitted };
  }

  // ---------------------------------------------------------------- J-05
  async final(me: string): Promise<FinalPage> {
    const g = await this.gate(me);
    if (!g.signed || !g.season) return { rounds: [] };
    const mineRows = await this.v
      .selectFrom('judge_assignments as a')
      .innerJoin('judging_rounds as r', 'r.id', 'a.round_id')
      .innerJoin('categories as c', 'c.id', 'r.category_id')
      .select([
        'r.id',
        'r.status',
        'r.category_id',
        'r.divergence_threshold',
        'r.closes_at',
        'c.genre_code',
        'c.level_code',
      ])
      .distinct()
      .where('a.judge_account_id', '=', me)
      .where('a.status', 'in', [...ACTIVE])
      .where('r.stage', '=', 'final')
      .where('r.status', '!=', 'planned')
      .where('r.season_id', '=', g.season.id)
      .execute();
    const out: FinalPage['rounds'] = [];
    for (const r of mineRows) {
      const [all, prelim, minutes] = await Promise.all([
        this.v
          .selectFrom('judge_assignments as a')
          .leftJoin('judge_scores as s', 's.assignment_id', 'a.id')
          .select([
            'a.blind_code',
            'a.judge_account_id',
            'a.status',
            's.weighted_total',
            's.locked_at',
          ])
          .where('a.round_id', '=', r.id)
          .where('a.status', 'in', [...ACTIVE])
          .orderBy('a.blind_code')
          .execute(),
        this.v
          .selectFrom('judge_assignments as a')
          .innerJoin('judging_rounds as pr', 'pr.id', 'a.round_id')
          .innerJoin('judge_scores as s', 's.assignment_id', 'a.id')
          .select(['a.blind_code', 's.weighted_total'])
          .where('pr.category_id', '=', r.category_id)
          .where('pr.stage', '=', 'preliminary')
          .where('a.status', '=', 'submitted')
          .where('s.locked_at', 'is not', null)
          .execute(),
        this.v
          .selectFrom('final_minutes')
          .select(['account_id', 'no_award'])
          .where('round_id', '=', r.id)
          .execute(),
      ]);
      const members = [...new Set(all.map((x) => x.judge_account_id))];
      const peds = await this.base.pedagogues(this.base.db, members);
      const child = isChildLevelCode(r.level_code);
      const waitingPedagogue =
        child &&
        all.some((x) => peds.has(x.judge_account_id) && !(x.status === 'submitted' && x.locked_at));
      const codes = [...new Set(all.map((x) => x.blind_code))];
      const th = Number(r.divergence_threshold);
      out.push({
        roundId: r.id,
        genre: r.genre_code as FinalPage['rounds'][number]['genre'],
        level: r.level_code as FinalPage['rounds'][number]['level'],
        status: r.status as FinalPage['rounds'][number]['status'],
        readOnly: this.closed({ status: r.status, closes_at: r.closes_at }),
        waitingPedagogue,
        divergence: th,
        items: codes.map((code) => {
          const rows = all.filter((x) => x.blind_code === code);
          const done = rows.filter((x) => x.status === 'submitted' && x.locked_at);
          const own = done.find((x) => x.judge_account_id === me);
          const scores = done.map((x) => Number(x.weighted_total));
          const p = combineJudges(
            prelim.filter((x) => x.blind_code === code).map((x) => Number(x.weighted_total)),
          );
          return {
            blindCode: code,
            prelimAvg: p === null ? null : r3(p),
            mine: own ? Number(own.weighted_total) : null,
            others: own
              ? done.filter((x) => x.judge_account_id !== me).map((x) => Number(x.weighted_total))
              : null,
            bigGap: !!own && scores.length > 1 && Math.max(...scores) - Math.min(...scores) > th,
          };
        }),
        members: members.length,
        approvals: minutes.length,
        approvedByMe: minutes.some((m) => m.account_id === me),
        noAwardVotes: minutes.filter((m) => m.no_award).length,
      });
    }
    return { rounds: out };
  }

  async minutes(me: string, roundId: string, b: MinutesBody): Promise<Ok> {
    const g = await this.gate(me);
    if (!g.signed) throw new NotFoundException();
    const page = await this.final(me);
    const r = page.rounds.find((x) => x.roundId === uuid(roundId));
    if (!r) throw new NotFoundException();
    if (r.status !== 'open' || r.readOnly)
      throw apiError(
        409,
        'round_closed',
        'Bu tur açık değil. Tutanak yalnızca açık turda onaylanır.',
      );
    if (r.items.some((i) => i.mine === null))
      throw apiError(
        409,
        'scores_missing',
        'Kısa listedeki bütün eserlere puan vermeden tutanak onaylanmaz. Eksik puanları gönderin.',
      );
    await this.base.db
      .insertInto('final_minutes')
      .values({
        round_id: r.roundId,
        account_id: me,
        no_award: b.noAward,
        approved_at: this.base.now(),
      })
      .onConflict((oc) =>
        oc
          .columns(['round_id', 'account_id'])
          .doUpdateSet({ no_award: b.noAward, approved_at: this.base.now() }),
      )
      .execute();
    return { ok: true };
  }
}
