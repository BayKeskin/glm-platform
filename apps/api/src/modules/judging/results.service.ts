import { ForbiddenException, Injectable, NotFoundException } from '@nestjs/common';
import {
  type AnnounceBody,
  type ApproveBody,
  type AwardKind,
  type ComputeBody,
  type CriteriaWeights,
  type HoldKind,
  type Ineligible,
  isChildLevelCode,
  type MyResults,
  type Ok,
  type ResultAppealBody,
  type ResultBreakdown,
  type ResultsPage,
} from '@qlm/contracts';
import type { DB } from '@qlm/db';
import { sql, type Transaction } from 'kysely';
import { apiError } from '../../core/api-error';
import { appealWindow } from '../../core/appeal-window';
import { decryptNullable } from '../../core/field-crypto';
import { type Actor, uuid } from '../program/admin-base';
import { readRules } from '../program/rules.service';
import { lockAwards, syncAwards } from './award-sync';
import { ACTIVE, JudgingBase } from './judging-base';
import {
  combineJudges,
  computeResults,
  mean,
  placements,
  type ResultInput,
  r3,
  readCriteriaWeights,
} from './results';

type Trx = Transaction<DB>;
const iso = (d: Date | string) => new Date(d).toISOString();
const n = (v: unknown) => (v === null || v === undefined ? null : Number(v));

type Breakdown = {
  criteria: Record<keyof CriteriaWeights, number> | null;
  accuracyAvg: number | null;
  weights: { judge: number; reader: number };
  criteriaWeights: CriteriaWeights;
  bonusPct: number;
  rationales: string[];
  awards: AwardKind[];
  tie: boolean;
};

const OPEN_APPEAL = ['submitted', 'under_review'] as const;
const PAST_TOLERANCE_MS = 5 * 60_000;
const ADULT_AGE = 18;

/**
 * K-10 sonuç hesaplama ve ilan (E5), S-13 puan dökümü, sonuç itirazı (E6). Puanlar elle değiştirilemez:
 * sonuç yalnızca kilitli hakem puanları ve okur kayıtlarından hesaplanır; düzeltme yeniden hesaptır.
 */
@Injectable()
export class ResultsService {
  constructor(private readonly base: JudgingBase) {}

  private get db() {
    return this.base.db;
  }

  private async access(me: string) {
    const r = await this.base.admin.need(me, 'coordinator', 'ustad', 'data_officer');
    return {
      actor: { accountId: me, role: r.role } as Actor,
      coordinator: r.has('coordinator'),
      data: r.has('data_officer'),
    };
  }

  private async category(id: string) {
    const c = await this.db
      .selectFrom('categories as c')
      .innerJoin('seasons as s', 's.id', 'c.season_id')
      .select([
        'c.id',
        'c.season_id',
        'c.genre_code',
        'c.level_code',
        'c.section',
        'c.judge_weight',
        'c.reader_weight',
        'c.min_votes',
        'c.public_ranking',
        's.status as season_status',
        's.rules',
      ])
      .where('c.id', '=', uuid(id))
      .executeTakeFirst();
    if (!c) throw new NotFoundException();
    return c;
  }

  /** Turlar: ön eleme kilitli olmalı; final açıldıysa o da kilitli. */
  private async rounds(categoryId: string) {
    const rows = await this.db
      .selectFrom('judging_rounds')
      .select(['id', 'stage', 'status', 'no_award'])
      .where('category_id', '=', categoryId)
      .execute();
    const pre = rows.find((r) => r.stage === 'preliminary');
    const fin = rows.find((r) => r.stage === 'final' && r.status !== 'planned');
    const ready = pre?.status === 'locked' && (!fin || fin.status === 'locked');
    return { pre, fin, ready };
  }

  /** İlanı bekleten açık dosyalar (E5): hile incelemesi, sonuç itirazı, telif şikâyeti, açık kurul dosyası. */
  async holds(db: Trx | typeof this.db, categoryId: string) {
    const works = db.selectFrom('works').select('id').where('category_id', '=', categoryId);
    const [fraud, appeal, copyright, board] = await Promise.all([
      db
        .selectFrom('fraud_flags')
        .select((eb) => eb.fn.countAll<string>().as('n'))
        .where('status', '=', 'open')
        .where('work_id', 'in', works)
        .executeTakeFirstOrThrow(),
      db
        .selectFrom('appeals')
        .select((eb) => eb.fn.countAll<string>().as('n'))
        .where('subject_type', '=', 'work_result')
        .where('status', 'in', [...OPEN_APPEAL])
        .where('subject_id', 'in', works)
        .executeTakeFirstOrThrow(),
      db
        .selectFrom('copyright_claims')
        .select((eb) => eb.fn.countAll<string>().as('n'))
        .where('status', 'in', ['open', 'reviewing'])
        .where('work_id', 'in', works)
        .executeTakeFirstOrThrow(),
      db
        .selectFrom('board_cases')
        .select((eb) => eb.fn.countAll<string>().as('n'))
        .where('status', '=', 'open')
        .where('subject_type', '=', 'work')
        .where('subject_id', 'in', works)
        .executeTakeFirstOrThrow(),
    ]);
    const out: { kind: HoldKind; count: number }[] = [];
    for (const [kind, row] of [
      ['fraud', fraud],
      ['appeal', appeal],
      ['copyright', copyright],
      ['board', board],
    ] as const)
      if (Number(row.n) > 0) out.push({ kind, count: Number(row.n) });
    return out;
  }

  // ---------------------------------------------------------------- K-10 sayfa
  async page(me: string, seasonId: string): Promise<ResultsPage> {
    const a = await this.access(me);
    const s = await this.base.admin.season(seasonId);
    const cats = await this.db
      .selectFrom('categories')
      .select(['id', 'genre_code', 'level_code', 'section'])
      .where('season_id', '=', s.id)
      .where('is_open', '=', true)
      .orderBy('genre_code')
      .orderBy('level_code')
      .execute();
    const out: ResultsPage['categories'] = [];
    for (const c of cats) {
      const [rd, holds, cr, rows, appeals] = await Promise.all([
        this.rounds(c.id),
        this.holds(this.db, c.id),
        this.db
          .selectFrom('category_results as r')
          .leftJoin('profiles as pc', 'pc.account_id', 'r.coordinator_approved_by')
          .leftJoin('profiles as pd', 'pd.account_id', 'r.data_approved_by')
          .selectAll('r')
          .select(['pc.pen_name as c_by', 'pd.pen_name as d_by'])
          .where('r.category_id', '=', c.id)
          .executeTakeFirst(),
        this.db
          .selectFrom('work_results as r')
          .innerJoin('works as w', 'w.id', 'r.work_id')
          .innerJoin('profiles as p', 'p.account_id', 'w.author_account_id')
          .selectAll('r')
          .select(['w.title', 'p.pen_name'])
          .where('r.category_id', '=', c.id)
          .orderBy(sql`r.rank asc nulls last`)
          .orderBy('w.title')
          .execute(),
        this.db
          .selectFrom('appeals as ap')
          .innerJoin('works as w', 'w.id', 'ap.subject_id')
          .select(['ap.id', 'ap.grounds', 'ap.status', 'ap.submitted_at', 'w.title'])
          .where('ap.subject_type', '=', 'work_result')
          .where('w.category_id', '=', c.id)
          .orderBy('ap.submitted_at', 'desc')
          .execute(),
      ]);
      const active = await this.db
        .selectFrom('awards')
        .select(['work_id', 'kind'])
        .where('category_id', '=', c.id)
        .where('revoked_at', 'is', null)
        .execute();
      out.push({
        categoryId: c.id,
        genre: c.genre_code as ResultsPage['categories'][number]['genre'],
        level: c.level_code as ResultsPage['categories'][number]['level'],
        section: c.section,
        childLevel: isChildLevelCode(c.level_code),
        ready: !!rd.ready,
        holds,
        computed: cr
          ? {
              revision: cr.revision,
              computedAt: iso(cr.computed_at),
              coordinatorApproval:
                cr.coordinator_approved_at && cr.c_by
                  ? { by: cr.c_by, at: iso(cr.coordinator_approved_at) }
                  : null,
              dataApproval:
                cr.data_approved_at && cr.d_by
                  ? { by: cr.d_by, at: iso(cr.data_approved_at) }
                  : null,
              announceAt: cr.announce_at ? iso(cr.announce_at) : null,
              announcedAt: cr.announced_at ? iso(cr.announced_at) : null,
              noAward: cr.no_award,
              updateNote: cr.update_note,
            }
          : null,
        rows: rows.map((r) => {
          const b = (r.breakdown ?? {}) as Partial<Breakdown>;
          const announced = active
            .filter((x) => x.work_id === r.work_id)
            .map((x) => x.kind as AwardKind);
          return {
            workId: r.work_id,
            title: r.title,
            penName: r.pen_name,
            readerScore: n(r.reader_score),
            voteCount: r.reader_vote_count ?? 0,
            judgeScore: n(r.judge_score),
            bonus: Number(r.regularity_bonus),
            combined: n(r.combined_score),
            rank: r.rank,
            shortlisted: r.shortlisted,
            eligible: r.eligible,
            reason: (r.ineligible_reason as Ineligible | null) ?? null,
            tie: !!b.tie,
            awards: cr?.announced_at ? announced : (b.awards ?? []),
          };
        }),
        appeals: appeals.map((x) => ({
          appealId: x.id,
          workTitle: x.title,
          grounds: x.grounds,
          status: x.status,
          submittedAt: iso(x.submitted_at),
        })),
      });
    }
    return {
      seasonId: s.id,
      seasonYear: s.season_year,
      isCoordinator: a.coordinator,
      isDataOfficer: a.data,
      categories: out,
    };
  }

  // ---------------------------------------------------------------- hesap
  async compute(me: string, categoryId: string, b: ComputeBody): Promise<Ok> {
    const a = await this.access(me);
    if (!a.coordinator)
      throw apiError(
        403,
        'forbidden',
        'Sonucu yalnızca koordinatör hesaplar. Koordinatöre başvurun.',
      );
    const c = await this.category(categoryId);
    if (!['judging', 'results'].includes(c.season_status))
      throw apiError(409, 'not_judging', 'Sonuç değerlendirme ya da sonuç döneminde hesaplanır.');
    const rd = await this.rounds(c.id);
    if (!rd.ready || !rd.pre)
      throw apiError(
        409,
        'rounds_open',
        'Hakem turları kilitlenmeden sonuç hesaplanmaz. Önce K-09’dan turları kilitleyin.',
      );
    const prev = await this.db
      .selectFrom('category_results')
      .select(['revision', 'announced_at'])
      .where('category_id', '=', c.id)
      .executeTakeFirst();
    if (prev?.announced_at && !b.note)
      throw apiError(
        422,
        'note_required',
        'İlan edilmiş sonucu yeniden hesaplarken okura gösterilecek güncelleme notunu yazın.',
        { note: 'required' },
      );

    const rules = readRules(c.rules);
    const cw = readCriteriaWeights(c.rules);
    const weights = { judge: Number(c.judge_weight), reader: Number(c.reader_weight) };
    const works = await this.db
      .selectFrom('works as w')
      .leftJoin('blind_codes as b', 'b.work_id', 'w.id')
      .select([
        'w.id',
        'w.status',
        'w.is_noncompeting',
        'w.is_serial',
        'w.completed_at',
        'b.blind_code',
      ])
      .where('w.category_id', '=', c.id)
      .where('w.status', 'in', ['active', 'completed', 'incomplete', 'disqualified'])
      .execute();
    const scores = await this.db
      .selectFrom('judge_assignments as a')
      .innerJoin('judge_scores as s', 's.assignment_id', 'a.id')
      .select([
        'a.round_id',
        'a.blind_code',
        's.theme_fit',
        's.accuracy',
        's.literary_value',
        's.originality',
        's.reader_impact',
        's.weighted_total',
        's.serious_accuracy_error',
        's.accuracy_verdict',
        's.rationale',
        's.share_with_author',
      ])
      .where('a.round_id', 'in', [rd.pre.id, ...(rd.fin ? [rd.fin.id] : [])])
      .where('a.status', 'in', [...ACTIVE])
      .where('s.locked_at', 'is not', null)
      .orderBy('a.submitted_at')
      .execute();
    const finalCodes = new Set(
      rd.fin ? scores.filter((x) => x.round_id === rd.fin?.id).map((x) => x.blind_code) : [],
    );
    const daily = await this.db
      .selectFrom('work_daily_scores')
      .select([
        'work_id',
        (eb) => eb.fn.avg<string>('total_score').as('avg'),
        (eb) => eb.fn.min<string>('consistency_score').as('min_c'),
        (eb) => eb.fn.countAll<string>().as('days'),
      ])
      .where('work_id', 'in', works.length ? works.map((w) => w.id) : [c.id])
      .groupBy('work_id')
      .execute();
    const votes = await this.db
      .selectFrom('votes as v')
      .innerJoin('works as w', 'w.id', 'v.work_id')
      .select([
        'v.work_id',
        sql<string>`sum(v.weight * case when v.kind = 'like' then 1 else ((v.q_theme + v.q_thought + v.q_recommend) / 3.0 - 1) / 4.0 end)`.as(
          'wsum',
        ),
        sql<string>`sum(v.weight)`.as('w'),
        (eb) => eb.fn.countAll<string>().as('n'),
      ])
      .where('w.category_id', '=', c.id)
      .where('v.status', '=', 'valid')
      .where('w.completed_at', 'is not', null)
      .whereRef('v.created_at', '>=', 'w.completed_at')
      .groupBy('v.work_id')
      .execute();

    const per = new Map<string, { crit: Record<string, number>; rationales: string[] }>();
    const inputs: ResultInput[] = works.map((w) => {
      const code = w.blind_code;
      const finalHere = !!code && finalCodes.has(code);
      const own = scores.filter(
        (x) =>
          x.blind_code === code &&
          (finalHere ? x.round_id === rd.fin?.id : x.round_id === rd.pre?.id),
      );
      const totals = own.map((x) => Number(x.weighted_total));
      const judge = finalHere ? (totals.length ? mean(totals) : null) : combineJudges(totals);
      const critOf = (
        k: 'theme_fit' | 'accuracy' | 'literary_value' | 'originality' | 'reader_impact',
      ) => {
        const xs = own.map((x) => Number(x[k]));
        return xs.length ? r3((finalHere ? mean(xs) : combineJudges(xs)) as number) : 0;
      };
      per.set(w.id, {
        crit: {
          themeFit: critOf('theme_fit'),
          accuracy: critOf('accuracy'),
          literaryValue: critOf('literary_value'),
          originality: critOf('originality'),
          readerImpact: critOf('reader_impact'),
        },
        rationales: scores
          .filter((x) => x.blind_code === code && x.share_with_author)
          .map((x) => x.rationale),
      });
      const d = daily.find((x) => x.work_id === w.id);
      const v = votes.find((x) => x.work_id === w.id);
      const acc = own.map((x) => Number(x.accuracy));
      return {
        workId: w.id,
        status: w.status,
        noncompeting: w.is_noncompeting,
        accuracyError: scores.some(
          (x) =>
            x.blind_code === code && x.serious_accuracy_error && x.accuracy_verdict === 'confirmed',
        ),
        judgeScore: judge,
        accuracyAvg: acc.length ? (combineJudges(acc) as number) : null,
        dailyAvg: d ? Number(d.avg) : null,
        voteAvg: v && Number(v.w) > 0 ? Number(v.wsum) / Number(v.w) : null,
        voteCount: v ? Number(v.n) : 0,
        serial: w.is_serial,
        regular: !!d && Number(d.days) > 0 && Number(d.min_c) >= 1,
        shortlisted: finalHere,
      };
    });
    const finalHeld = !!rd.fin;
    const computed = computeResults(inputs, {
      judgeWeight: weights.judge,
      readerWeight: weights.reader,
      bonusPct: rules.consistencyBonusPct,
      minVotes: c.min_votes,
      finalHeld,
    });
    const noAward = !!rd.fin?.no_award;
    const places = placements(computed, { finalHeld, noAward });
    const now = this.base.now();
    await this.db.transaction().execute(async (trx) => {
      for (const r of computed) {
        const p = per.get(r.workId);
        const bd: Breakdown = {
          criteria: r.judgeScore === null ? null : (p?.crit as Breakdown['criteria']),
          accuracyAvg: r.accuracyAvg,
          weights,
          criteriaWeights: cw,
          bonusPct: rules.consistencyBonusPct,
          rationales: p?.rationales ?? [],
          awards: places.get(r.workId) ?? [],
          tie: r.tie,
        };
        const vals = {
          season_id: c.season_id,
          category_id: c.id,
          reader_score: r.readerScore,
          reader_vote_count: r.voteCount,
          judge_score: r.judgeScore,
          regularity_bonus: r.bonus,
          combined_score: r.combined,
          rank: r.rank,
          shortlisted: r.shortlisted,
          eligible: r.eligible,
          ineligible_reason: r.reason,
          breakdown: JSON.stringify(bd),
          computed_at: now,
        };
        await trx
          .insertInto('work_results')
          .values({ work_id: r.workId, ...vals })
          .onConflict((oc) => oc.column('work_id').doUpdateSet(vals))
          .execute();
      }
      const cr = {
        computed_at: now,
        computed_by: me,
        coordinator_approved_by: null,
        coordinator_approved_at: null,
        data_approved_by: null,
        data_approved_at: null,
        announce_at: null,
        no_award: noAward,
        update_note: prev?.announced_at ? b.note : null,
      };
      await trx
        .insertInto('category_results')
        .values({ category_id: c.id, season_id: c.season_id, ...cr })
        .onConflict((oc) =>
          oc
            .column('category_id')
            .doUpdateSet({ ...cr, revision: sql`category_results.revision + 1` }),
        )
        .execute();
      await this.base.admin.audit(trx, a.actor, 'results.compute', 'category', c.id, {
        new: { works: computed.length, revision: (prev?.revision ?? 0) + 1 },
        reason: b.note,
      });
    });
    return { ok: true };
  }

  async approve(me: string, categoryId: string, b: ApproveBody): Promise<Ok> {
    const a = await this.access(me);
    if (b.as === 'coordinator' ? !a.coordinator : !a.data)
      throw apiError(
        403,
        'forbidden',
        'Bu onayı vermek için ilgili görev gerekir. Görevli kişiye bırakın.',
      );
    const c = await this.category(categoryId);
    const cr = await this.db
      .selectFrom('category_results')
      .selectAll()
      .where('category_id', '=', c.id)
      .executeTakeFirst();
    if (!cr) throw apiError(409, 'not_computed', 'Önce sonucu hesaplayın, sonra onaylayın.');
    // Onay, onaylayanın gördüğü hesaba bağlıdır: arada yeniden hesap yapıldıysa eski sayfadan verilen onay
    // yeni (görülmemiş) hesaba yazılmaz.
    if (b.revision !== undefined && b.revision !== cr.revision)
      throw apiError(
        409,
        'stale_revision',
        'Sonuç siz sayfayı açtıktan sonra yeniden hesaplandı. Sayfayı yenileyip yeni hesabı inceleyin.',
      );
    if (cr.announce_at)
      throw apiError(409, 'already', 'Bu hesap ilan edildi. Değişiklik için yeniden hesaplayın.');
    const other = b.as === 'coordinator' ? cr.data_approved_by : cr.coordinator_approved_by;
    if (other === me)
      throw apiError(
        409,
        'same_person',
        'İki onay ayrı kişilerden gelmeli. Diğer onayı başka bir görevli versin.',
      );
    await this.db.transaction().execute(async (trx) => {
      await trx
        .updateTable('category_results')
        .set(
          b.as === 'coordinator'
            ? { coordinator_approved_by: me, coordinator_approved_at: this.base.now() }
            : { data_approved_by: me, data_approved_at: this.base.now() },
        )
        .where('category_id', '=', c.id)
        .where('revision', '=', cr.revision)
        .where('announce_at', 'is', null)
        .executeTakeFirst()
        .then((u) => {
          if (!u.numUpdatedRows)
            throw apiError(
              409,
              'stale_revision',
              'Sonuç bu arada yeniden hesaplandı. Sayfayı yenileyip yeni hesabı inceleyin.',
            );
        });
      await this.base.admin.audit(
        trx,
        { accountId: me, role: b.as },
        'results.approve',
        'category',
        c.id,
        {
          new: { as: b.as, revision: cr.revision },
        },
      );
    });
    return { ok: true };
  }

  async announce(me: string, categoryId: string, b: AnnounceBody): Promise<Ok> {
    const a = await this.access(me);
    if (!a.coordinator)
      throw apiError(
        403,
        'forbidden',
        'Sonucu yalnızca koordinatör ilan eder. Koordinatöre başvurun.',
      );
    const c = await this.category(categoryId);
    const at = new Date(b.announceAt);
    // Geriye tarihli ilan itiraz süresini (ilandan sayılır) kısaltır ya da hiç açmaz; birkaç dakikalık saat
    // farkına izin verilir.
    if (at.getTime() < Date.now() - PAST_TOLERANCE_MS)
      throw apiError(
        422,
        'past_date',
        'İlan zamanı geçmişte olamaz. Şimdiyi ya da ileri bir zamanı seçin.',
        { announceAt: 'past' },
      );
    const changed = await this.db.transaction().execute(async (trx) => {
      await lockAwards(trx, c.id);
      const cr = await trx
        .selectFrom('category_results')
        .selectAll()
        .where('category_id', '=', c.id)
        .forUpdate()
        .executeTakeFirst();
      if (!cr) throw apiError(409, 'not_computed', 'Önce sonucu hesaplayın.');
      if (!cr.coordinator_approved_by || !cr.data_approved_by)
        throw apiError(
          409,
          'not_approved',
          'İlan için koordinatör ve veri sorumlusu onayı gerekir. İki onay tamamlanınca ilan edin.',
        );
      if (cr.announce_at)
        throw apiError(
          409,
          'already',
          'Bu hesap zaten ilan edildi. Değişiklik için yeniden hesaplayın.',
        );
      const holds = await this.holds(trx, c.id);
      if (holds.length)
        throw apiError(
          409,
          'held',
          'Bu kategoride açık hile incelemesi, itiraz, telif şikâyeti ya da kurul dosyası var; ilan bekletilir. Dosyalar kapanınca ilan edin.',
        );
      const first = !cr.announced_at;
      const changed = await syncAwards(trx, c.id, this.base.now(), at);
      // Önceki ilandan kalan ilansız ödül yok; yeni ödüller ilan anını alır
      await trx
        .updateTable('awards')
        .set({ announced_at: at })
        .where('category_id', '=', c.id)
        .where('revoked_at', 'is', null)
        .where('announced_at', 'is', null)
        .execute();
      await this.fillNames(trx, c.id, isChildLevelCode(c.level_code));
      await trx
        .updateTable('category_results')
        .set({ announce_at: at, announced_at: first ? at : (cr.announced_at as Date) })
        .where('category_id', '=', c.id)
        .execute();
      await trx
        .updateTable('work_results')
        .set({ published_at: at })
        .where('category_id', '=', c.id)
        .execute();
      await this.base.admin.audit(trx, a.actor, 'results.announce', 'category', c.id, {
        new: { announceAt: at.toISOString(), revision: cr.revision },
      });
      if (first)
        return (
          await trx
            .selectFrom('work_results')
            .select('work_id')
            .where('category_id', '=', c.id)
            .execute()
        ).map((r) => r.work_id);
      return changed;
    });
    // İleri tarihli ilanda yazar bildirimi de ilan anında görünür
    await this.tellAuthors(changed, 'result', at);
    return { ok: true };
  }

  /** İlan edilen ad: yetişkinde "gerçek adım görünsün" tercihiyle, çocukta yalnızca veli onaylı ad; yoksa rumuz. */
  async fillNames(trx: Trx, categoryId: string, child: boolean) {
    const rows = await trx
      .selectFrom('awards as a')
      .innerJoin('works as w', 'w.id', 'a.work_id')
      .innerJoin('profiles as p', 'p.account_id', 'w.author_account_id')
      .innerJoin('accounts as ac', 'ac.id', 'w.author_account_id')
      .select(['a.id', 'w.author_account_id', 'p.real_name', 'p.show_real_name', 'ac.birth_date'])
      .where('a.category_id', '=', categoryId)
      .where('a.revoked_at', 'is', null)
      .where('a.public_name', 'is', null)
      // Ortak eserin ödülü aşağıda alıcı başına işlenir (yalnız sorumlu yazarın adı ilana yazılmaz)
      .where(sql<boolean>`(select count(*) from award_recipients x where x.award_id = a.id) <= 1`)
      .execute();
    for (const r of rows) {
      let name: string | null = null;
      if (child) {
        const g = await trx
          .selectFrom('guardian_requests as g')
          .select('g.announce_name')
          .where('g.kind', '=', 'public_name')
          .where('g.subject_type', '=', 'work')
          .where('g.status', '=', 'approved')
          .where('g.subject_id', 'in', (eb) =>
            eb.selectFrom('awards').select('work_id').where('id', '=', r.id),
          )
          .executeTakeFirst();
        name = g?.announce_name ?? null;
      } else if (r.show_real_name && !minorOn(new Date(r.birth_date), this.base.now())) {
        // Değişmez kural 4: tetikleyici 18 altında gerçek adı zaten saklamaz; burada da ayrıca bakılır
        try {
          name = decryptNullable(r.real_name, r.author_account_id);
        } catch {
          name = null;
        }
      }
      if (name)
        await trx.updateTable('awards').set({ public_name: name }).where('id', '=', r.id).execute();
    }
    await this.fillGroupNames(trx, categoryId);
  }

  /**
   * Ortak eserin ödül adı: her alıcı kendi tercihine göre görünür (gerçek adı açık olan gerçek adıyla, diğeri rumuzla).
   * Kimse gerçek adı açmadıysa ilan rumuzlarla kalır (`public_name` boş). Ortak eser yalnızca yetişkindir.
   */
  private async fillGroupNames(trx: Trx, categoryId: string) {
    const awards = await trx
      .selectFrom('awards as a')
      .select('a.id')
      .where('a.category_id', '=', categoryId)
      .where('a.revoked_at', 'is', null)
      .where('a.public_name', 'is', null)
      .where(sql<boolean>`(select count(*) from award_recipients x where x.award_id = a.id) > 1`)
      .execute();
    for (const a of awards) {
      const recs = await trx
        .selectFrom('award_recipients as ar')
        .innerJoin('profiles as p', 'p.account_id', 'ar.account_id')
        .innerJoin('accounts as ac', 'ac.id', 'ar.account_id')
        .select(['ar.account_id', 'p.pen_name', 'p.real_name', 'p.show_real_name', 'ac.birth_date'])
        .where('ar.award_id', '=', a.id)
        .orderBy('ar.share_bp', 'desc')
        .execute();
      const names: string[] = [];
      let any = false;
      for (const r of recs) {
        let real: string | null = null;
        if (r.show_real_name && !minorOn(new Date(r.birth_date), this.base.now())) {
          try {
            real = decryptNullable(r.real_name, r.account_id);
          } catch {
            real = null;
          }
        }
        if (real) any = true;
        names.push(real ?? r.pen_name);
        await trx
          .updateTable('award_recipients')
          .set({ public_name: real })
          .where('award_id', '=', a.id)
          .where('account_id', '=', r.account_id)
          .execute();
      }
      if (any)
        await trx
          .updateTable('awards')
          .set({
            public_name:
              names.length > 1
                ? `${names.slice(0, -1).join(', ')} ve ${names[names.length - 1]}`
                : (names[0] ?? null),
          })
          .where('id', '=', a.id)
          .execute();
    }
  }

  async tellAuthors(workIds: string[], kind: 'result' | 'appeal_result', at?: Date) {
    if (!workIds.length) return;
    const rows = await this.db
      .selectFrom('works')
      .select(['id', 'author_account_id', 'title'])
      .where('id', 'in', workIds)
      .execute();
    const stamp = this.base.now().toISOString();
    for (const w of rows)
      await this.base.notify.notifyDecision(
        w.author_account_id,
        kind,
        { workId: w.id, workTitle: w.title },
        `${kind}:${w.id}:${stamp}`,
        at,
      );
  }

  // ---------------------------------------------------------------- E6 sonuç itirazı
  async appeal(me: string, appealId: string, b: ResultAppealBody): Promise<Ok> {
    const a = await this.access(me);
    if (!a.coordinator)
      throw apiError(
        403,
        'forbidden',
        'Sonuç itirazını koordinatör inceler. Koordinatöre başvurun.',
      );
    const row = await this.db
      .selectFrom('appeals')
      .selectAll()
      .where('id', '=', uuid(appealId))
      .where('subject_type', '=', 'work_result')
      .executeTakeFirst();
    if (!row) throw new NotFoundException();
    if (row.appellant_account_id === me) throw new ForbiddenException();
    if (!(OPEN_APPEAL as readonly string[]).includes(row.status))
      throw apiError(409, 'closed', 'Bu itiraz sonuçlandı. Sonuç değiştirilemez.');
    await this.db.transaction().execute(async (trx) => {
      await trx
        .updateTable('appeals')
        .set({
          status: b.result,
          reviewer_account_id: me,
          decided_at: this.base.now(),
          decision_note: b.note,
        })
        .where('id', '=', row.id)
        .execute();
      await this.base.admin.audit(trx, a.actor, 'results.appeal', 'appeal', row.id, {
        new: { result: b.result },
        reason: b.note,
      });
    });
    await this.tellAuthors([row.subject_id], 'appeal_result');
    return { ok: true };
  }

  // ---------------------------------------------------------------- S-13
  async breakdown(me: string, workId: string): Promise<ResultBreakdown> {
    const w = await this.db
      .selectFrom('works as w')
      .leftJoin('categories as c', 'c.id', 'w.category_id')
      .leftJoin('seasons as s', 's.id', 'w.season_id')
      .select([
        'w.id',
        'w.title',
        'w.genre_code',
        'w.level_code',
        'w.section',
        'w.season_id',
        'c.judge_weight',
        'c.reader_weight',
        'c.public_ranking',
        's.season_year',
        's.rules',
      ])
      .where('w.id', '=', uuid(workId))
      .where('w.author_account_id', '=', me)
      .executeTakeFirst();
    if (!w) throw new NotFoundException();
    const r = await this.db
      .selectFrom('work_results')
      .selectAll()
      .where('work_id', '=', w.id)
      .executeTakeFirst();
    const now = this.base.now().getTime();
    const cr = r
      ? await this.db
          .selectFrom('category_results')
          .select('announce_at')
          .where('category_id', '=', r.category_id)
          .executeTakeFirst()
      : undefined;
    // İlandan sonra yeniden hesaplanan sonuç iki onay ve yeni ilan gelene dek yazara gösterilmez
    const published =
      !!r?.published_at &&
      new Date(r.published_at).getTime() <= now &&
      !!cr?.announce_at &&
      new Date(cr.announce_at).getTime() <= now;
    const weights = { judge: Number(w.judge_weight ?? 0), reader: Number(w.reader_weight ?? 0) };
    const base = {
      workId: w.id,
      title: w.title,
      genre: w.genre_code as ResultBreakdown['genre'],
      level: w.level_code as ResultBreakdown['level'],
      section: w.section,
      seasonYear: w.season_year,
      criteriaWeights: readCriteriaWeights(w.rules),
      bonusPct: readRules(w.rules).consistencyBonusPct,
      weights,
    };
    if (!r || !published)
      return {
        ...base,
        published: false,
        awards: [],
        readerScore: null,
        voteCount: 0,
        judgeScore: null,
        criteria: null,
        bonus: 0,
        combined: null,
        rank: null,
        total: null,
        eligible: true,
        reason: null,
        rationales: [],
        appeal: { open: false, deadlineAt: null, filed: false },
      };
    const bd = (r.breakdown ?? {}) as Partial<Breakdown>;
    const [awards, total, filed, win] = await Promise.all([
      this.db
        .selectFrom('awards')
        .select('kind')
        .where('work_id', '=', w.id)
        .where('revoked_at', 'is', null)
        .where('announced_at', 'is not', null)
        .execute(),
      this.db
        .selectFrom('work_results')
        .select((eb) => eb.fn.countAll<string>().as('n'))
        .where('category_id', '=', r.category_id)
        .where('eligible', '=', true)
        .executeTakeFirstOrThrow(),
      this.db
        .selectFrom('appeals')
        .select('id')
        .where('subject_type', '=', 'work_result')
        .where('subject_id', '=', w.id)
        .executeTakeFirst(),
      appealWindow(this.db, r.season_id, new Date(r.published_at as Date)),
    ]);
    const showRank = w.public_ranking !== false || (r.rank !== null && r.rank <= 3);
    return {
      ...base,
      weights: bd.weights ?? weights,
      published: true,
      awards: awards.map((x) => x.kind as AwardKind),
      readerScore: n(r.reader_score),
      voteCount: r.reader_vote_count ?? 0,
      judgeScore: n(r.judge_score),
      criteria: bd.criteria ?? null,
      bonus: Number(r.regularity_bonus),
      bonusPct: bd.bonusPct ?? base.bonusPct,
      combined: n(r.combined_score),
      rank: showRank ? r.rank : null,
      total: showRank && w.public_ranking !== false ? Number(total.n) : null,
      eligible: r.eligible,
      reason: (r.ineligible_reason as Ineligible | null) ?? null,
      // Hakem kimliği gösterilmez: yalnızca izin verilen gerekçeler, harfle
      rationales: (bd.rationales ?? []).map((text, i) => ({
        label: String.fromCharCode(65 + i),
        text,
      })),
      appeal: {
        open: !filed && win.until.getTime() > now,
        deadlineAt: win.until.toISOString(),
        filed: !!filed,
      },
    };
  }

  async mine(me: string): Promise<MyResults> {
    const rows = await this.db
      .selectFrom('work_results as r')
      .innerJoin('works as w', 'w.id', 'r.work_id')
      .innerJoin('seasons as s', 's.id', 'r.season_id')
      .innerJoin('category_results as cr', 'cr.category_id', 'r.category_id')
      .select(['w.id', 'w.title', 's.season_year'])
      .where('w.author_account_id', '=', me)
      .where('r.published_at', 'is not', null)
      .where('r.published_at', '<=', this.base.now())
      .where('cr.announce_at', '<=', this.base.now())
      .orderBy('s.season_year', 'desc')
      .execute();
    return {
      items: rows.map((r) => ({ workId: r.id, title: r.title, seasonYear: r.season_year })),
    };
  }
}

function minorOn(birth: Date, now: Date): boolean {
  const adult = new Date(birth);
  adult.setFullYear(adult.getFullYear() + ADULT_AGE);
  return adult.getTime() > now.getTime();
}
