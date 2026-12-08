import { Injectable, NotFoundException } from '@nestjs/common';
import type { PartMediaList, WorkCritiques, WorkTranslation } from '@qlm/contracts';
import { ReaderBase } from './reader-base';

const iso = (d: Date | string | null) => (d ? new Date(d).toISOString() : null);

/** Faz 3 okur tarafı: çeviri dil seçenekleri (G1), bölüm medyası (G2), eleştiriler sekmesi (G4). Yalnızca ReaderView. */
@Injectable()
export class Phase3ReaderService {
  constructor(private readonly base: ReaderBase) {}

  /** Eserin okura açık bir bölümü yoksa ya da düzey yaşa kapalıysa 404; aksi hâlde eserin yazar kimliği. */
  private async visible(workId: string, viewerId: string | null): Promise<{ authorId: string }> {
    const w = await this.base.db
      .selectFrom('reader_parts')
      .select(['level_code', 'author_account_id'])
      .where('work_id', '=', workId)
      .limit(1)
      .executeTakeFirst();
    if (!w) throw new NotFoundException();
    await this.base.requireLevel(w.level_code as string, viewerId);
    return { authorId: w.author_account_id as string };
  }

  async translations(workId: string, viewerId: string | null): Promise<WorkTranslation[]> {
    await this.visible(workId, viewerId);
    const rows = await this.base.db
      .selectFrom('reader_translations as t')
      .innerJoin('languages as l', 'l.code', 't.language_code')
      .select([
        't.translation_work_id',
        't.language_code',
        'l.name_native',
        't.translation_title',
        't.machine',
        't.translator_pen_name',
        't.published_parts',
      ])
      .where('t.original_work_id', '=', workId)
      .orderBy('l.name_native')
      .execute();
    return rows.map((r) => ({
      workId: r.translation_work_id as string,
      language: r.language_code as string,
      languageName: r.name_native,
      title: r.translation_title as string,
      translatorPenName: r.translator_pen_name as string,
      machine: Boolean(r.machine),
      publishedParts: Number(r.published_parts),
    }));
  }

  async partMedia(workId: string, partNo: number, viewerId: string | null): Promise<PartMediaList> {
    await this.visible(workId, viewerId);
    const part = await this.base.db
      .selectFrom('reader_parts')
      .select('part_id')
      .where('work_id', '=', workId)
      .where('part_no', '=', partNo)
      .executeTakeFirst();
    if (!part) throw new NotFoundException();
    const rows = await this.base.db
      .selectFrom('reader_part_media')
      .selectAll()
      .where('part_id', '=', part.part_id as string)
      .orderBy('sort_order')
      .execute();
    return {
      items: rows.map((r) => ({
        id: r.media_id as string,
        kind: r.kind as 'image' | 'video' | 'link',
        mimeType: r.mime_type as string,
        altText: (r.alt_text as string | null) ?? '',
        caption: r.caption,
        externalUrl: r.external_url,
        width: r.width,
        height: r.height,
      })),
    };
  }

  async critiques(workId: string, viewerId: string | null): Promise<WorkCritiques> {
    const { authorId } = await this.visible(workId, viewerId);
    const rows = await this.base.db
      .selectFrom('reader_critiques')
      .selectAll()
      .where('work_id', '=', workId)
      .orderBy('published_at', 'desc')
      .execute();
    return {
      items: rows.map((r) => ({
        id: r.critique_id as string,
        title: r.title as string,
        body: r.body as string,
        criticPenName: r.critic_pen_name as string,
        publishedAt: iso(r.published_at),
        replyBody: r.reply_body,
        repliedAt: iso(r.replied_at),
        canReply: viewerId === authorId && !r.reply_body,
      })),
    };
  }
}
