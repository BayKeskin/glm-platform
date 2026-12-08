import { ForbiddenException, Injectable } from '@nestjs/common';
import type { DeclarationBody, DeclarationPage, DeclarationSearch, Ok } from '@qlm/contracts';
import { apiError } from '../../core/api-error';
import { JudgingBase } from './judging-base';
import { readCriteriaWeights } from './results';

/**
 * J-01 çıkar çatışması beyanı (E3). Beyan sezon başınadır: tanınan katılımcılar rumuzla ayrı satır, "başka
 * çatışmam yok" satırı imzadır. İmza olmadan atama yapılmaz ve hakem eser göremez. Gizlilik taahhüdü zorunludur.
 */
@Injectable()
export class DeclarationService {
  constructor(private readonly base: JudgingBase) {}

  async judge(me: string) {
    const roles = await this.base.admin.roles(me);
    if (!roles.some((r) => r.role === 'judge')) throw new ForbiddenException();
  }

  async page(me: string): Promise<DeclarationPage> {
    await this.judge(me);
    const s = await this.base.judgingSeason();
    if (!s)
      return {
        seasonId: null,
        seasonYear: null,
        signedAt: null,
        weights: readCriteriaWeights({}),
        conflicts: [],
      };
    const [at, rows] = await Promise.all([
      this.base.signedAt(this.base.db, me, s.id),
      this.base.db
        .selectFrom('conflict_declarations as d')
        .innerJoin('profiles as p', 'p.account_id', 'd.subject_account_id')
        .select(['p.pen_name', 'd.reason'])
        .where('d.declarer_account_id', '=', me)
        .where('d.season_id', '=', s.id)
        .where('d.reason', '!=', 'none')
        .orderBy('p.pen_name')
        .execute(),
    ]);
    return {
      seasonId: s.id,
      seasonYear: s.season_year,
      signedAt: at ? at.toISOString() : null,
      weights: readCriteriaWeights(s.rules),
      conflicts: rows.map((r) => ({
        penName: r.pen_name,
        reason: r.reason as DeclarationPage['conflicts'][number]['reason'],
      })),
    };
  }

  /** Sezonda eseri olan katılımcılar arasında rumuzla arama (gerçek ad şifreli olduğundan aranmaz). */
  async search(me: string, q: string): Promise<DeclarationSearch> {
    await this.judge(me);
    const s = await this.base.judgingSeason();
    if (!s) return { items: [] };
    const like = `%${q.replace(/[%_\\]/g, (c) => `\\${c}`)}%`;
    const rows = await this.base.db
      .selectFrom('profiles as p')
      .select('p.pen_name')
      .where('p.pen_name', 'ilike', like)
      .where((eb) =>
        eb.exists(
          eb
            .selectFrom('works as w')
            .select('w.id')
            .whereRef('w.author_account_id', '=', 'p.account_id')
            .where('w.season_id', '=', s.id),
        ),
      )
      .orderBy('p.pen_name')
      .limit(20)
      .execute();
    return { items: rows.map((r) => ({ penName: r.pen_name })) };
  }

  async sign(me: string, b: DeclarationBody): Promise<Ok> {
    await this.judge(me);
    const s = await this.base.judgingSeason();
    if (!s)
      throw apiError(
        409,
        'no_season',
        'Değerlendirmeye açık bir sezon yok. Koordinatör turu açınca yeniden deneyin.',
      );
    const pens = [...new Set(b.conflicts.map((c) => c.penName))];
    const found = pens.length
      ? await this.base.db
          .selectFrom('profiles')
          .select(['account_id', 'pen_name'])
          .where('pen_name', 'in', pens)
          .execute()
      : [];
    const missing = pens.filter((p) => !found.some((f) => f.pen_name === p));
    if (missing.length)
      throw apiError(
        422,
        'unknown_pen_name',
        `Bu rumuzlar bulunamadı: ${missing.join(', ')}. Aramadan seçip yeniden imzalayın.`,
      );
    let late = 0;
    await this.base.db.transaction().execute(async (trx) => {
      // Beyan yenilenebilir: o sezonun önceki satırları yerine yenisi yazılır (eklenen çatışma silinmez).
      const existing = await trx
        .selectFrom('conflict_declarations')
        .select(['subject_account_id'])
        .where('declarer_account_id', '=', me)
        .where('season_id', '=', s.id)
        .execute();
      const have = new Set(existing.map((e) => e.subject_account_id));
      for (const c of b.conflicts) {
        const id = found.find((f) => f.pen_name === c.penName)?.account_id as string;
        if (have.has(id)) continue;
        await trx
          .insertInto('conflict_declarations')
          .values({
            declarer_account_id: me,
            subject_account_id: id,
            season_id: s.id,
            reason: c.reason,
          })
          .execute();
        have.add(id);
        // Atanmış eserin yazarıyla çatışma sonradan beyan edildi: atama çekilmeye döner
        await trx
          .updateTable('judge_assignments')
          .set({ status: 'recused', recusal_reason: 'known_author' })
          .where('judge_account_id', '=', me)
          .where('status', 'in', ['assigned', 'in_progress'])
          .where('blind_code', 'in', (eb) =>
            eb
              .selectFrom('blind_codes as b')
              .innerJoin('works as w', 'w.id', 'b.work_id')
              .select('b.blind_code')
              .where('w.author_account_id', '=', id),
          )
          .execute();
        // Puanı zaten gönderilmişse kendiliğinden düşmez: koordinatör onayı bekleyen çekilmeye döner (J-04 ile
        // aynı yol); onaylanmadan tur kilitlenmez, böylece çatışan hakemin puanı sessizce sonuca girmez.
        const flagged = await trx
          .updateTable('judge_assignments')
          .set({
            recusal_reason: 'known_author',
            recusal_note: 'Beyan sonradan yenilendi.',
            recusal_requested_at: this.base.now(),
          })
          .where('judge_account_id', '=', me)
          .where('status', '=', 'submitted')
          .where('recusal_requested_at', 'is', null)
          .where('round_id', 'in', (eb) =>
            eb.selectFrom('judging_rounds').select('id').where('status', '!=', 'locked'),
          )
          .where('blind_code', 'in', (eb) =>
            eb
              .selectFrom('blind_codes as b')
              .innerJoin('works as w', 'w.id', 'b.work_id')
              .select('b.blind_code')
              .where('w.author_account_id', '=', id),
          )
          .returning('id')
          .execute();
        late += flagged.length;
      }
      if (!have.has(null))
        await trx
          .insertInto('conflict_declarations')
          .values({
            declarer_account_id: me,
            subject_account_id: null,
            season_id: s.id,
            reason: 'none',
          })
          .execute();
    });
    if (late)
      await this.base.tellCoordinators(
        { event: 'recusal', count: String(late) },
        `declaration:${me}:${this.base.now().toISOString()}`,
      );
    return { ok: true };
  }
}
