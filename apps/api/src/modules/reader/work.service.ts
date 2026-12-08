import { Injectable, NotFoundException } from '@nestjs/common';
import {
  type CoAuthor,
  type Doc,
  type LevelCode,
  type PartPage,
  type WorkPage,
} from '@qlm/contracts';
import { apiError } from '../../core/api-error';
import { cornerOf, dayIn, i18n, nn, ReaderBase, WORDS_PER_MINUTE, workStatus } from './reader-base';

/** O-05 Eser sayfası ve O-06 Bölüm okuma. Yayımlanmamış hiçbir şey ReaderView dışına çıkmaz. */
@Injectable()
export class WorkService {
  constructor(private readonly base: ReaderBase) {}

  async work(workId: string, viewerId: string | null): Promise<WorkPage> {
    const { db } = this.base;
    const parts = (
      await db
        .selectFrom('reader_parts')
        .select([
          'part_id',
          'part_no',
          'part_title',
          'published_at',
          'work_title',
          'synopsis',
          'genre_code',
          'level_code',
          'language_code',
          'work_status',
          'pen_name',
          'author_account_id',
          'is_noncompeting',
        ])
        .where('work_id', '=', workId)
        .orderBy('part_no')
        .execute()
    ).map(nn);
    const w = parts[0];
    if (!w) throw new NotFoundException();
    await this.base.requireLevel(w.level_code, viewerId);

    const season = await this.base.season();
    const tz = season?.timezone ?? 'Europe/Istanbul';
    const [genre, level, readRows, readers, votes, lists, ai, followRow, listRow] =
      await Promise.all([
        db
          .selectFrom('genres')
          .select('name_i18n')
          .where('code', '=', w.genre_code)
          .executeTakeFirst(),
        db
          .selectFrom('levels')
          .select('name_i18n')
          .where('code', '=', w.level_code)
          .executeTakeFirst(),
        viewerId
          ? db
              .selectFrom('reading_progress')
              .select('part_id')
              .where('account_id', '=', viewerId)
              .where('verified_read', '=', true)
              .where(
                'part_id',
                'in',
                parts.map((p) => p.part_id),
              )
              .execute()
          : Promise.resolve([]),
        db
          .selectFrom('reading_progress')
          .select((eb) => eb.fn.count<number>('account_id').distinct().as('n'))
          .where('verified_read', '=', true)
          .where(
            'part_id',
            'in',
            parts.map((p) => p.part_id),
          )
          .executeTakeFirstOrThrow(),
        db
          .selectFrom('votes')
          .select(['kind', 'q_recommend'])
          .where('work_id', '=', workId)
          .where('status', '=', 'valid')
          .execute(),
        db
          .selectFrom('daily_list_entries as e')
          .innerJoin('daily_lists as l', 'l.id', 'e.list_id')
          .select('l.list_date')
          .where('e.work_id', '=', workId)
          .where('l.kind', '=', 'top10')
          .where('l.published_at', 'is not', null)
          .orderBy('l.list_date', 'desc')
          .execute(),
        db
          .selectFrom('reader_ai_declarations')
          .selectAll()
          .where('work_id', '=', workId)
          .executeTakeFirst()
          .then((r) => (r ? nn(r) : undefined)),
        viewerId
          ? db
              .selectFrom('follows')
              .select('work_id')
              .where('account_id', '=', viewerId)
              .where('work_id', '=', workId)
              .executeTakeFirst()
          : Promise.resolve(undefined),
        viewerId
          ? db
              .selectFrom('reading_list_items')
              .select('work_id')
              .where('account_id', '=', viewerId)
              .where('work_id', '=', workId)
              .executeTakeFirst()
          : Promise.resolve(undefined),
      ]);

    const coAuthors = await db
      .selectFrom('reader_work_contributors')
      .select(['account_id', 'pen_name', 'role_code', 'is_lead'])
      .where('work_id', '=', workId)
      .orderBy('is_lead', 'desc')
      .orderBy('pen_name')
      .execute()
      .then((rows) => rows.map((r) => ({ ...nn(r), accountId: r.account_id })));

    const readIds = new Set(readRows.map((r) => r.part_id));
    const lastRead = parts.filter((p) => readIds.has(p.part_id)).map((p) => p.part_no);
    const lastNo = parts[parts.length - 1]?.part_no ?? 1;
    const liked = votes.filter((v) => v.kind === 'like' || (v.q_recommend ?? 0) >= 4).length;

    return {
      workId,
      title: w.work_title,
      penName: w.pen_name,
      synopsis: w.synopsis,
      corner: cornerOf(w.genre_code),
      genreName: i18n(genre?.name_i18n),
      levelCode: w.level_code as LevelCode,
      levelName: i18n(level?.name_i18n),
      languageCode: w.language_code,
      status: workStatus(w.work_status),
      isNoncompeting: w.is_noncompeting,
      parts: parts.map((p) => ({
        partNo: p.part_no,
        title: p.part_title,
        publishedAt: dayIn(tz, p.published_at),
        read: readIds.has(p.part_id),
      })),
      continuePartNo: lastRead.length ? Math.min(Math.max(...lastRead) + 1, lastNo) : null,
      stats: {
        readers: Number(readers.n),
        likedPercent: votes.length ? Math.round((liked / votes.length) * 100) : null,
      },
      listDates: lists.map((l) => dayIn('UTC', l.list_date as Date)),
      aiDeclaration: ai
        ? {
            none: ai.used_none,
            spellcheck: ai.used_spellcheck,
            ideation: ai.used_ideation,
            other: ai.used_other,
            detail: ai.detail,
          }
        : null,
      isAuthor:
        viewerId !== null &&
        (viewerId === w.author_account_id || coAuthors.some((c) => c.accountId === viewerId)),
      coAuthors:
        coAuthors.length > 1
          ? coAuthors.map((c) => ({
              penName: c.pen_name,
              role: c.role_code as CoAuthor['role'],
              isLead: c.is_lead,
            }))
          : [],
      readTogether: w.level_code === 'primary',
      following: !!followRow,
      inReadingList: !!listRow,
    };
  }

  async part(workId: string, partNo: number, viewerId: string | null): Promise<PartPage> {
    const { db } = this.base;
    const nos = await db
      .selectFrom('reader_parts')
      .select('part_no')
      .where('work_id', '=', workId)
      .orderBy('part_no')
      .execute();
    const pRow = await db
      .selectFrom('reader_parts')
      .select([
        'part_id',
        'part_no',
        'part_title',
        'is_final',
        'published_at',
        'body',
        'word_count',
        'work_title',
        'genre_code',
        'level_code',
        'language_code',
        'work_status',
        'pen_name',
        'author_account_id',
      ])
      .where('work_id', '=', workId)
      .where('part_no', '=', partNo)
      .executeTakeFirst();
    if (!pRow) throw new NotFoundException();
    const p = nn(pRow);
    await this.base.requireLevel(p.level_code, viewerId);
    if ((await this.base.readingBreak(viewerId)).limited)
      throw apiError(
        403,
        'daily_limit',
        'Bugünlük okuma süreniz doldu. Yarın kaldığınız yerden devam edebilirsiniz.',
      );
    const [level, season] = await Promise.all([
      db
        .selectFrom('levels')
        .select('name_i18n')
        .where('code', '=', p.level_code)
        .executeTakeFirst(),
      this.base.season(),
    ]);
    const list = nos.map((n) => n.part_no as number);
    const i = list.indexOf(partNo);
    return {
      partId: p.part_id,
      workId,
      workTitle: p.work_title,
      penName: p.pen_name,
      corner: cornerOf(p.genre_code),
      levelCode: p.level_code as LevelCode,
      levelName: i18n(level?.name_i18n),
      languageCode: p.language_code,
      partNo: p.part_no,
      partTitle: p.part_title,
      publishedAt: dayIn(season?.timezone ?? 'Europe/Istanbul', p.published_at),
      readingMinutes: Math.max(1, Math.round((p.word_count ?? 0) / WORDS_PER_MINUTE)),
      body: p.body as unknown as Doc,
      isFinal: p.is_final,
      workStatus: workStatus(p.work_status),
      previousPartNo: list[i - 1] ?? null,
      nextPartNo: list[i + 1] ?? null,
      isAuthor:
        viewerId !== null &&
        (viewerId === p.author_account_id || (await this.base.isContributor(workId, viewerId))),
    };
  }
}
