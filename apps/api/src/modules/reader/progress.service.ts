import { Injectable } from '@nestjs/common';
import type { ProgressBody, ProgressResponse } from '@qlm/contracts';
import { sql } from 'kysely';
import { BadgeService } from './badge.service';
import { dayIn, ReaderBase, WORDS_PER_MINUTE } from './reader-base';

/**
 * D2 okuma doğrulaması. İstemci kaydırma derinliğini ve etkin süreyi bildirir; "gerçek okuma" kararını
 * yalnızca sunucu verir: yeterince ilerlenmiş ve bölüm uzunluğuna göre makul süre geçmiş olmalı.
 * Eşikler seasons.rules'tadır (engagement.rules.ts).
 */
@Injectable()
export class ProgressService {
  constructor(
    private readonly base: ReaderBase,
    private readonly badges: BadgeService,
  ) {}

  async record(partId: string, viewerId: string, body: ProgressBody): Promise<ProgressResponse> {
    const ctx = await this.base.partContext(partId);
    await this.base.requireLevel(ctx.level_code, viewerId);
    // Yazar kendi eserini okursa sayılmaz.
    if (ctx.author_account_id === viewerId) return { verified: false, counted: false };

    const [rules, season] = await Promise.all([this.base.rules(), this.base.season()]);
    const tz = season?.timezone ?? 'Europe/Istanbul';
    const expectedSeconds = ((ctx.word_count ?? 0) / WORDS_PER_MINUTE) * 60;
    const requiredSeconds = Math.max(
      rules.readMinSeconds,
      expectedSeconds * rules.readMinTimeRatio,
    );

    const res = await this.base.db.transaction().execute(async (trx) => {
      const prev = await trx
        .selectFrom('reading_progress')
        .select(['max_scroll_pct', 'active_seconds', 'verified_read', 'updated_at'])
        .where('account_id', '=', viewerId)
        .where('part_id', '=', partId)
        .forUpdate()
        .executeTakeFirst();

      // İstemcinin bildirdiği süre, son bildirimden bu yana geçen gerçek süreyi aşamaz (sahte süre yok).
      const elapsed = prev ? (Date.now() - new Date(prev.updated_at).getTime()) / 1000 + 5 : 20;
      const delta = Math.max(0, Math.min(body.activeSeconds, Math.floor(elapsed)));
      const scroll = Math.max(prev?.max_scroll_pct ?? 0, body.scrollPct);
      const seconds = (prev?.active_seconds ?? 0) + delta;
      const verified =
        prev?.verified_read === true ||
        (scroll >= rules.readMinScrollPct && seconds >= requiredSeconds);
      const newlyVerified = verified && !prev?.verified_read;

      await trx
        .insertInto('reading_progress')
        .values({
          account_id: viewerId,
          part_id: partId,
          max_scroll_pct: scroll,
          active_seconds: seconds,
          verified_read: verified,
          verified_at: newlyVerified ? new Date() : null,
          updated_at: new Date(),
        })
        .onConflict((oc) =>
          oc.columns(['account_id', 'part_id']).doUpdateSet({
            max_scroll_pct: scroll,
            active_seconds: seconds,
            verified_read: verified,
            ...(newlyVerified ? { verified_at: new Date() } : {}),
            updated_at: new Date(),
          }),
        )
        .execute();

      if (delta > 0 || newlyVerified) {
        await trx
          .insertInto('reader_daily_activity')
          .values({
            account_id: viewerId,
            activity_date: dayIn(tz, new Date()),
            active_seconds: delta,
            parts_read: newlyVerified ? 1 : 0,
          })
          .onConflict((oc) =>
            oc.columns(['account_id', 'activity_date']).doUpdateSet({
              active_seconds: sql`reader_daily_activity.active_seconds + ${delta}`,
              parts_read: sql`reader_daily_activity.parts_read + ${newlyVerified ? 1 : 0}`,
            }),
          )
          .execute();
      }
      return { verified, counted: true, delta };
    });
    // Rozet (D7) işlemden sonra: sayılan gün eşiği geçtiyse basamak verilir.
    if (res.delta > 0) await this.badges.award(viewerId);
    return { verified: res.verified, counted: res.counted };
  }
}
