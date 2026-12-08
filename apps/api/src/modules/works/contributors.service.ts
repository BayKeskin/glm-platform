import { Injectable, NotFoundException } from '@nestjs/common';
import type {
  ContributionsPage,
  ContributorAcceptBody,
  ContributorInviteBody,
  ContributorRole,
  ContributorRow,
  ContributorSharesBody,
  ContributorsPage,
  Ok,
} from '@qlm/contracts';
import type { DB } from '@qlm/db';
import { sql, type Transaction } from 'kysely';
import { apiError } from '../../core/api-error';
import { NotifyService } from '../notify/notify.service';
import { mapDbError } from './contributors-guard';
import { WorksBase } from './works-base';

type Db = Transaction<DB> | WorksBase['db'];

const iso = (d: Date | string) => new Date(d).toISOString();
const ACTIVE = ['invited', 'accepted'] as const;
/** En çok üç kişi (sorumlu yazar dahil). */
const MAX_PEOPLE = 3;

/**
 * Ortak eser (senarist ve yönetmen). Sorumlu yazar davet eder ve payları önerir; her katkıcı kendi payını görüp
 * kabul eder. Paylar ilk gönderimde kilitlenir (veritabanı tetikleyicisi). Kuralların çoğu veritabanında durur
 * (yaş, tür, basamak, üç kişi sınırı, katılım hakkı); burada akış, bildirim ve anlaşılır hata vardır.
 */
@Injectable()
export class ContributorsService {
  constructor(
    private readonly base: WorksBase,
    private readonly notify: NotifyService,
  ) {}

  private get db() {
    return this.base.db;
  }

  private async rows(db: Db, workId: string) {
    return db
      .selectFrom('work_contributors as c')
      .innerJoin('profiles as p', 'p.account_id', 'c.account_id')
      .select([
        'c.account_id',
        'c.role_code',
        'c.is_lead',
        'c.share_bp',
        'c.status',
        'c.invited_at',
        'c.accepted_at',
        'c.shares_locked_at',
        'p.pen_name',
      ])
      .where('c.work_id', '=', workId)
      .where('c.status', 'in', [...ACTIVE])
      .orderBy('c.is_lead', 'desc')
      .orderBy('c.invited_at')
      .execute();
  }

  private async myRow(db: Db, workId: string, me: string, status?: string) {
    let q = db
      .selectFrom('work_contributors')
      .selectAll()
      .where('work_id', '=', workId)
      .where('account_id', '=', me);
    if (status) q = q.where('status', '=', status);
    const r = await q.executeTakeFirst();
    if (!r) throw new NotFoundException();
    return r;
  }

  private async work(workId: string) {
    const w = await this.db
      .selectFrom('works')
      .select(['id', 'title', 'author_account_id', 'status'])
      .where('id', '=', workId)
      .executeTakeFirst();
    if (!w) throw new NotFoundException();
    return w;
  }

  // ------------------------------------------------------------ sayfa
  async page(me: string, workId: string): Promise<ContributorsPage> {
    const w = await this.work(workId);
    const rows = await this.rows(this.db, workId);
    const mine = rows.find((r) => r.account_id === me);
    if (w.author_account_id !== me && !mine) throw new NotFoundException();
    const locked = rows.some((r) => r.shares_locked_at);
    const others = rows.filter((r) => !r.is_lead);
    const crafts = await this.db
      .selectFrom('account_crafts')
      .select('craft_code')
      .where('account_id', '=', me)
      .execute();
    return {
      workId,
      workTitle: w.title,
      isLead: w.author_account_id === me,
      locked,
      ready:
        others.length > 0 &&
        rows.every((r) => r.status === 'accepted') &&
        rows.reduce((n, r) => n + r.share_bp, 0) === 10000,
      canInvite: !locked && rows.length < MAX_PEOPLE,
      roles: crafts.map((c) => c.craft_code as ContributorRole),
      rows: rows.map(
        (r): ContributorRow => ({
          accountId: r.account_id,
          penName: r.pen_name,
          role: r.role_code as ContributorRole,
          isLead: r.is_lead,
          shareBp: r.share_bp,
          status: r.status as ContributorRow['status'],
          isMe: r.account_id === me,
          invitedAt: iso(r.invited_at),
          acceptedAt: r.accepted_at ? iso(r.accepted_at) : null,
        }),
      ),
    };
  }

  async mine(me: string): Promise<ContributionsPage> {
    const inv = await this.db
      .selectFrom('work_contributors as c')
      .innerJoin('works as w', 'w.id', 'c.work_id')
      .innerJoin('profiles as p', 'p.account_id', 'w.author_account_id')
      .select(['c.work_id', 'c.role_code', 'c.share_bp', 'c.invited_at', 'w.title', 'p.pen_name'])
      .where('c.account_id', '=', me)
      .where('c.status', '=', 'invited')
      .orderBy('c.invited_at', 'desc')
      .execute();
    const works = await this.db
      .selectFrom('work_contributors as c')
      .innerJoin('works as w', 'w.id', 'c.work_id')
      .select(['c.work_id', 'c.role_code', 'c.share_bp', 'c.shares_locked_at', 'w.title'])
      .where('c.account_id', '=', me)
      .where('c.status', '=', 'accepted')
      .where('c.is_lead', '=', false)
      .orderBy('w.created_at', 'desc')
      .execute();
    return {
      invitations: inv.map((r) => ({
        workId: r.work_id,
        workTitle: r.title,
        leadPenName: r.pen_name,
        role: r.role_code as ContributorRole,
        shareBp: r.share_bp,
        invitedAt: iso(r.invited_at),
      })),
      works: works.map((r) => ({
        workId: r.work_id,
        workTitle: r.title,
        role: r.role_code as ContributorRole,
        shareBp: r.share_bp,
        locked: !!r.shares_locked_at,
      })),
    };
  }

  // ------------------------------------------------------------ sorumlu yazar
  /** Sorumlu yazarın payı kalandır; en az bir baz puan kalmalı. */
  private async setLeadShare(trx: Db, workId: string): Promise<void> {
    const rows = await this.rows(trx, workId);
    const others = rows.filter((r) => !r.is_lead).reduce((n, r) => n + r.share_bp, 0);
    if (others >= 10000)
      throw apiError(
        422,
        'shares',
        'Katkıcıların payları toplamı yüzde yüzü bulamaz; sorumlu yazara pay kalmalı. Payları azaltın.',
        { shareBp: 'Çok yüksek.' },
      );
    await trx
      .updateTable('work_contributors')
      .set({ share_bp: 10000 - others })
      .where('work_id', '=', workId)
      .where('is_lead', '=', true)
      .execute();
  }

  async invite(me: string, workId: string, b: ContributorInviteBody): Promise<Ok> {
    const w = await this.base.ownWork(me, workId);
    const target = await this.db
      .selectFrom('profiles')
      .select('account_id')
      .where('pen_name', '=', b.penName)
      .executeTakeFirst();
    if (!target)
      throw apiError(404, 'no_such_pen', 'Bu rumuzda bir yazar bulunamadı. Rumuzu kontrol edin.', {
        penName: 'Bulunamadı.',
      });
    if (target.account_id === me)
      throw apiError(422, 'self', 'Kendinizi davet edemezsiniz. Başka bir yazarın rumuzunu girin.');
    try {
      await this.db.transaction().execute(async (trx) => {
        // Aynı eserde eşzamanlı davetler sıraya girer (üç kişi sınırı)
        await sql`select pg_advisory_xact_lock(hashtext(${`contrib:${workId}`}))`.execute(trx);
        const rows = await this.rows(trx, workId);
        if (!rows.some((r) => r.is_lead)) {
          if (!b.leadRole)
            throw apiError(422, 'lead_role', 'İlk davette kendi rolünüzü de seçin.', {
              leadRole: 'Gerekli.',
            });
          await trx
            .insertInto('work_contributors')
            .values({
              work_id: workId,
              account_id: me,
              role_code: b.leadRole,
              is_lead: true,
              share_bp: 10000,
              status: 'accepted',
              accepted_at: this.base.now(),
            })
            .onConflict((oc) => oc.columns(['work_id', 'account_id']).doNothing())
            .execute();
        }
        await trx
          .insertInto('work_contributors')
          .values({
            work_id: workId,
            account_id: target.account_id,
            role_code: b.role,
            share_bp: b.shareBp,
            status: 'invited',
            accepted_at: null,
          })
          .onConflict((oc) =>
            oc.columns(['work_id', 'account_id']).doUpdateSet({
              role_code: b.role,
              share_bp: b.shareBp,
              status: 'invited',
              accepted_at: null,
              invited_at: this.base.now(),
            }),
          )
          .execute();
        await this.setLeadShare(trx, workId);
      });
    } catch (e) {
      mapDbError(e);
    }
    const lead = await this.db
      .selectFrom('profiles')
      .select('pen_name')
      .where('account_id', '=', me)
      .executeTakeFirstOrThrow();
    await this.notify.notifyDecision(
      target.account_id,
      'co_work',
      { workId, title: w.title, event: 'invited', penName: lead.pen_name },
      `cw-inv-${workId}-${target.account_id}-${Date.now()}`,
    );
    return { ok: true };
  }

  /** Payları yeniden önerir. Payı değişen katkıcının kabulü düşer; yeniden onaylar. */
  async shares(me: string, workId: string, b: ContributorSharesBody): Promise<Ok> {
    await this.base.ownWork(me, workId);
    const changed: string[] = [];
    try {
      await this.db.transaction().execute(async (trx) => {
        await sql`select pg_advisory_xact_lock(hashtext(${`contrib:${workId}`}))`.execute(trx);
        const rows = await this.rows(trx, workId);
        if (
          b.shares.length !== rows.length ||
          !rows.every((r) => b.shares.some((s) => s.accountId === r.account_id))
        )
          throw apiError(422, 'shares', 'Her katkıcı için bir pay verin; kimse atlanmamalı.');
        if (b.shares.reduce((n, s) => n + s.shareBp, 0) !== 10000)
          throw apiError(422, 'shares', 'Paylar toplamı yüzde yüz (10000) olmalı.', {
            shares: 'Toplam 10000 olmalı.',
          });
        for (const s of b.shares) {
          const r = rows.find((x) => x.account_id === s.accountId);
          if (!r || r.share_bp === s.shareBp) continue;
          await trx
            .updateTable('work_contributors')
            .set({
              share_bp: s.shareBp,
              ...(r.is_lead ? {} : { status: 'invited' as const, accepted_at: null }),
            })
            .where('work_id', '=', workId)
            .where('account_id', '=', s.accountId)
            .execute();
          if (!r.is_lead) changed.push(s.accountId);
        }
      });
    } catch (e) {
      mapDbError(e);
    }
    const w = await this.work(workId);
    for (const id of changed)
      await this.notify.notifyDecision(
        id,
        'co_work',
        { workId, title: w.title, event: 'shares_changed' },
        `cw-sh-${workId}-${id}-${Date.now()}`,
      );
    return { ok: true };
  }

  /** Sorumlu yazar, gönderimden önce katkıcıyı çıkarır; payı sorumlu yazara döner. */
  async remove(me: string, workId: string, accountId: string): Promise<Ok> {
    await this.base.ownWork(me, workId);
    if (accountId === me)
      throw apiError(
        422,
        'self',
        'Sorumlu yazar çıkarılamaz. Ortak eseri bırakmak için eseri yeniden açın.',
      );
    await this.leave(workId, accountId, 'left', 'removed');
    return { ok: true };
  }

  // ------------------------------------------------------------ katkıcı
  async accept(me: string, workId: string, b: ContributorAcceptBody): Promise<Ok> {
    try {
      await this.db.transaction().execute(async (trx) => {
        await sql`select pg_advisory_xact_lock(hashtext(${`contrib:${workId}`}))`.execute(trx);
        const r = await this.myRow(trx, workId, me, 'invited');
        if (r.share_bp !== b.shareBp)
          throw apiError(
            409,
            'share_changed',
            'Payınız bu arada değişti. Güncel payı görüp yeniden kabul edin.',
          );
        await trx
          .updateTable('work_contributors')
          .set({ status: 'accepted', accepted_at: this.base.now() })
          .where('work_id', '=', workId)
          .where('account_id', '=', me)
          .execute();
      });
    } catch (e) {
      mapDbError(e);
    }
    await this.tellLead(workId, me, 'accepted');
    return { ok: true };
  }

  async decline(me: string, workId: string): Promise<Ok> {
    await this.leave(workId, me, 'declined', 'declined', 'invited');
    return { ok: true };
  }

  /** Kabul etmiş katkıcı gönderimden önce ayrılır; payı sorumlu yazara döner. */
  async leaveSelf(me: string, workId: string): Promise<Ok> {
    const r = await this.myRow(this.db, workId, me);
    if (r.is_lead)
      throw apiError(
        422,
        'lead',
        'Sorumlu yazar ayrılamaz. Ortak yazarlığı kaldırmak için katkıcıları çıkarın.',
      );
    await this.leave(workId, me, 'left', 'left');
    return { ok: true };
  }

  private async leave(
    workId: string,
    accountId: string,
    status: 'left' | 'declined',
    event: string,
    only?: 'invited',
  ): Promise<void> {
    try {
      await this.db.transaction().execute(async (trx) => {
        await sql`select pg_advisory_xact_lock(hashtext(${`contrib:${workId}`}))`.execute(trx);
        const r = await this.myRow(trx, workId, accountId);
        if (!ACTIVE.includes(r.status as 'invited') || (only && r.status !== only))
          throw new NotFoundException();
        if (r.shares_locked_at)
          throw apiError(
            409,
            'locked',
            'Eser gönderildiği için ortak yazarlık kilitlendi. Değişiklik için koordinatöre başvurun.',
          );
        await trx
          .updateTable('work_contributors')
          .set({ status })
          .where('work_id', '=', workId)
          .where('account_id', '=', accountId)
          .execute();
        await this.setLeadShare(trx, workId);
      });
    } catch (e) {
      mapDbError(e);
    }
    if (event === 'removed') {
      const w = await this.work(workId);
      await this.notify.notifyDecision(
        accountId,
        'co_work',
        { workId, title: w.title, event: 'removed' },
        `cw-rm-${workId}-${accountId}-${Date.now()}`,
      );
    } else await this.tellLead(workId, accountId, event);
  }

  private async tellLead(workId: string, who: string, event: string): Promise<void> {
    const w = await this.work(workId);
    const p = await this.db
      .selectFrom('profiles')
      .select('pen_name')
      .where('account_id', '=', who)
      .executeTakeFirst();
    await this.notify.notifyDecision(
      w.author_account_id,
      'co_work',
      { workId, title: w.title, event, penName: p?.pen_name ?? '' },
      `cw-${event}-${workId}-${who}-${Date.now()}`,
    );
  }
}
