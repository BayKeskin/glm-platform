import { ForbiddenException, Injectable, NotFoundException } from '@nestjs/common';
import type {
  CritiqueBody,
  CritiqueDesk,
  CritiqueEditBody,
  CritiqueReplyBody,
  CritiqueRow,
  Ok,
} from '@qlm/contracts';
import type { DB } from '@qlm/db';
import { type ExpressionBuilder, sql } from 'kysely';
import { apiError } from '../../core/api-error';
import { NotifyService } from '../notify/notify.service';
import { WorksBase } from './works-base';

const iso = (d: Date | string) => new Date(d).toISOString();

/**
 * G4 eleştirmen yazısı (yazar tarafı): eleştirmen görevi olan hesap, sonucu ilan edilmiş (ya da yarışma dışı) tamamlanmış bir
 * eser hakkında yazar ve denetime gönderir. Çıkar çatışması beyan ettiği ya da kendi yazdığı eserde yazamaz. Eserin yazarının
 * yayımlanmış eleştiriye tek bir yanıt hakkı vardır; hakaret içeren yanıt ya da eleştiri için şikâyet yolu kullanılır.
 */
@Injectable()
export class CritiqueService {
  constructor(
    private readonly base: WorksBase,
    private readonly notify: NotifyService,
  ) {}

  private get db() {
    return this.base.db;
  }

  private async needCritic(accountId: string): Promise<void> {
    const now = new Date();
    const r = await this.db
      .selectFrom('staff_roles as r')
      .innerJoin('accounts as a', 'a.id', 'r.account_id')
      .select('r.id')
      .where('r.account_id', '=', accountId)
      .where('r.role', '=', 'critic')
      .where('r.revoked_at', 'is', null)
      .where('a.status', '=', 'active')
      .where((eb) => eb.or([eb('r.valid_until', 'is', null), eb('r.valid_until', '>', now)]))
      .limit(1)
      .executeTakeFirst();
    if (!r) throw new ForbiddenException();
  }

  /** Eser eleştirilebilir mi: tamamlanmış; sonucu ilan edilmiş ya da yarışma dışı; yazarı eleştirmen değil, çatışma yok. */
  private eligible(accountId: string) {
    return (eb: ExpressionBuilder<DB, 'works'>) =>
      eb.and([
        eb('works.status', '=', 'completed'),
        eb('works.original_work_id', 'is', null),
        eb('works.section', '<>', 'little_pens'),
        // Çocuk hesabının eseri eleştirilmez (çocuk verisi kuralı): yazar 18 yaşını doldurmuş olmalı.
        eb.exists(
          eb
            .selectFrom('accounts as au')
            .select('au.id')
            .whereRef('au.id', '=', 'works.author_account_id')
            .where('au.birth_date', '<=', sql<Date>`(now() - interval '18 years')::date`),
        ),
        eb('works.author_account_id', '<>', accountId),
        eb.or([
          eb('works.category_id', 'is', null),
          eb.exists(
            eb
              .selectFrom('category_results as r')
              .select('r.category_id')
              .whereRef('r.category_id', '=', 'works.category_id')
              .where('r.announced_at', 'is not', null)
              .where('r.announced_at', '<=', sql<Date>`now()`),
          ),
        ]),
        eb.not(
          eb.exists(
            eb
              .selectFrom('conflict_declarations as c')
              .select('c.id')
              .where('c.declarer_account_id', '=', accountId)
              .whereRef('c.subject_account_id', '=', 'works.author_account_id')
              .where('c.reason', '<>', 'none'),
          ),
        ),
        eb.not(
          eb.exists(
            eb
              .selectFrom('critiques as k')
              .select('k.id')
              .whereRef('k.work_id', '=', 'works.id')
              .where('k.critic_account_id', '=', accountId)
              .where('k.status', 'not in', ['rejected', 'removed']),
          ),
        ),
      ]);
  }

  async desk(accountId: string): Promise<CritiqueDesk> {
    await this.needCritic(accountId);
    const [mine, elig] = await Promise.all([
      this.db
        .selectFrom('critiques as c')
        .innerJoin('works as w', 'w.id', 'c.work_id')
        .select([
          'c.id',
          'c.work_id',
          'w.title as work_title',
          'c.title',
          'c.body',
          'c.status',
          'c.review_note',
          'c.reply_body',
          'c.updated_at',
        ])
        .where('c.critic_account_id', '=', accountId)
        .orderBy('c.updated_at', 'desc')
        .limit(100)
        .execute(),
      this.db
        .selectFrom('works')
        .innerJoin('profiles as p', 'p.account_id', 'works.author_account_id')
        .select(['works.id', 'works.title', 'p.pen_name'])
        .where(this.eligible(accountId))
        .orderBy('works.completed_at', 'desc')
        .limit(100)
        .execute(),
    ]);
    return {
      mine: mine.map<CritiqueRow>((r) => ({
        id: r.id,
        workId: r.work_id,
        workTitle: r.work_title,
        title: r.title,
        body: r.body,
        status: r.status as CritiqueRow['status'],
        reviewNote: r.review_note,
        replyBody: r.reply_body,
        updatedAt: iso(r.updated_at),
      })),
      eligible: elig.map((w) => ({ workId: w.id, title: w.title, penName: String(w.pen_name) })),
    };
  }

  async create(accountId: string, b: CritiqueBody): Promise<Ok> {
    await this.needCritic(accountId);
    const w = await this.db
      .selectFrom('works')
      .select('id')
      .where('id', '=', b.workId)
      .where(this.eligible(accountId))
      .executeTakeFirst();
    if (!w)
      throw apiError(
        409,
        'not_eligible',
        'Bu eser hakkında şu anda eleştiri yazılamaz: sonucu henüz ilan edilmemiş, eser tamamlanmamış ya da çıkar çatışmanız var. Listedeki başka bir eseri seçin.',
      );
    await this.db
      .insertInto('critiques')
      .values({ critic_account_id: accountId, work_id: b.workId, title: b.title, body: b.body })
      .execute();
    return { ok: true };
  }

  private async mineRow(accountId: string, id: string) {
    const c = await this.db
      .selectFrom('critiques')
      .selectAll()
      .where('id', '=', id)
      .where('critic_account_id', '=', accountId)
      .executeTakeFirst();
    if (!c) throw new NotFoundException();
    return c;
  }

  async edit(accountId: string, id: string, b: CritiqueEditBody): Promise<Ok> {
    await this.needCritic(accountId);
    const c = await this.mineRow(accountId, id);
    if (!['draft', 'rejected'].includes(c.status))
      throw apiError(
        409,
        'not_editable',
        'Denetime giden ya da yayımlanan yazı değiştirilemez. Reddedilirse yeniden düzenleyebilirsiniz.',
      );
    await this.db
      .updateTable('critiques')
      .set({
        title: b.title,
        body: b.body,
        status: 'draft',
        review_note: null,
        updated_at: new Date(),
      })
      .where('id', '=', id)
      .execute();
    return { ok: true };
  }

  async submit(accountId: string, id: string): Promise<Ok> {
    await this.needCritic(accountId);
    const c = await this.mineRow(accountId, id);
    if (c.status !== 'draft')
      throw apiError(
        409,
        'not_draft',
        'Yalnızca taslak denetime gönderilebilir. Yazının durumuna bakın.',
      );
    const now = new Date();
    await this.db
      .updateTable('critiques')
      .set({ status: 'in_review', submitted_at: now, updated_at: now })
      .where('id', '=', id)
      .execute();
    return { ok: true };
  }

  /** Eser yazarının tek yanıtı: yalnızca yayımlanmış eleştiriye ve bir kez. */
  async reply(accountId: string, id: string, b: CritiqueReplyBody): Promise<Ok> {
    const c = await this.db
      .selectFrom('critiques as c')
      .innerJoin('works as w', 'w.id', 'c.work_id')
      .select([
        'c.id',
        'c.status',
        'c.reply_body',
        'c.critic_account_id',
        'w.id as work_id',
        'w.title',
      ])
      .where('c.id', '=', id)
      .where('w.author_account_id', '=', accountId)
      .executeTakeFirst();
    if (!c || c.status !== 'published') throw new NotFoundException();
    const upd = await this.db
      .updateTable('critiques')
      .set({ reply_body: b.body, replied_at: new Date() })
      .where('id', '=', id)
      .where('reply_body', 'is', null)
      .returning('id')
      .executeTakeFirst();
    if (!upd)
      throw apiError(
        409,
        'already_replied',
        'Bu eleştiriye zaten yanıt verdiniz. Yanıt hakkı bir kezdir; sorun varsa şikâyet edebilirsiniz.',
      );
    await this.notify.notifyDecision(
      c.critic_account_id,
      'critique',
      { workId: c.work_id, title: c.title, event: 'replied' },
      `crit-reply-${id}`,
    );
    return { ok: true };
  }
}
