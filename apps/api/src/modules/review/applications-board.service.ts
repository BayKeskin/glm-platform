import { Injectable, NotFoundException } from '@nestjs/common';
import type {
  ApplicationReviewItem,
  ApplicationsBoard,
  ApplicationVerdictBody,
  CraftRank,
  Ok,
  Publication,
} from '@qlm/contracts';
import { apiError } from '../../core/api-error';
import { phase2Rules } from '../../core/phase2-rules';
import { NotifyService } from '../notify/notify.service';
import { craftRecord } from '../works/applications.service';
import { ReviewBase } from './review-base';

const iso = (d: Date | string) => new Date(d).toISOString();
const YEAR_MS = 365 * 86_400_000;
const tr = (v: unknown): string => {
  const o = (v ?? {}) as Record<string, string>;
  return o.tr ?? Object.values(o)[0] ?? '';
};

/**
 * Y-13 başvuru değerlendirme (B10, B11). Yazarlar Bölümü başvurularına başvuru kurulu bakar; Usta terfisine kurul ya
 * da o dalın Üstad'ı. Üye kendi başvurusunu göremez; başvuranı tanıyan üye çekilir. Diğer üyelerin görüşü, üye kendi
 * görüşünü yazdıktan sonra açılır. Aynı yöndeki görüşler kuruldaki eşiğe (`application_quorum`) ulaşınca karar
 * kesinleşir: kabulde basamak verilir (Yazarlar Bölümü statüsü sezon sonuna kadar), retta gerekçe başvurana gider.
 */
@Injectable()
export class ApplicationsBoardService {
  constructor(
    private readonly base: ReviewBase,
    private readonly notify: NotifyService,
  ) {}

  private get db() {
    return this.base.db;
  }

  /** Üyenin bakabileceği dallar ve basamaklar. */
  private async scope(me: string) {
    const rows = await this.base.roles(me);
    const board = rows.some((r) => r.role === 'applications_board');
    const ustad = await this.db
      .selectFrom('staff_roles')
      .select('craft_code')
      .where('account_id', '=', me)
      .where('role', '=', 'ustad')
      .where('revoked_at', 'is', null)
      .execute();
    if (!board && !ustad.length)
      throw apiError(403, 'forbidden', 'Başvuruları başvuru kurulu değerlendirir.');
    return {
      board,
      /** Üstad yalnızca Usta terfisine, kendi dalında (dal kapsamı boşsa bütün dallarda) bakar. */
      canSee: (craft: string, target: string) =>
        board ||
        (target === 'master' && ustad.some((u) => u.craft_code === null || u.craft_code === craft)),
    };
  }

  private async open(me: string) {
    const sc = await this.scope(me);
    const rows = await this.db
      .selectFrom('rank_applications as r')
      .innerJoin('crafts as c', 'c.code', 'r.craft_code')
      .innerJoin('profiles as p', 'p.account_id', 'r.account_id')
      .select([
        'r.id',
        'r.account_id',
        'r.craft_code',
        'r.target_rank',
        'r.is_renewal',
        'r.resume_text',
        'r.publications',
        'r.sample_text',
        'r.created_at',
        'r.status',
        'r.season_id',
        'c.name_i18n',
        'p.pen_name',
      ])
      .where('r.status', 'in', ['submitted', 'under_review'])
      // Kendi başvurusunu değerlendiremez (Üstad'ın terfisi de dahil): başka üyeye kalır.
      .where('r.account_id', '!=', me)
      .orderBy('r.created_at')
      .execute();
    // Başvuranla çıkar çatışması beyan eden üye o başvuruyu görmez (kendiliğinden çekilmiş sayılır).
    const conflicts = new Set(
      (
        await this.db
          .selectFrom('conflict_declarations')
          .select('subject_account_id')
          .where('declarer_account_id', '=', me)
          .where('reason', '!=', 'none')
          .where('subject_account_id', 'is not', null)
          .execute()
      ).map((c) => c.subject_account_id),
    );
    return {
      sc,
      rows: rows.filter(
        (r) => sc.canSee(r.craft_code, r.target_rank) && !conflicts.has(r.account_id),
      ),
    };
  }

  async list(me: string): Promise<ApplicationsBoard> {
    const { rows } = await this.open(me);
    const season = await this.base.season();
    const quorum = phase2Rules(await this.rulesOf(season.id)).applicationQuorum;
    const ids = rows.map((r) => r.id);
    const ops = ids.length
      ? await this.db
          .selectFrom('rank_application_reviews as v')
          .innerJoin('profiles as p', 'p.account_id', 'v.reviewer_account_id')
          .select([
            'v.application_id',
            'v.reviewer_account_id',
            'v.verdict',
            'v.note',
            'v.recused',
            'p.pen_name',
          ])
          .where('v.application_id', 'in', ids)
          .orderBy('v.created_at')
          .execute()
      : [];
    const items: ApplicationReviewItem[] = [];
    for (const r of rows) {
      const mineRow = ops.find((o) => o.application_id === r.id && o.reviewer_account_id === me);
      if (mineRow?.recused) continue;
      const rec = await craftRecord(this.db, r.account_id, r.craft_code);
      const last = r.is_renewal
        ? await craftRecord(this.db, r.account_id, r.craft_code, new Date(Date.now() - YEAR_MS))
        : null;
      const done = !!mineRow;
      items.push({
        id: r.id,
        craftName: tr(r.name_i18n),
        targetRank: r.target_rank as CraftRank,
        renewal: r.is_renewal,
        penName: r.pen_name,
        createdAt: iso(r.created_at),
        // Yıllık yenilemede yalnızca önceki yılın özeti gösterilir.
        resume: r.is_renewal ? null : r.resume_text,
        publications: r.is_renewal ? [] : ((r.publications ?? []) as Publication[]),
        sample: r.is_renewal ? null : r.sample_text,
        history: {
          completedWorks: rec.completed,
          awards: rec.awards,
          sanctions: rec.sanctions,
          lastYear: last
            ? { works: last.works, completed: last.completed, sanctions: last.sanctions }
            : null,
        },
        opinions: ops
          .filter((o) => o.application_id === r.id && (done || o.reviewer_account_id === me))
          .map((o) => ({
            penName: o.pen_name,
            verdict: (o.verdict as 'approve' | 'reject' | null) ?? null,
            note: o.note,
            recused: o.recused,
            mine: o.reviewer_account_id === me,
          })),
        mineDone: done,
      });
    }
    return { quorum, items };
  }

  private async rulesOf(seasonId: string | null) {
    if (!seasonId) return {};
    const s = await this.db
      .selectFrom('seasons')
      .select('rules')
      .where('id', '=', seasonId)
      .executeTakeFirst();
    return s?.rules ?? {};
  }

  private async target(me: string, id: string) {
    const { rows } = await this.open(me);
    const r = rows.find((x) => x.id === id);
    if (!r) throw new NotFoundException();
    return r;
  }

  async recuse(me: string, id: string): Promise<Ok> {
    const r = await this.target(me, id);
    const prev = await this.db
      .selectFrom('rank_application_reviews')
      .select('verdict')
      .where('application_id', '=', r.id)
      .where('reviewer_account_id', '=', me)
      .executeTakeFirst();
    if (prev?.verdict)
      throw apiError(409, 'already_voted', 'Görüşünüzü kaydettiniz; artık çekilemezsiniz.');
    await this.db
      .insertInto('rank_application_reviews')
      .values({ application_id: r.id, reviewer_account_id: me, recused: true })
      .onConflict((oc) => oc.doNothing())
      .execute();
    return { ok: true };
  }

  async verdict(me: string, id: string, b: ApplicationVerdictBody): Promise<Ok> {
    const r = await this.target(me, id);
    const season = await this.base.season();
    const quorum = phase2Rules(await this.rulesOf(season.id)).applicationQuorum;
    const decided = await this.db.transaction().execute(async (trx) => {
      const app = await trx
        .selectFrom('rank_applications')
        .select(['status'])
        .where('id', '=', r.id)
        .forUpdate()
        .executeTakeFirstOrThrow();
      if (!['submitted', 'under_review'].includes(app.status))
        throw apiError(
          409,
          'closed',
          'Bu başvuru sonuçlandı ya da geri çekildi. Sayfayı yenileyin.',
        );
      const ins = await trx
        .insertInto('rank_application_reviews')
        .values({ application_id: r.id, reviewer_account_id: me, verdict: b.verdict, note: b.note })
        .onConflict((oc) => oc.doNothing())
        .returning('application_id')
        .executeTakeFirst();
      if (!ins)
        throw apiError(
          409,
          'already_voted',
          'Bu başvuru için görüşünüzü zaten kaydettiniz ya da çekildiniz.',
        );
      await trx
        .updateTable('rank_applications')
        .set({ status: 'under_review' })
        .where('id', '=', r.id)
        .execute();
      const ops = await trx
        .selectFrom('rank_application_reviews')
        .select(['verdict', 'note'])
        .where('application_id', '=', r.id)
        .where('recused', '=', false)
        .execute();
      const yes = ops.filter((o) => o.verdict === 'approve').length;
      const no = ops.filter((o) => o.verdict === 'reject');
      const outcome = yes >= quorum ? 'approved' : no.length >= quorum ? 'rejected' : null;
      if (!outcome) return null;
      const now = new Date();
      const note =
        outcome === 'rejected'
          ? no
              .map((o) => o.note)
              .filter(Boolean)
              .join(' ')
          : null;
      await trx
        .updateTable('rank_applications')
        .set({ status: outcome, decided_by: me, decided_at: now, decision_note: note })
        .where('id', '=', r.id)
        .execute();
      if (outcome === 'approved') {
        // Yazarlar Bölümü statüsü sezon sonuna kadar geçerlidir; Usta basamağı süresizdir.
        const s = r.season_id
          ? await trx
              .selectFrom('seasons')
              .select(['season_year', 'results_at'])
              .where('id', '=', r.season_id)
              .executeTakeFirst()
          : null;
        const until =
          r.target_rank === 'producer'
            ? (s?.results_at ??
              new Date(`${s?.season_year ?? now.getUTCFullYear()}-12-31T23:59:59Z`))
            : null;
        await trx
          .insertInto('account_crafts')
          .values({
            account_id: r.account_id,
            craft_code: r.craft_code,
            rank: r.target_rank as CraftRank,
            granted_by: me,
            granted_at: now,
            valid_until: until,
          })
          .onConflict((oc) =>
            oc.columns(['account_id', 'craft_code']).doUpdateSet({
              rank: r.target_rank as CraftRank,
              granted_by: me,
              granted_at: now,
              valid_until: until,
            }),
          )
          .execute();
      }
      await trx
        .insertInto('audit_log')
        .values({
          actor_account_id: me,
          actor_role: 'applications_board',
          action: `rank_application.${outcome}`,
          subject_type: 'rank_application',
          subject_id: r.id,
          new_data: JSON.stringify({ craft: r.craft_code, target: r.target_rank, quorum }),
          reason: note,
        })
        .execute();
      return outcome;
    });
    if (decided)
      await this.notify.notifyDecision(
        r.account_id,
        'application',
        { outcome: decided, craft: tr(r.name_i18n) },
        `application:${r.id}:${decided}`,
      );
    return { ok: true };
  }
}
