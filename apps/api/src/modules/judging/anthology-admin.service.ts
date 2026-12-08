import { Injectable, NotFoundException } from '@nestjs/common';
import {
  type AnthologyAdmin,
  type AnthologyBody,
  type DataExportFile,
  DocSchema,
  docToText,
  type Ok,
} from '@qlm/contracts';
import { apiError } from '../../core/api-error';
import { ageOn } from '../identity/identity.util';
import { type Actor, uuid } from '../program/admin-base';
import { expireAnthologyInvites } from '../works/anthology.service';
import { JudgingBase } from './judging-base';

const iso = (d: Date | string) => new Date(d).toISOString();

/**
 * K-11'deki antoloji seçimi (E7). Koordinatör sezonun ödüllü eserlerinden seçer; her yazara ayrı ve açık izin
 * sorulur (S-14), 18 yaş altında veliye (V-03). İzin verilen eserler dizgi için düz metin olarak dışa aktarılır;
 * metin platformdaki yayımlanmış sürümdür (antoloji için düzeltme yazarın onayıyla sistem dışında yapılır).
 * Baskıya girince izin artık geri alınamaz.
 */
@Injectable()
export class AnthologyAdminService {
  constructor(private readonly base: JudgingBase) {}

  private get db() {
    return this.base.db;
  }

  private async coord(me: string): Promise<Actor> {
    const r = await this.base.admin.need(me, 'coordinator');
    return { accountId: me, role: r.role };
  }

  async page(me: string, seasonId: string): Promise<AnthologyAdmin> {
    await this.coord(me);
    const s = await this.base.admin.season(seasonId);
    await expireAnthologyInvites(this.db, this.base.now());
    const [books, items, cands] = await Promise.all([
      this.db
        .selectFrom('anthologies')
        .selectAll()
        .where('season_id', '=', s.id)
        .orderBy('created_at')
        .execute(),
      this.db
        .selectFrom('anthology_items as i')
        .innerJoin('anthologies as a', 'a.id', 'i.anthology_id')
        .innerJoin('works as w', 'w.id', 'i.work_id')
        .innerJoin('profiles as p', 'p.account_id', 'w.author_account_id')
        .innerJoin('accounts as ac', 'ac.id', 'w.author_account_id')
        .select([
          'i.id',
          'i.anthology_id',
          'i.status',
          'i.display_name',
          'w.title',
          'p.pen_name',
          'ac.birth_date',
        ])
        .where('a.season_id', '=', s.id)
        .orderBy('i.sort_order')
        .execute(),
      this.db
        .selectFrom('awards as a')
        .innerJoin('works as w', 'w.id', 'a.work_id')
        .innerJoin('profiles as p', 'p.account_id', 'w.author_account_id')
        .select(['w.id', 'w.title', 'p.pen_name', 'a.kind'])
        .where('a.season_id', '=', s.id)
        .where('a.revoked_at', 'is', null)
        .where('a.announced_at', 'is not', null)
        .where('w.status', 'in', ['active', 'completed', 'incomplete'])
        .orderBy('w.title')
        .execute(),
    ]);
    return {
      anthologies: books.map((b) => ({
        id: b.id,
        title: b.title,
        scope: b.scope,
        status: b.status as AnthologyAdmin['anthologies'][number]['status'],
        respondBy: b.respond_by ? iso(b.respond_by) : null,
        items: items
          .filter((i) => i.anthology_id === b.id)
          .map((i) => ({
            itemId: i.id,
            workTitle: i.title,
            penName: i.pen_name,
            status: i.status as AnthologyAdmin['anthologies'][number]['items'][number]['status'],
            displayName: i.display_name,
            minor: ageOn(new Date(i.birth_date)) < 18,
          })),
      })),
      candidates: cands.map((c) => ({
        workId: c.id,
        title: c.title,
        penName: c.pen_name,
        kind: c.kind,
      })),
    };
  }

  async create(me: string, seasonId: string, b: AnthologyBody): Promise<Ok> {
    const actor = await this.coord(me);
    const s = await this.base.admin.season(seasonId);
    if (new Date(b.respondBy) <= this.base.now())
      throw apiError(400, 'validation', 'Yanıt için son tarih geçmişte. İleri bir tarih seçin.', {
        respondBy: 'İleri bir tarih seçin.',
      });
    const ids = [...new Set(b.workIds)];
    const works = await this.db
      .selectFrom('awards as a')
      .innerJoin('works as w', 'w.id', 'a.work_id')
      .innerJoin('accounts as ac', 'ac.id', 'w.author_account_id')
      .innerJoin('profiles as p', 'p.account_id', 'w.author_account_id')
      .select(['w.id', 'w.title', 'w.author_account_id', 'ac.birth_date', 'p.pen_name'])
      .distinct()
      .where('a.season_id', '=', s.id)
      .where('a.revoked_at', 'is', null)
      .where('a.announced_at', 'is not', null)
      .where('w.id', 'in', ids)
      .execute();
    if (works.length !== ids.length)
      throw apiError(
        400,
        'validation',
        'Seçilen eserlerden biri bu sezonun ilan edilmiş ödüllü eserleri arasında değil. Listeden yeniden seçin.',
      );
    const notices: { accountId: string; itemId: string; title: string }[] = [];
    await this.db.transaction().execute(async (trx) => {
      const a = await trx
        .insertInto('anthologies')
        .values({
          season_id: s.id,
          title: b.title,
          scope: b.scope,
          status: 'licensing',
          respond_by: new Date(b.respondBy),
          created_by: me,
        })
        .returning('id')
        .executeTakeFirstOrThrow();
      for (const [i, w] of works.entries()) {
        const item = await trx
          .insertInto('anthology_items')
          .values({
            anthology_id: a.id,
            work_id: w.id,
            status: 'invited',
            sort_order: i,
            invited_at: new Date(),
          })
          .returning('id')
          .executeTakeFirstOrThrow();
        if (ageOn(new Date(w.birth_date)) < 18) {
          // 18 yaş altında izni veli verir (V-03)
          const link = await trx
            .selectFrom('guardian_links')
            .select(['id', 'guardian_account_id'])
            .where('child_account_id', '=', w.author_account_id)
            .where('status', '=', 'approved')
            .orderBy('decided_at', 'desc')
            .limit(1)
            .executeTakeFirst();
          if (link) {
            const req = await trx
              .insertInto('guardian_requests')
              .values({
                link_id: link.id,
                kind: 'anthology',
                subject_type: 'anthology_item',
                subject_id: item.id,
                detail: `${b.title}: ${w.title}`,
                due_at: new Date(b.respondBy),
              })
              .returning('id')
              .executeTakeFirstOrThrow();
            await trx
              .updateTable('anthology_items')
              .set({ guardian_request_id: req.id })
              .where('id', '=', item.id)
              .execute();
            if (link.guardian_account_id)
              notices.push({
                accountId: link.guardian_account_id,
                itemId: item.id,
                title: w.title,
              });
          }
        } else notices.push({ accountId: w.author_account_id, itemId: item.id, title: w.title });
      }
      await this.base.admin.audit(trx, actor, 'anthology.create', 'anthology', a.id, {
        new: { title: b.title, works: ids.length, respondBy: b.respondBy },
      });
    });
    for (const n of notices)
      await this.base.notify.notifyDecision(
        n.accountId,
        'anthology',
        { invitationId: n.itemId, workTitle: n.title, anthology: b.title },
        `anthology:${n.itemId}:${n.accountId}`,
      );
    return { ok: true };
  }

  private async book(id: string) {
    const a = await this.db
      .selectFrom('anthologies')
      .selectAll()
      .where('id', '=', uuid(id))
      .executeTakeFirst();
    if (!a) throw new NotFoundException();
    return a;
  }

  async printed(me: string, id: string): Promise<Ok> {
    const actor = await this.coord(me);
    const a = await this.book(id);
    if (a.status === 'printed') return { ok: true };
    await this.db.transaction().execute(async (trx) => {
      const done = await trx
        .updateTable('anthologies')
        .set({ status: 'printed', printed_at: new Date() })
        .where('id', '=', a.id)
        .where('status', '!=', 'printed')
        .returning('id')
        .executeTakeFirst();
      if (!done) return;
      // Baskıdan sonra yanıtlanmamış davet antolojiye girmez.
      await trx
        .updateTable('anthology_items')
        .set({ status: 'no_response' })
        .where('anthology_id', '=', a.id)
        .where('status', '=', 'invited')
        .execute();
      await this.base.admin.audit(trx, actor, 'anthology.printed', 'anthology', a.id);
    });
    return { ok: true };
  }

  async export(me: string, id: string): Promise<DataExportFile> {
    const actor = await this.coord(me);
    const a = await this.book(id);
    const rows = await this.db
      .selectFrom('anthology_items as i')
      .innerJoin('works as w', 'w.id', 'i.work_id')
      .innerJoin('work_parts as p', (j) =>
        j.onRef('p.work_id', '=', 'w.id').on('p.status', '=', 'published'),
      )
      .innerJoin('part_revisions as r', 'r.id', 'p.published_revision_id')
      .select([
        'i.id',
        'i.sort_order',
        'i.display_name',
        'w.title',
        'p.part_no',
        'p.title as part_title',
        'r.body',
      ])
      .where('i.anthology_id', '=', a.id)
      .where('i.status', '=', 'licensed')
      // İzinden sonra kaldırılan ya da yarışmadan çıkarılan eser dizgiye girmez.
      .where('w.status', 'in', ['active', 'completed', 'incomplete'])
      .orderBy('i.sort_order')
      .orderBy('p.part_no')
      .execute();
    const out: string[] = [`# ${a.title}`, ''];
    let current = '';
    for (const r of rows) {
      if (r.id !== current) {
        current = r.id;
        out.push(`## ${r.title}`, `${r.display_name ?? ''}`, '');
      }
      if (r.part_title) out.push(`### ${r.part_no}. ${r.part_title}`, '');
      const doc = DocSchema.safeParse(r.body);
      out.push(doc.success ? docToText(doc.data) : '', '');
    }
    await this.db.transaction().execute(async (trx) => {
      if (a.status === 'licensing')
        await trx
          .updateTable('anthologies')
          .set({ status: 'exported' })
          .where('id', '=', a.id)
          .execute();
      await this.base.admin.audit(trx, actor, 'anthology.export', 'anthology', a.id);
    });
    return { filename: `antoloji-${a.id.slice(0, 8)}.md`, content: out.join('\n') };
  }
}
