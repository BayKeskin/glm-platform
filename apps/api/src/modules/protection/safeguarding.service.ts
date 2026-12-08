import { Injectable } from '@nestjs/common';
import type {
  Ok,
  SafeguardingCloseBody,
  SafeguardingContactBody,
  SafeguardingDetail,
  SafeguardingFreezeBody,
  SafeguardingItem,
  SafeguardingPage,
  SafeguardingReferBody,
  SafeguardingUpdateBody,
} from '@qlm/contracts';
import type { DB } from '@qlm/db';
import type { Kysely } from 'kysely';
import { apiError } from '../../core/api-error';
import { InjectDb } from '../../core/db.module';
import { decryptNullable, encryptNullable } from '../../core/field-crypto';
import { ageOn } from '../identity/identity.util';
import { AdminBase, uuid } from '../program/admin-base';
import { protectionRules } from './rules';

const iso = (d: Date | string) => new Date(d).toISOString();
const SEVERITY = ['low', 'medium', 'high', 'urgent'];
const excerpt = (s: string | null | undefined, n = 400) =>
  s ? (s.length > n ? `${s.slice(0, n)}…` : s) : null;

type CaseRow = {
  id: string;
  subject_account_id: string;
  source: string;
  source_ref_type: string | null;
  source_ref_id: string | null;
  concern: string;
  severity: string;
  status: string;
  assigned_to: string | null;
  notes: string | null;
  guardian_contacted_at: Date | null;
  authority_referred_at: Date | null;
  opened_at: Date;
  closed_at: Date | null;
  guardian_is_concern: boolean;
  closure_kind: string | null;
  closure_reason: string | null;
  escalated_at: Date | null;
};

/**
 * K-12: koruma vakaları (F6). Yalnızca koruma sorumlusu görür; notlar şifreli saklanır; bu ekrana
 * her erişim denetim kaydına yazılır. Çocuk hesabında yalnızca rumuz döner (CLAUDE.md kural 4).
 */
@Injectable()
export class SafeguardingService {
  constructor(
    private readonly base: AdminBase,
    @InjectDb() private readonly db: Kysely<DB>,
  ) {}

  private async officer(me: string) {
    await this.base.need(me, 'safeguarding_officer');
    return { accountId: me, role: 'safeguarding_officer' as const };
  }

  private async load(id: string): Promise<CaseRow> {
    const c = await this.db
      .selectFrom('safeguarding_cases')
      .selectAll()
      .where('id', '=', uuid(id))
      .executeTakeFirst();
    if (!c) throw apiError(404, 'not_found', 'Vaka bulunamadı. Listeyi yenileyip yeniden deneyin.');
    return c as CaseRow;
  }

  /** Üstlenilmiş ve kapanmamış olmalı; yalnızca üstlenen sorumlu işlem yapar. */
  private async mine(me: string, id: string): Promise<CaseRow> {
    const c = await this.load(id);
    if (c.status === 'closed')
      throw apiError(409, 'case_closed', 'Bu vaka kapandı. Yeni bir endişe için yeni vaka açılır.');
    if (c.assigned_to !== me)
      throw apiError(
        409,
        'claim_first',
        'Bu vakayı önce üstlenin. Başka bir sorumlu üstlendiyse onunla çalışın.',
      );
    return c;
  }

  private ageGroup(
    birth: Date,
    penUntil: number,
    guardianUntil: number,
  ): SafeguardingItem['ageGroup'] {
    const age = ageOn(new Date(birth));
    return age < penUntil ? 'under_pen_name_age' : age < guardianUntil ? 'minor' : 'adult';
  }

  private async items(me: string, now: Date): Promise<SafeguardingItem[]> {
    const rows = await this.db
      .selectFrom('safeguarding_cases as c')
      .innerJoin('accounts as a', 'a.id', 'c.subject_account_id')
      .innerJoin('profiles as p', 'p.account_id', 'c.subject_account_id')
      .innerJoin('regions as r', 'r.code', 'a.region_code')
      .leftJoin('profiles as o', 'o.account_id', 'c.assigned_to')
      .select([
        'c.id',
        'c.source',
        'c.concern',
        'c.severity',
        'c.status',
        'c.opened_at',
        'c.assigned_to',
        'c.escalated_at',
        'p.pen_name',
        'o.pen_name as officer',
        'a.birth_date',
        'r.pen_name_required_until_age as pen_until',
        'r.guardian_until_age as guardian_until',
      ])
      .where('c.status', '!=', 'closed')
      .execute();
    const rank = (s: string) => SEVERITY.indexOf(s);
    return rows
      .map((r): SafeguardingItem => {
        const urgent = r.severity === 'urgent' && r.assigned_to === null;
        const elapsed = (now.getTime() - new Date(r.opened_at).getTime()) / 60_000;
        return {
          id: r.id,
          penName: r.pen_name,
          source: r.source as SafeguardingItem['source'],
          concern: r.concern as SafeguardingItem['concern'],
          severity: r.severity as SafeguardingItem['severity'],
          status: r.status as SafeguardingItem['status'],
          openedAt: iso(r.opened_at),
          assignedTo: r.officer,
          assignedToMe: r.assigned_to === me,
          escalated: r.escalated_at !== null,
          minutesLeft: urgent ? Math.floor(protectionRules.escalationMinutes - elapsed) : null,
          ageGroup: this.ageGroup(r.birth_date, r.pen_until, r.guardian_until),
        };
      })
      .sort(
        (a, b) =>
          rank(b.severity) - rank(a.severity) ||
          new Date(a.openedAt).getTime() - new Date(b.openedAt).getTime(),
      );
  }

  /** İlgili içerik: kaynak türüne göre kısa etiket ve alıntı. İçerik silinmişse null. */
  private async content(c: CaseRow): Promise<SafeguardingDetail['content']> {
    const t = c.source_ref_type;
    const id = c.source_ref_id;
    if (!t || !id) return null;
    if (t === 'comment') {
      const r = await this.db
        .selectFrom('comments as m')
        .innerJoin('work_parts as p', 'p.id', 'm.part_id')
        .innerJoin('works as w', 'w.id', 'p.work_id')
        .select(['m.liked_aspect', 'm.improvable_aspect', 'm.reply_body', 'w.title', 'p.part_no'])
        .where('m.id', '=', id)
        .executeTakeFirst();
      if (!r) return null;
      const text = [r.liked_aspect, r.improvable_aspect, r.reply_body].filter(Boolean).join(' / ');
      return { type: t, label: `${r.title}, ${r.part_no}. bölüm`, excerpt: excerpt(text) };
    }
    const part = async (partId: string) =>
      this.db
        .selectFrom('work_parts as p')
        .innerJoin('works as w', 'w.id', 'p.work_id')
        .leftJoin('part_revisions as v', 'v.id', 'p.published_revision_id')
        .select(['w.title', 'p.part_no', 'v.body_text'])
        .where('p.id', '=', partId)
        .executeTakeFirst();
    if (t === 'submission') {
      const s = await this.db
        .selectFrom('submissions as s')
        .innerJoin('part_revisions as v', 'v.id', 's.revision_id')
        .innerJoin('work_parts as p', 'p.id', 's.part_id')
        .innerJoin('works as w', 'w.id', 'p.work_id')
        .select(['w.title', 'p.part_no', 'v.body_text'])
        .where('s.id', '=', id)
        .executeTakeFirst();
      return s
        ? { type: t, label: `${s.title}, ${s.part_no}. bölüm`, excerpt: excerpt(s.body_text) }
        : null;
    }
    if (t === 'part') {
      const s = await part(id);
      return s
        ? { type: t, label: `${s.title}, ${s.part_no}. bölüm`, excerpt: excerpt(s.body_text) }
        : null;
    }
    if (t === 'work') {
      const w = await this.db
        .selectFrom('works')
        .select(['title', 'synopsis'])
        .where('id', '=', id)
        .executeTakeFirst();
      return w ? { type: t, label: w.title, excerpt: excerpt(w.synopsis) } : null;
    }
    return { type: t, label: t, excerpt: null };
  }

  private async detail(me: string, id: string, now: Date): Promise<SafeguardingDetail> {
    const c = await this.load(id);
    const list = await this.items(me, now);
    const it =
      list.find((x) => x.id === c.id) ??
      (await (async () => {
        // Kapalı vaka: listede yok, aynı biçimde kurulur.
        const a = await this.db
          .selectFrom('accounts as a')
          .innerJoin('profiles as p', 'p.account_id', 'a.id')
          .innerJoin('regions as r', 'r.code', 'a.region_code')
          .select([
            'p.pen_name',
            'a.birth_date',
            'r.pen_name_required_until_age as pu',
            'r.guardian_until_age as gu',
          ])
          .where('a.id', '=', c.subject_account_id)
          .executeTakeFirstOrThrow();
        const officer = c.assigned_to
          ? await this.db
              .selectFrom('profiles')
              .select('pen_name')
              .where('account_id', '=', c.assigned_to)
              .executeTakeFirst()
          : undefined;
        return {
          id: c.id,
          penName: a.pen_name,
          source: c.source,
          concern: c.concern,
          severity: c.severity,
          status: c.status,
          openedAt: iso(c.opened_at),
          assignedTo: officer?.pen_name ?? null,
          assignedToMe: c.assigned_to === me,
          escalated: c.escalated_at !== null,
          minutesLeft: null,
          ageGroup: this.ageGroup(a.birth_date, a.pu, a.gu),
        } as SafeguardingItem;
      })());
    const link = await this.db
      .selectFrom('guardian_links as l')
      .leftJoin('profiles as g', 'g.account_id', 'l.guardian_account_id')
      .select(['l.status', 'g.pen_name'])
      .where('l.child_account_id', '=', c.subject_account_id)
      .orderBy('l.requested_at', 'desc')
      .limit(1)
      .executeTakeFirst();
    const previous = await this.db
      .selectFrom('safeguarding_cases')
      .select(['id', 'concern', 'severity', 'status', 'opened_at', 'closure_kind'])
      .where('subject_account_id', '=', c.subject_account_id)
      .where('id', '!=', c.id)
      .orderBy('opened_at', 'desc')
      .limit(20)
      .execute();
    const frozen = await this.db
      .selectFrom('sanctions')
      .select('id')
      .where('account_id', '=', c.subject_account_id)
      .where('kind', '=', 'suspension')
      .where('reason_code', '=', 'safeguarding')
      .where('lifted_at', 'is', null)
      .executeTakeFirst();
    return {
      ...it,
      notes: decryptNullable(c.notes, c.id),
      guardianIsConcern: c.guardian_is_concern,
      guardianContactedAt: c.guardian_contacted_at ? iso(c.guardian_contacted_at) : null,
      authorityReferredAt: c.authority_referred_at ? iso(c.authority_referred_at) : null,
      closureKind: c.closure_kind as SafeguardingDetail['closureKind'],
      closureReason: c.closure_reason,
      accountFrozen: !!frozen,
      guardian: {
        linked: !!link,
        penName: link?.pen_name ?? null,
        status: (link?.status ?? 'none') as SafeguardingDetail['guardian']['status'],
      },
      content: await this.content(c),
      previous: previous.map((p) => ({
        id: p.id,
        concern: p.concern as SafeguardingDetail['previous'][number]['concern'],
        severity: p.severity as SafeguardingDetail['previous'][number]['severity'],
        status: p.status as SafeguardingDetail['previous'][number]['status'],
        openedAt: iso(p.opened_at),
        closureKind: p.closure_kind as SafeguardingDetail['previous'][number]['closureKind'],
      })),
    };
  }

  async page(me: string, caseId?: string): Promise<SafeguardingPage> {
    const actor = await this.officer(me);
    const now = this.base.now();
    // Erişim kaydı: liste ve her ayrıntı görüntüleme ayrı satırdır; notlar kayda yazılmaz.
    await this.base.audit(
      this.db,
      actor,
      'safeguarding.view',
      'safeguarding_case',
      caseId ?? null,
      {
        reason: caseId ? 'ayrıntı' : 'liste',
      },
    );
    const items = await this.items(me, now);
    return {
      items,
      selected: caseId ? await this.detail(me, caseId, now) : null,
      escalationMinutes: protectionRules.escalationMinutes,
    };
  }

  async claim(me: string, id: string): Promise<Ok> {
    const actor = await this.officer(me);
    const c = await this.load(id);
    if (c.status === 'closed')
      throw apiError(409, 'case_closed', 'Bu vaka kapandı. Yeni bir endişe için yeni vaka açılır.');
    if (c.assigned_to === me) return { ok: true };
    // Başkasının üstlendiği vakayı yalnızca yükseltilmiş vakada yedek sorumlu devralır.
    if (c.assigned_to && c.escalated_at === null)
      throw apiError(
        409,
        'already_claimed',
        'Bu vakayı başka bir sorumlu üstlendi. Onunla çalışın ya da vaka yükseltilene kadar bekleyin.',
      );
    await this.db.transaction().execute(async (trx) => {
      await trx
        .updateTable('safeguarding_cases')
        .set({ assigned_to: me, assigned_at: this.base.now(), status: 'in_progress' })
        .where('id', '=', c.id)
        .where('status', '!=', 'closed')
        .execute();
      await this.base.audit(trx, actor, 'safeguarding.claim', 'safeguarding_case', c.id, {
        old: { assignedTo: c.assigned_to },
        new: { assignedTo: me },
      });
    });
    return { ok: true };
  }

  async update(me: string, id: string, b: SafeguardingUpdateBody): Promise<Ok> {
    const actor = await this.officer(me);
    const c = await this.mine(me, id);
    await this.db.transaction().execute(async (trx) => {
      await trx
        .updateTable('safeguarding_cases')
        .set({
          severity: b.severity,
          notes: encryptNullable(b.notes || null, c.id),
          guardian_is_concern: b.guardianIsConcern,
        })
        .where('id', '=', c.id)
        .execute();
      // Kayda notun kendisi değil, neyin değiştiği yazılır.
      await this.base.audit(trx, actor, 'safeguarding.update', 'safeguarding_case', c.id, {
        old: { severity: c.severity, guardianIsConcern: c.guardian_is_concern },
        new: { severity: b.severity, guardianIsConcern: b.guardianIsConcern, notesChanged: true },
      });
    });
    return { ok: true };
  }

  private noteLine(c: CaseRow, line: string): string {
    const old = decryptNullable(c.notes, c.id);
    return encryptNullable(old ? `${old}\n${line}` : line, c.id) as string;
  }

  async guardianContact(me: string, id: string, b: SafeguardingContactBody): Promise<Ok> {
    const actor = await this.officer(me);
    const c = await this.mine(me, id);
    if (c.guardian_is_concern)
      throw apiError(
        409,
        'guardian_is_concern',
        'Endişe velinin kendisiyle ilgili; veliyle iletişim kurulmaz. Doğrudan yetkili kuruma bildirin.',
      );
    const at = new Date(b.contactedAt);
    if (at.getTime() > this.base.now().getTime() + 5 * 60_000)
      throw apiError(422, 'future_date', 'İletişim tarihi gelecekte olamaz. Gerçek tarihi girin.', {
        contactedAt: 'Tarih gelecekte olamaz.',
      });
    await this.db.transaction().execute(async (trx) => {
      await trx
        .updateTable('safeguarding_cases')
        .set({
          guardian_contacted_at: at,
          notes: this.noteLine(c, `[${iso(at)}] Veliyle iletişim${b.note ? `: ${b.note}` : ''}`),
        })
        .where('id', '=', c.id)
        .execute();
      await this.base.audit(
        trx,
        actor,
        'safeguarding.guardian_contact',
        'safeguarding_case',
        c.id,
        {
          new: { at: iso(at) },
        },
      );
    });
    return { ok: true };
  }

  async refer(me: string, id: string, b: SafeguardingReferBody): Promise<Ok> {
    const actor = await this.officer(me);
    const c = await this.mine(me, id);
    const at = new Date(b.referredAt);
    if (at.getTime() > this.base.now().getTime() + 5 * 60_000)
      throw apiError(422, 'future_date', 'Bildirim tarihi gelecekte olamaz. Gerçek tarihi girin.', {
        referredAt: 'Tarih gelecekte olamaz.',
      });
    await this.db.transaction().execute(async (trx) => {
      await trx
        .updateTable('safeguarding_cases')
        .set({
          authority_referred_at: at,
          status: 'referred',
          notes: this.noteLine(
            c,
            `[${iso(at)}] Yetkili kuruma bildirildi${b.note ? `: ${b.note}` : ''}`,
          ),
        })
        .where('id', '=', c.id)
        .execute();
      await this.base.audit(trx, actor, 'safeguarding.refer', 'safeguarding_case', c.id, {
        new: { at: iso(at) },
      });
    });
    return { ok: true };
  }

  /** Hesabı dondurur (askıya alır). Hesaba giden gerekçe nötrdür; vaka ayrıntısı bildirilmez. */
  async freeze(me: string, id: string, b: SafeguardingFreezeBody): Promise<Ok> {
    const actor = await this.officer(me);
    const c = await this.mine(me, id);
    await this.db.transaction().execute(async (trx) => {
      const already = await trx
        .selectFrom('sanctions')
        .select('id')
        .where('account_id', '=', c.subject_account_id)
        .where('kind', '=', 'suspension')
        .where('reason_code', '=', 'safeguarding')
        .where('lifted_at', 'is', null)
        .executeTakeFirst();
      if (already)
        throw apiError(
          409,
          'already_frozen',
          'Bu hesap zaten donduruldu. Kaldırmak için Yaptırımlar ekranını kullanın.',
        );
      await trx
        .insertInto('sanctions')
        .values({
          account_id: c.subject_account_id,
          kind: 'suspension',
          reason_code: 'safeguarding',
          subject_type: 'account',
          subject_id: c.subject_account_id,
          note_to_account:
            'Hesabınız güvenlik gözden geçirmesi için geçici olarak askıya alındı. İtiraz hakkınız saklıdır.',
          imposed_by: me,
        })
        .execute();
      await trx
        .updateTable('accounts')
        .set({ status: 'suspended' })
        .where('id', '=', c.subject_account_id)
        .where('status', 'in', ['active', 'pending_guardian'])
        .execute();
      await this.base.audit(trx, actor, 'safeguarding.freeze', 'safeguarding_case', c.id, {
        reason: b.reason,
      });
    });
    return { ok: true };
  }

  async close(me: string, id: string, b: SafeguardingCloseBody): Promise<Ok> {
    const actor = await this.officer(me);
    const c = await this.mine(me, id);
    await this.db.transaction().execute(async (trx) => {
      await trx
        .updateTable('safeguarding_cases')
        .set({
          status: 'closed',
          closed_at: this.base.now(),
          closure_kind: b.kind,
          closure_reason: b.reason,
        })
        .where('id', '=', c.id)
        .execute();
      await this.base.audit(trx, actor, 'safeguarding.close', 'safeguarding_case', c.id, {
        old: { status: c.status },
        new: { status: 'closed', kind: b.kind },
        reason: b.reason,
      });
    });
    return { ok: true };
  }

  /**
   * Çalışan: 1 saat içinde üstlenilmeyen acil vakayı yükseltir (F6). Yükseltme denetim kaydına yazılır;
   * koordinatör K-01'de sayıyı görür (ayrıntıyı görmez), yedek sorumlu K-12'de "yükseltildi" damgasını görür.
   */
  async escalateDue(): Promise<number> {
    const cutoff = new Date(this.base.now().getTime() - protectionRules.escalationMinutes * 60_000);
    const due = await this.db
      .selectFrom('safeguarding_cases')
      .select('id')
      .where('severity', '=', 'urgent')
      .where('status', '=', 'open')
      .where('assigned_to', 'is', null)
      .where('escalated_at', 'is', null)
      .where('opened_at', '<', cutoff)
      .execute();
    for (const c of due)
      await this.db.transaction().execute(async (trx) => {
        const r = await trx
          .updateTable('safeguarding_cases')
          .set({ escalated_at: this.base.now() })
          .where('id', '=', c.id)
          .where('escalated_at', 'is', null)
          .executeTakeFirst();
        if (Number(r.numUpdatedRows))
          await trx
            .insertInto('audit_log')
            .values({
              actor_account_id: null,
              actor_role: 'system',
              action: 'safeguarding.escalate',
              subject_type: 'safeguarding_case',
              subject_id: c.id,
              reason: `Acil vaka ${protectionRules.escalationMinutes} dakikada üstlenilmedi`,
            })
            .execute();
      });
    return due.length;
  }
}
