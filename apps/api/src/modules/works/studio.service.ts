import { Injectable } from '@nestjs/common';
import {
  type Cadence,
  type CreateWorkBody,
  type CreateWorkResponse,
  type Doc,
  docWordCount,
  type GenreCode,
  type LevelCode,
  type NoncompetingReason,
  type Ok,
  type PatchWorkBody,
  type Section,
  type StudioHome,
  type StudioWork,
  type StudioWorkStatus,
  type WizardOptions,
} from '@qlm/contracts';
import type { DB } from '@qlm/db';
import { type Kysely, sql, type Transaction } from 'kysely';
import { apiError } from '../../core/api-error';
import { config } from '../../core/config';
import { InjectDb } from '../../core/db.module';
import { languageEditorCount, MIN_LANGUAGE_EDITORS } from '../program/languages.service';
import { computeCadence, dayIn } from './rules';
import { type Author, type PartRow, type SeasonCtx, type WorkRow, WorksBase } from './works-base';

const i18n = (v: unknown): string => {
  const m = (v ?? {}) as Record<string, string>;
  return m[config.defaultLanguage] ?? Object.values(m)[0] ?? '';
};
const iso = (d: Date | null): string | null => (d ? new Date(d).toISOString() : null);
const OPEN_STATUSES = ['draft', 'active'];
const IN_REVIEW = ['submitted', 'screening', 'in_review', 'at_board'];

export type PartLite = Pick<
  PartRow,
  | 'id'
  | 'work_id'
  | 'part_no'
  | 'title'
  | 'status'
  | 'first_submitted_at'
  | 'scheduled_for'
  | 'published_at'
  | 'is_final'
>;

/** Eser, bölüm ve yazar ayarlarından düzenlilik: gönderim günleri, kesinti ve tempo. */
export async function cadenceOf(
  base: WorksBase,
  work: Pick<WorkRow, 'publish_pace' | 'season_id' | 'is_serial'>,
  parts: PartLite[],
  tz: string,
  season: SeasonCtx | null,
  today: string,
): Promise<ReturnType<typeof computeCadence>> {
  const days: string[] = [];
  for (const p of parts) {
    if (p.first_submitted_at) days.push(dayIn(tz, p.first_submitted_at));
    else if (p.status === 'scheduled' && p.scheduled_for) days.push(dayIn(tz, p.scheduled_for));
  }
  return computeCadence({
    today,
    pace: work.publish_pace as 'daily' | 'alternate',
    submissionDays: days,
    excluded: await base.excludedDays(work.season_id),
    rules: season?.rules ?? { weeklyBreak: 1, maxMissedDays: 3 },
  });
}

/** Bir sonraki yazılacak bölüm: açık taslak ya da düzeltme bekleyen varsa o, yoksa sonraki numara. */
export function nextPart(parts: Pick<PartLite, 'part_no' | 'status'>[]): number {
  const open = parts
    .filter((p) => p.status === 'draft' || p.status === 'changes_requested')
    .map((p) => p.part_no)
    .sort((a, b) => a - b)[0];
  return open ?? Math.max(0, ...parts.map((p) => p.part_no)) + 1;
}

/** S-01 ana sayfa, S-02 sihirbaz, S-03 eser yönetimi. */
@Injectable()
export class StudioService {
  constructor(
    private readonly base: WorksBase,
    @InjectDb() private readonly db: Kysely<DB>,
  ) {}

  // ------------------------------------------------------------ S-01
  async home(accountId: string): Promise<StudioHome> {
    const me = await this.base.author(accountId);
    const [tz, season] = await Promise.all([this.base.timezone(), this.base.currentSeason()]);
    const today = dayIn(tz, this.base.now());

    let crafts = await this.db
      .selectFrom('account_crafts')
      .innerJoin('crafts', 'crafts.code', 'account_crafts.craft_code')
      .select(['crafts.code', 'crafts.rank_titles_i18n', 'account_crafts.rank'])
      .where('account_crafts.account_id', '=', accountId)
      .execute();
    let firstVisit = false;
    if (!crafts.length) {
      // B1/1: Stüdyo'ya ilk girişte yazar dalında Aday olunur. Yinelenen çağrı zarar vermez.
      await this.db
        .insertInto('account_crafts')
        .values({ account_id: accountId, craft_code: 'writer', rank: 'candidate' })
        .onConflict((oc) => oc.doNothing())
        .execute();
      firstVisit = true;
      crafts = await this.db
        .selectFrom('account_crafts')
        .innerJoin('crafts', 'crafts.code', 'account_crafts.craft_code')
        .select(['crafts.code', 'crafts.rank_titles_i18n', 'account_crafts.rank'])
        .where('account_crafts.account_id', '=', accountId)
        .execute();
    }
    const ranks = crafts.map((c) => ({
      craft: c.code,
      title: i18n(
        (c.rank_titles_i18n as Record<string, Record<string, string>>)[config.defaultLanguage]
          ? {
              [config.defaultLanguage]: (
                c.rank_titles_i18n as Record<string, Record<string, string>>
              )[config.defaultLanguage]?.[c.rank],
            }
          : {},
      ),
    }));

    const works = await this.db
      .selectFrom('works')
      .selectAll()
      .where('author_account_id', '=', accountId)
      .where('status', 'not in', ['removed'])
      .orderBy('created_at', 'desc')
      .execute();
    const parts = works.length
      ? await this.db
          .selectFrom('work_parts')
          .select([
            'id',
            'work_id',
            'part_no',
            'title',
            'status',
            'first_submitted_at',
            'scheduled_for',
            'published_at',
            'is_final',
          ])
          .where(
            'work_id',
            'in',
            works.map((w) => w.id),
          )
          .orderBy('part_no')
          .execute()
      : [];
    const block = await this.base.block(accountId, me.status);

    const out: StudioHome['works'] = [];
    const todos: StudioHome['todos'] = [];
    for (const w of works) {
      const ps = parts.filter((p) => p.work_id === w.id);
      const wSeason =
        w.season_id === season?.season.id ? season : await this.base.seasonOf(w.season_id);
      const open = OPEN_STATUSES.includes(w.status);
      const cad =
        w.is_serial && open ? await cadenceOf(this.base, w, ps, tz, wSeason, today) : null;
      const changes = ps.find((p) => p.status === 'changes_requested');
      const draft = ps.find((p) => p.status === 'draft');
      const sched = ps.find((p) => p.status === 'scheduled');
      const review = ps.find((p) => IN_REVIEW.includes(p.status));
      const pendingPart = changes ?? draft ?? sched ?? review ?? null;
      out.push({
        workId: w.id,
        title: w.title,
        genre: w.genre_code as GenreCode,
        status: w.status as StudioWorkStatus,
        partCount: ps.length,
        lastPartNo: ps.length ? Math.max(...ps.map((p) => p.part_no)) : null,
        pending: changes
          ? 'changes_requested'
          : draft
            ? 'draft'
            : sched
              ? 'scheduled'
              : review
                ? 'in_review'
                : null,
        pendingPartNo: pendingPart?.part_no ?? null,
        cadence: cad?.cadence ?? null,
      });
      if (changes)
        todos.push({
          kind: 'changes_requested',
          workId: w.id,
          workTitle: w.title,
          partNo: changes.part_no,
        });
      const sentToday = ps.some(
        (p) =>
          (p.first_submitted_at && dayIn(tz, p.first_submitted_at) === today) ||
          (p.status === 'scheduled' && p.scheduled_for && dayIn(tz, p.scheduled_for) === today),
      );
      if (w.is_serial && open && wSeason?.phase === 'writing' && !sentToday && !block)
        todos.push({ kind: 'write_today', workId: w.id, workTitle: w.title, partNo: nextPart(ps) });
    }

    // Katılım hakları
    const limitFull = season
      ? await this.limitFull(accountId, season.season.id, season.rules)
      : { serial: false, single: false };

    // Dünkü liste
    const yesterday = dayIn(tz, new Date(this.base.now().getTime() - 86_400_000));
    const entries = works.length
      ? await this.db
          .selectFrom('daily_list_entries as e')
          .innerJoin('daily_lists as l', 'l.id', 'e.list_id')
          .select(['e.work_id', 'e.rank'])
          .where('l.kind', '=', 'top10')
          .where('l.published_at', 'is not', null)
          .where('l.list_date', '=', sql<Date>`${yesterday}::date`)
          .where(
            'e.work_id',
            'in',
            works.map((w) => w.id),
          )
          .execute()
      : [];
    const listWorks = works.filter(
      (w) => w.is_serial && ['active', 'completed'].includes(w.status),
    );

    const theme = season
      ? await this.db
          .selectFrom('themes')
          .select('title')
          .where('season_id', '=', season.season.id)
          .where('language_code', '=', me.language)
          .executeTakeFirst()
      : undefined;

    return {
      season: season?.info ?? null,
      firstVisit,
      ranks,
      start: {
        allowed: !block,
        blocked: block,
        limitFull: limitFull.serial && limitFull.single,
      },
      works: out,
      todos,
      yesterday: listWorks.map((w) => ({
        workId: w.id,
        title: w.title,
        rank: entries.find((e) => e.work_id === w.id)?.rank ?? null,
        listed: w.listed,
      })),
      theme: theme ? { title: theme.title } : null,
    };
  }

  /** Sezonda yarışan eser sayısı hak sınırına ulaştı mı (bölümlü ve tek parça ayrı). */
  async limitFull(
    accountId: string,
    seasonId: string,
    rules: { participationSerial: number; participationSingle: number },
    db: Kysely<DB> | Transaction<DB> = this.db,
  ): Promise<{ serial: boolean; single: boolean }> {
    const rows = await db
      .selectFrom('works')
      .select(['is_serial', (eb) => eb.fn.countAll<number>().as('n')])
      .where('author_account_id', '=', accountId)
      .where('season_id', '=', seasonId)
      .where('is_noncompeting', '=', false)
      .where('original_work_id', 'is', null)
      .where('status', 'in', ['draft', 'active', 'completed', 'incomplete'])
      .groupBy('is_serial')
      .execute();
    const n = (serial: boolean) => Number(rows.find((r) => r.is_serial === serial)?.n ?? 0);
    return {
      serial: n(true) >= rules.participationSerial,
      single: n(false) >= rules.participationSingle,
    };
  }

  // ------------------------------------------------------------ S-02
  async options(accountId: string): Promise<WizardOptions> {
    const me = await this.base.author(accountId);
    const season = await this.base.currentSeason();
    const [genres, levels, langs, cats, rank, docs] = await Promise.all([
      this.db.selectFrom('genres').selectAll().orderBy('code').execute(),
      this.db.selectFrom('levels').selectAll().orderBy('sort_order').execute(),
      this.db
        .selectFrom('languages')
        .select(['code', 'name_native'])
        .where('content_enabled', '=', true)
        .execute(),
      season
        ? this.db
            .selectFrom('categories')
            .selectAll()
            .where('season_id', '=', season.season.id)
            .where('is_open', '=', true)
            .execute()
        : Promise.resolve([]),
      this.db
        .selectFrom('account_crafts')
        .select(['craft_code', 'rank'])
        .where('account_id', '=', accountId)
        .execute(),
      this.documents(accountId),
    ]);
    const limits = season
      ? await this.limitFull(accountId, season.season.id, season.rules)
      : { serial: false, single: false };
    const accepted = rank.some((r) => r.rank !== 'candidate');
    const openSections = new Set(cats.map((c) => c.section));
    return {
      season: season?.info ?? null,
      age: me.age,
      accountNoncompeting: me.isNoncompeting,
      sections: (['authors', 'everyone'] as const).map((code) => {
        const sectionOpen = !season || openSections.has(code);
        const reason =
          code === 'authors' && !accepted ? 'no_acceptance' : !sectionOpen ? 'closed' : null;
        return { code, open: reason === null, reason };
      }),
      genres: genres
        .filter((g) => ['story', 'essay', 'poem', 'letter', 'question'].includes(g.code))
        .map((g) => ({
          code: g.code as GenreCode,
          craftCode: g.craft_code,
          serial: g.publish_mode === 'serial',
          minWords: g.min_words,
          maxWords: g.max_words,
          maxLines: g.max_lines,
          maxPieces: g.max_pieces,
          minPartWords: g.min_part_words,
          editorMode: g.editor_mode,
        })),
      levels: levels.map((l) => ({
        code: l.code as LevelCode,
        allowed: WorksBase.levelAllowed(me.age, l.reader_min_age),
        contentRules: l.content_rules,
      })),
      languages: langs.map((l) => ({ code: l.code, name: l.name_native })),
      openCategories: cats.map((c) => ({
        genre: c.genre_code as GenreCode,
        level: c.level_code as LevelCode,
        section: c.section as Section,
        language: c.language_code,
      })),
      limits: { serialFull: limits.serial, singleFull: limits.single },
      paceChoice: me.age >= 14 && me.age < 18,
      weeklyLimit:
        me.age < (season?.rules.childUntilAge ?? 14) ? (season?.rules.childWeeklyParts ?? 2) : null,
      documents: { license: docs.license?.id ?? null, rules: docs.rules?.id ?? null },
      descriptionMaxWords: 100,
      titleMaxLength: 80,
    };
  }

  /** Yayın izni ve yarışma şartnamesinin yürürlükteki sürümleri. */
  async documents(accountId: string) {
    const acc = await this.db
      .selectFrom('accounts')
      .select(['region_code', 'ui_language'])
      .where('id', '=', accountId)
      .executeTakeFirstOrThrow();
    const rows = await this.db
      .selectFrom('legal_documents')
      .select(['id', 'kind', 'language_code', 'region_code'])
      .where('kind', 'in', ['content_license', 'contest_rules'])
      .where('language_code', 'in', [acc.ui_language, config.defaultLanguage])
      .where((eb) =>
        eb.or([eb('region_code', 'is', null), eb('region_code', '=', acc.region_code)]),
      )
      .where('effective_from', '<=', this.base.now())
      .orderBy('effective_from', 'desc')
      .execute();
    const pick = (kind: string) =>
      rows.find((r) => r.kind === kind && r.language_code === acc.ui_language) ??
      rows.find((r) => r.kind === kind);
    return { license: pick('content_license'), rules: pick('contest_rules') };
  }

  async create(accountId: string, b: CreateWorkBody): Promise<CreateWorkResponse> {
    const me = await this.base.author(accountId);
    const block = await this.base.block(accountId, me.status);
    if (block)
      throw apiError(
        403,
        block,
        'Hesabınız şu anda yeni eser başlatamıyor. Ayrıntıyı bildirimlerinizde bulabilirsiniz.',
      );
    if (b.aiGenerated)
      throw apiError(
        422,
        'ai_generated',
        'Metnin büyük ölçüde yapay zekâyla üretildiği bir eser kabul edilmez. Kendi yazdığınız bir metinle yeniden başlayabilirsiniz.',
        { aiGenerated: 'Bu seçenekle eser açılamaz.' },
      );
    if (b.aiOther && !b.aiDetail)
      throw apiError(422, 'validation', 'Yapay zekâ kullanımını kısaca açıklamanız gerekiyor.', {
        aiDetail: 'Açıklama yazın.',
      });

    const [genre, level, lang] = await Promise.all([
      this.db.selectFrom('genres').selectAll().where('code', '=', b.genre).executeTakeFirst(),
      this.db.selectFrom('levels').selectAll().where('code', '=', b.level).executeTakeFirst(),
      this.db
        .selectFrom('languages')
        .select('code')
        .where('code', '=', b.language)
        .where('content_enabled', '=', true)
        .executeTakeFirst(),
    ]);
    if (!genre)
      throw apiError(422, 'validation', 'Bu tür seçilemez. Listeden başka bir tür seçin.', {
        genre: 'Geçersiz tür.',
      });
    if (!level || !WorksBase.levelAllowed(me.age, level.reader_min_age))
      throw apiError(
        422,
        'validation',
        'Bu düzeyde yazamazsınız: düzey, eseri okuyacak kişinin yaşıdır. Yaşınıza uygun bir düzey seçin.',
        { level: 'Bu düzey seçilemez.' },
      );
    if (!lang)
      throw apiError(422, 'validation', 'Bu dilde eser gönderimi kapalı. Başka bir dil seçin.', {
        language: 'Bu dil seçilemez.',
      });
    // F4: açık dilde editör sayısı ikinin altına düşünce yeni eser başlatma durur; süren eserler devam eder.
    if ((await languageEditorCount(this.db, lang.code)) < MIN_LANGUAGE_EDITORS)
      throw apiError(
        409,
        'language_paused',
        'Bu dilde yeni eser başlatma geçici olarak durdu: yeterli editör yok. Süren eserleriniz etkilenmez; daha sonra yeniden deneyin.',
      );
    if (genre.publish_mode === 'serial' && !b.estimatedParts)
      throw apiError(422, 'validation', 'Bölümlü eserde tahmini bölüm sayısı gerekli.', {
        estimatedParts: 'Bir sayı girin.',
      });

    const crafts = await this.db
      .selectFrom('account_crafts')
      .select(['craft_code', 'rank'])
      .where('account_id', '=', accountId)
      .execute();
    const accepted = crafts.some(
      (c) => c.craft_code === genre.craft_code && c.rank !== 'candidate',
    );
    if (b.section === 'authors' && !accepted)
      throw apiError(
        403,
        'no_acceptance',
        'Yazarlar Bölümü’ne henüz kabul edilmediniz. Herkesin Kalemi’nde eser başlatabilir ya da başvurabilirsiniz.',
        { section: 'Bu bölüm sizin için kilitli.' },
      );

    const docs = await this.documents(accountId);
    if (!docs.license || !docs.rules)
      throw apiError(
        503,
        'documents_missing',
        'Yayın izni ve şartname metinleri henüz hazır değil. Bir süre sonra yeniden deneyin.',
      );

    const season = await this.base.currentSeason();
    // Yalnızca tema ilan edilmiş ya da yazım dönemindeki sezona katılınır; aksi hâlde program dışı taslak.
    const inProgram =
      !!season &&
      ['announced', 'writing'].includes(season.season.status) &&
      season.phase !== 'closed';
    const limits =
      inProgram && season
        ? await this.limitFull(accountId, season.season.id, season.rules)
        : { serial: false, single: false };
    const full = genre.publish_mode === 'serial' ? limits.serial : limits.single;
    let noncompeting = me.isNoncompeting || b.priorAward || b.noncompeting || !inProgram;
    if (full && !noncompeting)
      throw apiError(
        409,
        'limit_full',
        'Bu sezon için bir bölümlü ve bir tek parça eser hakkınızı kullandınız. İsterseniz eseri yarışma dışı olarak başlatabilirsiniz.',
        { noncompeting: 'Yarışma dışı seçeneğini işaretleyin.' },
      );
    if (full) noncompeting = true;

    let categoryId: string | null = null;
    if (!noncompeting && season) {
      const c = await this.db
        .selectFrom('categories')
        .select(['id', 'is_open'])
        .where('season_id', '=', season.season.id)
        .where('genre_code', '=', b.genre)
        .where('level_code', '=', b.level)
        .where('section', '=', b.section)
        .where('language_code', '=', b.language)
        .executeTakeFirst();
      if (!c?.is_open)
        throw apiError(
          422,
          'category_closed',
          'Bu tür, düzey ve bölüm bu yıl açık değil. Başka bir seçim yapın ya da eseri yarışma dışı başlatın.',
          { genre: 'Bu yıl açık değil.' },
        );
      categoryId = c.id;
    }

    const pace = me.age >= 14 && me.age < 18 ? b.pace : 'daily';
    const workId = await this.db.transaction().execute(async (trx) => {
      // Katılım hakkı hesap kilidi altında yeniden sayılır: eşzamanlı iki sihirbaz aynı hakkı iki kez
      // kullanamaz (ikincisi yarışma dışı seçeneğiyle yeniden denenir).
      await trx
        .selectFrom('accounts')
        .select('id')
        .where('id', '=', accountId)
        .forNoKeyUpdate()
        .execute();
      if (!noncompeting && inProgram && season) {
        const again = await this.limitFull(accountId, season.season.id, season.rules, trx);
        if (genre.publish_mode === 'serial' ? again.serial : again.single)
          throw apiError(
            409,
            'limit_full',
            'Bu sezon için bir bölümlü ve bir tek parça eser hakkınızı kullandınız. İsterseniz eseri yarışma dışı olarak başlatabilirsiniz.',
            { noncompeting: 'Yarışma dışı seçeneğini işaretleyin.' },
          );
      }
      const w = await trx
        .insertInto('works')
        .values({
          author_account_id: accountId,
          season_id: inProgram && season ? season.season.id : null,
          category_id: categoryId,
          genre_code: b.genre,
          level_code: b.level,
          section: b.section,
          language_code: b.language,
          is_serial: genre.publish_mode === 'serial',
          title: b.title,
          synopsis: b.synopsis,
          estimated_parts: genre.publish_mode === 'serial' ? b.estimatedParts : null,
          is_noncompeting: noncompeting,
          publish_pace: pace,
        })
        .returning('id')
        .executeTakeFirstOrThrow();
      await trx
        .insertInto('ai_declarations')
        .values({
          work_id: w.id,
          used_none: !(b.aiSpellcheck || b.aiIdeation || b.aiOther),
          used_spellcheck: b.aiSpellcheck,
          used_ideation: b.aiIdeation,
          used_other: b.aiOther,
          detail: b.aiDetail ?? null,
        })
        .execute();
      const licenseConsent = await trx
        .insertInto('consents')
        .values({
          account_id: accountId,
          document_id: docs.license?.id ?? '',
          subject_type: 'work',
          subject_id: w.id,
        })
        .returning('id')
        .executeTakeFirstOrThrow();
      await trx
        .insertInto('consents')
        .values({
          account_id: accountId,
          document_id: docs.rules?.id ?? '',
          subject_type: 'work',
          subject_id: w.id,
        })
        .execute();
      await trx
        .insertInto('content_licenses')
        .values({ work_id: w.id, kind: 'platform', consent_id: licenseConsent.id })
        .execute();
      if (b.genre === 'question' && b.questionReuse)
        await trx
          .insertInto('content_licenses')
          .values({ work_id: w.id, kind: 'question_reuse', consent_id: licenseConsent.id })
          .execute();
      await trx
        .insertInto('account_crafts')
        .values({ account_id: accountId, craft_code: genre.craft_code, rank: 'candidate' })
        .onConflict((oc) => oc.doNothing())
        .execute();
      return w.id;
    });
    return { workId };
  }

  // ------------------------------------------------------------ S-03
  async work(accountId: string, workId: string): Promise<StudioWork> {
    const w = await this.base.ownWork(accountId, workId);
    const tz = await this.base.timezone();
    const today = dayIn(tz, this.base.now());
    const season = await this.base.seasonOf(w.season_id);
    const parts = await this.db
      .selectFrom('work_parts')
      .select([
        'id',
        'work_id',
        'part_no',
        'title',
        'status',
        'first_submitted_at',
        'scheduled_for',
        'published_at',
        'is_final',
        'draft_body',
        'published_revision_id',
      ])
      .where('work_id', '=', workId)
      .orderBy('part_no')
      .execute();
    const ids = parts.map((p) => p.id);
    const [revs, reads, votes, ai, licenses, change] = await Promise.all([
      ids.length
        ? this.db
            .selectFrom('part_revisions')
            .select(['part_id', 'word_count', 'revision_no'])
            .where('part_id', 'in', ids)
            .orderBy('revision_no', 'desc')
            .execute()
        : Promise.resolve([]),
      ids.length
        ? this.db
            .selectFrom('reading_progress')
            .select(['part_id', (eb) => eb.fn.countAll<number>().as('n')])
            .where('part_id', 'in', ids)
            .where('verified_read', '=', true)
            .groupBy('part_id')
            .execute()
        : Promise.resolve([]),
      ids.length
        ? this.db
            .selectFrom('votes')
            .select(['part_id', (eb) => eb.fn.countAll<number>().as('n')])
            .where('part_id', 'in', ids)
            .where('status', '=', 'valid')
            .groupBy('part_id')
            .execute()
        : Promise.resolve([]),
      this.db
        .selectFrom('ai_declarations')
        .selectAll()
        .where('work_id', '=', workId)
        .executeTakeFirstOrThrow(),
      this.db
        .selectFrom('content_licenses')
        .select(['kind', 'granted_at'])
        .where('work_id', '=', workId)
        .where('revoked_at', 'is', null)
        .execute(),
      ids.length
        ? this.db
            .selectFrom('review_decisions as d')
            .innerJoin('submissions as s', 's.id', 'd.submission_id')
            .select(['d.new_level_code', 'd.note_to_author'])
            .where('s.part_id', 'in', ids)
            .where('d.outcome', '=', 'change_level')
            .orderBy('d.created_at', 'desc')
            .executeTakeFirst()
        : Promise.resolve(undefined),
    ]);
    const cad =
      w.is_serial && OPEN_STATUSES.includes(w.status)
        ? await cadenceOf(this.base, w, parts, tz, season, today)
        : null;
    const open = OPEN_STATUSES.includes(w.status);
    const nextNo = nextPart(parts);
    const hasFinal = parts.some(
      (p) => p.is_final && p.status !== 'rejected' && p.status !== 'draft',
    );
    const canAdd =
      open &&
      !hasFinal &&
      (w.is_serial || parts.length === 0) &&
      (!parts.length ||
        nextNo > parts.length ||
        parts.some((p) => ['draft', 'changes_requested'].includes(p.status)) ||
        w.is_serial);
    const reason: NoncompetingReason | null = !w.is_noncompeting
      ? w.status === 'incomplete'
        ? 'incomplete'
        : null
      : !w.season_id
        ? 'out_of_program'
        : (await this.base.author(accountId)).isNoncompeting
          ? 'account'
          : 'chosen';
    return {
      workId: w.id,
      title: w.title,
      synopsis: w.synopsis,
      pendingSynopsis: w.pending_synopsis,
      genre: w.genre_code as GenreCode,
      level: w.level_code as LevelCode,
      section: w.section as Section,
      language: w.language_code,
      status: w.status as StudioWorkStatus,
      serial: w.is_serial,
      estimatedParts: w.estimated_parts,
      pace: w.publish_pace as 'daily' | 'alternate',
      noncompeting: w.is_noncompeting,
      noncompetingReason: reason,
      locked: parts.some((p) => p.first_submitted_at !== null),
      listed: w.listed,
      cadence: (cad?.cadence ?? null) as Cadence | null,
      season: season?.info ?? null,
      ai: {
        none: ai.used_none,
        spellcheck: ai.used_spellcheck,
        ideation: ai.used_ideation,
        other: ai.used_other,
        detail: ai.detail,
        declaredAt: new Date(ai.declared_at).toISOString(),
        updatedAt: new Date(ai.updated_at).toISOString(),
      },
      licenses: licenses.map((l) => ({
        kind: l.kind,
        grantedAt: new Date(l.granted_at).toISOString(),
      })),
      levelChange: change?.new_level_code
        ? { to: change.new_level_code as LevelCode, reason: change.note_to_author }
        : null,
      canAddPart: !!canAdd && open && (w.is_serial || parts.length === 0),
      nextPartNo: nextNo,
      parts: parts.map((p) => ({
        partNo: p.part_no,
        title: p.title,
        status: p.status,
        submittedAt: iso(p.first_submitted_at),
        publishedAt: iso(p.published_at),
        scheduledFor: iso(p.scheduled_for),
        words:
          revs.find((r) => r.part_id === p.id)?.word_count ??
          (p.draft_body ? docWordCount(p.draft_body as unknown as Doc) : 0),
        reads: Number(reads.find((r) => r.part_id === p.id)?.n ?? 0),
        likes: Number(votes.find((r) => r.part_id === p.id)?.n ?? 0),
      })),
    };
  }

  /** B13: tanıtım, tahmini bölüm sayısı ve yapay zekâ beyanı sonradan güncellenir; beyan tarihiyle kaydedilir. */
  async patch(accountId: string, workId: string, b: PatchWorkBody): Promise<Ok> {
    const w = await this.base.ownWork(accountId, workId);
    if (['withdrawn', 'removed', 'disqualified'].includes(w.status))
      throw apiError(
        409,
        'work_closed',
        'Bu eser artık düzenlenemez. Ayrıntı için eser durumuna bakın.',
      );
    if (b.aiGenerated)
      throw apiError(
        422,
        'ai_generated',
        'Metnin büyük ölçüde yapay zekâyla üretildiği bir eser kabul edilmez. Beyanı bu şekilde güncelleyemezsiniz.',
      );
    await this.db.transaction().execute(async (trx) => {
      const set: Record<string, unknown> = {};
      // Yayımlanmış eserin tanıtımı doğrudan okura geçmez (değişmez kural 1): bir sonraki bölümle
      // editöre gösterilir, bölüm yayımlanınca geçer. Yayından önce tanıtım ilk bölümle denetlenir.
      if (b.synopsis !== undefined) {
        if (!w.first_published_at) set.synopsis = b.synopsis;
        else if (b.synopsis === w.synopsis) {
          set.pending_synopsis = null;
          set.pending_synopsis_at = null;
        } else {
          set.pending_synopsis = b.synopsis;
          set.pending_synopsis_at = new Date();
        }
      }
      if (b.estimatedParts !== undefined && w.is_serial) set.estimated_parts = b.estimatedParts;
      if (Object.keys(set).length)
        await trx.updateTable('works').set(set).where('id', '=', workId).execute();
      const touched = ['aiSpellcheck', 'aiIdeation', 'aiOther', 'aiDetail'].some(
        (k) => (b as Record<string, unknown>)[k] !== undefined,
      );
      if (touched) {
        const old = await trx
          .selectFrom('ai_declarations')
          .selectAll()
          .where('work_id', '=', workId)
          .forUpdate()
          .executeTakeFirstOrThrow();
        const next = {
          used_spellcheck: b.aiSpellcheck ?? old.used_spellcheck,
          used_ideation: b.aiIdeation ?? old.used_ideation,
          used_other: b.aiOther ?? old.used_other,
          detail: b.aiDetail === undefined ? old.detail : b.aiDetail,
        };
        if (next.used_other && !next.detail)
          throw apiError(
            422,
            'validation',
            'Yapay zekâ kullanımını kısaca açıklamanız gerekiyor.',
            { aiDetail: 'Açıklama yazın.' },
          );
        const used_none = !(next.used_spellcheck || next.used_ideation || next.used_other);
        await trx
          .updateTable('ai_declarations')
          .set({ ...next, used_none, updated_at: new Date() })
          .where('work_id', '=', workId)
          .execute();
        await trx
          .insertInto('audit_log')
          .values({
            actor_account_id: accountId,
            actor_role: 'author',
            action: 'work.ai_declaration_update',
            subject_type: 'work',
            subject_id: workId,
            old_data: JSON.stringify({
              spellcheck: old.used_spellcheck,
              ideation: old.used_ideation,
              other: old.used_other,
              detail: old.detail,
            }),
            new_data: JSON.stringify({
              spellcheck: next.used_spellcheck,
              ideation: next.used_ideation,
              other: next.used_other,
              detail: next.detail,
            }),
          })
          .execute();
      }
    });
    return { ok: true };
  }
}

export type { Author };
