import { Injectable } from '@nestjs/common';
import {
  type Corner,
  type CornerPage,
  type CornerQuery,
  cornerGenre,
  type ListPage,
  type ListQuery,
  type ThemePage,
  type WorkCard,
} from '@qlm/contracts';
import { config } from '../../core/config';
import { cornerOf, dayIn, i18n, ReaderBase, toDate, workStatus } from './reader-base';

type PartRow = {
  work_id: string;
  work_title: string;
  pen_name: string;
  synopsis: string | null;
  work_status: string;
  parts: number;
  last_at: Date;
};

const emptyTheme: ThemePage = {
  seasonYear: 0,
  seasonName: '',
  title: '',
  body: '',
  language: config.defaultLanguage,
  isFallbackLanguage: false,
  resources: [],
  calendar: {
    writingStartsAt: null,
    writingEndsAt: null,
    completionEndsAt: null,
    readingEndsAt: null,
    resultsAt: null,
  },
  openCategories: [],
};

/** O-02 Tema, O-03 Kategori, O-04 Liste. Yalnızca ReaderBase üzerinden ReaderView kullanır. */
@Injectable()
export class DiscoveryService {
  constructor(private readonly base: ReaderBase) {}

  async theme(lang = config.defaultLanguage): Promise<ThemePage> {
    const { db } = this.base;
    const season = await this.base.season();
    if (!season) return { ...emptyTheme };
    const themes = await db
      .selectFrom('themes')
      .select(['id', 'language_code', 'title', 'body'])
      .where('season_id', '=', season.id)
      .where('language_code', 'in', [lang, season.default_language])
      .execute();
    const t = themes.find((x) => x.language_code === lang) ?? themes[0];
    if (!t) return { ...emptyTheme, seasonYear: season.season_year };
    const [resources, cats] = await Promise.all([
      db
        .selectFrom('theme_resources')
        .select(['id', 'kind', 'genre_code', 'level_code', 'title', 'body'])
        .where('theme_id', '=', t.id)
        .orderBy('sort_order')
        .execute(),
      db
        .selectFrom('categories')
        .select(['genre_code', 'level_code', 'section'])
        .where('season_id', '=', season.id)
        .where('is_open', '=', true)
        .execute(),
    ]);
    const d = (v: Date | null) => (v ? dayIn(season.timezone, v) : null);
    const seen = new Set<string>();
    const openCategories = [];
    for (const c of cats) {
      const key = `${c.genre_code}/${c.level_code}/${c.section}`;
      if (seen.has(key)) continue;
      seen.add(key);
      openCategories.push({
        corner: cornerOf(c.genre_code),
        level: c.level_code as 'high',
        section: c.section as 'everyone',
      });
    }
    return {
      seasonYear: season.season_year,
      seasonName: i18n(season.name_i18n, lang),
      title: t.title,
      body: t.body,
      language: t.language_code,
      isFallbackLanguage: t.language_code !== lang,
      resources: resources.map((r) => ({
        id: r.id,
        kind: r.kind as ThemePage['resources'][number]['kind'],
        genre: r.genre_code as ThemePage['resources'][number]['genre'],
        level: r.level_code as ThemePage['resources'][number]['level'],
        title: r.title,
        body: r.body,
      })),
      calendar: {
        writingStartsAt: d(season.writing_starts_at),
        writingEndsAt: d(season.writing_ends_at),
        completionEndsAt: d(season.completion_ends_at),
        readingEndsAt: d(season.reading_ends_at),
        resultsAt: d(season.results_at),
      },
      openCategories,
    };
  }

  async corner(corner: Corner, q: CornerQuery, viewerId: string | null): Promise<CornerPage> {
    await this.base.requireLevel(q.level, viewerId);
    const { season, categoryId, info } = await this.base.category(corner, q.level, q.section);
    const sort = info.childLayout ? 'newest' : q.sort;
    const empty = {
      genre: cornerGenre[corner],
      writingEndsAt: season?.writing_ends_at ? toDate(season.writing_ends_at) : null,
    };
    if (!categoryId || !season) return { category: info, sort, works: [], empty };

    const rows = (await this.base.db
      .selectFrom('reader_parts')
      .select((eb) => [
        'work_id',
        'work_title',
        'pen_name',
        'synopsis',
        'work_status',
        eb.fn.countAll<number>().as('parts'),
        eb.fn.max('published_at').as('last_at'),
      ])
      .where('category_id', '=', categoryId)
      .where('level_code', '=', q.level)
      .groupBy(['work_id', 'work_title', 'pen_name', 'synopsis', 'work_status'])
      .execute()) as unknown as PartRow[];

    const top = await this.latestEntries(categoryId, 'top10');
    const topRank = new Map(top.map((w, i) => [w, i]));
    let cards: WorkCard[] = rows.map((r) => ({
      workId: r.work_id,
      title: r.work_title,
      penName: r.pen_name,
      synopsis: r.synopsis,
      partCount: Number(r.parts),
      status: workStatus(r.work_status),
      lastPartDate: dayIn(season.timezone, r.last_at),
      inTop10: topRank.has(r.work_id),
    }));
    const lastAt = new Map(rows.map((r) => [r.work_id, r.last_at.getTime()]));
    if (sort === 'completed') cards = cards.filter((c) => c.status === 'completed');
    if (sort === 'today') {
      // Bugünün listesindekiler liste sırasıyla, ardından kalanlar en yeniden eskiye.
      cards.sort(
        (a, b) =>
          (topRank.get(a.workId) ?? 1e6) - (topRank.get(b.workId) ?? 1e6) ||
          (lastAt.get(b.workId) ?? 0) - (lastAt.get(a.workId) ?? 0),
      );
    } else {
      cards.sort((a, b) => (lastAt.get(b.workId) ?? 0) - (lastAt.get(a.workId) ?? 0));
    }
    // Çocuk kategorilerinde tam liste ve sıra gösterilmez: yalnızca ilk 3 (sıralamasız karışık değil, liste sırasıyla).
    if (info.childLayout) cards = cards.slice(0, 3);
    return { category: info, sort, works: cards, empty: cards.length ? null : empty };
  }

  /** En son yayımlanmış listenin eser kimlikleri sırayla. */
  private async latestEntries(categoryId: string, kind: ListQuery['kind']): Promise<string[]> {
    const l = await this.base.db
      .selectFrom('daily_lists')
      .select(['id'])
      .where('category_id', '=', categoryId)
      .where('kind', '=', kind)
      .where('published_at', 'is not', null)
      .orderBy('list_date', 'desc')
      .limit(1)
      .executeTakeFirst();
    if (!l) return [];
    const e = await this.base.db
      .selectFrom('daily_list_entries')
      .select('work_id')
      .where('list_id', '=', l.id)
      .orderBy('rank')
      .execute();
    return e.map((x) => x.work_id);
  }

  async list(
    corner: Corner,
    date: string,
    q: ListQuery,
    viewerId: string | null,
  ): Promise<ListPage> {
    await this.base.requireLevel(q.level, viewerId);
    const { season, categoryId, info } = await this.base.category(corner, q.level, q.section);
    const base: ListPage = {
      kind: q.kind,
      category: info,
      requestedDate: date,
      date: null,
      previousDate: null,
      nextDate: null,
      entries: [],
      formula: null,
    };
    if (!categoryId || !season) return base;

    const { db } = this.base;
    const listWhere = () =>
      db
        .selectFrom('daily_lists')
        .where('category_id', '=', categoryId)
        .where('kind', '=', q.kind)
        .where('published_at', 'is not', null);
    // İstenen gün hazır değilse bir önceki yayımlanmış gün (D1).
    const shown = await listWhere()
      .select(['id', 'list_date', 'formula_id'])
      .where('list_date', '<=', new Date(`${date}T00:00:00Z`))
      .orderBy('list_date', 'desc')
      .limit(1)
      .executeTakeFirst();
    if (!shown) {
      const next = await listWhere()
        .select((eb) => eb.fn.min('list_date').as('d'))
        .executeTakeFirst();
      return { ...base, nextDate: next?.d ? toDate(next.d as Date) : null };
    }
    const shownDate = toDate(shown.list_date as Date);
    const [prev, next, entries, formula] = await Promise.all([
      listWhere()
        .select((eb) => eb.fn.max('list_date').as('d'))
        .where('list_date', '<', new Date(`${shownDate}T00:00:00Z`))
        .executeTakeFirst(),
      listWhere()
        .select((eb) => eb.fn.min('list_date').as('d'))
        .where('list_date', '>', new Date(`${shownDate}T00:00:00Z`))
        .executeTakeFirst(),
      db
        .selectFrom('daily_list_entries as e')
        .innerJoin(
          (eb) =>
            eb
              .selectFrom('reader_parts')
              .distinctOn('work_id')
              .select(['work_id', 'work_title', 'pen_name', 'part_no'])
              .where('level_code', '=', q.level)
              .orderBy('work_id')
              .orderBy('part_no', 'desc')
              .as('rp'),
          (j) => j.onRef('rp.work_id', '=', 'e.work_id'),
        )
        .select(['e.rank', 'rp.work_id', 'rp.work_title', 'rp.pen_name', 'rp.part_no'])
        .where('e.list_id', '=', shown.id)
        .orderBy('e.rank')
        .execute(),
      this.formula(shown.formula_id, season.id),
    ]);
    const limit = info.childLayout ? 3 : 10;
    return {
      ...base,
      date: shownDate,
      previousDate: prev?.d ? toDate(prev.d as Date) : null,
      nextDate: next?.d ? toDate(next.d as Date) : null,
      entries: entries.slice(0, limit).map((r) => ({
        rank: r.rank,
        workId: r.work_id as string,
        title: r.work_title as string,
        penName: r.pen_name as string,
        partNo: r.part_no as number,
      })),
      formula,
    };
  }

  /** Listenin hesabında kullanılan ağırlıklar (yüzde). Listede kayıtlı formül, yoksa sezonun son sürümü. */
  private async formula(formulaId: string | null, seasonId: string): Promise<ListPage['formula']> {
    const q = this.base.db
      .selectFrom('ranking_formulas')
      .select(['w_verified_reads', 'w_votes', 'w_continuation', 'w_consistency', 'lookback_days']);
    const f = await (formulaId
      ? q.where('id', '=', formulaId)
      : q.where('season_id', '=', seasonId).orderBy('version', 'desc').limit(1)
    ).executeTakeFirst();
    if (!f) return null;
    const pct = (n: string | number) => Math.round(Number(n) * 100);
    return {
      verifiedReads: pct(f.w_verified_reads),
      votes: pct(f.w_votes),
      continuation: pct(f.w_continuation),
      consistency: pct(f.w_consistency),
      lookbackDays: f.lookback_days,
    };
  }
}
