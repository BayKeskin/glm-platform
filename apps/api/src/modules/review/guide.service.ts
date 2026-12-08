import { Injectable } from '@nestjs/common';
import type { GuideEntryBody, GuidePage, GuideQuery, Ok } from '@qlm/contracts';
import type { DB } from '@qlm/db';
import { type Kysely, sql } from 'kysely';
import { apiError } from '../../core/api-error';
import { InjectDb } from '../../core/db.module';
import { ReviewBase } from './review-base';

const LANG = 'tr';
const iso = (d: Date | string) => new Date(d).toISOString();

/**
 * Y-10 Yayın Rehberi (C10). Rehberin sürümü tek sayaçtır: ilke değiştiren her güncelleme sürümü artırır ve
 * editörler yeni sürümü onaylamadan kuyruğa giremez. Sezon içinde katılımcı aleyhine değişiklik yapılmaz:
 * yeni ilke sezon bitiminden sonra yürürlüğe girer; açıklayıcı örnek eklemek serbesttir.
 */
@Injectable()
export class GuideService {
  constructor(
    private readonly base: ReviewBase,
    @InjectDb() private readonly db: Kysely<DB>,
  ) {}

  private async currentVersion(): Promise<number> {
    const v = await this.db
      .selectFrom('publishing_guide_entries')
      .select((eb) => eb.fn.max('version').as('v'))
      .where('language_code', '=', LANG)
      .where('effective_from', '<=', new Date())
      .executeTakeFirst();
    return Number(v?.v ?? 0);
  }

  async page(accountId: string, q: GuideQuery): Promise<GuidePage> {
    const { has } = await this.base.need(accountId, 'editor', 'board_member', 'ustad');
    const season = await this.base.season();
    const now = new Date();
    const version = await this.currentVersion();
    let qb = this.db
      .selectFrom('publishing_guide_entries')
      .selectAll()
      .where('language_code', '=', LANG)
      .where('effective_from', '<=', now);
    if (q.q) {
      const like = `%${q.q.replace(/[%_\\]/g, '\\$&')}%`;
      qb = qb.where((eb) =>
        eb.or([eb('title', 'ilike', like), eb('body', 'ilike', like), eb('code', 'ilike', like)]),
      );
    }
    const all = await qb.orderBy('code').orderBy('version', 'desc').execute();
    const seen = new Set<string>();
    const entries = all
      .filter((r) => {
        if (seen.has(r.code)) return false;
        seen.add(r.code);
        return true;
      })
      .map((r) => ({
        id: r.id,
        code: r.code,
        section: r.section as GuidePage['entries'][number]['section'],
        title: r.title,
        body: r.body,
        examples: (r.example_decisions as unknown as string[]) ?? [],
        version: r.version,
        effectiveFrom: iso(r.effective_from as Date),
      }));
    const history = await this.db
      .selectFrom('publishing_guide_entries')
      .select(['code', 'title', 'version', 'effective_from'])
      .where('language_code', '=', LANG)
      .orderBy('version', 'desc')
      .orderBy('code')
      .limit(30)
      .execute();
    const ack = has('editor')
      ? await this.db
          .selectFrom('guide_acknowledgements')
          .select('version')
          .where('account_id', '=', accountId)
          .where('language_code', '=', LANG)
          .where('version', '>=', version)
          .executeTakeFirst()
      : null;
    return {
      version,
      acknowledged: version === 0 || !!ack,
      canEdit: has('board_member') || has('ustad'),
      isEditor: has('editor'),
      entries,
      history: history.map((h) => ({
        code: h.code,
        title: h.title,
        version: h.version,
        effectiveFrom: iso(h.effective_from as Date),
      })),
      inSeason: season.id !== null && season.endsAt !== null && season.endsAt > now,
    };
  }

  async acknowledge(accountId: string): Promise<Ok> {
    await this.base.need(accountId, 'editor');
    const version = await this.currentVersion();
    if (version > 0)
      await this.db
        .insertInto('guide_acknowledgements')
        .values({ account_id: accountId, language_code: LANG, version })
        .onConflict((oc) => oc.doNothing())
        .execute();
    return { ok: true };
  }

  async upsert(accountId: string, b: GuideEntryBody): Promise<Ok> {
    const { has } = await this.base.need(accountId, 'board_member', 'ustad');
    const role = has('ustad') ? 'ustad' : 'board_member';
    const season = await this.base.season();
    const now = new Date();
    await this.db.transaction().execute(async (trx) => {
      const latest = await trx
        .selectFrom('publishing_guide_entries')
        .selectAll()
        .where('code', '=', b.code)
        .where('language_code', '=', LANG)
        .orderBy('version', 'desc')
        .limit(1)
        .forUpdate()
        .executeTakeFirst();
      if (b.explanatory) {
        // Açıklayıcı örnek: ilke aynı kalır, sürüm artmaz, yeniden onay istenmez
        if (!latest)
          throw apiError(
            422,
            'no_entry',
            'Örnek eklemek için madde önce var olmalı. Önce maddeyi ilke olarak ekleyin.',
          );
        await trx
          .updateTable('publishing_guide_entries')
          .set({ example_decisions: JSON.stringify(b.examples) })
          .where('id', '=', latest.id)
          .execute();
      } else {
        const max = await trx
          .selectFrom('publishing_guide_entries')
          .select((eb) => eb.fn.max('version').as('v'))
          .where('language_code', '=', LANG)
          .executeTakeFirst();
        // Sezon içinde ilke değişikliği sezon sonundan itibaren yürürlüğe girer
        const effective = season.endsAt && season.endsAt > now ? season.endsAt : now;
        await trx
          .insertInto('publishing_guide_entries')
          .values({
            code: b.code,
            language_code: LANG,
            version: Number(max?.v ?? 0) + 1,
            section: b.section,
            title: b.title,
            body: b.body,
            example_decisions: JSON.stringify(b.examples),
            effective_from: effective,
          })
          .execute();
      }
      await trx
        .insertInto('audit_log')
        .values({
          actor_account_id: accountId,
          actor_role: role,
          action: b.explanatory ? 'guide.add_example' : 'guide.upsert',
          subject_type: 'publishing_guide_entry',
          subject_id: latest?.id ?? null,
          old_data: latest
            ? JSON.stringify({ title: latest.title, version: latest.version })
            : null,
          new_data: JSON.stringify({ code: b.code, title: b.title }),
        })
        .execute();
    });
    void sql;
    return { ok: true };
  }
}
