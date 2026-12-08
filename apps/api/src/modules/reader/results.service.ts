import { Injectable } from '@nestjs/common';
import {
  type AwardKind,
  isChildLevelCode,
  type PublicResults,
  type ResultsQuery,
} from '@qlm/contracts';
import { config } from '../../core/config';
import { readRules } from '../program/rules.service';
import { ReaderBase } from './reader-base';

const iso = (d: Date | string) => new Date(d).toISOString();
const DAY_MS = 86_400_000;
const KIND_ORDER: AwardKind[] = ['first', 'second', 'third', 'readers_choice'];

/**
 * O-15 sonuçlar ve ödüller (E5). Yalnızca ilan edilmiş, geri alınmamış ödüller (`reader_awards`) ve ilan
 * kaydı (`reader_category_results`) okunur; puanlar ve tam sıralama okura gösterilmez. Çocuk kategorilerinde
 * ad yalnızca velinin ayrıca onayladığı yazımla, değilse rumuz.
 */
@Injectable()
export class ResultsService {
  constructor(private readonly base: ReaderBase) {}

  async page(q: ResultsQuery): Promise<PublicResults> {
    const { db } = this.base;
    const seasons = await db
      .selectFrom('seasons as s')
      .innerJoin('programs as p', 'p.id', 's.program_id')
      .leftJoin('themes as t', (j) =>
        j.onRef('t.season_id', '=', 's.id').on('t.language_code', '=', config.defaultLanguage),
      )
      .select(['s.id', 's.season_year', 's.status', 's.appeal_days', 's.rules', 't.title'])
      .where('p.slug', '=', config.defaultProgram)
      .where('s.status', 'in', ['judging', 'results', 'archived'])
      .orderBy('s.season_year', 'desc')
      .execute();
    const list = seasons.map((s) => ({ year: s.season_year, theme: s.title ?? null }));
    const announced = new Set(
      (await db.selectFrom('reader_category_results').select('season_id').distinct().execute()).map(
        (r) => r.season_id,
      ),
    );
    const s =
      (q.sezon ? seasons.find((x) => x.season_year === q.sezon) : undefined) ??
      seasons.find((x) => announced.has(x.id)) ??
      seasons[0];
    if (!s) return { seasons: list, season: null, categories: [], selected: null };
    const [cats, results, awards] = await Promise.all([
      db
        .selectFrom('categories')
        .select(['id', 'genre_code', 'level_code', 'section', 'judge_weight', 'reader_weight'])
        .where('season_id', '=', s.id)
        .where('is_open', '=', true)
        .orderBy('genre_code')
        .orderBy('level_code')
        .execute(),
      db.selectFrom('reader_category_results').selectAll().where('season_id', '=', s.id).execute(),
      db
        .selectFrom('reader_awards')
        .select([
          'category_id',
          'kind',
          'work_id',
          'work_title',
          'pen_name',
          'public_name',
          'promoted_from',
        ])
        .where('season_id', '=', s.id)
        .execute(),
    ]);
    const any = results.length > 0;
    // Bazı kategoriler ilan edilmişken bekleyen kategori listelenmez: "bekletiliyor" demek o kategoride açık
    // bir dosya (hile, itiraz, telif, kurul) olduğunu dolaylı söyler. Hiç ilan yokken hepsi "sürüyor" görünür.
    const shownCats = any ? cats.filter((c) => results.some((x) => x.category_id === c.id)) : cats;
    const categories: PublicResults['categories'] = shownCats.map((c) => {
      const r = results.find((x) => x.category_id === c.id);
      const at = r?.announced_at ? new Date(r.announced_at) : null;
      return {
        categoryId: c.id,
        genre: c.genre_code as PublicResults['categories'][number]['genre'],
        level: c.level_code as PublicResults['categories'][number]['level'],
        section: c.section,
        state: r ? 'announced' : 'pending',
        announcedAt: at ? iso(at) : null,
        appealUntil: at ? iso(new Date(at.getTime() + s.appeal_days * DAY_MS)) : null,
        noAward: !!r?.no_award,
        updateNote: r?.update_note ?? null,
        childLevel: isChildLevelCode(c.level_code),
        weights: { judge: Number(c.judge_weight), reader: Number(c.reader_weight) },
        awards: r
          ? awards
              .filter((a) => a.category_id === c.id)
              .sort(
                (a, b) =>
                  KIND_ORDER.indexOf(a.kind as AwardKind) - KIND_ORDER.indexOf(b.kind as AwardKind),
              )
              .map((a) => ({
                kind: a.kind as AwardKind,
                workId: a.work_id as string,
                title: a.work_title as string,
                name: (a.public_name ?? a.pen_name) as string,
                promoted: !!a.promoted_from,
              }))
          : [],
      };
    });
    const selected =
      (q.kategori && categories.find((c) => c.categoryId === q.kategori)?.categoryId) ??
      categories.find((c) => c.state === 'announced')?.categoryId ??
      categories[0]?.categoryId ??
      null;
    return {
      seasons: list,
      season: {
        year: s.season_year,
        theme: s.title ?? null,
        appealDays: s.appeal_days,
        bonusPct: readRules(s.rules).consistencyBonusPct,
      },
      categories,
      selected,
    };
  }

  /** O-12 yazar profili: ilan edilmiş ödüller (yıl, tür ve eser). */
  async ofAuthor(penName: string): Promise<{ title: string }[]> {
    const rows = await this.base.db
      .selectFrom('reader_awards')
      .select(['season_year', 'kind', 'work_title'])
      .where('pen_name', '=', penName)
      .orderBy('season_year', 'desc')
      .execute();
    const label: Record<string, string> = {
      first: 'birincilik',
      second: 'ikincilik',
      third: 'üçüncülük',
      readers_choice: 'Okurların Seçimi',
    };
    return rows.map((r) => ({
      title: `${r.season_year} · ${r.work_title} · ${label[r.kind as string] ?? r.kind}`,
    }));
  }
}
