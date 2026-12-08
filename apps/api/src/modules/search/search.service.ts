import { Injectable } from '@nestjs/common';
import { cornerGenre, type SearchQuery, type SearchResult } from '@qlm/contracts';
import { sql } from 'kysely';
import { cornerOf, i18n, nn, ReaderBase, workStatus } from '../reader/reader-base';

const STATUS_DB = { ongoing: 'active', completed: 'completed', incomplete: 'incomplete' } as const;
const escapeLike = (s: string) => s.replace(/[\\%_]/g, (c) => `\\${c}`);

/**
 * O-10 Arama. Yalnızca ReaderView: yayımlanmamış bölüm, eser ve taslak hiçbir yoldan aranamaz.
 * Çocuk hesabında yaşa kapalı düzeyler sonuçlara girmez.
 */
@Injectable()
export class SearchService {
  constructor(private readonly base: ReaderBase) {}

  async search(q: SearchQuery, viewerId: string | null): Promise<SearchResult> {
    const { db } = this.base;
    const like = `%${escapeLike(q.q)}%`;
    const allowed = (await this.base.allowedLevels(viewerId)).filter(
      (l) => !q.level || l === q.level,
    );

    const seasons = await db
      .selectFrom('seasons')
      .select(['season_year', 'name_i18n'])
      .where('status', 'not in', ['draft', 'archived'])
      .orderBy('season_year', 'desc')
      .execute();

    let works: SearchResult['works'] = [];
    if (allowed.length) {
      let sel = db
        .selectFrom('reader_parts')
        .select([
          'work_id',
          'work_title',
          'pen_name',
          'synopsis',
          'genre_code',
          'level_code',
          'work_status',
        ])
        .distinctOn('work_id')
        .where('level_code', 'in', allowed)
        .where((eb) =>
          eb.or([
            eb('work_title', 'ilike', like),
            eb('synopsis', 'ilike', like),
            eb('pen_name', 'ilike', like),
          ]),
        );
      if (q.corner) sel = sel.where('genre_code', '=', cornerGenre[q.corner]);
      if (q.language) sel = sel.where('language_code', '=', q.language);
      if (q.section) sel = sel.where('section', '=', q.section);
      if (q.status) sel = sel.where('work_status', '=', STATUS_DB[q.status]);
      if (q.season) {
        const year = q.season;
        sel = sel.where(
          'season_id',
          'in',
          db.selectFrom('seasons').select('id').where('season_year', '=', year),
        );
      }
      const rows = await sel.orderBy('work_id').orderBy('part_no').limit(100).execute();
      const levels = await db.selectFrom('levels').select(['code', 'name_i18n']).execute();
      const needle = q.q.toLocaleLowerCase('tr');
      works = rows
        .map(nn)
        .sort((a, b) => {
          // Başlıkta geçen, tanıtımda geçenden önce gelir.
          const ra = a.work_title.toLocaleLowerCase('tr').includes(needle) ? 0 : 1;
          const rb = b.work_title.toLocaleLowerCase('tr').includes(needle) ? 0 : 1;
          return ra - rb || a.work_title.localeCompare(b.work_title, 'tr');
        })
        .slice(0, 30)
        .map((r) => ({
          workId: r.work_id,
          title: r.work_title,
          penName: r.pen_name,
          synopsis: r.synopsis,
          corner: cornerOf(r.genre_code),
          levelName: i18n(levels.find((l) => l.code === r.level_code)?.name_i18n),
          status: workStatus(r.work_status),
        }));
    }

    // Yazarlar: yalnızca yayımlanmış eseri olanlar (okur hesapları listelenmez).
    const authorRows = allowed.length
      ? await db
          .selectFrom('reader_profiles as p')
          .innerJoin('reader_parts as rp', 'rp.author_account_id', 'p.account_id')
          .select(['p.pen_name', sql<string>`count(distinct rp.work_id)`.as('works')])
          .where('p.pen_name', 'ilike', like)
          .where('rp.level_code', 'in', allowed)
          .groupBy('p.pen_name')
          .orderBy('p.pen_name')
          .limit(10)
          .execute()
      : [];

    const resRows = await db
      .selectFrom('theme_resources as r')
      .innerJoin('themes as t', 't.id', 'r.theme_id')
      .select(['r.id', 'r.kind', 'r.title', 'r.body'])
      .where('t.approved_at', 'is not', null)
      .where((eb) => eb.or([eb('r.title', 'ilike', like), eb('r.body', 'ilike', like)]))
      .orderBy('r.sort_order')
      .limit(10)
      .execute();

    let suggestions: SearchResult['suggestions'] = [];
    if (!works.length && allowed.length) {
      suggestions = (
        await db
          .selectFrom('reader_parts')
          .select(['work_id', 'work_title', 'pen_name'])
          .distinctOn('work_id')
          .where('level_code', 'in', allowed)
          .orderBy('work_id')
          .limit(40)
          .execute()
      )
        .map(nn)
        .sort((a, b) => a.work_title.localeCompare(b.work_title, 'tr'))
        .slice(0, 5)
        .map((r) => ({ workId: r.work_id, title: r.work_title, penName: r.pen_name }));
    }

    return {
      works,
      authors: authorRows.map((a) => ({ penName: a.pen_name as string, works: Number(a.works) })),
      resources: resRows.map((r) => ({
        id: r.id,
        kind: r.kind,
        title: r.title,
        excerpt: r.body.length > 160 ? `${r.body.slice(0, 157)}…` : r.body,
      })),
      suggestions,
      seasons: seasons.map((s) => ({ year: s.season_year, name: i18n(s.name_i18n) })),
    };
  }
}
