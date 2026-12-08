import { createHash } from 'node:crypto';
import { Injectable } from '@nestjs/common';
import {
  type Corner,
  cornerGenre,
  type Doc,
  firstParagraph,
  type HomeIssue,
  type HomeQuery,
  type WorkRef,
} from '@qlm/contracts';
import type { ReaderView } from '@qlm/db';
import type { Kysely } from 'kysely';
import { config } from '../../core/config';
import { ReaderBase } from './reader-base';

const WORDS_PER_MINUTE = 200;
const CHILD_LEVELS = new Set(['primary', 'middle']);
type ListKind = 'top10' | 'new_works' | 'readers_discovery';
type LatestPart = WorkRef & { synopsis: string | null };

const i18n = (v: unknown, lang: string): string => {
  const m = (v ?? {}) as Record<string, string>;
  return m[lang] ?? m[config.defaultLanguage] ?? Object.values(m)[0] ?? '';
};
const toDate = (d: Date | string): string =>
  typeof d === 'string' ? d.slice(0, 10) : d.toISOString().slice(0, 10);

/**
 * O-01 "günün sayısı". Yerleşim kuralı (Tasarım §5): kapak her zaman günün listesinin birincisidir;
 * hiçbir eser elle öne çıkarılamaz. Bu servis yalnızca okur görünümünü (ReaderView) kullanır.
 */
@Injectable()
export class HomeService {
  private readonly db: Kysely<ReaderView>;
  constructor(private readonly base: ReaderBase) {
    this.db = base.db;
  }

  async issue(
    q: HomeQuery,
    viewerId: string | null,
    lang = config.defaultLanguage,
  ): Promise<HomeIssue> {
    // Yaşa göre kısıtlı düzey adresle de istenemez (O-03, O-04 ve O-05 ile aynı kural).
    await this.base.requireLevel(q.level, viewerId);
    const genre = cornerGenre[q.corner as Corner];
    const season = await this.db
      .selectFrom('seasons')
      .innerJoin('programs', 'programs.id', 'seasons.program_id')
      .select([
        'seasons.id',
        'seasons.writing_starts_at',
        'seasons.writing_ends_at',
        'programs.name_i18n',
        'programs.organizer',
        'programs.default_language',
      ])
      .where('programs.slug', '=', config.defaultProgram)
      .where('seasons.status', 'not in', ['draft', 'archived'])
      .orderBy('seasons.season_year', 'desc')
      .executeTakeFirst();

    const [g, l] = await Promise.all([
      this.db.selectFrom('genres').select('name_i18n').where('code', '=', genre).executeTakeFirst(),
      this.db
        .selectFrom('levels')
        .select('name_i18n')
        .where('code', '=', q.level)
        .executeTakeFirst(),
    ]);
    const childLayout = CHILD_LEVELS.has(q.level);
    const category = season
      ? await this.db
          .selectFrom('categories')
          .select('id')
          .where('season_id', '=', season.id)
          .where('genre_code', '=', genre)
          .where('level_code', '=', q.level)
          .where('section', '=', q.section)
          .where('language_code', '=', season.default_language)
          .where('is_open', '=', true)
          .executeTakeFirst()
      : undefined;

    // Gün: istenen sayı; yoksa kategorinin son yayımlanmış listesi; o da yoksa sezonun son liste günü.
    const date =
      q.date ??
      (category ? await this.latestListDate(category.id) : null) ??
      (season ? await this.latestSeasonListDate(season.id) : null) ??
      toDate(new Date());
    const theme = season
      ? await this.db
          .selectFrom('themes')
          .select('title')
          .where('season_id', '=', season.id)
          .where('language_code', 'in', [lang, season.default_language])
          .orderBy((eb) => eb.case().when('language_code', '=', lang).then(0).else(1).end())
          .executeTakeFirst()
      : undefined;

    const lists = category
      ? await this.lists(category.id, q.level, date)
      : { top10: [], new_works: [], readers_discovery: [] };
    const top10 = childLayout ? lists.top10.slice(0, 3) : lists.top10;
    const first = top10[0];
    const cover = first && !childLayout ? await this.cover(first, viewerId) : null;
    const exclude = new Set(top10.map((w) => w.workId));
    const random = category
      ? await this.random(category.id, q.level, exclude, `${date}:${viewerId ?? 'misafir'}`)
      : null;

    return {
      masthead: {
        date,
        writingDay: season
          ? this.writingDay(date, season.writing_starts_at, season.writing_ends_at)
          : null,
        themeTitle: theme?.title ?? null,
        programName: season ? i18n(season.name_i18n, lang) : '',
        organizer: season?.organizer ?? '',
      },
      category: {
        corner: q.corner,
        genreName: i18n(g?.name_i18n, lang),
        levelName: i18n(l?.name_i18n, lang),
        section: q.section,
        childLayout,
      },
      cover,
      top10: top10.map((w, i) => ({
        rank: i + 1,
        workId: w.workId,
        title: w.title,
        penName: w.penName,
        partNo: w.partNo,
      })),
      columns: [
        { kind: 'new_works', work: lists.new_works[0] ?? null },
        { kind: 'readers_discovery', work: lists.readers_discovery[0] ?? null },
        { kind: 'random', work: random },
      ],
      empty:
        top10.length === 0
          ? {
              genre,
              writingEndsAt: season?.writing_ends_at ? toDate(season.writing_ends_at) : null,
            }
          : null,
    };
  }

  private async latestListDate(categoryId: string): Promise<string | null> {
    const r = await this.db
      .selectFrom('daily_lists')
      .select((eb) => eb.fn.max('list_date').as('d'))
      .where('category_id', '=', categoryId)
      .where('published_at', 'is not', null)
      .executeTakeFirst();
    return r?.d ? toDate(r.d as Date) : null;
  }

  private async latestSeasonListDate(seasonId: string): Promise<string | null> {
    const r = await this.db
      .selectFrom('daily_lists')
      .innerJoin('categories', 'categories.id', 'daily_lists.category_id')
      .select((eb) => eb.fn.max('daily_lists.list_date').as('d'))
      .where('categories.season_id', '=', seasonId)
      .where('daily_lists.published_at', 'is not', null)
      .executeTakeFirst();
    return r?.d ? toDate(r.d as Date) : null;
  }

  /** Liste girdileri, okur görünümündeki en son yayımlanmış bölümle birlikte. Yayında olmayan eser düşer. */
  private async lists(
    categoryId: string,
    level: string,
    date: string,
  ): Promise<Record<ListKind, LatestPart[]>> {
    const rows = await this.db
      .selectFrom('daily_lists as l')
      .innerJoin('daily_list_entries as e', 'e.list_id', 'l.id')
      .innerJoin(
        (eb) =>
          eb
            .selectFrom('reader_parts')
            .distinctOn('work_id')
            .select(['work_id', 'work_title', 'pen_name', 'part_no', 'synopsis'])
            // Liste yayımlandıktan sonra düzeyi değişen eser bu düzeyin sayısında gösterilmez.
            .where('level_code', '=', level)
            .orderBy('work_id')
            .orderBy('part_no', 'desc')
            .as('rp'),
        (join) => join.onRef('rp.work_id', '=', 'e.work_id'),
      )
      .select([
        'l.kind',
        'e.rank',
        'rp.work_id',
        'rp.work_title',
        'rp.pen_name',
        'rp.part_no',
        'rp.synopsis',
      ])
      .where('l.category_id', '=', categoryId)
      .where('l.list_date', '=', new Date(`${date}T00:00:00Z`))
      .where('l.published_at', 'is not', null)
      .orderBy('l.kind')
      .orderBy('e.rank')
      .execute();
    const out: Record<ListKind, LatestPart[]> = { top10: [], new_works: [], readers_discovery: [] };
    for (const r of rows) {
      out[r.kind as ListKind]?.push({
        workId: r.work_id as string,
        title: r.work_title as string,
        penName: r.pen_name as string,
        partNo: r.part_no as number,
        synopsis: r.synopsis,
      });
    }
    return out;
  }

  private async cover(w: LatestPart, viewerId: string | null): Promise<HomeIssue['cover']> {
    const part = await this.db
      .selectFrom('reader_parts')
      .select(['part_no', 'part_title', 'body', 'word_count'])
      .where('work_id', '=', w.workId)
      .where('part_no', '=', w.partNo)
      .executeTakeFirstOrThrow();
    let continuePartNo: number | null = null;
    if (viewerId) {
      const read = await this.db
        .selectFrom('reading_progress as p')
        .innerJoin('reader_parts as rp', 'rp.part_id', 'p.part_id')
        .select((eb) => eb.fn.max('rp.part_no').as('n'))
        .where('p.account_id', '=', viewerId)
        .where('rp.work_id', '=', w.workId)
        .executeTakeFirst();
      const n = read?.n as number | null | undefined;
      if (n) continuePartNo = Math.min(n + 1, w.partNo);
    }
    return {
      workId: w.workId,
      title: w.title,
      synopsis: w.synopsis,
      penName: w.penName,
      partNo: part.part_no as number,
      partTitle: part.part_title,
      readingMinutes: Math.max(
        1,
        Math.round(((part.word_count as number) ?? 0) / WORDS_PER_MINUTE),
      ),
      opening: firstParagraph(part.body as unknown as Doc),
      continuePartNo,
    };
  }

  /** Her okur için ayrı ama gün içinde sabit rastgele öneri (okur kimliği + tarih tohumu). */
  private async random(
    categoryId: string,
    level: string,
    exclude: Set<string>,
    seed: string,
  ): Promise<LatestPart | null> {
    const rows = await this.db
      .selectFrom('reader_parts')
      .distinctOn('work_id')
      .select(['work_id', 'work_title', 'pen_name', 'part_no', 'synopsis'])
      .where('category_id', '=', categoryId)
      .where('level_code', '=', level)
      .orderBy('work_id')
      .orderBy('part_no', 'desc')
      .execute();
    const pool = rows.filter((r) => !exclude.has(r.work_id as string));
    if (!pool.length) return null;
    const h = createHash('sha256').update(seed).digest().readUInt32BE(0);
    const r = pool[h % pool.length];
    if (!r) return null;
    return {
      workId: r.work_id as string,
      title: r.work_title as string,
      penName: r.pen_name as string,
      partNo: r.part_no as number,
      synopsis: r.synopsis,
    };
  }

  private writingDay(date: string, start: Date | null, end: Date | null): number | null {
    if (!start) return null;
    const d = new Date(`${date}T12:00:00Z`).getTime();
    if (d < start.getTime() || (end && d > end.getTime())) return null;
    return Math.floor((d - start.getTime()) / 86_400_000) + 1;
  }
}
