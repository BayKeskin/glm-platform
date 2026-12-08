import { Injectable, NotFoundException } from '@nestjs/common';
import {
  type AwardKind,
  type AwardsPage,
  type ContributorAdjustBody,
  type DeliveryBody,
  isChildLevelCode,
  type NameStatus,
  type Ok,
  type RevokeAwardBody,
} from '@qlm/contracts';
import { sql } from 'kysely';
import { apiError } from '../../core/api-error';
import { type Actor, uuid } from '../program/admin-base';
import { lockAwards, SUPERSEDED, syncAwards } from './award-sync';
import { JudgingBase } from './judging-base';
import { ResultsService } from './results.service';

const iso = (d: Date | string) => new Date(d).toISOString();
/** Ödül geri almayı dayandırabilecek kurul sonuçları (K-14 ile aynı). */
const SANCTIONING = ['remove', 'reject', 'upheld'];
const GUARDIAN_DAYS = 14;

/**
 * K-11 ödüller (E6). Teslim sistem dışında yapılır; burada yalnızca durumu işlenir. Ödül geri alma yalnızca
 * sonuçlanmış bir kurul kararıyla olur (yaptırım kaydı da yazılır, veritabanı tetikleyicisi kurul kararını
 * ister) ve sıradaki eser yükselir. Antoloji Faz 2'dir.
 */
@Injectable()
export class AwardsService {
  constructor(
    private readonly base: JudgingBase,
    private readonly results: ResultsService,
  ) {}

  private get db() {
    return this.base.db;
  }

  private async access(me: string) {
    const r = await this.base.admin.need(me, 'coordinator', 'ustad');
    return { actor: { accountId: me, role: r.role } as Actor, coordinator: r.has('coordinator') };
  }

  private async coord(me: string) {
    const a = await this.access(me);
    if (!a.coordinator)
      throw apiError(
        403,
        'forbidden',
        'Ödül işlemlerini koordinatör yapar. Koordinatöre başvurun.',
      );
    return a;
  }

  async page(me: string, seasonId: string): Promise<AwardsPage> {
    await this.access(me);
    const s = await this.base.admin.season(seasonId);
    const rows = await this.db
      .selectFrom('awards as a')
      .innerJoin('works as w', 'w.id', 'a.work_id')
      .innerJoin('profiles as p', 'p.account_id', 'w.author_account_id')
      .innerJoin('accounts as ac', 'ac.id', 'w.author_account_id')
      .innerJoin('categories as c', 'c.id', 'a.category_id')
      .select([
        'a.id',
        'a.kind',
        'a.work_id',
        'a.delivery_status',
        'a.contacted_at',
        'a.delivery_note',
        'a.announced_at',
        'a.revoked_at',
        'a.revoke_reason',
        'a.promoted_from',
        'a.public_name',
        'w.title',
        'w.author_account_id',
        'p.pen_name',
        'p.show_real_name',
        'ac.status as account_status',
        'ac.email',
        'ac.phone',
        'c.id as category_id',
        'c.genre_code',
        'c.level_code',
        'c.section',
      ])
      .where('a.season_id', '=', s.id)
      // Sıra değişince yer bırakan ödül listede kalabalık yapmaz; kurulca geri alınan görünür
      .where((eb) =>
        eb.or([eb('a.revoke_reason', 'is', null), eb('a.revoke_reason', '!=', SUPERSEDED)]),
      )
      .orderBy('c.genre_code')
      .orderBy('c.level_code')
      .orderBy('a.kind')
      .execute();
    const items: AwardsPage['items'] = [];
    for (const r of rows) {
      const child = isChildLevelCode(r.level_code);
      let nameStatus: NameStatus = r.public_name ? 'real_name' : 'pen_name';
      if (child) {
        const g = await this.db
          .selectFrom('guardian_requests')
          .select('status')
          .where('kind', '=', 'public_name')
          .where('subject_type', '=', 'work')
          .where('subject_id', '=', r.work_id)
          .orderBy('created_at', 'desc')
          .executeTakeFirst();
        nameStatus = !g
          ? 'guardian_none'
          : g.status === 'approved'
            ? 'guardian_approved'
            : g.status === 'pending'
              ? 'guardian_pending'
              : 'guardian_rejected';
      }
      const cases = await this.db
        .selectFrom('board_cases')
        .select(['id', 'outcome', 'outcome_note', 'decided_at'])
        .where('subject_type', '=', 'work')
        .where('subject_id', '=', r.work_id)
        .where('status', '=', 'decided')
        .where('outcome', 'in', SANCTIONING)
        .orderBy('decided_at', 'desc')
        .execute();
      const recs = await this.db
        .selectFrom('award_recipients as ar')
        .innerJoin('profiles as pr', 'pr.account_id', 'ar.account_id')
        .innerJoin('accounts as ac', 'ac.id', 'ar.account_id')
        .select([
          'ar.account_id',
          'ar.share_bp',
          'ar.delivery_status',
          'ar.delivery_note',
          'ar.public_name',
          'pr.pen_name',
          'ac.status as account_status',
          'ac.email',
          'ac.phone',
        ])
        .where('ar.award_id', '=', r.id)
        .orderBy('ar.share_bp', 'desc')
        .execute();
      items.push({
        awardId: r.id,
        categoryId: r.category_id,
        genre: r.genre_code as AwardsPage['items'][number]['genre'],
        level: r.level_code as AwardsPage['items'][number]['level'],
        section: r.section,
        kind: r.kind as AwardKind,
        workTitle: r.title,
        penName: r.pen_name,
        child,
        // Hesap silinmiş ya da iletişim bilgisi yoksa "ulaşılamadı" (E5)
        contactable: r.account_status !== 'closed' && !!(r.email || r.phone),
        nameStatus,
        delivery: r.delivery_status as AwardsPage['items'][number]['delivery'],
        contactedAt: r.contacted_at ? iso(r.contacted_at) : null,
        deliveryNote: r.delivery_note,
        announcedAt: r.announced_at ? iso(r.announced_at) : null,
        revokedAt: r.revoked_at ? iso(r.revoked_at) : null,
        revokeReason: r.revoke_reason,
        promoted: !!r.promoted_from,
        recipients: recs.map((x) => ({
          accountId: x.account_id,
          penName: x.pen_name,
          shareBp: x.share_bp,
          delivery: x.delivery_status as AwardsPage['items'][number]['delivery'],
          deliveryNote: x.delivery_note,
          contactable: x.account_status !== 'closed' && !!(x.email || x.phone),
          publicName: x.public_name,
        })),
        boardCases: cases.map((c) => ({
          id: c.id,
          label: c.outcome_note ?? c.outcome ?? '',
          decidedAt: iso(c.decided_at as Date),
        })),
      });
    }
    return { seasonId: s.id, seasonYear: s.season_year, items };
  }

  private async award(id: string) {
    const a = await this.db
      .selectFrom('awards as a')
      .innerJoin('works as w', 'w.id', 'a.work_id')
      .innerJoin('categories as c', 'c.id', 'a.category_id')
      .select([
        'a.id',
        'a.kind',
        'a.work_id',
        'a.category_id',
        'a.revoked_at',
        'a.announced_at',
        'w.author_account_id',
        'w.title',
        'c.level_code',
      ])
      .where('a.id', '=', uuid(id))
      .executeTakeFirst();
    if (!a?.category_id) throw new NotFoundException();
    return { ...a, category_id: a.category_id };
  }

  /**
   * Teslim durumu: iletişime geçildi, teslim edildi ya da kazanan reddetti (sıralama değişmez). Ortak eserde teslimat
   * kişi başınadır (`accountId`); ödülün genel durumu alıcılardan türetilir: hepsi teslim → teslim, hepsi red → red,
   * biri bile iletişimde ya da teslimde → iletişimde.
   */
  async delivery(me: string, id: string, b: DeliveryBody): Promise<Ok> {
    const a = await this.coord(me);
    const aw = await this.award(id);
    if (aw.revoked_at)
      throw apiError(409, 'revoked', 'Geri alınmış ödülün teslim durumu işlenmez.');
    await this.db.transaction().execute(async (trx) => {
      const recs = await trx
        .selectFrom('award_recipients')
        .select(['account_id', 'delivery_status'])
        .where('award_id', '=', aw.id)
        .execute();
      const target = b.accountId ?? (recs.length === 1 ? recs[0]?.account_id : undefined);
      if (!target || !recs.some((r) => r.account_id === target))
        throw apiError(
          422,
          'recipient',
          'Bu ödül birden çok kişiye gidiyor. Teslimatı işleyeceğiniz alıcıyı seçin.',
          { accountId: 'Alıcı seçin.' },
        );
      await trx
        .updateTable('award_recipients')
        .set({ delivery_status: b.status, delivery_note: b.note })
        .where('award_id', '=', aw.id)
        .where('account_id', '=', target)
        .execute();
      const all = recs.map((r) => (r.account_id === target ? b.status : r.delivery_status));
      const overall = all.every((x) => x === 'delivered')
        ? 'delivered'
        : all.every((x) => x === 'declined')
          ? 'declined'
          : all.some((x) => x === 'contacted' || x === 'delivered')
            ? 'contacted'
            : 'pending';
      await trx
        .updateTable('awards')
        .set({
          delivery_status: overall,
          delivery_note: b.note,
          ...(b.status === 'contacted' ? { contacted_at: this.base.now() } : {}),
        })
        .where('id', '=', aw.id)
        .execute();
      await this.base.admin.audit(trx, a.actor, 'award.delivery', 'award', aw.id, {
        new: { status: b.status, accountId: target },
        reason: b.note,
      });
    });
    return { ok: true };
  }

  /**
   * Kilitli ortak eser paylarını koordinatör gerekçeyle değiştirir (denetim kaydına yazılır). Verilmiş ödüllerin
   * alıcı payları da aynı yeni paya çekilir.
   */
  async adjustShares(me: string, workId: string, b: ContributorAdjustBody): Promise<Ok> {
    const a = await this.coord(me);
    const w = await this.db
      .selectFrom('works')
      .select('id')
      .where('id', '=', uuid(workId))
      .executeTakeFirst();
    if (!w) throw new NotFoundException();
    await this.db.transaction().execute(async (trx) => {
      await sql`select set_config('qlm.allow_contributor_change', 'on', true)`.execute(trx);
      const rows = await trx
        .selectFrom('work_contributors')
        .select(['account_id', 'share_bp'])
        .where('work_id', '=', w.id)
        .where('status', '=', 'accepted')
        .execute();
      if (
        b.shares.length !== rows.length ||
        !rows.every((r) => b.shares.some((s) => s.accountId === r.account_id)) ||
        b.shares.reduce((n, s) => n + s.shareBp, 0) !== 10000
      )
        throw apiError(
          422,
          'shares',
          'Her katkıcı için bir pay verin ve toplam yüzde yüz (10000) olsun.',
        );
      const before: Record<string, number> = {};
      for (const s of b.shares) {
        before[s.accountId] = rows.find((r) => r.account_id === s.accountId)?.share_bp ?? 0;
        await trx
          .updateTable('work_contributors')
          .set({ share_bp: s.shareBp })
          .where('work_id', '=', w.id)
          .where('account_id', '=', s.accountId)
          .execute();
        await trx
          .updateTable('award_recipients')
          .set({ share_bp: s.shareBp })
          .where('account_id', '=', s.accountId)
          .where('award_id', 'in', (eb) =>
            eb.selectFrom('awards').select('id').where('work_id', '=', w.id),
          )
          .execute();
      }
      await this.base.admin.audit(trx, a.actor, 'work.contributor_shares', 'work', w.id, {
        old: before,
        new: Object.fromEntries(b.shares.map((s) => [s.accountId, s.shareBp])),
        reason: b.reason,
      });
    });
    return { ok: true };
  }

  /** Çocuk kategorisinde gerçek ad için veliden ayrıca onay (V-03 talebi). Onay gelince ad ilana yazılır. */
  async guardianName(me: string, id: string): Promise<Ok> {
    const a = await this.coord(me);
    const aw = await this.award(id);
    if (!isChildLevelCode(aw.level_code))
      throw apiError(
        409,
        'not_child',
        'Veli onayı yalnızca çocuk kategorilerindeki ödüller için istenir.',
      );
    const link = await this.db
      .selectFrom('guardian_links')
      .select('id')
      .where('child_account_id', '=', aw.author_account_id)
      .where('status', '=', 'approved')
      .orderBy('decided_at', 'desc')
      .executeTakeFirst();
    if (!link)
      throw apiError(
        409,
        'no_guardian',
        'Bu yazarın onaylı bir velisi yok; ödül rumuzla ilan edilir. Veli bağlantısı kurulunca yeniden isteyin.',
      );
    const open = await this.db
      .selectFrom('guardian_requests')
      .select('id')
      .where('link_id', '=', link.id)
      .where('kind', '=', 'public_name')
      .where('subject_id', '=', aw.work_id)
      .where('status', 'in', ['pending', 'approved'])
      .executeTakeFirst();
    if (open)
      throw apiError(409, 'already', 'Bu ödül için veli talebi zaten var. Yanıtı bekleyin.');
    await this.db.transaction().execute(async (trx) => {
      await trx
        .insertInto('guardian_requests')
        .values({
          link_id: link.id,
          kind: 'public_name',
          subject_type: 'work',
          subject_id: aw.work_id,
          detail: aw.title,
          due_at: new Date(this.base.now().getTime() + GUARDIAN_DAYS * 86_400_000),
        })
        .execute();
      await this.base.admin.audit(trx, a.actor, 'award.guardian_name', 'award', aw.id);
    });
    return { ok: true };
  }

  /** Ödülü geri al: sonuçlanmış kurul kararı şart; yaptırım kaydı yazılır, sıradaki eser yükselir, ilan güncellenir. */
  async revoke(me: string, id: string, b: RevokeAwardBody): Promise<Ok> {
    const a = await this.coord(me);
    const aw = await this.award(id);
    const bc = await this.db
      .selectFrom('board_cases')
      .select(['id', 'outcome'])
      .where('id', '=', b.boardCaseId)
      .where('subject_type', '=', 'work')
      .where('subject_id', '=', aw.work_id)
      .where('status', '=', 'decided')
      .executeTakeFirst();
    if (!bc || !SANCTIONING.includes(bc.outcome ?? ''))
      throw apiError(
        409,
        'no_board_case',
        'Ödül yalnızca bu eserle ilgili sonuçlanmış bir kurul kararıyla geri alınır. Önce dosyayı kurula götürün.',
        { boardCaseId: 'invalid' },
      );
    const now = this.base.now();
    const changed = await this.db.transaction().execute(async (trx) => {
      await lockAwards(trx, aw.category_id);
      // Kilidi bekleyen ikinci istek ilkinin geri almasını görür; çift yaptırım yazılmaz. Ödül bu arada sıra
      // değişimiyle başka türe dönüştüyse (yükselme) eserin güncel ödülü geri alınır.
      const still = await trx
        .selectFrom('awards')
        .select('id')
        .where('work_id', '=', aw.work_id)
        .where('category_id', '=', aw.category_id)
        .where('revoked_at', 'is', null)
        .executeTakeFirst();
      if (!still) throw apiError(409, 'revoked', 'Bu ödül zaten geri alınmış.');
      await trx
        .updateTable('awards')
        .set({ revoked_at: now, revoke_reason: b.reason })
        .where('work_id', '=', aw.work_id)
        .where('category_id', '=', aw.category_id)
        .where('revoked_at', 'is', null)
        .execute();
      await trx
        .insertInto('sanctions')
        .values({
          account_id: aw.author_account_id,
          kind: 'award_revoked',
          subject_type: 'work',
          subject_id: aw.work_id,
          reason_code: 'board_decision',
          note_to_account: b.reason,
          imposed_by: me,
          board_case_id: bc.id,
        })
        .execute();
      const changed = await syncAwards(trx, aw.category_id, now, aw.announced_at ? now : null);
      await this.results.fillNames(trx, aw.category_id, isChildLevelCode(aw.level_code));
      await trx
        .updateTable('category_results')
        .set({ update_note: 'Bir ödül kurul kararıyla geri alındı; sıradaki eser yükseldi.' })
        .where('category_id', '=', aw.category_id)
        .where('announced_at', 'is not', null)
        .execute();
      await this.base.admin.audit(trx, a.actor, 'award.revoke', 'award', aw.id, {
        new: { boardCaseId: bc.id, promoted: changed },
        reason: b.reason,
      });
      return changed;
    });
    // İlan henüz gelmediyse bildirim de ilan anını bekler
    const cr = await this.db
      .selectFrom('category_results')
      .select('announce_at')
      .where('category_id', '=', aw.category_id)
      .executeTakeFirst();
    await this.results.tellAuthors(
      [...new Set([aw.work_id, ...changed])],
      'result',
      cr?.announce_at ? new Date(cr.announce_at) : undefined,
    );
    return { ok: true };
  }
}
