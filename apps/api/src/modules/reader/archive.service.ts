import { Injectable, NotFoundException } from '@nestjs/common';
import type {
  ArchivePage,
  ArchiveQuery,
  GenreCode,
  LevelCode,
  LittlePensPage,
  LittlePensQuery,
} from '@qlm/contracts';
import { DocSchema } from '@qlm/contracts';
import { config } from '../../core/config';
import { i18n, ReaderBase } from './reader-base';

const iso = (d: Date | string) => new Date(d).toISOString();
type Book = NonNullable<ArchivePage['selected']>['anthologies'][number];
const KIND_ORDER = ['first', 'second', 'third', 'readers_choice'];

/**
 * O-16 arşiv ve O-18 Küçük Kalemler. Yalnızca okur görünümleri: `reader_awards` (ödül, yazar eseri kaldırsa da
 * ad ve ödülle kalır), `reader_parts` (metin açık mı), `reader_anthologies` ve `reader_little_pens` (çocuğun
 * yalnızca rumuzu ve yaşı; okul, şehir ve gönderen yok).
 */
@Injectable()
export class ArchiveService {
  constructor(private readonly base: ReaderBase) {}

  async archive(q: ArchiveQuery): Promise<ArchivePage> {
    const { db } = this.base;
    const seasons = await db
      .selectFrom('seasons as s')
      .innerJoin('programs as p', 'p.id', 's.program_id')
      .select(['s.id', 's.season_year', 's.name_i18n'])
      .where('p.slug', '=', config.defaultProgram)
      .where('s.status', '=', 'archived')
      .orderBy('s.season_year', 'desc')
      .execute();
    const list = seasons.map((s) => ({ id: s.id, year: s.season_year, name: i18n(s.name_i18n) }));
    const s = q.sezon ? seasons.find((x) => x.id === q.sezon) : seasons[0];
    if (q.sezon && !s) throw new NotFoundException();
    if (!s) return { seasons: list, selected: null };
    const [theme, cats, awards, antho] = await Promise.all([
      db
        .selectFrom('themes')
        .select(['title', 'body'])
        .where('season_id', '=', s.id)
        .where('language_code', '=', config.defaultLanguage)
        .executeTakeFirst(),
      db
        .selectFrom('categories')
        .select(['id', 'genre_code', 'level_code', 'section'])
        .where('season_id', '=', s.id)
        .where('is_open', '=', true)
        .orderBy('genre_code')
        .orderBy('level_code')
        .execute(),
      db
        .selectFrom('reader_awards')
        .select([
          'award_id',
          'kind',
          'category_id',
          'work_id',
          'work_title',
          'pen_name',
          'public_name',
        ])
        .where('season_id', '=', s.id)
        .$if(!!q.kategori, (qb) => qb.where('category_id', '=', q.kategori as string))
        .execute(),
      db
        .selectFrom('reader_anthologies')
        .selectAll()
        .where('season_id', '=', s.id)
        .orderBy('title')
        .orderBy('sort_order')
        .execute(),
    ]);
    const ids = [...new Set(awards.map((a) => a.work_id as string))];
    const open = new Set(
      ids.length
        ? (
            await db
              .selectFrom('reader_parts')
              .select('work_id')
              .where('work_id', 'in', ids)
              .distinct()
              .execute()
          ).map((r) => r.work_id)
        : [],
    );
    const books = new Map<string, Book>();
    for (const r of antho) {
      const k = r.anthology_id as string;
      if (!books.has(k))
        books.set(k, {
          title: r.title as string,
          printed: r.status === 'printed',
          printedAt: r.printed_at ? iso(r.printed_at) : null,
          works: [],
        });
      books
        .get(k)
        ?.works.push({ workTitle: r.work_title as string, name: r.display_name as string });
    }
    return {
      seasons: list,
      selected: {
        id: s.id,
        year: s.season_year,
        name: i18n(s.name_i18n),
        theme: theme
          ? { title: theme.title, summary: theme.body.split('\n')[0]?.slice(0, 400) ?? null }
          : null,
        categories: cats.map((c) => ({
          id: c.id,
          genre: c.genre_code as GenreCode,
          level: c.level_code as LevelCode,
          section: c.section,
        })),
        awards: awards
          .sort(
            (a, b) => KIND_ORDER.indexOf(a.kind as string) - KIND_ORDER.indexOf(b.kind as string),
          )
          .map((a) => ({
            awardId: a.award_id as string,
            kind: a.kind as string,
            categoryId: a.category_id as string,
            workId: a.work_id as string,
            workTitle: a.work_title as string,
            name: (a.public_name ?? a.pen_name) as string,
            readable: open.has(a.work_id as string),
          })),
        anthologies: [...books.values()],
      },
    };
  }

  async littlePens(q: LittlePensQuery): Promise<LittlePensPage> {
    const rows = await this.base.db
      .selectFrom('reader_little_pens')
      .select([
        'work_id',
        'work_title',
        'genre_code',
        'child_pen_name',
        'child_age',
        'published_at',
      ])
      .orderBy('published_at', 'desc')
      .limit(200)
      .execute();
    const items = rows.map((r) => ({
      workId: r.work_id as string,
      title: r.work_title as string,
      genre: r.genre_code as GenreCode,
      penName: r.child_pen_name as string,
      age: r.child_age as number,
      publishedAt: iso(r.published_at as Date),
    }));
    let selected: LittlePensPage['selected'] = null;
    if (q.eser) {
      const r = await this.base.db
        .selectFrom('reader_little_pens')
        .selectAll()
        .where('work_id', '=', q.eser)
        .executeTakeFirst();
      if (!r) throw new NotFoundException();
      selected = {
        workId: r.work_id as string,
        title: r.work_title as string,
        genre: r.genre_code as GenreCode,
        penName: r.child_pen_name as string,
        age: r.child_age as number,
        publishedAt: iso(r.published_at as Date),
        body: DocSchema.parse(r.body),
      };
    }
    return { items, selected };
  }
}
