import { Injectable, NotFoundException } from '@nestjs/common';
import {
  type Doc,
  firstParagraph,
  href,
  type Ok,
  type ReportBody,
  type ReportContext,
  type ReportContextQuery,
} from '@qlm/contracts';
import type { DB } from '@qlm/db';
import type { Kysely } from 'kysely';
import { apiError } from '../../core/api-error';
import { InjectDb } from '../../core/db.module';
import { ReaderBase, toDate } from '../reader/reader-base';

const clip = (s: string, n = 180) => (s.length > n ? `${s.slice(0, n - 1)}…` : s);

/**
 * D5 şikâyet. Şikâyet edilen içeriğin alıntısı yalnızca ReaderView'dan gelir; yayımlanmamış içerik
 * şikâyet edilemez. Şikâyeti kimin yaptığı içerik sahibine söylenmez.
 */
@Injectable()
export class ReportService {
  constructor(
    private readonly base: ReaderBase,
    @InjectDb() private readonly full: Kysely<DB>,
  ) {}

  /**
   * Şikâyet ekranı içeriğin başlığını ve alıntısını gösterir; okurun yaşına kapalı düzeydeki içerik (yetişkin eseri,
   * o esere yazılmış yorum) burada da 404'tür. Aksi hâlde 18 yaş altı okur alıntıyı bu yoldan görebiliyordu.
   */
  private async subject(
    q: ReportContextQuery,
    viewerId: string,
  ): Promise<{ title: string; excerpt: string; returnHref: string }> {
    const { db } = this.base;
    const level = (l: unknown) => this.base.requireLevel(l as string, viewerId);
    switch (q.subjectType) {
      case 'part': {
        const r = await db
          .selectFrom('reader_parts')
          .select(['work_id', 'work_title', 'part_no', 'body', 'level_code'])
          .where('part_id', '=', q.subjectId)
          .executeTakeFirst();
        if (!r) throw new NotFoundException();
        await level(r.level_code);
        return {
          title: `${r.work_title}, ${r.part_no}. bölüm`,
          excerpt: clip(firstParagraph(r.body as unknown as Doc)),
          returnHref: href('O-06', { workId: r.work_id as string, partNo: r.part_no as number }),
        };
      }
      case 'work': {
        const r = await db
          .selectFrom('reader_parts')
          .select(['work_id', 'work_title', 'synopsis', 'level_code'])
          .where('work_id', '=', q.subjectId)
          .limit(1)
          .executeTakeFirst();
        if (!r) throw new NotFoundException();
        await level(r.level_code);
        return {
          title: r.work_title as string,
          excerpt: clip(r.synopsis ?? ''),
          returnHref: href('O-05', { workId: r.work_id as string }),
        };
      }
      case 'comment': {
        const r = await db
          .selectFrom('comments as c')
          .innerJoin('reader_parts as p', 'p.part_id', 'c.part_id')
          .select([
            'c.liked_aspect',
            'c.improvable_aspect',
            'p.work_id',
            'p.work_title',
            'p.part_no',
            'p.level_code',
          ])
          .where('c.id', '=', q.subjectId)
          .where('c.status', '=', 'published')
          .limit(1)
          .executeTakeFirst();
        if (!r) throw new NotFoundException();
        await level(r.level_code);
        return {
          title: `${r.work_title}, ${r.part_no}. bölüm: yorum`,
          excerpt: clip(r.liked_aspect ?? r.improvable_aspect ?? ''),
          returnHref: `${href('O-06', { workId: r.work_id as string, partNo: r.part_no as number })}#yorumlar`,
        };
      }
      case 'profile': {
        const r = await db
          .selectFrom('reader_profiles')
          .select(['pen_name', 'bio'])
          .where('account_id', '=', q.subjectId)
          .executeTakeFirst();
        if (!r) throw new NotFoundException();
        return {
          title: r.pen_name as string,
          excerpt: clip(r.bio ?? ''),
          returnHref: href('O-12', { penName: r.pen_name as string }),
        };
      }
    }
  }

  private async previous(viewerId: string, q: ReportContextQuery) {
    const r = await this.full
      .selectFrom('reports')
      .select(['status', 'created_at'])
      .where('reporter_account_id', '=', viewerId)
      .where('subject_type', '=', q.subjectType)
      .where('subject_id', '=', q.subjectId)
      .executeTakeFirst();
    return r
      ? {
          status: r.status as 'open' | 'reviewing' | 'actioned' | 'dismissed',
          createdAt: toDate(r.created_at as Date),
        }
      : null;
  }

  async context(q: ReportContextQuery, viewerId: string): Promise<ReportContext> {
    const [s, previous] = await Promise.all([
      this.subject(q, viewerId),
      this.previous(viewerId, q),
    ]);
    return { ...s, previous };
  }

  async create(body: ReportBody, viewerId: string): Promise<Ok> {
    await this.subject(body, viewerId); // yayımlanmamış, olmayan ya da okura kapalı içerik: 404
    // Hız sınırı: bir hesap saatte en çok `reports_per_hour` şikâyet açar (toplu şikâyet, koruma kuyruğunu doldurma)
    const { reportsPerHour } = await this.base.rules();
    const recent = await this.full
      .selectFrom('reports')
      .select((eb) => eb.fn.countAll<string>().as('n'))
      .where('reporter_account_id', '=', viewerId)
      .where('created_at', '>', new Date(Date.now() - 3_600_000))
      .executeTakeFirst();
    if (Number(recent?.n ?? 0) >= reportsPerHour)
      throw apiError(
        429,
        'too_many_reports',
        'Kısa sürede çok sayıda şikâyet gönderdiniz. Bir saat sonra yeniden deneyebilirsiniz.',
      );
    const dup = () =>
      apiError(
        409,
        'already_reported',
        'Bu içeriği daha önce şikâyet ettiniz. İnceleme sürüyorsa sonucu bildirimlerinizde göreceksiniz.',
      );
    if (await this.previous(viewerId, body)) throw dup();
    try {
      await this.full
        .insertInto('reports')
        .values({
          reporter_account_id: viewerId,
          subject_type: body.subjectType,
          subject_id: body.subjectId,
          reason: body.reason,
          detail: body.detail || null,
        })
        .execute();
    } catch (e) {
      // Eşzamanlı ikinci gönderim: benzersiz dizin yakalar.
      if ((e as { code?: string }).code === '23505') throw dup();
      throw e;
    }
    // C6: çocuk güvenliği şikâyeti koruma sorumlusuna da gider (F6)
    if (body.reason === 'child_safety') await this.copyToSafeguarding(body);
    return { ok: true };
  }
  private async copyToSafeguarding(body: ReportBody): Promise<void> {
    const t = body.subjectType;
    const owner =
      t === 'part'
        ? await this.full
            .selectFrom('work_parts as p')
            .innerJoin('works as w', 'w.id', 'p.work_id')
            .select('w.author_account_id as id')
            .where('p.id', '=', body.subjectId)
            .executeTakeFirst()
        : t === 'work'
          ? await this.full
              .selectFrom('works')
              .select('author_account_id as id')
              .where('id', '=', body.subjectId)
              .executeTakeFirst()
          : t === 'comment'
            ? await this.full
                .selectFrom('comments')
                .select('author_account_id as id')
                .where('id', '=', body.subjectId)
                .executeTakeFirst()
            : { id: body.subjectId };
    if (!owner) return;
    await this.full
      .insertInto('safeguarding_cases')
      .values({
        subject_account_id: owner.id,
        source: 'report',
        source_ref_type: t,
        source_ref_id: body.subjectId,
        concern: 'other',
        severity: 'high',
        notes: null,
      })
      .execute();
  }
}
