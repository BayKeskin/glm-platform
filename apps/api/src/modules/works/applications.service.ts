import { Injectable, NotFoundException } from '@nestjs/common';
import type {
  ApplicationPage,
  ApplicationStatus,
  ApplyBody,
  ApplyResponse,
  CraftRank,
  Ok,
  Publication,
} from '@qlm/contracts';
import type { DB } from '@qlm/db';
import { type Kysely, sql, type Transaction } from 'kysely';
import { apiError } from '../../core/api-error';
import { phase2Rules } from '../../core/phase2-rules';
import { WorksBase } from './works-base';

type Db = Kysely<DB> | Transaction<DB>;
const iso = (d: Date | string) => new Date(d).toISOString();
const YEAR_MS = 365 * 86_400_000;
const OPEN: ApplicationStatus[] = ['submitted', 'under_review'];

const tr = (v: unknown): string => {
  const o = (v ?? {}) as Record<string, string>;
  return o.tr ?? Object.values(o)[0] ?? '';
};

/** Hesabın bir daldaki kayıtları: tamamlanmış eser, ödül ya da kısa liste, kaldırılmamış yaptırım. */
export async function craftRecord(db: Db, accountId: string, craft: string, since?: Date) {
  const r = await sql<{ completed: string; awards: string; sanctions: string; works: string }>`
    SELECT
      (SELECT count(*) FROM works w JOIN genres g ON g.code = w.genre_code
         WHERE w.author_account_id = ${accountId} AND g.craft_code = ${craft} AND w.status = 'completed'
           AND (${since ?? null}::timestamptz IS NULL OR w.created_at >= ${since ?? null})) AS completed,
      (SELECT count(*) FROM works w JOIN genres g ON g.code = w.genre_code
         WHERE w.author_account_id = ${accountId} AND g.craft_code = ${craft} AND w.status <> 'draft'
           AND (${since ?? null}::timestamptz IS NULL OR w.created_at >= ${since ?? null})) AS works,
      (SELECT count(DISTINCT w.id) FROM works w JOIN genres g ON g.code = w.genre_code
         LEFT JOIN awards a ON a.work_id = w.id AND a.revoked_at IS NULL AND a.announced_at IS NOT NULL
         LEFT JOIN work_results r ON r.work_id = w.id AND r.shortlisted AND r.published_at IS NOT NULL
         WHERE w.author_account_id = ${accountId} AND g.craft_code = ${craft}
           AND (a.id IS NOT NULL OR r.work_id IS NOT NULL)) AS awards,
      (SELECT count(*) FROM sanctions s WHERE s.account_id = ${accountId} AND s.lifted_at IS NULL
           AND (${since ?? null}::timestamptz IS NULL OR s.starts_at >= ${since ?? null})) AS sanctions
  `.execute(db);
  const x = r.rows[0];
  return {
    completed: Number(x?.completed ?? 0),
    works: Number(x?.works ?? 0),
    awards: Number(x?.awards ?? 0),
    sanctions: Number(x?.sanctions ?? 0),
  };
}

/**
 * S-12 Yazarlar Bölümü ve terfi başvurusu (B10, B11). 18 yaş altı başvuramaz (Varsayım). Açık başvuru varken
 * ikincisi olmaz (veritabanı dizini); bir sezonda ret sonrası bir kez daha başvurulur (Varsayım). Yazarlar Bölümü
 * statüsü sezon sonuna kadardır; süresi dolan ve önceki yıl yaptırım almamış yazara tek adımlı yenileme sunulur.
 * Usta terfisinin ölçütleri bir öneridir ve sezon kurallarındadır; Üstad başvuruyla olunmaz.
 */
@Injectable()
export class ApplicationsService {
  constructor(private readonly base: WorksBase) {}

  private get db() {
    return this.base.db;
  }

  private async state(me: string) {
    const [author, season, crafts, held] = await Promise.all([
      this.base.author(me),
      this.base.currentSeason(),
      this.db
        .selectFrom('crafts')
        .selectAll()
        .where('is_open', '=', true)
        .orderBy('code')
        .execute(),
      this.db.selectFrom('account_crafts').selectAll().where('account_id', '=', me).execute(),
    ]);
    const rules = phase2Rules(season?.season.rules);
    const now = this.base.now();
    const out = [];
    for (const c of crafts) {
      const h = held.find((x) => x.craft_code === c.code);
      const valid = h && (!h.valid_until || new Date(h.valid_until) > now) ? h : null;
      const rank = (valid?.rank ?? null) as CraftRank | null;
      const target: CraftRank | null =
        rank === 'master' ? null : rank === 'producer' ? 'master' : 'producer';
      const rec = await craftRecord(this.db, me, c.code);
      const criteria =
        target === 'master'
          ? [
              {
                key: 'completed_works' as const,
                met: rec.completed >= rules.promotionMinCompleted,
                value: rec.completed,
                required: rules.promotionMinCompleted,
              },
              {
                key: 'award_or_shortlist' as const,
                met: rec.awards >= rules.promotionMinAwards,
                value: rec.awards,
                required: rules.promotionMinAwards,
              },
              {
                key: 'clean_record' as const,
                met: rec.sanctions === 0,
                value: rec.sanctions,
                required: 0,
              },
            ]
          : [];
      // Yenileme: Yazarlar Bölümü statüsü sona ermiş ve son bir yılda yaptırım yok
      const expired = h?.rank === 'producer' && !valid;
      const renewalOffered =
        expired &&
        (await craftRecord(this.db, me, c.code, new Date(now.getTime() - YEAR_MS))).sanctions === 0;
      const titles = ((c.rank_titles_i18n as Record<string, Record<string, string>>).tr ??
        {}) as Record<string, string>;
      out.push({
        code: c.code,
        name: tr(c.name_i18n),
        rank,
        rankTitle: rank ? (titles[rank] ?? null) : null,
        validUntil: valid?.valid_until ? iso(valid.valid_until) : null,
        target,
        criteria,
        renewalOffered,
      });
    }
    return { author, season, rules, crafts: out };
  }

  async page(me: string): Promise<ApplicationPage> {
    const st = await this.state(me);
    const rows = await this.db
      .selectFrom('rank_applications as r')
      .innerJoin('crafts as c', 'c.code', 'r.craft_code')
      .select([
        'r.id',
        'r.target_rank',
        'r.is_renewal',
        'r.status',
        'r.created_at',
        'r.decided_at',
        'r.decision_note',
        'r.season_id',
        'c.name_i18n',
        // Kurul görüş yazdıktan sonra geri çekilen başvuru sezon sınırına sayılır (Hocam'ın kararı).
        sql<boolean>`EXISTS (SELECT 1 FROM rank_application_reviews v
          WHERE v.application_id = r.id AND v.verdict IS NOT NULL)`.as('reviewed'),
      ])
      .where('r.account_id', '=', me)
      .orderBy('r.created_at', 'desc')
      .execute();
    const open = rows.find((r) => OPEN.includes(r.status as ApplicationStatus));
    const inSeason = st.season
      ? rows.filter(
          (r) => r.season_id === st.season?.season.id && (r.status !== 'withdrawn' || r.reviewed),
        ).length
      : 0;
    return {
      adult: st.author.age >= 18,
      openApplicationId: open?.id ?? null,
      seasonLimitReached: inSeason >= st.rules.applicationsPerSeason,
      crafts: st.crafts,
      history: rows.map((r) => ({
        id: r.id,
        craftName: tr(r.name_i18n),
        targetRank: r.target_rank as CraftRank,
        renewal: r.is_renewal,
        status: r.status as ApplicationStatus,
        createdAt: iso(r.created_at),
        decidedAt: r.decided_at ? iso(r.decided_at) : null,
        note: r.status === 'rejected' ? r.decision_note : null,
      })),
    };
  }

  async apply(me: string, b: ApplyBody): Promise<ApplyResponse> {
    const st = await this.state(me);
    if (st.author.status !== 'active')
      throw apiError(
        403,
        'account_inactive',
        'Hesabınız şu an başvuru yapamıyor. Hesap durumunuza bakın.',
      );
    if (st.author.age < 18)
      throw apiError(
        403,
        'minor',
        'Yazarlar Bölümü yetişkinler içindir. Herkesin Kalemi’nde yazmaya devam edebilirsiniz.',
      );
    const c = st.crafts.find((x) => x.code === b.craft);
    if (!c)
      throw apiError(400, 'validation', 'Dal bulunamadı. Listeden bir dal seçin.', {
        craft: 'Listeden seçin.',
      });
    if (b.renewal) {
      if (!c.renewalOffered || b.target !== 'producer')
        throw apiError(
          409,
          'renewal_unavailable',
          'Bu dalda yenileme sunulmuyor. Yeni başvuru yapabilirsiniz.',
        );
    } else if (c.target !== b.target) {
      throw apiError(
        409,
        'wrong_target',
        c.target === null
          ? 'Bu dalda en üst başvuru basamağındasınız. Üstad görevi koordinatör tarafından verilir.'
          : 'Bu dalda bir sonraki basamak farklı. Sayfayı yenileyip yeniden seçin.',
      );
    } else if (b.target === 'master' && c.criteria.some((x) => !x.met)) {
      throw apiError(
        409,
        'criteria_unmet',
        'Terfi ölçütleri henüz karşılanmadı. Eksik ölçütleri sayfada görebilirsiniz.',
      );
    }
    const page = await this.page(me);
    if (page.openApplicationId)
      throw apiError(
        409,
        'open_application',
        'Açık bir başvurunuz var. Sonuçlanmasını bekleyin ya da geri çekin.',
      );
    if (page.seasonLimitReached)
      throw apiError(
        409,
        'season_limit',
        'Bu sezon başvuru hakkınızı kullandınız. Gelecek sezon yeniden başvurabilirsiniz.',
      );
    const pubs: Publication[] = b.publications;
    try {
      const row = await this.db
        .insertInto('rank_applications')
        .values({
          account_id: me,
          craft_code: b.craft,
          target_rank: b.target,
          season_id: st.season?.season.id ?? null,
          resume_text: b.renewal ? '' : (b.resume ?? ''),
          sample_text: b.renewal ? null : b.sample,
          publications: JSON.stringify(b.renewal ? [] : pubs),
          is_renewal: b.renewal,
          truth_declared_at: new Date(),
        })
        .returning('id')
        .executeTakeFirstOrThrow();
      return { applicationId: row.id };
    } catch (e) {
      if ((e as { code?: string }).code === '23505')
        throw apiError(
          409,
          'open_application',
          'Açık bir başvurunuz var. Sonuçlanmasını bekleyin ya da geri çekin.',
        );
      throw e;
    }
  }

  async withdraw(me: string, id: string): Promise<Ok> {
    const r = await this.db
      .updateTable('rank_applications')
      .set({ status: 'withdrawn', withdrawn_at: new Date() })
      .where('id', '=', id)
      .where('account_id', '=', me)
      .where('status', 'in', OPEN)
      .returning('id')
      .executeTakeFirst();
    if (!r) throw new NotFoundException();
    return { ok: true };
  }
}
