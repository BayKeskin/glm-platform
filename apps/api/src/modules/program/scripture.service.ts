import { ForbiddenException, Injectable } from '@nestjs/common';
import type {
  ScriptureAdminPage,
  ScriptureAdminQuery,
  ScriptureBody,
  ScriptureItem,
  SuggestionDecisionBody,
} from '@qlm/contracts';
import type { DB } from '@qlm/db';
import type { Kysely } from 'kysely';
import { apiError } from '../../core/api-error';
import { InjectDb } from '../../core/db.module';
import { AdminBase, uuid } from './admin-base';

/** K-19 ayet ve hadis kaynakları (F8). Düzeltme sürümlenir; doğrulama ikinci bir ilmî ekip üyesindendir. */
@Injectable()
export class ScriptureService {
  constructor(
    private readonly base: AdminBase,
    @InjectDb() private readonly db: Kysely<DB>,
  ) {}

  private async team(accountId: string) {
    const r = await this.base.need(accountId, 'board_member', 'coordinator', 'ustad');
    return { r, canEdit: r.theology, actor: { accountId, role: r.role } };
  }
  private async editor(accountId: string) {
    const t = await this.team(accountId);
    if (!t.canEdit) throw new ForbiddenException();
    return t.actor;
  }

  async page(accountId: string, q: ScriptureAdminQuery): Promise<ScriptureAdminPage> {
    const { canEdit } = await this.team(accountId);
    let qb = this.db
      .selectFrom('scripture_sources as s')
      .leftJoin('profiles as p', 'p.account_id', 's.verified_by')
      .select([
        's.id',
        's.kind',
        's.ref_label',
        's.language_code',
        's.content_text',
        's.translation_source',
        's.authenticity',
        's.verified_at',
        's.unusable_reason',
        's.version',
        'p.pen_name as verifier',
      ])
      .where('s.replaced_by', 'is', null);
    if (q.kind) qb = qb.where('s.kind', '=', q.kind);
    if (q.status === 'verified')
      qb = qb.where('s.verified_at', 'is not', null).where('s.unusable_reason', 'is', null);
    if (q.status === 'unverified')
      qb = qb.where('s.verified_at', 'is', null).where('s.unusable_reason', 'is', null);
    if (q.status === 'unusable') qb = qb.where('s.unusable_reason', 'is not', null);
    const items = await qb.orderBy('s.kind').orderBy('s.ref_label').execute();
    const sug = await this.db
      .selectFrom('scripture_suggestions as g')
      .innerJoin('profiles as p', 'p.account_id', 'g.suggested_by')
      .select([
        'g.id',
        'g.kind',
        'g.cited_ref',
        'g.quoted_text',
        'g.language_code',
        'g.created_at',
        'p.pen_name',
      ])
      .where('g.status', '=', 'open')
      .orderBy('g.created_at')
      .execute();
    return {
      canEdit,
      items: items.map(
        (s): ScriptureItem => ({
          id: s.id,
          kind: s.kind as 'quran' | 'hadith',
          refLabel: s.ref_label,
          languageCode: s.language_code,
          content: s.content_text,
          translationSource: s.translation_source,
          authenticity: s.authenticity,
          verified: !!s.verified_at,
          verifiedBy: s.verifier,
          unusableReason: s.unusable_reason,
          version: s.version,
        }),
      ),
      suggestions: sug.map((g) => ({
        id: g.id,
        kind: g.kind as 'quran' | 'hadith',
        citedRef: g.cited_ref,
        quotedText: g.quoted_text,
        languageCode: g.language_code,
        suggestedBy: g.pen_name,
        createdAt: new Date(g.created_at).toISOString(),
      })),
    };
  }

  private values(b: ScriptureBody) {
    return {
      kind: b.kind,
      ref_label: b.refLabel,
      language_code: b.languageCode,
      content_text: b.content,
      translation_source: b.translationSource,
      authenticity: b.kind === 'hadith' ? b.authenticity : null,
      unusable_reason: b.unusableReason,
    };
  }

  private dup(e: unknown): never {
    if (String((e as Error).message).includes('scripture_sources_current_idx'))
      throw apiError(409, 'conflict', 'Bu kaynak zaten kayıtlı. Listeden bulup düzeltin.');
    throw e;
  }

  async add(accountId: string, b: ScriptureBody) {
    const actor = await this.editor(accountId);
    try {
      await this.db.transaction().execute(async (trx) => {
        const s = await trx
          .insertInto('scripture_sources')
          .values({ ...this.values(b), created_by: accountId })
          .returning('id')
          .executeTakeFirstOrThrow();
        await this.base.audit(trx, actor, 'scripture.add', 'scripture_source', s.id, {
          new: { ref: b.refLabel },
        });
      });
    } catch (e) {
      this.dup(e);
    }
    return { ok: true as const };
  }

  /** Düzeltme yeni sürümdür: eski satır `replaced_by` ile kapanır, yeni sürüm yeniden doğrulama bekler. */
  async edit(accountId: string, id: string, b: ScriptureBody) {
    const actor = await this.editor(accountId);
    const cur = await this.db
      .selectFrom('scripture_sources')
      .selectAll()
      .where('id', '=', uuid(id))
      .where('replaced_by', 'is', null)
      .executeTakeFirst();
    if (!cur)
      throw apiError(
        404,
        'not_found',
        'Kaynak bulunamadı ya da yeni sürümü var. Listeyi yenileyin.',
      );
    try {
      await this.db.transaction().execute(async (trx) => {
        // Eşsiz dizin yalnızca güncel sürümleri kapsar: eski satır önce kendine bağlanıp dizinden çıkarılır.
        await trx
          .updateTable('scripture_sources')
          .set({ replaced_by: cur.id })
          .where('id', '=', cur.id)
          .execute();
        const next = await trx
          .insertInto('scripture_sources')
          .values({ ...this.values(b), version: cur.version + 1, created_by: accountId })
          .returning('id')
          .executeTakeFirstOrThrow();
        await trx
          .updateTable('scripture_sources')
          .set({ replaced_by: next.id })
          .where('id', '=', cur.id)
          .execute();
        // Alıntılar eski sürüme bağlı kalır; yeniden denetlenmez, yalnızca raporlanır.
        await this.base.audit(trx, actor, 'scripture.edit', 'scripture_source', next.id, {
          old: { id: cur.id, version: cur.version, content: cur.content_text },
          new: { version: cur.version + 1, content: b.content },
        });
      });
    } catch (e) {
      this.dup(e);
    }
    return { ok: true as const };
  }

  async verify(accountId: string, id: string) {
    const actor = await this.editor(accountId);
    const cur = await this.db
      .selectFrom('scripture_sources')
      .select(['id', 'created_by', 'verified_at', 'unusable_reason'])
      .where('id', '=', uuid(id))
      .where('replaced_by', 'is', null)
      .executeTakeFirst();
    if (!cur) throw apiError(404, 'not_found', 'Kaynak bulunamadı. Listeyi yenileyin.');
    if (cur.created_by === accountId)
      throw apiError(
        403,
        'forbidden',
        'Kendi eklediğiniz kaynağı doğrulayamazsınız. İlmî ekipten başka bir görevli doğrulamalı.',
      );
    await this.db.transaction().execute(async (trx) => {
      await trx
        .updateTable('scripture_sources')
        .set({ verified_by: accountId, verified_at: new Date() })
        .where('id', '=', cur.id)
        .execute();
      await this.base.audit(trx, actor, 'scripture.verify', 'scripture_source', cur.id);
    });
    return { ok: true as const };
  }

  async decide(accountId: string, id: string, b: SuggestionDecisionBody) {
    const actor = await this.editor(accountId);
    const g = await this.db
      .selectFrom('scripture_suggestions')
      .selectAll()
      .where('id', '=', uuid(id))
      .where('status', '=', 'open')
      .executeTakeFirst();
    if (!g)
      throw apiError(
        404,
        'not_found',
        'Öneri bulunamadı ya da karara bağlanmış. Listeyi yenileyin.',
      );
    if (b.decision === 'accept' && !b.translationSource)
      throw apiError(
        400,
        'validation',
        'Kabul için meal ya da çeviri kaynağı gerekir. Kaynağı yazıp yeniden deneyin.',
        {
          translationSource: 'Zorunlu.',
        },
      );
    try {
      await this.db.transaction().execute(async (trx) => {
        let sourceId: string | null = null;
        if (b.decision === 'accept') {
          const s = await trx
            .insertInto('scripture_sources')
            .values({
              kind: g.kind,
              ref_label: g.cited_ref,
              language_code: g.language_code,
              content_text: g.quoted_text,
              translation_source: b.translationSource,
              created_by: accountId,
            })
            .returning('id')
            .executeTakeFirstOrThrow();
          sourceId = s.id;
        }
        await trx
          .updateTable('scripture_suggestions')
          .set({
            status: b.decision === 'accept' ? 'accepted' : 'rejected',
            handled_by: accountId,
            handled_at: new Date(),
            source_id: sourceId,
          })
          .where('id', '=', g.id)
          .execute();
        await this.base.audit(
          trx,
          actor,
          `scripture.suggestion_${b.decision}`,
          'scripture_suggestion',
          g.id,
        );
      });
    } catch (e) {
      this.dup(e);
    }
    return { ok: true as const };
  }
}
