import {
  createParamDecorator,
  type ExecutionContext,
  Injectable,
  type NestMiddleware,
} from '@nestjs/common';
import type { DB } from '@qlm/db';
import type { NextFunction, Request, Response } from 'express';
import type { Kysely } from 'kysely';
import { config } from './config';
import { InjectDb } from './db.module';
import { sha256 } from './secrets';

/**
 * Oturum çözümü. Jeton "Authorization: Bearer <jeton>" ile gelir; veritabanında yalnızca özeti durur.
 * Geliştirmede (DEV_AUTH=1) "Bearer dev:<rumuz>" da kabul edilir.
 * - qlmSession: etkin (ya da askıdaki, yalnızca okuyabilen) hesap. Okur uç noktaları bunu kullanır.
 * - qlmOnboarding: kaydı süren (doğrulama ya da veli onayı bekleyen) dahil, kapatılmamış her hesap.
 */
export type SessionRef = { accountId: string; sessionId: string | null } | null;
export type OnboardingRef = { accountId: string; sessionId: string | null; status: string } | null;
type WithSession = Request & { qlmSession?: SessionRef; qlmOnboarding?: OnboardingRef };

const TOUCH_AFTER_MS = 5 * 60_000;

@Injectable()
export class SessionMiddleware implements NestMiddleware {
  constructor(@InjectDb() private readonly db: Kysely<DB>) {}
  async use(req: WithSession, _res: Response, next: NextFunction) {
    req.qlmSession = null;
    req.qlmOnboarding = null;
    const h = req.headers.authorization ?? '';
    if (config.devAuth && h.startsWith('Bearer dev:')) {
      const penName = h.slice('Bearer dev:'.length).trim();
      const row = await this.db
        .selectFrom('profiles')
        .innerJoin('accounts', 'accounts.id', 'profiles.account_id')
        .select('accounts.id')
        .where('profiles.pen_name', '=', penName)
        .where('accounts.status', '=', 'active')
        .executeTakeFirst();
      if (row) {
        req.qlmSession = { accountId: row.id, sessionId: null };
        req.qlmOnboarding = { accountId: row.id, sessionId: null, status: 'active' };
      }
    } else if (h.startsWith('Bearer ')) {
      const row = await this.db
        .selectFrom('sessions')
        .innerJoin('accounts', 'accounts.id', 'sessions.account_id')
        .select([
          'sessions.id',
          'sessions.last_seen_at',
          'accounts.id as accountId',
          'accounts.status',
        ])
        .where('sessions.token_hash', '=', sha256(h.slice(7).trim()))
        .where('sessions.revoked_at', 'is', null)
        .where('sessions.expires_at', '>', new Date())
        .where('accounts.status', '!=', 'closed')
        .executeTakeFirst();
      if (row) {
        req.qlmOnboarding = { accountId: row.accountId, sessionId: row.id, status: row.status };
        if (row.status === 'active' || row.status === 'suspended')
          req.qlmSession = { accountId: row.accountId, sessionId: row.id };
        if (Date.now() - new Date(row.last_seen_at).getTime() > TOUCH_AFTER_MS)
          await this.db
            .updateTable('sessions')
            .set({ last_seen_at: new Date() })
            .where('id', '=', row.id)
            .execute();
      }
    }
    next();
  }
}

/** Denetleyicide: me(@Session() s: SessionRef) */
export const Session = createParamDecorator(
  (_: unknown, ctx: ExecutionContext): SessionRef =>
    ctx.switchToHttp().getRequest<WithSession>().qlmSession ?? null,
);

/** Kaydı süren hesaplar dahil, oturumu olan her hesap (doğrulama, profil, sözleşme adımları). */
export const Onboarding = createParamDecorator(
  (_: unknown, ctx: ExecutionContext): OnboardingRef =>
    ctx.switchToHttp().getRequest<WithSession>().qlmOnboarding ?? null,
);
