import { Injectable } from '@nestjs/common';
import type {
  DraftSaved,
  LegalDraft,
  LegalDraftBody,
  LegalKind,
  LegalPage,
  LegalPublishBody,
} from '@qlm/contracts';
import type { DB } from '@qlm/db';
import type { Kysely } from 'kysely';
import { apiError } from '../../core/api-error';
import { InjectDb } from '../../core/db.module';
import { AdminBase, uuid } from './admin-base';

const iso = (d: Date) => new Date(d).toISOString();

/** K-17 hukuki metinler (F5). Yayımlanan sürüm değişmez; düzeltme yeni sürümdür. */
@Injectable()
export class LegalService {
  constructor(
    private readonly base: AdminBase,
    @InjectDb() private readonly db: Kysely<DB>,
  ) {}

  private staff(accountId: string) {
    return this.base.need(accountId, 'legal_officer', 'coordinator', 'ustad');
  }

  async page(accountId: string): Promise<LegalPage> {
    const r = await this.staff(accountId);
    const docs = await this.db
      .selectFrom('legal_documents')
      .selectAll()
      .orderBy('kind')
      .orderBy('effective_from', 'desc')
      .execute();
    const active = Number(
      (
        await this.db
          .selectFrom('accounts')
          .select((eb) => eb.fn.countAll<string>().as('n'))
          .where('status', '=', 'active')
          .executeTakeFirstOrThrow()
      ).n,
    );
    const counts = await this.db
      .selectFrom('consents')
      .select(['document_id', (eb) => eb.fn.count<string>('account_id').distinct().as('n')])
      .where('revoked_at', 'is', null)
      .groupBy('document_id')
      .execute();
    const byDoc = new Map(counts.map((c) => [c.document_id, Number(c.n)]));
    const drafts = await this.db
      .selectFrom('legal_drafts')
      .selectAll()
      .orderBy('created_at', 'desc')
      .execute();
    const season = await this.base.currentSeason();
    const now = new Date();
    return {
      documents: docs.map((d) => ({
        id: d.id,
        kind: d.kind as LegalKind,
        version: d.version,
        languageCode: d.language_code,
        regionCode: d.region_code,
        title: d.title,
        effectiveFrom: iso(d.effective_from),
        changeSummary: d.change_summary,
        acceptedPct:
          new Date(d.effective_from) > now || !active
            ? null
            : Math.min(100, Math.round(((byDoc.get(d.id) ?? 0) / active) * 100)),
      })),
      drafts: drafts.map(this.draft),
      seasonInProgress:
        !!season && ['writing', 'completion', 'reading', 'judging'].includes(season.status),
      canEdit: r.has('legal_officer'),
    };
  }

  private draft = (d: {
    id: string;
    kind: string;
    version: string;
    language_code: string;
    region_code: string | null;
    title: string;
    body: string;
    effective_from: Date;
    change_summary: string;
  }): LegalDraft => ({
    id: d.id,
    kind: d.kind as LegalKind,
    version: d.version,
    languageCode: d.language_code,
    regionCode: d.region_code,
    title: d.title,
    body: d.body,
    effectiveFrom: iso(d.effective_from),
    changeSummary: d.change_summary,
  });

  private async editor(accountId: string) {
    const r = await this.staff(accountId);
    if (!r.has('legal_officer'))
      throw apiError(
        403,
        'forbidden',
        'Hukuki metinleri yalnızca hukuk sorumlusu düzenler. Okuma yetkiniz var.',
      );
    return { accountId, role: r.role };
  }

  async saveDraft(accountId: string, b: LegalDraftBody): Promise<DraftSaved> {
    const actor = await this.editor(accountId);
    const dup = await this.db
      .selectFrom('legal_documents')
      .select('id')
      .where('kind', '=', b.kind)
      .where('version', '=', b.version)
      .where('language_code', '=', b.languageCode)
      .where((eb) =>
        b.regionCode ? eb('region_code', '=', b.regionCode) : eb('region_code', 'is', null),
      )
      .executeTakeFirst();
    if (dup)
      throw apiError(
        409,
        'conflict',
        'Bu sürüm numarası yayımlanmış. Yayımlanan sürüm değişmez; yeni bir sürüm numarası verin.',
        {
          version: 'Bu sürüm var.',
        },
      );
    const v = {
      kind: b.kind,
      version: b.version,
      language_code: b.languageCode,
      region_code: b.regionCode,
      title: b.title,
      body: b.body,
      effective_from: new Date(b.effectiveFrom),
      change_summary: b.changeSummary,
      updated_at: new Date(),
    };
    return this.db.transaction().execute(async (trx) => {
      let id = b.id;
      if (id) {
        const r = await trx
          .updateTable('legal_drafts')
          .set(v)
          .where('id', '=', uuid(id))
          .executeTakeFirst();
        if (!Number(r.numUpdatedRows))
          throw apiError(404, 'not_found', 'Taslak bulunamadı. Listeyi yenileyin.');
      } else {
        id = (
          await trx
            .insertInto('legal_drafts')
            .values({ ...v, created_by: accountId })
            .returning('id')
            .executeTakeFirstOrThrow()
        ).id;
      }
      await this.base.audit(trx, actor, 'legal.draft_save', 'legal_draft', id, {
        new: { kind: b.kind, version: b.version },
      });
      return { id };
    });
  }

  async deleteDraft(accountId: string, id: string) {
    const actor = await this.editor(accountId);
    await this.db.transaction().execute(async (trx) => {
      await trx.deleteFrom('legal_drafts').where('id', '=', uuid(id)).execute();
      await this.base.audit(trx, actor, 'legal.draft_delete', 'legal_draft', id);
    });
    return { ok: true as const };
  }

  async publish(accountId: string, id: string, b: LegalPublishBody) {
    const actor = await this.editor(accountId);
    const d = await this.db
      .selectFrom('legal_drafts')
      .selectAll()
      .where('id', '=', uuid(id))
      .executeTakeFirst();
    if (!d) throw apiError(404, 'not_found', 'Taslak bulunamadı. Listeyi yenileyin.');
    // Kurulum betiğinin yazdığı taslaklar (Dilim 14) hukuk onayı bekler: işaret ve yer tutucu kaldıkça yayımlanmaz.
    if (/\[TASLAK\]/i.test(d.title) || /\[\[[^\]]*\]\]/.test(`${d.title}\n${d.body}`))
      throw apiError(
        409,
        'legal_draft_unfinished',
        'Metin henüz taslak: başlıkta [TASLAK] ya da metinde [[...]] yer tutucusu var. Hukuk onayından sonra bunları düzeltip yeniden yayımlayın.',
      );
    const season = await this.base.currentSeason();
    const inSeason =
      !!season && ['writing', 'completion', 'reading', 'judging'].includes(season.status);
    if (d.kind === 'contest_rules' && inSeason && !b.confirmNotAgainstParticipants)
      throw apiError(
        409,
        'season_rules_change',
        'Sezon sürerken şartname değişikliği katılımcı aleyhine yapılamaz. Değişikliğin aleyhe olmadığını onaylayın.',
      );
    await this.db.transaction().execute(async (trx) => {
      const pub = await trx
        .insertInto('legal_documents')
        .values({
          kind: d.kind,
          version: d.version,
          language_code: d.language_code,
          region_code: d.region_code,
          title: d.title,
          body: d.body,
          effective_from: d.effective_from,
          change_summary: d.change_summary,
          published_by: accountId,
        })
        .returning('id')
        .executeTakeFirstOrThrow();
      await trx.deleteFrom('legal_drafts').where('id', '=', d.id).execute();
      await this.base.audit(trx, actor, 'legal.publish', 'legal_document', pub.id, {
        new: { kind: d.kind, version: d.version, effectiveFrom: d.effective_from },
        reason: d.change_summary,
      });
    });
    return { ok: true as const };
  }
}
