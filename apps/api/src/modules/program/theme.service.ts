import { ForbiddenException, Injectable } from '@nestjs/common';
import type {
  AdminTheme,
  CategoriesPage,
  CategoryBody,
  NewCategoryBody,
  SeasonStatus,
  ThemeAdminPage,
  ThemeBody,
  ThemeResourceBody,
} from '@qlm/contracts';
import type { DB } from '@qlm/db';
import { type Kysely, sql } from 'kysely';
import { apiError } from '../../core/api-error';
import { InjectDb } from '../../core/db.module';
import { AdminBase, uuid } from './admin-base';
import { categoryExperts } from './experts';

const iso = (d: Date | null) => (d ? new Date(d).toISOString() : null);

/** K-03 tema ve kaynaklar, K-04 kategoriler. */
@Injectable()
export class ThemeService {
  constructor(
    private readonly base: AdminBase,
    @InjectDb() private readonly db: Kysely<DB>,
  ) {}

  private async coordinator(accountId: string) {
    const r = await this.base.need(accountId, 'coordinator');
    return { accountId, role: r.role };
  }

  // ------------------------------------------------------------ K-03
  async page(accountId: string, seasonId: string): Promise<ThemeAdminPage> {
    const r = await this.base.need(accountId, 'coordinator', 'ustad', 'board_member');
    const s = await this.base.season(seasonId);
    const p = await this.base.program();
    const langs = await this.db
      .selectFrom('languages')
      .select('code')
      .where('content_enabled', '=', true)
      .execute();
    const themes = await this.db
      .selectFrom('themes')
      .leftJoin('profiles', 'profiles.account_id', 'themes.approved_by')
      .select([
        'themes.id',
        'themes.language_code',
        'themes.title',
        'themes.body',
        'themes.approved_at',
        'themes.review_requested_at',
        'profiles.pen_name as approver',
      ])
      .where('themes.season_id', '=', s.id)
      .execute();
    const res = themes.length
      ? await this.db
          .selectFrom('theme_resources')
          .selectAll()
          .where(
            'theme_id',
            'in',
            themes.map((t) => t.id),
          )
          .orderBy('sort_order')
          .orderBy('title')
          .execute()
      : [];
    const codes = [
      ...new Set([...langs.map((l) => l.code), ...themes.map((t) => t.language_code)]),
    ];
    codes.sort((a, b) =>
      a === p.default_language ? -1 : b === p.default_language ? 1 : a.localeCompare(b),
    );
    const items: AdminTheme[] = codes.map((code) => {
      const t = themes.find((x) => x.language_code === code);
      return {
        language: code,
        title: t?.title ?? '',
        body: t?.body ?? '',
        status: t?.approved_at ? 'approved' : t?.review_requested_at ? 'review' : 'draft',
        approvedBy: t?.approver ?? null,
        approvedAt: iso(t?.approved_at ?? null),
        resources: res
          .filter((x) => x.theme_id === t?.id)
          .map((x) => ({
            id: x.id,
            kind: x.kind as AdminTheme['resources'][number]['kind'],
            title: x.title,
            body: x.body,
            genreCode: x.genre_code as AdminTheme['resources'][number]['genreCode'],
            levelCode: x.level_code as AdminTheme['resources'][number]['levelCode'],
            sortOrder: x.sort_order,
          })),
      };
    });
    return {
      seasonId: s.id,
      seasonStatus: s.status as SeasonStatus,
      defaultLanguage: p.default_language,
      themes: items,
      canEdit: r.has('coordinator'),
      canApprove: r.theology,
    };
  }

  async save(accountId: string, seasonId: string, language: string, b: ThemeBody) {
    const actor = await this.coordinator(accountId);
    const s = await this.base.season(seasonId);
    if (['writing', 'completion', 'reading', 'judging', 'results', 'archived'].includes(s.status))
      throw apiError(
        409,
        'locked',
        'Yazım dönemi başladıktan sonra tema metni değişmez. Gerekirse yeni sezonda düzeltin.',
      );
    await this.db.transaction().execute(async (trx) => {
      const cur = await trx
        .selectFrom('themes')
        .select(['id', 'title', 'body'])
        .where('season_id', '=', s.id)
        .where('language_code', '=', language)
        .executeTakeFirst();
      if (cur) {
        await trx
          .updateTable('themes')
          .set({
            title: b.title,
            body: b.body,
            approved_by: null,
            approved_at: null,
            review_requested_at: null,
          })
          .where('id', '=', cur.id)
          .execute();
      } else {
        await trx
          .insertInto('themes')
          .values({ season_id: s.id, language_code: language, title: b.title, body: b.body })
          .execute();
      }
      await this.base.audit(trx, actor, 'theme.save', 'season', s.id, {
        old: cur ? { title: cur.title } : null,
        new: { language, title: b.title },
      });
    });
    return { ok: true as const };
  }

  private async theme(seasonId: string, language: string) {
    const t = await this.db
      .selectFrom('themes')
      .selectAll()
      .where('season_id', '=', seasonId)
      .where('language_code', '=', language)
      .executeTakeFirst();
    if (!t) throw apiError(404, 'not_found', 'Bu dilde tema metni henüz yok. Önce metni kaydedin.');
    return t;
  }

  async requestReview(accountId: string, seasonId: string, language: string) {
    const actor = await this.coordinator(accountId);
    const s = await this.base.season(seasonId);
    const t = await this.theme(s.id, language);
    await this.db.transaction().execute(async (trx) => {
      await trx
        .updateTable('themes')
        .set({ review_requested_at: new Date() })
        .where('id', '=', t.id)
        .execute();
      await this.base.audit(trx, actor, 'theme.request_review', 'season', s.id, {
        new: { language },
      });
    });
    return { ok: true as const };
  }

  async approve(accountId: string, seasonId: string, language: string) {
    const r = await this.base.need(accountId, 'board_member');
    if (!r.theology) throw new ForbiddenException();
    const s = await this.base.season(seasonId);
    const t = await this.theme(s.id, language);
    if (!t.review_requested_at)
      throw apiError(
        409,
        'wrong_state',
        'Tema önce ilmî onaya gönderilmeli. Koordinatörden göndermesini isteyin.',
      );
    await this.db.transaction().execute(async (trx) => {
      // Yalnızca onaya gönderilen hâl onaylanır: bu arada metin ya da kaynak değiştiyse
      // (review_requested_at düştü ya da yenilendi) onay kaydedilmez.
      const r2 = await trx
        .updateTable('themes')
        .set({ approved_by: accountId, approved_at: new Date() })
        .where('id', '=', t.id)
        .where(
          sql<boolean>`date_trunc('milliseconds', review_requested_at) = ${t.review_requested_at}`,
        )
        .executeTakeFirst();
      if (!Number(r2.numUpdatedRows))
        throw apiError(
          409,
          'wrong_state',
          'Tema metni ya da kaynakları bu arada değişti. Sayfayı yenileyip güncel metni onaylayın.',
        );
      await this.base.audit(trx, { accountId, role: r.role }, 'theme.approve', 'season', s.id, {
        new: { language },
      });
    });
    return { ok: true as const };
  }

  async createResource(accountId: string, seasonId: string, b: ThemeResourceBody) {
    const actor = await this.coordinator(accountId);
    const s = await this.base.season(seasonId);
    // Düzenleme ve silmeyle aynı kural: yazım başlayınca kaynak eklenmez (ilmî onayı atlatmasın).
    if (!['draft', 'announced'].includes(s.status))
      throw apiError(
        409,
        'locked',
        'Yazım dönemi başladıktan sonra kaynaklar değişmez. Gerekirse yeni sezonda düzeltin.',
      );
    const t = await this.theme(s.id, b.language);
    await this.db.transaction().execute(async (trx) => {
      const x = await trx
        .insertInto('theme_resources')
        .values({
          theme_id: t.id,
          kind: b.kind,
          title: b.title,
          body: b.body,
          genre_code: b.genreCode,
          level_code: b.levelCode,
          sort_order: b.sortOrder,
        })
        .returning('id')
        .executeTakeFirstOrThrow();
      // Yeni kaynak (ayet, hadis) de ilmî onaydan geçer: tema onayı düşer.
      await trx
        .updateTable('themes')
        .set({ approved_by: null, approved_at: null, review_requested_at: null })
        .where('id', '=', t.id)
        .execute();
      await this.base.audit(trx, actor, 'theme.resource_add', 'season', s.id, {
        new: { id: x.id, kind: b.kind },
      });
    });
    return { ok: true as const };
  }

  private async resource(id: string) {
    const r = await this.db
      .selectFrom('theme_resources as r')
      .innerJoin('themes as t', 't.id', 'r.theme_id')
      .innerJoin('seasons as s', 's.id', 't.season_id')
      .select(['r.id', 'r.theme_id', 's.id as season_id', 's.status'])
      .where('r.id', '=', uuid(id))
      .executeTakeFirst();
    if (!r) throw apiError(404, 'not_found', 'Kaynak bulunamadı. Listeyi yenileyin.');
    if (!['draft', 'announced'].includes(r.status))
      throw apiError(
        409,
        'locked',
        'Yazım dönemi başladıktan sonra kaynaklar değişmez. Gerekirse yeni sezonda düzeltin.',
      );
    return r;
  }

  async saveResource(accountId: string, id: string, b: ThemeResourceBody) {
    const actor = await this.coordinator(accountId);
    const r = await this.resource(id);
    await this.db.transaction().execute(async (trx) => {
      await trx
        .updateTable('theme_resources')
        .set({
          kind: b.kind,
          title: b.title,
          body: b.body,
          genre_code: b.genreCode,
          level_code: b.levelCode,
          sort_order: b.sortOrder,
        })
        .where('id', '=', r.id)
        .execute();
      // Kaynak değişince tema yeniden ilmî onay ister.
      await trx
        .updateTable('themes')
        .set({ approved_by: null, approved_at: null, review_requested_at: null })
        .where('id', '=', r.theme_id)
        .execute();
      await this.base.audit(trx, actor, 'theme.resource_edit', 'season', r.season_id, {
        new: { id: r.id },
      });
    });
    return { ok: true as const };
  }

  async deleteResource(accountId: string, id: string) {
    const actor = await this.coordinator(accountId);
    const r = await this.resource(id);
    await this.db.transaction().execute(async (trx) => {
      await trx.deleteFrom('theme_resources').where('id', '=', r.id).execute();
      await trx
        .updateTable('themes')
        .set({ approved_by: null, approved_at: null, review_requested_at: null })
        .where('id', '=', r.theme_id)
        .execute();
      await this.base.audit(trx, actor, 'theme.resource_delete', 'season', r.season_id, {
        old: { id: r.id },
      });
    });
    return { ok: true as const };
  }

  // ------------------------------------------------------------ K-04
  async categories(accountId: string, seasonId: string): Promise<CategoriesPage> {
    const r = await this.base.need(accountId, 'coordinator', 'ustad');
    const s = await this.base.season(seasonId);
    const cats = await this.db
      .selectFrom('categories as c')
      .selectAll('c')
      .select((eb) =>
        eb
          .selectFrom('works as w')
          .select((e2) => e2.fn.countAll<string>().as('n'))
          .whereRef('w.category_id', '=', 'c.id')
          .as('work_count'),
      )
      .where('c.season_id', '=', s.id)
      .orderBy('c.genre_code')
      .orderBy('c.level_code')
      .execute();
    const ex = await categoryExperts(this.db, s.id, cats);
    const started = !['draft', 'announced'].includes(s.status);
    return {
      seasonId: s.id,
      seasonStatus: s.status as SeasonStatus,
      canEdit: r.has('coordinator'),
      items: cats.map((c) => ({
        id: c.id,
        genreCode: c.genre_code as CategoriesPage['items'][number]['genreCode'],
        levelCode: c.level_code as CategoriesPage['items'][number]['levelCode'],
        section: c.section,
        languageCode: c.language_code,
        isOpen: c.is_open,
        judgeWeight: Number(c.judge_weight),
        readerWeight: Number(c.reader_weight),
        minVotes: c.min_votes,
        maxVotesPerReader: c.max_votes_per_reader,
        publicRanking: c.public_ranking,
        workCount: Number(c.work_count ?? 0),
        editorCount: ex.get(c.id)?.editorCount ?? 0,
        missing: ex.get(c.id)?.missing ?? [],
        canClose: !started,
      })),
    };
  }

  async createCategory(accountId: string, seasonId: string, b: NewCategoryBody) {
    const actor = await this.coordinator(accountId);
    const s = await this.base.season(seasonId);
    if (!['draft', 'announced'].includes(s.status))
      throw apiError(
        409,
        'locked',
        'Yazım dönemi başladıktan sonra kategori eklenmez. Gerekirse yeni sezonda açın.',
      );
    try {
      await this.db.transaction().execute(async (trx) => {
        const c = await trx
          .insertInto('categories')
          .values({
            season_id: s.id,
            genre_code: b.genreCode,
            level_code: b.levelCode,
            section: b.section,
            language_code: b.languageCode,
            is_open: false,
            judge_weight: b.genreCode === 'story' ? 0.5 : 0.6,
            reader_weight: b.genreCode === 'story' ? 0.5 : 0.4,
          })
          .returning('id')
          .executeTakeFirstOrThrow();
        await this.base.audit(trx, actor, 'category.create', 'category', c.id, { new: b });
      });
    } catch (e) {
      if (String((e as Error).message).includes('categories_season_id_genre_code'))
        throw apiError(409, 'conflict', 'Bu kategori zaten var. Tabloda ayarlarını düzenleyin.');
      throw e;
    }
    return { ok: true as const };
  }

  async saveCategory(accountId: string, categoryId: string, b: CategoryBody) {
    const actor = await this.coordinator(accountId);
    const c = await this.db
      .selectFrom('categories as c')
      .innerJoin('seasons as s', 's.id', 'c.season_id')
      .select([
        'c.id',
        'c.season_id',
        'c.level_code',
        'c.language_code',
        'c.is_open',
        's.status',
        'c.judge_weight',
        'c.reader_weight',
      ])
      .where('c.id', '=', uuid(categoryId))
      .executeTakeFirst();
    if (!c) throw apiError(404, 'not_found', 'Kategori bulunamadı. Tabloyu yenileyin.');
    const sum = Math.round((b.judgeWeight + b.readerWeight) * 1000) / 1000;
    if (sum !== 1)
      throw apiError(
        400,
        'validation',
        'Hakem ve okur ağırlıklarının toplamı 1 olmalı. Değerleri düzeltip yeniden kaydedin.',
        {
          judgeWeight: 'Toplam 1 olmalı.',
          readerWeight: 'Toplam 1 olmalı.',
        },
      );
    const started = !['draft', 'announced'].includes(c.status);
    if (c.is_open && !b.isOpen && started)
      throw apiError(
        409,
        'locked',
        'Yazım dönemi başladıktan sonra kategori kapatılamaz. Eserler bu kategoride yarışıyor.',
      );
    if (
      started &&
      (Number(c.judge_weight) !== b.judgeWeight || Number(c.reader_weight) !== b.readerWeight)
    )
      throw apiError(
        409,
        'locked',
        'Yazım dönemi başladıktan sonra ağırlıklar değişmez. Kurallar dönem boyunca sabittir.',
      );
    if (!c.is_open && b.isOpen) {
      const ex = (await categoryExperts(this.db, c.season_id, [c])).get(c.id);
      if (ex?.missing.length)
        throw apiError(
          409,
          'missing_expert',
          'Bu kategori için uzman editör eksik. Önce K-06 ekranından editör ataması yapın.',
          Object.fromEntries(ex.missing.map((m) => [m, 'Eksik'])),
        );
    }
    await this.db.transaction().execute(async (trx) => {
      await trx
        .updateTable('categories')
        .set({
          is_open: b.isOpen,
          judge_weight: b.judgeWeight,
          reader_weight: b.readerWeight,
          min_votes: b.minVotes,
          max_votes_per_reader: b.maxVotesPerReader,
          public_ranking: b.publicRanking,
        })
        .where('id', '=', c.id)
        .execute();
      await this.base.audit(trx, actor, 'category.update', 'category', c.id, {
        old: { isOpen: c.is_open, judge: c.judge_weight, reader: c.reader_weight },
        new: b,
      });
    });
    return { ok: true as const };
  }
}
