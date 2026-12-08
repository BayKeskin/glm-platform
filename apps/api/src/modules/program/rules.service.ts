import { Injectable } from '@nestjs/common';
import type {
  FormulaBody,
  LockRulesBody,
  RulesBody,
  RulesPage,
  RulesPreview,
  SaveRulesBody,
  SeasonStatus,
} from '@qlm/contracts';
import type { DB } from '@qlm/db';
import type { Kysely } from 'kysely';
import { apiError } from '../../core/api-error';
import { InjectDb } from '../../core/db.module';
import { AdminBase } from './admin-base';

/** API alanı → seasons.rules anahtarı ve varsayılan. Kurallar koda gömülmez: varsayılan yalnızca boş sezon içindir. */
const KEYS: Record<keyof RulesBody, [string, number]> = {
  weeklyBreak: ['weekly_break', 1],
  maxMissedDays: ['max_missed_days', 3],
  minPartWords: ['min_part_words', 300],
  childWeeklyParts: ['child_weekly_parts', 2],
  childUntilAge: ['child_until_age', 14],
  typoFixHours: ['typo_fix_hours', 24],
  reviewTargetHours: ['review_target_hours', 6],
  reviewDueHours: ['review_due_hours', 24],
  participationSerial: ['participation_serial', 1],
  participationSingle: ['participation_single', 1],
  consistencyBonusPct: ['consistency_bonus_pct', 5],
  judgeDivergence: ['judge_divergence', 15],
};

export function readRules(raw: unknown): RulesBody {
  const r = (raw ?? {}) as Record<string, unknown>;
  return Object.fromEntries(
    (Object.entries(KEYS) as [keyof RulesBody, [string, number]][]).map(([k, [col, d]]) => [
      k,
      typeof r[col] === 'number' ? r[col] : d,
    ]),
  ) as RulesBody;
}

type FormulaRow = {
  w_verified_reads: unknown;
  w_votes: unknown;
  w_continuation: unknown;
  w_consistency: unknown;
  lookback_days: number;
  params: unknown;
};
export function readFormula(f: FormulaRow | undefined): FormulaBody {
  const p = (f?.params ?? {}) as Record<string, unknown>;
  return {
    wVerifiedReads: Number(f?.w_verified_reads ?? 0.35),
    wVotes: Number(f?.w_votes ?? 0.35),
    wContinuation: Number(f?.w_continuation ?? 0.2),
    wConsistency: Number(f?.w_consistency ?? 0.1),
    lookbackDays: f?.lookback_days ?? 7,
    likeWeight: typeof p.like_weight === 'number' ? p.like_weight : 0.5,
  };
}

/** K-05: sezon kuralları ve günlük liste formülü. Kilitlenince veritabanı da değişikliği reddeder. */
@Injectable()
export class RulesService {
  constructor(
    private readonly base: AdminBase,
    @InjectDb() private readonly db: Kysely<DB>,
  ) {}

  async page(accountId: string, seasonId: string): Promise<RulesPage> {
    const r = await this.base.need(accountId, 'coordinator', 'ustad');
    const s = await this.base.season(seasonId);
    const f = await this.db
      .selectFrom('ranking_formulas')
      .selectAll()
      .where('season_id', '=', s.id)
      .orderBy('version', 'desc')
      .executeTakeFirst();
    const prev = await this.db
      .selectFrom('seasons')
      .selectAll()
      .where('program_id', '=', s.program_id)
      .where('season_year', '<', s.season_year)
      .orderBy('season_year', 'desc')
      .executeTakeFirst();
    const pf = prev
      ? await this.db
          .selectFrom('ranking_formulas')
          .selectAll()
          .where('season_id', '=', prev.id)
          .orderBy('version', 'desc')
          .executeTakeFirst()
      : undefined;
    return {
      seasonId: s.id,
      seasonYear: s.season_year,
      seasonStatus: s.status as SeasonStatus,
      locked: !!s.rules_locked_at,
      lockedAt: s.rules_locked_at ? new Date(s.rules_locked_at).toISOString() : null,
      rules: readRules(s.rules),
      formula: readFormula(f),
      previous: prev
        ? { year: prev.season_year, rules: readRules(prev.rules), formula: readFormula(pf) }
        : null,
      canEdit: r.has('coordinator') && !s.rules_locked_at,
    };
  }

  async save(accountId: string, seasonId: string, b: SaveRulesBody) {
    const r = await this.base.need(accountId, 'coordinator');
    const actor = { accountId, role: r.role };
    const s = await this.base.season(seasonId);
    if (s.rules_locked_at)
      throw apiError(
        409,
        'rules_locked',
        'Kurallar dönem boyunca değiştirilemez. Değişiklik yalnızca sonraki sezonda yapılır.',
      );
    const sum =
      Math.round(
        (b.formula.wVerifiedReads +
          b.formula.wVotes +
          b.formula.wContinuation +
          b.formula.wConsistency) *
          1000,
      ) / 1000;
    if (sum !== 1)
      throw apiError(
        400,
        'validation',
        'Formül ağırlıklarının toplamı 1 olmalı. Değerleri düzeltip yeniden kaydedin.',
        {
          'formula.wVerifiedReads': 'Toplam 1 olmalı.',
        },
      );
    const next = { ...((s.rules ?? {}) as Record<string, unknown>) };
    for (const [k, [col]] of Object.entries(KEYS)) next[col] = b.rules[k as keyof RulesBody];
    await this.db.transaction().execute(async (trx) => {
      await trx
        .updateTable('seasons')
        .set({ rules: JSON.stringify(next) })
        .where('id', '=', s.id)
        .execute();
      const cur = await trx
        .selectFrom('ranking_formulas')
        .select(['id', 'params'])
        .where('season_id', '=', s.id)
        .orderBy('version', 'desc')
        .executeTakeFirst();
      const vals = {
        w_verified_reads: b.formula.wVerifiedReads,
        w_votes: b.formula.wVotes,
        w_continuation: b.formula.wContinuation,
        w_consistency: b.formula.wConsistency,
        lookback_days: b.formula.lookbackDays,
        params: JSON.stringify({
          ...((cur?.params ?? {}) as object),
          like_weight: b.formula.likeWeight,
        }),
      };
      if (cur)
        await trx.updateTable('ranking_formulas').set(vals).where('id', '=', cur.id).execute();
      else
        await trx
          .insertInto('ranking_formulas')
          .values({ ...vals, season_id: s.id, version: 1 })
          .execute();
      await this.base.audit(trx, actor, 'season.rules_update', 'season', s.id, {
        old: readRules(s.rules),
        new: b,
      });
    });
    return { ok: true as const };
  }

  async lock(accountId: string, seasonId: string, _b: LockRulesBody) {
    const r = await this.base.need(accountId, 'coordinator');
    const s = await this.base.season(seasonId);
    if (s.rules_locked_at) return { ok: true as const };
    const f = await this.db
      .selectFrom('ranking_formulas')
      .select('id')
      .where('season_id', '=', s.id)
      .executeTakeFirst();
    if (!f)
      throw apiError(
        409,
        'no_formula',
        'Kilitlemeden önce formülü kaydedin. Ağırlıklar olmadan sezon başlayamaz.',
      );
    await this.db.transaction().execute(async (trx) => {
      const now = new Date();
      await trx
        .updateTable('ranking_formulas')
        .set({ locked_at: now })
        .where('season_id', '=', s.id)
        .where('locked_at', 'is', null)
        .execute();
      await trx
        .updateTable('seasons')
        .set({ rules_locked_at: now })
        .where('id', '=', s.id)
        .execute();
      await this.base.audit(trx, { accountId, role: r.role }, 'season.lock_rules', 'season', s.id, {
        new: readRules(s.rules),
      });
    });
    return { ok: true as const };
  }

  /** Kamuya açık açıklama: okurun anlayacağı düz cümleler; sayılar kayıtlı kurallardan gelir. */
  async preview(accountId: string, seasonId: string): Promise<RulesPreview> {
    await this.base.need(accountId, 'coordinator', 'ustad');
    const s = await this.base.season(seasonId);
    const f = await this.db
      .selectFrom('ranking_formulas')
      .selectAll()
      .where('season_id', '=', s.id)
      .orderBy('version', 'desc')
      .executeTakeFirst();
    const r = readRules(s.rules);
    const fm = readFormula(f);
    const pct = (n: number) => `%${Math.round(n * 100)}`;
    return {
      lines: [
        `Günlük liste dört bileşenden hesaplanır: gerçek okuma ${pct(fm.wVerifiedReads)}, okur oyu ${pct(fm.wVotes)}, bir sonraki bölüme devam ${pct(fm.wContinuation)}, düzenli yayın ${pct(fm.wConsistency)}.`,
        `Hesap son ${fm.lookbackDays} günün verisine bakar. Listeyi kimse elle değiştiremez.`,
        `Bir bölüm en az ${r.minPartWords} kelime olmalıdır; daha kısa bölüm o günün puanına sayılmaz.`,
        `Üst üste ${r.maxMissedDays} gün bölüm gelmezse eser günlük listeden çıkar; haftada ${r.weeklyBreak} gün ara hakkı vardır.`,
        `Düzenli yayın yapan esere %${r.consistencyBonusPct} ek puan verilir.`,
        `Bir bölümü yayımlandıktan sonra ${r.typoFixHours} saat içinde yazım düzeltmesi yapılabilir.`,
        `Editör bölümü hedefte ${r.reviewTargetHours}, en geç ${r.reviewDueHours} saatte sonuçlandırır.`,
        `Bu kurallar sezon boyunca değişmez.`,
      ],
    };
  }
}
