import { Injectable, NotFoundException } from '@nestjs/common';
import type {
  LanguageBody,
  LanguageCheck,
  LanguageCheckBody,
  LanguageOpenBody,
  LanguagesPage,
  Ok,
  RegionBody,
} from '@qlm/contracts';
import type { DB } from '@qlm/db';
import { type Kysely, sql, type Transaction } from 'kysely';
import { apiError } from '../../core/api-error';
import { type Actor, AdminBase, tr } from './admin-base';

type Db = Kysely<DB> | Transaction<DB>;
const iso = (d: Date | string) => new Date(d).toISOString();
/** İçerik dili için en az editör sayısı (F4). */
export const MIN_LANGUAGE_EDITORS = 2;

/**
 * Dili kapsayan etkin editör sayısı. Dil kapsamı boş olan editör görevi bütün dilleri kapsar.
 * Dil açılışında ve yeni eser başlatmada (F4: sayı bire düşünce yeni eser durur) kullanılır.
 */
export async function languageEditorCount(db: Db, code: string): Promise<number> {
  const now = new Date();
  const r = await db
    .selectFrom('staff_roles as r')
    .innerJoin('accounts as a', 'a.id', 'r.account_id')
    .select(sql<string>`count(DISTINCT r.account_id)`.as('n'))
    .where('r.role', '=', 'editor')
    .where('r.revoked_at', 'is', null)
    .where('a.status', '=', 'active')
    .where((eb) => eb.or([eb('r.valid_until', 'is', null), eb('r.valid_until', '>', now)]))
    .where((eb) => eb.or([eb('r.language_code', 'is', null), eb('r.language_code', '=', code)]))
    .executeTakeFirstOrThrow();
  return Number(r.n);
}

/**
 * K-07 dil ve bölge yönetimi (F4). Arayüz dili: çeviri dosyaları tamam ve kullanım şartları ile aydınlatma metni
 * o dilde yürürlükte. İçerik dili: arayüzde açık, en az iki editör, ilmî danışman onaylı rehber çevirisi, ön tarama
 * sınaması, hukuki metinler ve arama çözümleyicisi. Bölge: hukuk incelemesi tarihi girilmeden açılmaz; açık
 * bölgenin yaş eşikleri bu ekrandan değiştirilmez (Varsayım: mevcut hesapların yeniden değerlendirilmesi ayrı iştir).
 * Her yazma denetim kaydına düşer.
 */
@Injectable()
export class LanguagesService {
  constructor(private readonly base: AdminBase) {}

  private get db() {
    return this.base.db;
  }

  private async coord(me: string): Promise<Actor> {
    const r = await this.base.need(me, 'coordinator');
    return { accountId: me, role: r.role };
  }

  private async checks(lang: {
    code: string;
    ui_translation_ready_at: Date | null;
    guide_approved_at: Date | null;
    screening_test_at: Date | null;
    search_config: string | null;
  }) {
    const now = new Date();
    const [legal, editors, guide] = await Promise.all([
      this.db
        .selectFrom('legal_documents')
        .select('kind')
        .distinct()
        .where('language_code', '=', lang.code)
        .where('kind', 'in', ['terms', 'privacy_notice'])
        .where('effective_from', '<=', now)
        .execute(),
      languageEditorCount(this.db, lang.code),
      this.db
        .selectFrom('publishing_guide_entries')
        .select(sql<string>`count(*)`.as('n'))
        .where('language_code', '=', lang.code)
        .executeTakeFirstOrThrow(),
    ]);
    const legalOk = legal.length === 2;
    const ui: LanguageCheck[] = [
      { key: 'ui_translation', met: !!lang.ui_translation_ready_at, value: null },
      { key: 'ui_legal', met: legalOk, value: legal.length },
    ];
    const content: LanguageCheck[] = [
      { key: 'editors', met: editors >= MIN_LANGUAGE_EDITORS, value: editors },
      {
        key: 'guide',
        met: !!lang.guide_approved_at && Number(guide.n) > 0,
        value: Number(guide.n),
      },
      { key: 'screening_test', met: !!lang.screening_test_at, value: null },
      { key: 'content_legal', met: legalOk, value: legal.length },
      { key: 'search', met: !!lang.search_config, value: null },
    ];
    return { ui, content, editors };
  }

  async page(me: string): Promise<LanguagesPage> {
    await this.coord(me);
    const [langs, regions] = await Promise.all([
      this.db.selectFrom('languages').selectAll().orderBy('code').execute(),
      this.db.selectFrom('regions').selectAll().orderBy('code').execute(),
    ]);
    const languages: LanguagesPage['languages'] = [];
    for (const l of langs) {
      const c = await this.checks(l);
      languages.push({
        code: l.code,
        name: l.name_native,
        direction: l.direction as 'ltr' | 'rtl',
        uiEnabled: l.ui_enabled,
        contentEnabled: l.content_enabled,
        searchConfig: l.search_config,
        wordCountMode: l.word_count_mode as 'space' | 'segmenter',
        uiChecks: c.ui,
        contentChecks: c.content,
        lowEditors: l.content_enabled && c.editors < MIN_LANGUAGE_EDITORS,
      });
    }
    return {
      languages,
      regions: regions.map((r) => ({
        code: r.code,
        name: tr(r.name_i18n),
        timezone: r.default_timezone,
        defaultLanguage: r.default_language,
        minAccountAge: r.min_account_age,
        guardianUntilAge: r.guardian_until_age,
        penNameRequiredUntilAge: r.pen_name_required_until_age,
        fullVoteMinAge: r.full_vote_min_age,
        channels: r.verification_channels,
        dataResidency: r.data_residency,
        legalReviewedAt: r.legal_reviewed_at ? iso(r.legal_reviewed_at) : null,
        isOpen: r.is_open,
      })),
    };
  }

  async saveLanguage(me: string, b: LanguageBody): Promise<Ok> {
    const actor = await this.coord(me);
    await this.db.transaction().execute(async (trx) => {
      const old = await trx
        .selectFrom('languages')
        .selectAll()
        .where('code', '=', b.code)
        .forUpdate()
        .executeTakeFirst();
      if (old?.content_enabled && old.direction !== b.direction)
        throw apiError(
          409,
          'language_open',
          'İçeriğe açık dilin yazım yönü değiştirilemez. Önce yayımlanmış metinlerin dizgisini değerlendirin.',
        );
      await trx
        .insertInto('languages')
        .values({
          code: b.code,
          name_native: b.name,
          direction: b.direction,
          search_config: b.searchConfig,
          word_count_mode: b.wordCountMode,
        })
        .onConflict((oc) =>
          oc.column('code').doUpdateSet({
            name_native: b.name,
            direction: b.direction,
            search_config: b.searchConfig,
            word_count_mode: b.wordCountMode,
          }),
        )
        .execute();
      await this.base.audit(trx, actor, 'language.save', 'language', null, {
        old: old ?? undefined,
        new: b,
        reason: b.code,
      });
    });
    return { ok: true };
  }

  private async language(code: string) {
    const l = await this.db
      .selectFrom('languages')
      .selectAll()
      .where('code', '=', code)
      .executeTakeFirst();
    if (!l) throw new NotFoundException();
    return l;
  }

  async check(me: string, code: string, b: LanguageCheckBody): Promise<Ok> {
    const actor = await this.coord(me);
    const l = await this.language(code);
    const now = new Date();
    const set =
      b.check === 'ui_translation'
        ? { ui_translation_ready_at: now }
        : b.check === 'guide'
          ? { guide_approved_at: now }
          : { screening_test_at: now, screening_test_note: b.note };
    await this.db.transaction().execute(async (trx) => {
      await trx.updateTable('languages').set(set).where('code', '=', l.code).execute();
      await this.base.audit(trx, actor, `language.check.${b.check}`, 'language', null, {
        new: { code: l.code, note: b.note },
        reason: b.note ?? l.code,
      });
    });
    return { ok: true };
  }

  async open(me: string, code: string, b: LanguageOpenBody): Promise<Ok> {
    const actor = await this.coord(me);
    const l = await this.language(code);
    const c = await this.checks(l);
    const missing = (b.target === 'ui' ? c.ui : c.content).filter((x) => !x.met);
    if (b.target === 'content' && !l.ui_enabled)
      throw apiError(
        409,
        'ui_first',
        'Dil önce arayüz için açılmalı. Arayüz şartlarını tamamlayın.',
      );
    if (missing.length)
      throw apiError(
        409,
        'checks_missing',
        'Açılış şartları tamamlanmadı. Eksik şartları listeden tamamlayıp yeniden deneyin.',
        Object.fromEntries(missing.map((m) => [m.key, 'Eksik.'])),
      );
    await this.db.transaction().execute(async (trx) => {
      await trx
        .updateTable('languages')
        .set(b.target === 'ui' ? { ui_enabled: true } : { content_enabled: true })
        .where('code', '=', l.code)
        .execute();
      await this.base.audit(trx, actor, `language.open.${b.target}`, 'language', null, {
        reason: l.code,
      });
    });
    return { ok: true };
  }

  async saveRegion(me: string, b: RegionBody): Promise<Ok> {
    const actor = await this.coord(me);
    const lang = await this.db
      .selectFrom('languages')
      .select('code')
      .where('code', '=', b.defaultLanguage)
      .executeTakeFirst();
    if (!lang)
      throw apiError(400, 'validation', 'Varsayılan dil bulunamadı. Önce dili ekleyin.', {
        defaultLanguage: 'Listede olmayan dil.',
      });
    try {
      new Intl.DateTimeFormat('en', { timeZone: b.timezone });
    } catch {
      throw apiError(
        400,
        'validation',
        'Saat dilimi tanınmadı. IANA biçiminde yazın (ör. Europe/Berlin).',
        {
          timezone: 'Geçersiz saat dilimi.',
        },
      );
    }
    await this.db.transaction().execute(async (trx) => {
      const old = await trx
        .selectFrom('regions')
        .selectAll()
        .where('code', '=', b.code)
        .forUpdate()
        .executeTakeFirst();
      if (old?.is_open)
        throw apiError(
          409,
          'region_open',
          'Açık bölgenin kuralları bu ekrandan değiştirilmez. Değişiklik mevcut hesapların yeniden değerlendirilmesini gerektirir; hukuk sorumlusuyla planlayın.',
        );
      const values = {
        name_i18n: JSON.stringify({ ...((old?.name_i18n ?? {}) as object), tr: b.name }),
        default_timezone: b.timezone,
        default_language: b.defaultLanguage,
        min_account_age: b.minAccountAge,
        guardian_until_age: b.guardianUntilAge,
        pen_name_required_until_age: b.penNameRequiredUntilAge,
        full_vote_min_age: b.fullVoteMinAge,
        verification_channels: b.channels,
        data_residency: b.dataResidency,
        legal_reviewed_at: b.legalReviewedAt ? new Date(`${b.legalReviewedAt}T00:00:00Z`) : null,
      };
      await trx
        .insertInto('regions')
        .values({ code: b.code, ...values })
        .onConflict((oc) => oc.column('code').doUpdateSet(values))
        .execute();
      await this.base.audit(trx, actor, 'region.save', 'region', null, {
        old: old ?? undefined,
        new: b,
        reason: b.code,
      });
    });
    return { ok: true };
  }

  async openRegion(me: string, code: string): Promise<Ok> {
    const actor = await this.coord(me);
    const r = await this.db
      .selectFrom('regions')
      .selectAll()
      .where('code', '=', code)
      .executeTakeFirst();
    if (!r) throw new NotFoundException();
    if (r.is_open) return { ok: true };
    if (!r.legal_reviewed_at)
      throw apiError(
        409,
        'legal_review_missing',
        'Hukuk incelemesi tarihi girilmeden bölge açılamaz. Önce inceleme tarihini kaydedin.',
      );
    await this.db.transaction().execute(async (trx) => {
      await trx.updateTable('regions').set({ is_open: true }).where('code', '=', r.code).execute();
      await this.base.audit(trx, actor, 'region.open', 'region', null, { reason: r.code });
    });
    return { ok: true };
  }
}
