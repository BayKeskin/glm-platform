import { Injectable } from '@nestjs/common';
import type { BadgesPage } from '@qlm/contracts';
import { sql } from 'kysely';
import { dayIn, i18n, ReaderBase } from './reader-base';

const iso = (d: Date | string) => new Date(d).toISOString();

/**
 * D7 düzenli okur rozetleri (O-14). Bir gün, doğrulanmış okuma süresi (`reader_daily_activity.active_seconds`,
 * yalnızca ilerleme bildirimiyle artar) sezon kuralındaki eşiği geçince sayılır. Toplam gün sayılır, kesintisiz
 * seri aranmaz (Varsayım). Rozetler sezonluktur; basamaklar ve ağırlıklar `badges` tablosundadır. Oy ağırlığı oy
 * anında sabitlenir, geçmiş oylar değişmez; hile yaptırımı sürerken ağırlık sayılmaz (VoteService).
 */
@Injectable()
export class BadgeService {
  constructor(private readonly base: ReaderBase) {}

  private async daysRead(viewerId: string) {
    const [season, rules] = await Promise.all([this.base.season(), this.base.rules()]);
    if (!season) return { season: null, days: 0, dayMinutes: rules.badgeDayMinutes };
    const from = season.writing_starts_at
      ? dayIn(season.timezone, season.writing_starts_at)
      : `${season.season_year}-01-01`;
    const r = await this.base.db
      .selectFrom('reader_daily_activity')
      .select(sql<string>`count(*)`.as('n'))
      .where('account_id', '=', viewerId)
      .where('activity_date', '>=', sql<Date>`${from}::date`)
      .where('active_seconds', '>=', rules.badgeDayMinutes * 60)
      .executeTakeFirstOrThrow();
    return { season, days: Number(r.n), dayMinutes: rules.badgeDayMinutes };
  }

  /** Okuma bildiriminden sonra çağrılır: ulaşılan basamakların rozeti verilir (tekrar verilmez). */
  async award(viewerId: string): Promise<void> {
    const { season, days } = await this.daysRead(viewerId);
    if (!season || days === 0) return;
    const due = await this.base.db
      .selectFrom('badges')
      .select('code')
      .where('required_days', '<=', days)
      .execute();
    if (!due.length) return;
    await this.base.db
      .insertInto('account_badges')
      .values(due.map((b) => ({ account_id: viewerId, badge_code: b.code, season_id: season.id })))
      .onConflict((oc) => oc.doNothing())
      .execute();
  }

  async page(viewerId: string): Promise<BadgesPage> {
    const [{ season, days, dayMinutes }, age, all, suspended] = await Promise.all([
      this.daysRead(viewerId),
      this.base.viewerAge(viewerId),
      this.base.db.selectFrom('badges').selectAll().orderBy('tier').execute(),
      this.base.fraudSanctioned(viewerId),
    ]);
    const earned = season
      ? await this.base.db
          .selectFrom('account_badges')
          .select(['badge_code', 'earned_at'])
          .where('account_id', '=', viewerId)
          .where('season_id', '=', season.id)
          .execute()
      : [];
    const at = new Map(earned.map((e) => [e.badge_code, e.earned_at]));
    const badges = all.map((b) => ({
      code: b.code,
      name: i18n(b.name_i18n),
      tier: b.tier,
      requiredDays: b.required_days,
      voteWeight: Number(b.vote_weight),
      earnedAt: at.get(b.code) ? iso(at.get(b.code) as Date) : null,
    }));
    const next = badges.find((b) => !b.earnedAt);
    const best = Math.max(1, ...badges.filter((b) => b.earnedAt).map((b) => b.voteWeight));
    return {
      seasonYear: season?.season_year ?? null,
      child: age !== null && age < 18,
      daysRead: days,
      dayMinutes,
      badges,
      next: next ? { name: next.name, daysLeft: Math.max(0, next.requiredDays - days) } : null,
      voteWeight: suspended ? 1 : best,
      weightSuspended: suspended && best > 1,
    };
  }
}
