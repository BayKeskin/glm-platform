import { randomInt } from 'node:crypto';
import { ForbiddenException, Injectable, NotFoundException } from '@nestjs/common';
import {
  type AccuracyVerdictBody,
  type AdminRound,
  type AssignmentState,
  type DistributeResponse,
  isChildLevelCode,
  type Ok,
  type PanelBody,
  type ReasonBody,
  type ReassignBody,
  type RecusalDecisionBody,
  type RoundBlocker,
  type RoundBody,
  type RoundsPage,
} from '@qlm/contracts';
import type { DB } from '@qlm/db';
import { sql, type Transaction } from 'kysely';
import { apiError } from '../../core/api-error';
import { decryptNullable } from '../../core/field-crypto';
import { type Actor, uuid } from '../program/admin-base';
import { ACTIVE, JudgingBase } from './judging-base';
import { combineJudges } from './results';

type Trx = Transaction<DB>;
const iso = (d: Date | string) => new Date(d).toISOString();

const GENRE_LETTER: Record<string, string> = {
  story: 'T',
  essay: 'D',
  poem: 'S',
  letter: 'M',
  question: 'Q',
};
const LEVEL_LETTER: Record<string, string> = { primary: 'I', middle: 'O', high: 'L', adult: 'Y' };

/**
 * K-09 hakem turu yönetimi (E3, E4). Turlar kategori ve aşama başınadır. Kod-eser eşleşmesi yalnızca
 * koordinatöre gösterilir; Üstad turu izler. Her yazma işlemi denetim kaydına düşer.
 */
@Injectable()
export class RoundsService {
  constructor(private readonly base: JudgingBase) {}

  private get db() {
    return this.base.db;
  }

  private async access(me: string, write = true) {
    const r = await this.base.admin.need(me, 'coordinator', 'ustad', 'board_member');
    const broad = r.has('coordinator') || r.has('ustad');
    if (!broad && !(r.theology && !write)) throw new ForbiddenException();
    if (write && !r.has('coordinator'))
      throw apiError(
        403,
        'forbidden',
        'Hakem turlarını yalnızca koordinatör yönetir. Koordinatöre başvurun.',
      );
    return {
      actor: { accountId: me, role: r.role } as Actor,
      coordinator: r.has('coordinator'),
      broad,
      theology: r.theology,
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
        'c.language_code',
        's.status as season_status',
      ])
      .where('c.id', '=', uuid(id))
      .executeTakeFirst();
    if (!c) throw new NotFoundException();
    return c;
  }

  private async round(id: string) {
    const r = await this.db
      .selectFrom('judging_rounds as r')
      .innerJoin('categories as c', 'c.id', 'r.category_id')
      .selectAll('r')
      .select(['c.genre_code', 'c.level_code', 'c.language_code'])
      .where('r.id', '=', uuid(id))
      .executeTakeFirst();
    if (!r) throw new NotFoundException();
    return r;
  }

  /** Uygun eser: kategoride, tamamlanmış, yarışmada (E3: tamamlanmamış, yarışma dışı, çıkarılmış eser kod almaz). */
  private eligibleWorks(db: Trx | typeof this.db, categoryId: string) {
    return db
      .selectFrom('works')
      .select(['id', 'author_account_id', 'title'])
      .where('category_id', '=', categoryId)
      .where('status', '=', 'completed')
      .where('is_noncompeting', '=', false)
      .execute();
  }

  // ---------------------------------------------------------------- sayfa
  async page(me: string, seasonId: string): Promise<RoundsPage> {
    const a = await this.access(me, false);
    const s = await this.base.admin.season(seasonId);
    const cats = await this.db
      .selectFrom('categories')
      .select(['id', 'genre_code', 'level_code', 'section', 'language_code'])
      .where('season_id', '=', s.id)
      .where('is_open', '=', true)
      .orderBy('genre_code')
      .orderBy('level_code')
      .execute();
    const signed = await this.base.signedSet(this.db, s.id);
    const loads = await this.base.loads(this.db, s.id);
    const judges = await this.base.judgesOf(this.db, s.id);
    const out: RoundsPage['categories'] = [];
    for (const c of cats) {
      const [works, codes, panel, rounds] = await Promise.all([
        this.eligibleWorks(this.db, c.id),
        this.db
          .selectFrom('blind_codes as b')
          .innerJoin('works as w', 'w.id', 'b.work_id')
          .select(['b.blind_code', 'w.title', 'b.identity_hits'])
          .where('w.category_id', '=', c.id)
          .orderBy('b.blind_code')
          .execute(),
        this.db
          .selectFrom('final_panel_members as f')
          .innerJoin('profiles as p', 'p.account_id', 'f.account_id')
          .select(['f.account_id', 'p.pen_name'])
          .where('f.category_id', '=', c.id)
          .orderBy('p.pen_name')
          .execute(),
        this.db
          .selectFrom('judging_rounds')
          .selectAll()
          .where('category_id', '=', c.id)
          .orderBy('stage', 'desc')
          .execute(),
      ]);
      const peds = await this.base.pedagogues(
        this.db,
        panel.map((p) => p.account_id),
      );
      const child = isChildLevelCode(c.level_code);
      const list: AdminRound[] = [];
      for (const r of rounds)
        list.push(await this.roundView(r, { child, panel, peds, signed, codes: codes.length }));
      out.push({
        categoryId: c.id,
        genre: c.genre_code as RoundsPage['categories'][number]['genre'],
        level: c.level_code as RoundsPage['categories'][number]['level'],
        section: c.section,
        childLevel: child,
        eligibleWorks: works.length,
        codes: codes.length,
        panel: panel.map((p) => ({ penName: p.pen_name, pedagogue: peds.has(p.account_id) })),
        rounds: list,
        codeMap: a.coordinator
          ? codes.map((x) => ({
              blindCode: x.blind_code,
              title: x.title,
              identityHits: x.identity_hits,
            }))
          : null,
      });
    }
    const flags =
      a.theology || a.broad
        ? await this.db
            .selectFrom('judge_scores as s')
            .innerJoin('judge_assignments as a', 'a.id', 's.assignment_id')
            .innerJoin('judging_rounds as r', 'r.id', 'a.round_id')
            .select(['a.id', 'a.blind_code', 's.accuracy_error_note', 's.accuracy_verdict'])
            .where('r.season_id', '=', s.id)
            .where('s.serious_accuracy_error', '=', true)
            .where('a.status', '=', 'submitted')
            .orderBy('a.blind_code')
            .execute()
        : [];
    return {
      seasonId: s.id,
      seasonYear: s.season_year,
      isCoordinator: a.coordinator,
      isTheology: a.theology,
      categories: a.broad ? out : [],
      judges: a.broad
        ? judges.map((j) => ({
            penName: j.pen_name,
            signed: signed.has(j.account_id),
            load: loads.get(j.account_id) ?? 0,
          }))
        : [],
      accuracyFlags: flags.map((f) => ({
        assignmentId: f.id,
        blindCode: f.blind_code,
        note: f.accuracy_error_note ?? '',
        verdict: (f.accuracy_verdict as 'confirmed' | 'dismissed' | null) ?? null,
      })),
    };
  }

  private async roundView(
    r: {
      id: string;
      stage: string;
      status: string;
      judges_per_work: number;
      divergence_threshold: unknown;
      shortlist_size: number | null;
      opens_at: Date | string | null;
      closes_at: Date | string | null;
      category_id: string;
    },
    ctx: {
      child: boolean;
      panel: { account_id: string }[];
      peds: Set<string>;
      signed: Set<string>;
      codes: number;
    },
  ): Promise<AdminRound> {
    const rows = await this.db
      .selectFrom('judge_assignments as a')
      .innerJoin('profiles as p', 'p.account_id', 'a.judge_account_id')
      .leftJoin('judge_scores as s', 's.assignment_id', 'a.id')
      .select([
        'a.id',
        'a.blind_code',
        'a.status',
        'a.is_tiebreak',
        'a.judge_account_id',
        'a.recusal_reason',
        'a.recusal_note',
        'a.recusal_requested_at',
        'p.pen_name',
        's.locked_at',
      ])
      .where('a.round_id', '=', r.id)
      .orderBy('a.blind_code')
      .execute();
    const active = rows.filter((x) => (ACTIVE as readonly string[]).includes(x.status));
    const judges = new Set(active.map((x) => x.judge_account_id));
    const submitted = active.filter((x) => x.status === 'submitted' && x.locked_at).length;
    const st = (x: (typeof rows)[number]): AssignmentState =>
      x.recusal_requested_at
        ? 'recusal_pending'
        : x.status === 'submitted' && x.locked_at
          ? 'submitted'
          : x.status === 'assigned'
            ? 'not_started'
            : 'in_progress';
    const blockers = await this.blockers(r, ctx, active.length);
    return {
      roundId: r.id,
      stage: r.stage as AdminRound['stage'],
      status: r.status as AdminRound['status'],
      judgesPerWork: r.judges_per_work,
      threshold: Number(r.divergence_threshold),
      shortlistSize: r.shortlist_size,
      opensAt: r.opens_at ? iso(r.opens_at) : null,
      closesAt: r.closes_at ? iso(r.closes_at) : null,
      works: new Set(active.map((x) => x.blind_code)).size,
      judges: judges.size,
      signed: [...judges].filter((j) => ctx.signed.has(j)).length,
      assignments: active.length,
      submitted,
      completionPct: active.length ? Math.round((submitted * 100) / active.length) : 0,
      tiebreaks: active.filter((x) => x.is_tiebreak).length,
      recusals: rows.filter((x) => x.status === 'recused' || x.recusal_requested_at).length,
      blockers,
      assignmentList: active.map((x) => ({
        assignmentId: x.id,
        blindCode: x.blind_code,
        judge: x.pen_name,
        state: st(x),
        tiebreak: x.is_tiebreak,
        locked: !!x.locked_at,
        recusalReason: x.recusal_requested_at ? x.recusal_reason : null,
        recusalNote: x.recusal_requested_at ? x.recusal_note : null,
      })),
    };
  }

  private async blockers(
    r: { id: string; stage: string; category_id: string; judges_per_work: number },
    ctx: {
      child: boolean;
      panel: { account_id: string }[];
      peds: Set<string>;
      signed: Set<string>;
      codes: number;
    },
    assignments: number,
  ): Promise<RoundBlocker[]> {
    const out: RoundBlocker[] = [];
    if (ctx.child && ![...ctx.peds].length) out.push('no_pedagogue');
    if (r.stage === 'preliminary') {
      if (ctx.codes === 0) out.push('no_codes');
      if (assignments === 0) out.push('not_distributed');
    } else {
      if (ctx.panel.length < 3 || ctx.panel.length > 5) out.push('panel_size');
      const pre = await this.db
        .selectFrom('judging_rounds')
        .select('status')
        .where('category_id', '=', r.category_id)
        .where('stage', '=', 'preliminary')
        .executeTakeFirst();
      if (pre?.status !== 'locked') out.push('prelim_not_locked');
      else if (assignments === 0) out.push('not_distributed');
      if (ctx.panel.some((p) => !ctx.signed.has(p.account_id))) out.push('unsigned_judges');
    }
    return out;
  }

  // ---------------------------------------------------------------- ayarlar
  async save(me: string, b: RoundBody): Promise<Ok> {
    const a = await this.access(me);
    const c = await this.category(b.categoryId);
    const existing = await this.db
      .selectFrom('judging_rounds')
      .select(['id', 'status'])
      .where('category_id', '=', c.id)
      .where('stage', '=', b.stage)
      .executeTakeFirst();
    if (existing && existing.status !== 'planned' && existing.status !== 'open')
      throw apiError(
        409,
        'round_locked',
        'Kilitli turun ayarları değişmez. Gerekirse itiraz sonrası yeniden hesaplayın.',
      );
    if (existing?.status === 'open') {
      // Açık turda yalnızca kapanış uzatılabilir
      await this.db
        .updateTable('judging_rounds')
        .set({ closes_at: new Date(b.closesAt) })
        .where('id', '=', existing.id)
        .execute();
    } else {
      const vals = {
        judges_per_work: b.judgesPerWork,
        divergence_threshold: b.threshold,
        shortlist_size: b.shortlistSize,
        opens_at: new Date(b.opensAt),
        closes_at: new Date(b.closesAt),
      };
      if (existing)
        await this.db
          .updateTable('judging_rounds')
          .set(vals)
          .where('id', '=', existing.id)
          .execute();
      else
        await this.db
          .insertInto('judging_rounds')
          .values({ ...vals, season_id: c.season_id, category_id: c.id, stage: b.stage })
          .execute();
    }
    await this.base.admin.audit(this.db, a.actor, 'judging.round_save', 'category', c.id, {
      new: b,
    });
    return { ok: true };
  }

  async panel(me: string, categoryId: string, b: PanelBody): Promise<Ok> {
    const a = await this.access(me);
    const c = await this.category(categoryId);
    const pens = [...new Set(b.members)];
    const rows = await this.db
      .selectFrom('profiles')
      .select(['account_id', 'pen_name'])
      .where('pen_name', 'in', pens)
      .execute();
    const judges = new Set(
      (await this.base.judgesOf(this.db, c.season_id)).map((j) => j.account_id),
    );
    const bad = pens.filter((p) => !rows.some((r) => r.pen_name === p && judges.has(r.account_id)));
    if (bad.length)
      throw apiError(
        422,
        'not_judge',
        `Bu rumuzların bu sezonda hakem görevi yok: ${bad.join(', ')}. Önce K-06'dan hakem görevi verin.`,
        { members: 'not_judge' },
      );
    const fin = await this.db
      .selectFrom('judging_rounds')
      .select('status')
      .where('category_id', '=', c.id)
      .where('stage', '=', 'final')
      .executeTakeFirst();
    if (fin && fin.status !== 'planned')
      throw apiError(
        409,
        'final_started',
        'Final turu başladı; kurul üyeleri değişmez. Gerekirse yeniden atama yapın.',
      );
    await this.db.transaction().execute(async (trx) => {
      // Planlı finalde kuruldan çıkan üyenin önceki dağıtımdan kalan ataması da düşer; yoksa final açılınca
      // kurulda olmayan biri puan verir. Planlı turda puan ya da taslak yazılamaz (J-03 planlı turu açmaz).
      if (fin)
        await trx
          .deleteFrom('judge_assignments')
          .where('round_id', 'in', (eb) =>
            eb
              .selectFrom('judging_rounds')
              .select('id')
              .where('category_id', '=', c.id)
              .where('stage', '=', 'final')
              .where('status', '=', 'planned'),
          )
          .where('judge_account_id', 'not in', rows.length ? rows.map((r) => r.account_id) : [c.id])
          .execute();
      await trx.deleteFrom('final_panel_members').where('category_id', '=', c.id).execute();
      await trx
        .insertInto('final_panel_members')
        .values(rows.map((r) => ({ category_id: c.id, account_id: r.account_id, added_by: me })))
        .execute();
      await this.base.admin.audit(trx, a.actor, 'judging.panel', 'category', c.id, { new: pens });
    });
    return { ok: true };
  }

  // ---------------------------------------------------------------- kodlar
  /** Uygun eserlere kör kod üretir; metinde rumuz ya da (yetişkinde) ad geçen yerleri sayar. Yeniden çağrı yalnızca eksiği tamamlar. */
  async codes(me: string, categoryId: string): Promise<Ok> {
    const a = await this.access(me);
    const c = await this.category(categoryId);
    const prefix = `${GENRE_LETTER[c.genre_code] ?? 'X'}${LEVEL_LETTER[c.level_code] ?? 'X'}`;
    await this.db.transaction().execute(async (trx) => {
      const works = await this.eligibleWorks(trx, c.id);
      const have = new Set(
        works.length
          ? (
              await trx
                .selectFrom('blind_codes')
                .select('work_id')
                .where(
                  'work_id',
                  'in',
                  works.map((w) => w.id),
                )
                .execute()
            ).map((r) => r.work_id)
          : [],
      );
      for (const w of works) {
        if (have.has(w.id)) continue;
        const p = await trx
          .selectFrom('profiles')
          .select(['pen_name', 'real_name', 'show_real_name'])
          .where('account_id', '=', w.author_account_id)
          .executeTakeFirst();
        const names = [p?.pen_name, safeName(p?.real_name ?? null, w.author_account_id)].filter(
          (x): x is string => !!x && x.length >= 3,
        );
        const texts = await trx
          .selectFrom('work_parts as wp')
          .innerJoin('part_revisions as r', 'r.id', 'wp.published_revision_id')
          .select('r.body_text')
          .where('wp.work_id', '=', w.id)
          .where('wp.status', '=', 'published')
          .execute();
        const hits = texts.reduce(
          (n, t) => n + names.reduce((m, nm) => m + countOf(t.body_text ?? '', nm), 0),
          0,
        );
        for (let i = 0; i < 20; i++) {
          const code = `${prefix}-${String(randomInt(0, 10000)).padStart(4, '0')}`;
          const ok = await trx
            .insertInto('blind_codes')
            .values({ work_id: w.id, blind_code: code, identity_hits: hits })
            .onConflict((oc) => oc.doNothing())
            .returning('blind_code')
            .executeTakeFirst();
          if (ok) break;
        }
      }
      await this.base.admin.audit(trx, a.actor, 'judging.codes', 'category', c.id, {
        new: { works: works.length },
      });
    });
    return { ok: true };
  }

  // ---------------------------------------------------------------- dağıtım
  /** Ön elemede her kod en az N hakeme; finalde kısa listedeki her kod bütün kurul üyelerine. */
  async distribute(me: string, roundId: string): Promise<DistributeResponse> {
    const a = await this.access(me);
    const r = await this.round(roundId);
    if (r.status === 'locked')
      throw apiError(409, 'round_locked', 'Kilitli turda dağıtım yapılmaz. Yeni bir tur açın.');
    let assigned = 0;
    let short = 0;
    await this.db.transaction().execute(async (trx) => {
      if (r.stage === 'preliminary') {
        const codes = await trx
          .selectFrom('blind_codes as b')
          .innerJoin('works as w', 'w.id', 'b.work_id')
          .select('b.blind_code')
          .where('w.category_id', '=', r.category_id)
          .where('w.status', '=', 'completed')
          .where('w.is_noncompeting', '=', false)
          .execute();
        if (!codes.length)
          throw apiError(409, 'no_codes', 'Henüz kod üretilmedi. Önce "Kodları üret"i çalıştırın.');
        for (const { blind_code } of codes) {
          const have = await trx
            .selectFrom('judge_assignments')
            .select((eb) => eb.fn.countAll<string>().as('n'))
            .where('round_id', '=', r.id)
            .where('blind_code', '=', blind_code)
            .where('is_tiebreak', '=', false)
            .where('status', 'in', [...ACTIVE])
            .executeTakeFirstOrThrow();
          let need = r.judges_per_work - Number(have.n);
          if (need <= 0) continue;
          const cands = await this.base.candidates(trx, {
            roundId: r.id,
            seasonId: r.season_id,
            blindCode: blind_code,
            language: r.language_code,
            genre: r.genre_code,
          });
          for (const j of cands) {
            if (need <= 0) break;
            await trx
              .insertInto('judge_assignments')
              .values({ round_id: r.id, judge_account_id: j.account_id, blind_code })
              .execute();
            need--;
            assigned++;
          }
          short += need;
        }
      } else {
        const pre = await trx
          .selectFrom('judging_rounds')
          .select(['id', 'status'])
          .where('category_id', '=', r.category_id)
          .where('stage', '=', 'preliminary')
          .executeTakeFirst();
        if (pre?.status !== 'locked')
          throw apiError(
            409,
            'prelim_not_locked',
            'Ön eleme kilitlenmeden final dağıtılmaz. Önce ön elemeyi kilitleyin.',
          );
        const list = await this.shortlist(trx, pre.id, r.shortlist_size ?? 10);
        if (!list.length)
          throw apiError(
            409,
            'no_shortlist',
            'Kısa listeye giren eser yok. Ön eleme puanlarını kontrol edin.',
          );
        const panel = await trx
          .selectFrom('final_panel_members')
          .select('account_id')
          .where('category_id', '=', r.category_id)
          .execute();
        if (panel.length < 3 || panel.length > 5)
          throw apiError(
            409,
            'panel_size',
            'Final kurulu 3 ile 5 üye arasında olmalı. Kurul üyelerini kaydedin.',
          );
        // Kurul üyesi kısa listedeki bir eserin yazarıysa ya da yazarla çatışma beyan ettiyse final dağıtılmaz:
        // finalde her üye her esere puan verdiğinden çatışan üye çıkarılıp yerine başkası konmalı.
        const clash = await this.panelConflicts(
          trx,
          r.season_id,
          list,
          panel.map((m) => m.account_id),
        );
        if (clash.length)
          throw apiError(
            409,
            'panel_conflict',
            `${clash.length} kurul üyesi kısa listedeki bir eserin yazarı ya da yazarıyla çatışma beyan etmiş. Kurulu değiştirip yeniden dağıtın.`,
          );
        for (const code of list)
          for (const m of panel) {
            const ins = await trx
              .insertInto('judge_assignments')
              .values({ round_id: r.id, judge_account_id: m.account_id, blind_code: code })
              .onConflict((oc) => oc.doNothing())
              .returning('id')
              .executeTakeFirst();
            if (ins) assigned++;
          }
      }
      await this.base.admin.audit(trx, a.actor, 'judging.distribute', 'judging_round', r.id, {
        new: { assigned, short },
      });
    });
    if (short > 0)
      await this.base.tellCoordinators(
        { event: 'short', count: String(short) },
        `short:${r.id}:${Date.now()}`,
      );
    return { assigned, short };
  }

  /** Kısa listedeki eserlerin yazarı olan ya da yazarla çatışma beyan etmiş kurul üyeleri. */
  private async panelConflicts(
    db: Trx,
    seasonId: string,
    codes: string[],
    members: string[],
  ): Promise<string[]> {
    if (!codes.length || !members.length) return [];
    const authors = (
      await db
        .selectFrom('blind_codes as b')
        .innerJoin('works as w', 'w.id', 'b.work_id')
        .select('w.author_account_id')
        .where('b.blind_code', 'in', codes)
        .execute()
    ).map((x) => x.author_account_id);
    const declared = await db
      .selectFrom('conflict_declarations')
      .select('declarer_account_id')
      .where('declarer_account_id', 'in', members)
      .where('subject_account_id', 'in', authors)
      .where((eb) => eb.or([eb('season_id', 'is', null), eb('season_id', '=', seasonId)]))
      .execute();
    const bad = new Set(declared.map((d) => d.declarer_account_id));
    for (const m of members) if (authors.includes(m)) bad.add(m);
    return [...bad];
  }

  /**
   * Kısa liste: kilitli ön eleme puanı en yüksek N kod (birleşik hakem puanı; doğrulanmış doğruluk hatası olan
   * eser dışarıda). Eşitlikte içerik doğruluğu ortalaması, sonra kod.
   */
  async shortlist(db: Trx | typeof this.db, prelimId: string, size: number): Promise<string[]> {
    const rows = await db
      .selectFrom('judge_assignments as a')
      .innerJoin('judge_scores as s', 's.assignment_id', 'a.id')
      .select([
        'a.blind_code',
        's.weighted_total',
        's.accuracy',
        's.serious_accuracy_error',
        's.accuracy_verdict',
      ])
      .where('a.round_id', '=', prelimId)
      .where('a.status', '=', 'submitted')
      .where('s.locked_at', 'is not', null)
      .execute();
    const by = new Map<string, { t: number[]; acc: number[]; bad: boolean }>();
    for (const x of rows) {
      const e = by.get(x.blind_code) ?? { t: [], acc: [], bad: false };
      e.t.push(Number(x.weighted_total));
      e.acc.push(Number(x.accuracy));
      if (x.serious_accuracy_error && x.accuracy_verdict === 'confirmed') e.bad = true;
      by.set(x.blind_code, e);
    }
    return [...by.entries()]
      .filter(([, e]) => !e.bad)
      .map(([code, e]) => ({
        code,
        score: combineJudges(e.t) ?? 0,
        acc: combineJudges(e.acc) ?? 0,
      }))
      .sort((x, y) => y.score - x.score || y.acc - x.acc || x.code.localeCompare(y.code))
      .slice(0, size)
      .map((x) => x.code);
  }

  async open(me: string, roundId: string): Promise<Ok> {
    const a = await this.access(me);
    const r = await this.round(roundId);
    if (r.status !== 'planned')
      throw apiError(
        409,
        'not_planned',
        'Bu tur zaten açıldı. Ayarları değiştirmek için turu izleyin.',
      );
    const season = await this.base.admin.season(r.season_id);
    if (season.status !== 'judging')
      throw apiError(
        409,
        'not_judging',
        'Turlar değerlendirme döneminde açılır. Okur dönemi bitince sezonu K-02’den ilerletin.',
      );
    const page = await this.page(me, r.season_id);
    const cat = page.categories.find((c) => c.categoryId === r.category_id);
    const view = cat?.rounds.find((x) => x.roundId === r.id);
    const blockers = view?.blockers ?? [];
    if (blockers.length)
      throw apiError(409, blockers[0] as string, blockerMessage(blockers[0] as RoundBlocker));
    // Yeterli hakem: her kod istenen sayıda hakeme atanmış olmalı
    if (r.stage === 'preliminary' && view) {
      const under = await this.db
        .selectFrom('judge_assignments')
        .select(['blind_code', (eb) => eb.fn.countAll<string>().as('n')])
        .where('round_id', '=', r.id)
        .where('status', 'in', [...ACTIVE])
        .groupBy('blind_code')
        .execute();
      if (under.length < (cat?.codes ?? 0) || under.some((u) => Number(u.n) < r.judges_per_work))
        throw apiError(409, 'not_enough_judges', blockerMessage('not_enough_judges'));
    }
    await this.db.transaction().execute(async (trx) => {
      await trx
        .updateTable('judging_rounds')
        .set({ status: 'open' })
        .where('id', '=', r.id)
        .execute();
      await this.base.admin.audit(trx, a.actor, 'judging.open', 'judging_round', r.id);
    });
    const judges = await this.db
      .selectFrom('judge_assignments')
      .select('judge_account_id')
      .distinct()
      .where('round_id', '=', r.id)
      .execute();
    for (const j of judges)
      await this.base.notify.notifyDecision(
        j.judge_account_id,
        'judging',
        { event: 'opened' },
        `open:${r.id}:${j.judge_account_id}`,
      );
    return { ok: true };
  }

  async remind(me: string, roundId: string): Promise<Ok> {
    const a = await this.access(me);
    const r = await this.round(roundId);
    if (r.status !== 'open')
      throw apiError(409, 'not_open', 'Hatırlatma yalnızca açık turda gönderilir.');
    const rows = await this.db
      .selectFrom('judge_assignments')
      .select(['id', 'judge_account_id'])
      .where('round_id', '=', r.id)
      .where('status', 'in', ['assigned', 'in_progress'])
      .execute();
    const now = this.base.now();
    for (const j of new Set(rows.map((x) => x.judge_account_id)))
      await this.base.notify.notifyDecision(
        j,
        'judging',
        { event: 'reminder' },
        `remind:${r.id}:${j}:${now.toISOString().slice(0, 10)}`,
      );
    if (rows.length)
      await this.db
        .updateTable('judge_assignments')
        .set({ reminded_at: now })
        .where(
          'id',
          'in',
          rows.map((x) => x.id),
        )
        .execute();
    await this.base.admin.audit(this.db, a.actor, 'judging.remind', 'judging_round', r.id, {
      new: { assignments: rows.length },
    });
    return { ok: true };
  }

  /** Turu kapat ve kilitle: bütün etkin atamalar gönderilmiş olmalı; finalde bütün üyeler tutanağı onaylamış olmalı. */
  async lock(me: string, roundId: string, b: ReasonBody): Promise<Ok> {
    const a = await this.access(me);
    const r = await this.round(roundId);
    if (r.status !== 'open') throw apiError(409, 'not_open', 'Yalnızca açık tur kilitlenir.');
    const open = await this.db
      .selectFrom('judge_assignments as a')
      .leftJoin('judge_scores as s', 's.assignment_id', 'a.id')
      .select(['a.id', 'a.judge_account_id', 'a.status', 's.locked_at', 'a.recusal_requested_at'])
      .where('a.round_id', '=', r.id)
      .where('a.status', 'in', [...ACTIVE])
      .execute();
    const missing = open.filter(
      (x) => !(x.status === 'submitted' && x.locked_at) || x.recusal_requested_at,
    );
    if (missing.length)
      throw apiError(
        409,
        'scores_missing',
        `${missing.length} atama henüz gönderilmedi ya da çekilme onayı bekliyor. Hatırlatma gönderin ya da yeniden atayın.`,
      );
    const pending = await this.db
      .selectFrom('judge_scores as s')
      .innerJoin('judge_assignments as a', 'a.id', 's.assignment_id')
      .select('a.id')
      .where('a.round_id', '=', r.id)
      .where('a.status', '=', 'submitted')
      .where('s.serious_accuracy_error', '=', true)
      .where('s.accuracy_verdict', 'is', null)
      .execute();
    if (pending.length)
      throw apiError(
        409,
        'accuracy_pending',
        'Doğruluk hatası işaretli puanlar ilmî ekibin doğrulamasını bekliyor. Doğrulama bitince kilitleyin.',
      );
    let noAward = false;
    if (r.stage === 'final') {
      const members = new Set(open.map((x) => x.judge_account_id));
      const mins = await this.db
        .selectFrom('final_minutes')
        .select(['account_id', 'no_award'])
        .where('round_id', '=', r.id)
        .execute();
      if ([...members].some((m) => !mins.some((x) => x.account_id === m)))
        throw apiError(
          409,
          'minutes_missing',
          'Bütün kurul üyeleri tutanağı onaylamadan final kilitlenmez.',
        );
      noAward = mins.length > 0 && mins.every((x) => x.no_award);
    }
    await this.db.transaction().execute(async (trx) => {
      await trx
        .updateTable('judging_rounds')
        .set({ status: 'locked', locked_at: this.base.now(), locked_by: me, no_award: noAward })
        .where('id', '=', r.id)
        .execute();
      await this.base.admin.audit(trx, a.actor, 'judging.lock', 'judging_round', r.id, {
        new: { noAward },
        reason: b.reason,
      });
    });
    return { ok: true };
  }

  // ---------------------------------------------------------------- atama düzeltmeleri
  /**
   * Atamayı başka hakeme aktarır (çekilme, süre, elle düzeltme). Eski atama `reassigned` olur; puanı varsa
   * sayılmaz. `to` boşsa iş yükü en az uygun hakem.
   */
  async replace(
    assignmentId: string,
    toAccount: string | null,
    trxIn?: Trx,
  ): Promise<string | null> {
    const run = async (trx: Trx) => {
      const a = await trx
        .selectFrom('judge_assignments as a')
        .innerJoin('judging_rounds as r', 'r.id', 'a.round_id')
        .innerJoin('categories as c', 'c.id', 'r.category_id')
        .select([
          'a.id',
          'a.round_id',
          'a.blind_code',
          'a.is_tiebreak',
          'a.status',
          'r.season_id',
          'r.stage',
          'r.category_id',
          'c.language_code',
          'c.genre_code',
        ])
        .where('a.id', '=', assignmentId)
        .executeTakeFirstOrThrow();
      if (a.status !== 'recused')
        await trx
          .updateTable('judge_assignments')
          .set({ status: 'reassigned' })
          .where('id', '=', a.id)
          .execute();
      const cands = await this.base.candidates(trx, {
        roundId: a.round_id,
        seasonId: a.season_id,
        blindCode: a.blind_code,
        language: a.language_code,
        genre: a.genre_code,
      });
      // Finalde puanı yalnızca kurul verir: yerine geçecek kişi kurul üyesi olmalı (kurul dışından iş yükü en
      // az hakem seçilmez). Üyeler zaten her esere atandığından çoğu zaman aday çıkmaz; çekilen üyenin puanı
      // sayılmaz ve final kalan üyelerle sürer.
      const panel =
        a.stage === 'final'
          ? new Set(
              (
                await trx
                  .selectFrom('final_panel_members')
                  .select('account_id')
                  .where('category_id', '=', a.category_id)
                  .execute()
              ).map((m) => m.account_id),
            )
          : null;
      const pool = panel ? cands.filter((c) => panel.has(c.account_id)) : cands;
      const pick = toAccount ? pool.find((c) => c.account_id === toAccount) : pool[0];
      if (!pick) return null;
      const ins = await trx
        .insertInto('judge_assignments')
        .values({
          round_id: a.round_id,
          judge_account_id: pick.account_id,
          blind_code: a.blind_code,
          is_tiebreak: a.is_tiebreak,
          replaces_assignment_id: a.id,
        })
        .returning('id')
        .executeTakeFirstOrThrow();
      return ins.id;
    };
    const id = trxIn ? await run(trxIn) : await this.db.transaction().execute(run);
    if (!id)
      await this.base.tellCoordinators({ event: 'short', count: '1' }, `short:${assignmentId}`);
    return id;
  }

  async reassign(me: string, assignmentId: string, b: ReassignBody): Promise<Ok> {
    const a = await this.access(me);
    const row = await this.assignment(assignmentId);
    if (row.round_status === 'locked')
      throw apiError(409, 'round_locked', 'Kilitli turda atama değişmez.');
    let to: string | null = null;
    if (b.toPenName) {
      const p = await this.db
        .selectFrom('profiles')
        .select('account_id')
        .where('pen_name', '=', b.toPenName)
        .executeTakeFirst();
      if (!p)
        throw apiError(422, 'unknown_pen_name', 'Bu rumuzda hakem yok. Rumuzu kontrol edin.', {
          toPenName: 'unknown',
        });
      to = p.account_id;
    }
    await this.db.transaction().execute(async (trx) => {
      const id = await this.replace(row.id, to, trx);
      if (!id)
        throw apiError(
          409,
          'no_candidate',
          row.stage === 'final'
            ? 'Finalde yerine yalnızca kurul üyesi geçer; uygun üye yok. Çekilen üyenin puanı sayılmadan final kalan üyelerle sürer.'
            : 'Bu eser için uygun hakem bulunamadı (beyan, çatışma ya da mevcut atama). Yeni hakem görevlendirin.',
        );
      await this.base.admin.audit(trx, a.actor, 'judging.reassign', 'judge_assignment', row.id, {
        new: { to: id },
        reason: b.reason,
      });
    });
    return { ok: true };
  }

  private async assignment(id: string) {
    const r = await this.db
      .selectFrom('judge_assignments as a')
      .innerJoin('judging_rounds as r', 'r.id', 'a.round_id')
      .leftJoin('judge_scores as s', 's.assignment_id', 'a.id')
      .select([
        'a.id',
        'a.status',
        'a.blind_code',
        'a.judge_account_id',
        'a.recusal_requested_at',
        'a.round_id',
        'r.status as round_status',
        'r.stage',
        's.locked_at',
        's.serious_accuracy_error',
      ])
      .where('a.id', '=', uuid(id))
      .executeTakeFirst();
    if (!r) throw new NotFoundException();
    return r;
  }

  /** Puan kilidini aç: tur kapanmadan, gerekçeyle; hakem yeniden gönderir (E4). */
  async unlock(me: string, assignmentId: string, b: ReasonBody): Promise<Ok> {
    const a = await this.access(me);
    const row = await this.assignment(assignmentId);
    if (row.round_status !== 'open')
      throw apiError(409, 'round_locked', 'Tur kapandıktan sonra puan kilidi açılmaz.');
    if (!row.locked_at) throw apiError(409, 'not_locked', 'Bu puan zaten kilitli değil.');
    await this.db.transaction().execute(async (trx) => {
      await trx
        .updateTable('judge_scores')
        .set({ locked_at: null })
        .where('assignment_id', '=', row.id)
        .execute();
      await trx
        .updateTable('judge_assignments')
        .set({ status: 'in_progress' })
        .where('id', '=', row.id)
        .execute();
      // Finalde puan değişecekse kurul tutanağını o puanı görerek onaylamış olamaz: onaylar düşer
      if (row.stage === 'final')
        await trx.deleteFrom('final_minutes').where('round_id', '=', row.round_id).execute();
      await this.base.admin.audit(trx, a.actor, 'judging.unlock', 'judge_assignment', row.id, {
        reason: b.reason,
      });
    });
    await this.base.notify.notifyDecision(
      row.judge_account_id,
      'judging',
      { event: 'unlocked', blindCode: row.blind_code },
      `unlock:${row.id}:${Date.now()}`,
    );
    return { ok: true };
  }

  /** Puan gönderildikten sonraki çekilme isteğini onayla (puan sayılmaz, eser yeniden atanır) ya da reddet. */
  async recusal(me: string, assignmentId: string, b: RecusalDecisionBody): Promise<Ok> {
    const a = await this.access(me);
    const row = await this.assignment(assignmentId);
    if (!row.recusal_requested_at)
      throw apiError(409, 'no_request', 'Bu atama için bekleyen çekilme isteği yok.');
    if (row.round_status === 'locked')
      throw apiError(409, 'round_locked', 'Kilitli turda atama değişmez.');
    await this.db.transaction().execute(async (trx) => {
      if (b.approve) {
        await trx
          .updateTable('judge_assignments')
          .set({ status: 'recused', recusal_requested_at: null, recusal_decided_by: me })
          .where('id', '=', row.id)
          .execute();
        await this.replace(row.id, null, trx);
      } else
        await trx
          .updateTable('judge_assignments')
          .set({ recusal_requested_at: null, recusal_decided_by: me })
          .where('id', '=', row.id)
          .execute();
      await this.base.admin.audit(
        trx,
        a.actor,
        b.approve ? 'judging.recusal_approve' : 'judging.recusal_reject',
        'judge_assignment',
        row.id,
        {
          reason: b.reason,
        },
      );
    });
    return { ok: true };
  }

  /** İlmî ekip (ilahiyat uzmanlığı olan kurul üyesi) doğruluk hatası işaretini doğrular. */
  async accuracy(me: string, assignmentId: string, b: AccuracyVerdictBody): Promise<Ok> {
    const r = await this.base.admin.need(me, 'board_member');
    if (!r.theology)
      throw apiError(
        403,
        'forbidden',
        'Doğruluk hatasını yalnızca ilmî ekip doğrular. Kurul üyelerine başvurun.',
      );
    const row = await this.assignment(assignmentId);
    if (!row.serious_accuracy_error || !row.locked_at)
      throw apiError(409, 'no_flag', 'Bu puanda doğrulanacak bir doğruluk hatası işareti yok.');
    // Kilitli turun kısa listesi ve sonucu bu karara dayanır; sonradan değişirse ön eleme yeniden açılmadan
    // sonuç kayar. Kilitten sonra ortaya çıkan hata kurul dosyasıyla (E6) ele alınır.
    if (row.round_status === 'locked')
      throw apiError(
        409,
        'round_locked',
        'Tur kilitlendi; doğrulama artık değişmez. Yeni bir bulgu varsa kurul dosyası açın.',
      );
    if (row.judge_account_id === me)
      throw apiError(
        403,
        'own_flag',
        'Kendi işaretinizi doğrulayamazsınız. Başka bir ilmî ekip üyesine bırakın.',
      );
    await this.db.transaction().execute(async (trx) => {
      await trx
        .updateTable('judge_scores')
        .set({
          accuracy_verdict: b.verdict,
          accuracy_verified_by: me,
          accuracy_verified_at: this.base.now(),
        })
        .where('assignment_id', '=', row.id)
        .execute();
      await this.base.admin.audit(
        trx,
        { accountId: me, role: 'board_member' },
        'judging.accuracy',
        'judge_assignment',
        row.id,
        {
          new: { verdict: b.verdict },
          reason: b.note,
        },
      );
    });
    return { ok: true };
  }

  /**
   * İki ön eleme puanı eşikten fazla ayrışırsa eser üçüncü hakeme gider (E4). Uygun hakem yoksa koordinatöre
   * bildirilir. Aynı esere ikinci kez üçüncü hakem atanmaz.
   */
  async checkDivergence(roundId: string, code: string, threshold: number): Promise<void> {
    await this.db.transaction().execute(async (trx) => {
      await sql`select pg_advisory_xact_lock(hashtext(${`${roundId}:${code}`}))`.execute(trx);
      const rows = await trx
        .selectFrom('judge_assignments as a')
        .innerJoin('judge_scores as s', 's.assignment_id', 'a.id')
        .select(['a.is_tiebreak', 's.weighted_total'])
        .where('a.round_id', '=', roundId)
        .where('a.blind_code', '=', code)
        .where('a.status', '=', 'submitted')
        .where('s.locked_at', 'is not', null)
        .execute();
      const regular = rows.filter((r) => !r.is_tiebreak).map((r) => Number(r.weighted_total));
      if (regular.length < 2) return;
      if (Math.max(...regular) - Math.min(...regular) <= threshold) return;
      const tb = await trx
        .selectFrom('judge_assignments')
        .select('id')
        .where('round_id', '=', roundId)
        .where('blind_code', '=', code)
        .where('is_tiebreak', '=', true)
        .executeTakeFirst();
      if (tb) return;
      const r = await trx
        .selectFrom('judging_rounds as r')
        .innerJoin('categories as c', 'c.id', 'r.category_id')
        .select(['r.season_id', 'c.language_code', 'c.genre_code'])
        .where('r.id', '=', roundId)
        .executeTakeFirstOrThrow();
      const cands = await this.base.candidates(trx, {
        roundId,
        seasonId: r.season_id,
        blindCode: code,
        language: r.language_code,
        genre: r.genre_code,
      });
      const pick = cands[0];
      if (!pick) {
        await this.base.tellCoordinators(
          { event: 'tiebreak_short', blindCode: code },
          `tb:${roundId}:${code}`,
        );
        return;
      }
      await trx
        .insertInto('judge_assignments')
        .values({
          round_id: roundId,
          judge_account_id: pick.account_id,
          blind_code: code,
          is_tiebreak: true,
        })
        .execute();
      await this.base.notify.notifyDecision(
        pick.account_id,
        'judging',
        { event: 'tiebreak' },
        `tb:${roundId}:${code}`,
      );
    });
  }
}

function safeName(stored: string | null, accountId: string): string | null {
  try {
    return decryptNullable(stored, accountId);
  } catch {
    return null;
  }
}

function countOf(text: string, needle: string): number {
  const n = needle.toLocaleLowerCase('tr');
  return n ? text.toLocaleLowerCase('tr').split(n).length - 1 : 0;
}

function blockerMessage(b: RoundBlocker): string {
  switch (b) {
    case 'no_codes':
      return 'Henüz kod üretilmedi. Önce "Kodları üret"i çalıştırın.';
    case 'not_distributed':
      return 'Eserler hakemlere dağıtılmadı. Önce "Dağıt"ı çalıştırın.';
    case 'no_pedagogue':
      return 'Çocuk düzeyinde final kurulunda pedagog ya da öğretmen yok. Kurula pedagog üye ekleyin.';
    case 'panel_size':
      return 'Final kurulu 3 ile 5 üye arasında olmalı. Kurul üyelerini kaydedin.';
    case 'not_enough_judges':
      return 'Her esere yeterli hakem atanamadı. Yeni hakem görevlendirin ya da kapanış tarihini uzatın.';
    case 'prelim_not_locked':
      return 'Ön eleme kilitlenmeden final açılmaz. Önce ön elemeyi kilitleyin.';
    case 'no_shortlist':
      return 'Kısa listeye giren eser yok. Ön eleme puanlarını kontrol edin.';
    case 'unsigned_judges':
      return 'Kurul üyelerinden biri beyanı imzalamadı. İmzalayınca turu açın.';
  }
}
