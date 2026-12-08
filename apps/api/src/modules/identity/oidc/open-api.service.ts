import { Injectable } from '@nestjs/common';
import type { CompetitionRecord, OpenCatalogPage, OpenCatalogQuery } from '@qlm/contracts';
import { asView, type DB, type ReaderView } from '@qlm/db';
import type { Kysely } from 'kysely';
import { apiError } from '../../../core/api-error';
import { InjectDb } from '../../../core/db.module';
import { ageOn } from '../identity.util';

/**
 * Açık arayüzün veri uçları. Kataloğa yalnızca okur görünümünden (yayımlanmış, kişisel veri yok) bakılır; kullanıcının
 * kendi yarışma kaydı yalnızca kendi jetonuyla ve yalnızca yetişkin hesapta döner, eser metni içermez.
 */
@Injectable()
export class OpenApiService {
  private readonly reader: Kysely<ReaderView>;
  constructor(@InjectDb() private readonly full: Kysely<DB>) {
    this.reader = asView<ReaderView>(full);
  }

  async catalog(q: OpenCatalogQuery): Promise<OpenCatalogPage> {
    let qb = this.reader
      .selectFrom('reader_parts')
      .select((eb) => [
        'work_id',
        eb.fn.min('work_title').as('title'),
        eb.fn.min('pen_name').as('pen_name'),
        eb.fn.min('genre_code').as('genre'),
        eb.fn.min('language_code').as('language'),
        eb.fn.min('work_status').as('status'),
        eb.fn.countAll<number>().as('parts'),
      ])
      .where('section', '<>', 'little_pens')
      .groupBy('work_id')
      .orderBy('work_id')
      .limit(q.limit + 1);
    if (q.cursor) qb = qb.where('work_id', '>', q.cursor);
    const rows = await qb.execute();
    const page = rows.slice(0, q.limit);
    return {
      works: page.map((r) => ({
        workId: r.work_id as string,
        title: r.title as string,
        penName: r.pen_name as string,
        genre: r.genre as string,
        language: r.language as string,
        status: String(r.status),
        parts: Number(r.parts),
      })),
      nextCursor: rows.length > q.limit ? (page.at(-1)?.work_id ?? null) : null,
    };
  }

  async competitionRecord(accountId: string): Promise<CompetitionRecord> {
    const a = await this.full
      .selectFrom('accounts')
      .select('birth_date')
      .where('id', '=', accountId)
      .executeTakeFirstOrThrow();
    if (ageOn(new Date(a.birth_date)) < 18)
      throw apiError(403, 'minor', 'Çocuk hesaplarının yarışma kaydı üçüncü taraflara verilmez.');
    const rows = await this.full
      .selectFrom('works as w')
      .leftJoin('seasons as s', 's.id', 'w.season_id')
      .select(['w.id', 'w.title', 'w.genre_code', 'w.status', 's.season_year'])
      .where('w.author_account_id', '=', accountId)
      .where('w.status', '<>', 'draft')
      .where('w.original_work_id', 'is', null)
      .orderBy('w.created_at', 'desc')
      .execute();
    return {
      works: rows.map((r) => ({
        workId: r.id,
        title: r.title,
        genre: r.genre_code,
        status: r.status,
        seasonYear: r.season_year ?? null,
      })),
    };
  }
}
