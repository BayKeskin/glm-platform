import { Injectable, NotFoundException } from '@nestjs/common';
import type { AuthorPage, WorkStatus } from '@qlm/contracts';
import { cornerOf, i18n, nn, ReaderBase, workStatus } from './reader-base';
import { ResultsService } from './results.service';

/** O-12 Yazar profili. 18 altında yalnızca rumuz ve eserler: özgeçmiş görünümde zaten boştur. */
@Injectable()
export class AuthorService {
  constructor(
    private readonly base: ReaderBase,
    private readonly results: ResultsService,
  ) {}

  async author(penName: string, viewerId: string | null): Promise<AuthorPage> {
    const { db } = this.base;
    const p = await db
      .selectFrom('reader_profiles')
      .select(['account_id', 'pen_name', 'bio'])
      .where('pen_name', '=', penName)
      .executeTakeFirst();
    if (!p) throw new NotFoundException();
    const accountId = p.account_id as string;

    const [titles, parts, levels, allowed, blocked] = await Promise.all([
      db
        .selectFrom('reader_author_titles')
        .select(['craft_code', 'rank', 'rank_titles_i18n'])
        .where('account_id', '=', accountId)
        .execute(),
      db
        .selectFrom('reader_parts')
        .select(['work_id', 'part_no', 'work_title', 'genre_code', 'level_code', 'work_status'])
        .where('author_account_id', '=', accountId)
        .orderBy('work_id')
        .orderBy('part_no')
        .execute(),
      db.selectFrom('levels').select(['code', 'name_i18n']).execute(),
      this.base.allowedLevels(viewerId),
      viewerId
        ? db
            .selectFrom('account_blocks')
            .select('blocked_account_id')
            .where('blocker_account_id', '=', viewerId)
            .where('blocked_account_id', '=', accountId)
            .executeTakeFirst()
        : Promise.resolve(undefined),
    ]);

    const byWork = new Map<string, ReturnType<typeof nn<(typeof parts)[number]>>[]>();
    for (const r of parts.map(nn)) {
      if (!allowed.includes(r.level_code)) continue;
      byWork.set(r.work_id, [...(byWork.get(r.work_id) ?? []), r]);
    }
    const ids = [...byWork.keys()];
    const tops = ids.length
      ? await db
          .selectFrom('daily_list_entries as e')
          .innerJoin('daily_lists as l', 'l.id', 'e.list_id')
          .select(['e.work_id', 'l.list_date'])
          .where('e.work_id', 'in', ids)
          .where('l.kind', '=', 'top10')
          .where('l.published_at', 'is not', null)
          .execute()
      : [];

    const works = ids.map((id) => {
      const rows = byWork.get(id) ?? [];
      const w = rows[0] as NonNullable<(typeof rows)[number]>;
      return {
        workId: id,
        title: w.work_title,
        corner: cornerOf(w.genre_code),
        levelName: i18n(levels.find((l) => l.code === w.level_code)?.name_i18n),
        status: workStatus(w.work_status) as Exclude<WorkStatus, never>,
        parts: rows.length,
        top10Days: new Set(tops.filter((t) => t.work_id === id).map((t) => String(t.list_date)))
          .size,
      };
    });

    return {
      accountId,
      penName: p.pen_name as string,
      bio: (p.bio as string | null) ?? null,
      titles: titles.flatMap((t) => {
        if (!t.craft_code || !t.rank) return [];
        const title = (t.rank_titles_i18n as Record<string, Record<string, string>>)?.tr?.[t.rank];
        return title ? [{ craft: t.craft_code, rank: t.rank, title }] : [];
      }),
      works: works as AuthorPage['works'],
      awards: await this.results.ofAuthor(p.pen_name as string),
      isSelf: viewerId === accountId,
      hidden: !!blocked,
    };
  }
}
