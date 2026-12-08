import { Injectable } from '@nestjs/common';
import type { AuditEntry, AuditExportFile, AuditPage, AuditQuery } from '@qlm/contracts';
import type { DB } from '@qlm/db';
import { type Kysely, sql } from 'kysely';
import { InjectDb } from '../../core/db.module';
import { type Actor, AdminBase } from '../program/admin-base';
import { protectionRules } from './rules';

const iso = (d: Date | string) => new Date(d).toISOString();
const short = (v: unknown) => {
  if (v === null || v === undefined) return null;
  const s = typeof v === 'string' ? v : JSON.stringify(v);
  return s.length > 300 ? `${s.slice(0, 300)}…` : s;
};
const csvCell = (v: string | null) => {
  const s = v ?? '';
  // Tablo hesaplayıcı komutu olarak çalışmasın (formül enjeksiyonu).
  const safe = /^[=+\-@\t\r]/.test(s) ? `'${s}` : s;
  return /[",\n\r;]/.test(safe) ? `"${safe.replaceAll('"', '""')}"` : safe;
};

/** K-15: denetim kaydı. Salt okunur; silme ya da düzenleme yolu yoktur. Dışa aktarma da kayda yazılır. */
@Injectable()
export class AuditLogService {
  constructor(
    private readonly base: AdminBase,
    @InjectDb() private readonly db: Kysely<DB>,
  ) {}

  private async access(me: string): Promise<Actor> {
    const r = await this.base.need(me, 'coordinator', 'ustad', 'data_officer', 'legal_officer');
    return { accountId: me, role: r.role };
  }

  private filtered(q: AuditQuery) {
    let b = this.db
      .selectFrom('audit_log as a')
      .leftJoin('profiles as p', 'p.account_id', 'a.actor_account_id');
    if (q.kisi) b = b.where('p.pen_name', '=', q.kisi);
    if (q.islem) b = b.where('a.action', 'like', `${q.islem.replaceAll(/[%_\\]/g, '\\$&')}%`);
    if (q.konu) b = b.where('a.subject_type', '=', q.konu);
    if (q.baslangic && /^\d{4}-\d{2}-\d{2}$/.test(q.baslangic))
      b = b.where('a.created_at', '>=', new Date(`${q.baslangic}T00:00:00+03:00`));
    if (q.bitis && /^\d{4}-\d{2}-\d{2}$/.test(q.bitis))
      b = b.where(
        'a.created_at',
        '<',
        new Date(new Date(`${q.bitis}T00:00:00+03:00`).getTime() + 86_400_000),
      );
    return b;
  }

  private map(r: {
    id: string | number;
    created_at: Date;
    pen_name: string | null;
    actor_role: string | null;
    action: string;
    subject_type: string;
    subject_id: string | null;
    old_data: unknown;
    new_data: unknown;
    reason: string | null;
  }): AuditEntry {
    return {
      id: String(r.id),
      at: iso(r.created_at),
      actor: r.pen_name ?? 'Sistem',
      role: r.actor_role,
      action: r.action,
      subjectType: r.subject_type,
      subjectId: r.subject_id,
      before: short(r.old_data),
      after: short(r.new_data),
      reason: r.reason,
    };
  }

  private cols = [
    'a.id',
    'a.created_at',
    'p.pen_name',
    'a.actor_role',
    'a.action',
    'a.subject_type',
    'a.subject_id',
    'a.old_data',
    'a.new_data',
    'a.reason',
  ] as const;

  async page(me: string, q: AuditQuery): Promise<AuditPage> {
    await this.access(me);
    const size = protectionRules.auditPageSize;
    const page = q.sayfa ?? 1;
    const total = await this.filtered(q)
      .select((eb) => eb.fn.countAll<string>().as('n'))
      .executeTakeFirst();
    const rows = await this.filtered(q)
      .select([...this.cols])
      .orderBy('a.id', 'desc')
      .limit(size)
      .offset((page - 1) * size)
      .execute();
    const [actions, types] = await Promise.all([
      sql<{
        v: string;
      }>`SELECT DISTINCT split_part(action, '.', 1) AS v FROM audit_log ORDER BY 1`.execute(
        this.db,
      ),
      sql<{ v: string }>`SELECT DISTINCT subject_type AS v FROM audit_log ORDER BY 1`.execute(
        this.db,
      ),
    ]);
    return {
      items: rows.map((r) => this.map(r as never)),
      total: Number(total?.n ?? 0),
      page,
      pageSize: size,
      actions: actions.rows.map((x) => x.v),
      subjectTypes: types.rows.map((x) => x.v),
    };
  }

  async export(me: string, q: AuditQuery): Promise<AuditExportFile> {
    const actor = await this.access(me);
    const max = protectionRules.auditExportMax;
    const rows = await this.filtered(q)
      .select([...this.cols])
      .orderBy('a.id', 'desc')
      .limit(max + 1)
      .execute();
    const truncated = rows.length > max;
    const items = rows.slice(0, max).map((r) => this.map(r as never));
    const head = [
      'no',
      'zaman',
      'yapan',
      'görev',
      'işlem',
      'konu türü',
      'konu',
      'önceki',
      'sonraki',
      'gerekçe',
    ];
    const lines = [
      head.join(';'),
      ...items.map((e) =>
        [
          e.id,
          e.at,
          e.actor,
          e.role,
          e.action,
          e.subjectType,
          e.subjectId,
          e.before,
          e.after,
          e.reason,
        ]
          .map((x) => csvCell(x))
          .join(';'),
      ),
    ];
    await this.base.audit(this.db, actor, 'audit.export', 'audit_log', null, {
      new: { rows: items.length, filters: q },
    });
    return {
      filename: `denetim-kaydi-${iso(this.base.now()).slice(0, 10)}.csv`,
      content: `﻿${lines.join('\n')}\n`,
      rows: items.length,
      truncated,
    };
  }
}
