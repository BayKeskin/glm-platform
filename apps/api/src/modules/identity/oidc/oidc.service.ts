import { createHmac } from 'node:crypto';
import type { IncomingMessage, ServerResponse } from 'node:http';
import { Injectable, Logger, NotFoundException } from '@nestjs/common';
import {
  type ConnectionsPage,
  type InteractionResult,
  type InteractionView,
  type OidcScope,
  type Ok,
} from '@qlm/contracts';
import type { DB } from '@qlm/db';
import { type Kysely, sql } from 'kysely';
import type Provider from 'oidc-provider';
import { apiError } from '../../../core/api-error';
import { config } from '../../../core/config';
import { InjectDb } from '../../../core/db.module';
import { NotifyService } from '../../notify/notify.service';
import { ageOn } from '../identity.util';
import { createAdapter } from './adapter';
import { loadJwks } from './keys';
import { ageBand, CONSENT_TEXT_VERSION, MINOR_SCOPES, SCOPE_LABEL } from './scopes';

const DEV_COOKIE_KEY = 'qlm-dev-cookie-key-yalnizca-gelistirme';
const DEV_SALT = 'qlm-dev-pairwise-salt-yalnizca-gelistirme';

const isProd = () => process.env.NODE_ENV === 'production';
const iso = (d: Date | string) => new Date(d).toISOString();

/** İstemciye özel kullanıcı kimliği: aynı kişi iki uygulamada eşleştirilemez. */
export function pairwiseSub(clientId: string, accountId: string, salt = secretSalt()): string {
  return createHmac('sha256', salt).update(`${clientId}:${accountId}`).digest('hex').slice(0, 40);
}
function secretSalt(): string {
  if (config.oidcPairwiseSalt) return config.oidcPairwiseSalt;
  if (isProd()) throw new Error('Canlıda OIDC_PAIRWISE_SALT tanımlı olmalı.');
  return DEV_SALT;
}

/**
 * OpenID Connect sağlayıcısı (qLm hesapları kimlik sağlayıcısı). Protokol uç noktaları `/oidc` altında sağlayıcı
 * kütüphanesindedir (Authorization Code + PKCE S256, ES256 imza, istemciye özel `sub`); giriş ve izin ekranı için API
 * etkileşim uçları (`/v1/oidc/interactions/…`) web sayfasının çağırdığı JSON uçlarıdır.
 */
@Injectable()
export class OidcService {
  private readonly log = new Logger('OIDC');
  private provider: Provider | null = null;

  constructor(
    @InjectDb() readonly db: Kysely<DB>,
    private readonly notify: NotifyService,
  ) {}

  /** Sağlayıcıyı ilk kullanımda kurar (kütüphane yalnızca ES modülü olduğundan dinamik yüklenir). */
  async get(): Promise<Provider> {
    if (this.provider) return this.provider;
    const { default: ProviderClass } = await import('oidc-provider');
    const keys = config.oidcCookieKeys.length
      ? config.oidcCookieKeys
      : isProd()
        ? (() => {
            throw new Error('Canlıda OIDC_COOKIE_KEYS tanımlı olmalı.');
          })()
        : [DEV_COOKIE_KEY];
    const p = new ProviderClass(config.oidcIssuer, {
      adapter: createAdapter(this.db),
      jwks: await loadJwks(this.db),
      cookies: { keys },
      scopes: [
        'openid',
        'nickname',
        'email',
        'age_band',
        'offline_access',
        'competition_record:read',
      ],
      claims: {
        openid: ['sub'],
        nickname: ['nickname'],
        email: ['email', 'email_verified'],
        age_band: ['age_band'],
      },
      subjectTypes: ['pairwise'],
      pairwiseIdentifier: async (_ctx, accountId, client) =>
        pairwiseSub(String(client.clientId), String(accountId)),
      // PKCE her istemcide zorunlu; yalnızca S256 (kütüphane varsayılanı)
      pkce: { required: () => true },
      features: {
        devInteractions: { enabled: false },
        revocation: { enabled: true },
        introspection: { enabled: false },
        userinfo: { enabled: true },
      },
      interactions: { url: (_ctx, interaction) => `/oidc/etkilesim/${interaction.uid}` },
      ttl: {
        AccessToken: 600,
        IdToken: 300,
        AuthorizationCode: 60,
        RefreshToken: 14 * 86400,
        Interaction: 600,
        Session: 14 * 86400,
        Grant: 14 * 86400,
      },
      rotateRefreshToken: () => true,
      findAccount: async (_ctx, id) => this.account(id),
      renderError: async (ctx, out) => {
        ctx.type = 'application/json';
        ctx.body = { error: out.error, error_description: out.error_description };
      },
    });
    p.proxy = config.oidcTrustProxy;
    this.provider = p;
    return p;
  }

  /** Express/Nest'e bağlanacak işleyici (`app.use('/oidc', await callback())`). */
  async callback() {
    return (await this.get()).callback();
  }

  // ------------------------------------------------------------ hesap ve talepler
  private async account(id: string) {
    const a = await this.db
      .selectFrom('accounts as a')
      .innerJoin('profiles as p', 'p.account_id', 'a.id')
      .select(['a.id', 'a.email', 'a.status', 'a.birth_date', 'p.pen_name'])
      .where('a.id', '=', id)
      .executeTakeFirst();
    if (!a || a.status !== 'active') return undefined;
    const age = ageOn(new Date(a.birth_date));
    return {
      accountId: id,
      /** İstenen kapsama göre; 18 yaş altında e-posta hiçbir zaman verilmez. gerçek ad/okul/şehir/doğum tarihi hiç yok. */
      claims: async (_use: string, scope: string) => {
        const s = scope.split(' ');
        return {
          sub: id,
          ...(s.includes('nickname') ? { nickname: a.pen_name } : {}),
          ...(s.includes('age_band') ? { age_band: ageBand(age) } : {}),
          ...(s.includes('email') && age >= 18 && a.email
            ? { email: a.email, email_verified: true }
            : {}),
        };
      },
    };
  }

  // ------------------------------------------------------------ etkileşim (giriş ve izin)
  private async client(clientId: string) {
    const c = await this.db
      .selectFrom('oauth_clients')
      .selectAll()
      .where('id', '=', clientId)
      .executeTakeFirst();
    if (!c) throw new NotFoundException();
    return c;
  }

  /** Bu hesabın bu istemciye verebileceği kapsamlar ve engel varsa nedeni. */
  private async grantable(
    accountId: string,
    client: Awaited<ReturnType<OidcService['client']>>,
    requested: string[],
  ): Promise<{ scopes: OidcScope[]; blocked: InteractionView['blocked'] }> {
    const acc = await this.db
      .selectFrom('accounts')
      .select(['birth_date', 'status'])
      .where('id', '=', accountId)
      .executeTakeFirstOrThrow();
    let scopes = requested.filter((s) =>
      (client.allowed_scopes as string[]).includes(s),
    ) as OidcScope[];
    if (client.status !== 'active') return { scopes: [], blocked: 'client_suspended' };
    if (ageOn(new Date(acc.birth_date)) < 18) {
      if (!client.allows_minors) return { scopes: [], blocked: 'minors_closed' };
      // Çocuk hesabı yalnızca onaylı veliyle ve en az kapsamla
      const link = await this.db
        .selectFrom('guardian_links')
        .select('id')
        .where('child_account_id', '=', accountId)
        .where('status', '=', 'approved')
        .executeTakeFirst();
      if (!link) return { scopes: [], blocked: 'guardian_needed' };
      scopes = scopes.filter((s) => MINOR_SCOPES.includes(s));
    }
    if (!scopes.includes('openid')) scopes = ['openid', ...scopes];
    return { scopes, blocked: null };
  }

  async interaction(
    accountId: string,
    req: IncomingMessage,
    res: ServerResponse,
  ): Promise<InteractionView> {
    const p = await this.get();
    const d = await p.interactionDetails(req, res);
    const client = await this.client(String(d.params.client_id));
    const requested = String(d.params.scope ?? 'openid').split(' ');
    const g = await this.grantable(accountId, client, requested);
    return {
      uid: d.uid,
      prompt: d.prompt.name === 'login' ? 'login' : 'consent',
      clientName: client.name,
      scopes: g.scopes.map((scope) => ({ scope, label: SCOPE_LABEL[scope] })),
      blocked: g.blocked,
    };
  }

  /** Kullanıcı izni verir: grant kaydı yazılır, sağlayıcıya giriş + izin sonucu iletilir, yönlendirme adresi döner. */
  async confirm(
    accountId: string,
    req: IncomingMessage,
    res: ServerResponse,
  ): Promise<InteractionResult> {
    const p = await this.get();
    const d = await p.interactionDetails(req, res);
    const client = await this.client(String(d.params.client_id));
    const g = await this.grantable(
      accountId,
      client,
      String(d.params.scope ?? 'openid').split(' '),
    );
    if (g.blocked) {
      const redirectTo = await p.interactionResult(
        req,
        res,
        { error: 'access_denied', error_description: 'Bu hesap bu uygulamaya giriş yapamaz.' },
        { mergeWithLastSubmission: false },
      );
      return { redirectTo };
    }
    const grant = new p.Grant({ accountId, clientId: client.id });
    grant.addOIDCScope(g.scopes.join(' '));
    // İstenip verilmeyen kapsamlar (ör. çocuk hesabında e-posta) "reddedildi" işaretlenir; yoksa sağlayıcı sürekli yeniden izin ister
    const refused = String(d.params.scope ?? '')
      .split(' ')
      .filter((x) => x && !g.scopes.includes(x as OidcScope));
    if (refused.length) grant.rejectOIDCScope(refused.join(' '));
    const grantId = await grant.save();
    await this.db
      .insertInto('oauth_grants')
      .values({
        account_id: accountId,
        client_id: client.id,
        scopes: g.scopes,
        pairwise_sub: pairwiseSub(client.id, accountId),
        consent_text_version: CONSENT_TEXT_VERSION,
      })
      .onConflict((oc) =>
        oc.columns(['account_id', 'client_id']).doUpdateSet({
          scopes: g.scopes,
          consent_text_version: CONSENT_TEXT_VERSION,
          granted_at: new Date(),
          revoked_at: null,
        }),
      )
      .execute();
    const redirectTo = await p.interactionResult(
      req,
      res,
      { login: { accountId }, consent: { grantId } },
      { mergeWithLastSubmission: false },
    );
    return { redirectTo };
  }

  async abort(req: IncomingMessage, res: ServerResponse): Promise<InteractionResult> {
    const p = await this.get();
    const redirectTo = await p.interactionResult(
      req,
      res,
      { error: 'access_denied', error_description: 'Kullanıcı izin vermedi.' },
      { mergeWithLastSubmission: false },
    );
    return { redirectTo };
  }

  // ------------------------------------------------------------ bağlı uygulamalar
  async connections(accountId: string): Promise<ConnectionsPage> {
    const rows = await this.db
      .selectFrom('oauth_grants as g')
      .innerJoin('oauth_clients as c', 'c.id', 'g.client_id')
      .select(['c.id', 'c.name', 'g.scopes', 'g.granted_at'])
      .where('g.account_id', '=', accountId)
      .where('g.revoked_at', 'is', null)
      .orderBy('g.granted_at', 'desc')
      .execute();
    return {
      connections: rows.map((r) => ({
        clientId: r.id,
        name: r.name,
        scopes: r.scopes,
        grantedAt: iso(r.granted_at),
      })),
    };
  }

  /** Bağlantıyı kaldırır: izin geri alınır ve bu istemcinin bütün jetonları ile oturumları düşer. */
  async revoke(accountId: string, clientId: string): Promise<Ok> {
    const r = await this.db
      .updateTable('oauth_grants')
      .set({ revoked_at: new Date() })
      .where('account_id', '=', accountId)
      .where('client_id', '=', clientId)
      .where('revoked_at', 'is', null)
      .returning('client_id')
      .executeTakeFirst();
    if (!r) throw new NotFoundException();
    await this.dropTokens(accountId, clientId);
    return { ok: true };
  }

  private async dropTokens(accountId: string, clientId: string): Promise<void> {
    await this.db
      .deleteFrom('oidc_store')
      .where('model', 'in', ['AccessToken', 'RefreshToken', 'AuthorizationCode', 'Grant'])
      .where(
        sql<boolean>`payload->>'accountId' = ${accountId} AND payload->>'clientId' = ${clientId}`,
      )
      .execute();
  }

  /**
   * Karşı uygulamadaki hesap kapandığında istemci bildirir (`sub` = istemciye özel kimlik). qLm hesabı etkilenmez
   * (kimliğin kaynağı qLm'dir); bağlantı kaldırılır ve kullanıcıya haber verilir.
   */
  async connectionClosed(clientId: string, sub: string): Promise<Ok> {
    const g = await this.db
      .selectFrom('oauth_grants')
      .select(['account_id'])
      .where('client_id', '=', clientId)
      .where('pairwise_sub', '=', sub)
      .where('revoked_at', 'is', null)
      .executeTakeFirst();
    if (!g) return { ok: true };
    const c = await this.client(clientId);
    await this.revoke(g.account_id, clientId);
    await this.notify
      .notifyDecision(
        g.account_id,
        'connection',
        { event: 'closed', app: c.name },
        `conn-closed-${clientId}-${g.account_id}-${Date.now()}`,
      )
      .catch((e) => this.log.warn(`Bildirim yazılamadı: ${e}`));
    return { ok: true };
  }

  /** Erişim jetonundan hesap ve kapsam (kaynak uçları için). Geçersiz ya da süresi dolmuşsa 401. */
  async bearer(
    authorization: string | undefined,
  ): Promise<{ accountId: string; scopes: string[] }> {
    const m = /^Bearer (.{20,})$/.exec(authorization ?? '');
    const p = await this.get();
    const t = m ? await p.AccessToken.find(m[1] as string) : undefined;
    if (!t?.accountId || !t.clientId)
      throw apiError(
        401,
        'invalid_token',
        'Erişim jetonu geçersiz ya da süresi dolmuş. Yeniden giriş yapın.',
      );
    const open = await this.db
      .selectFrom('oauth_grants')
      .select('id')
      .where('account_id', '=', t.accountId)
      .where('client_id', '=', t.clientId)
      .where('revoked_at', 'is', null)
      .executeTakeFirst();
    if (!open)
      throw apiError(
        401,
        'invalid_token',
        'Erişim jetonu geçersiz ya da süresi dolmuş. Yeniden giriş yapın.',
      );
    return { accountId: t.accountId, scopes: (t.scope ?? '').split(' ') };
  }
}
