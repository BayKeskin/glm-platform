import { createHash, randomBytes, randomUUID } from 'node:crypto';
import { Injectable, NotFoundException } from '@nestjs/common';
import type {
  ApiKeyBody,
  ApiKeyCreated,
  ApiKeyScope,
  OAuthClientBody,
  OAuthClientCreated,
  OAuthClientStatusBody,
  OAuthClientsPage,
  OidcScope,
  Ok,
} from '@qlm/contracts';
import type { DB } from '@qlm/db';
import { type Kysely, sql } from 'kysely';
import { apiError } from '../../../core/api-error';
import { config } from '../../../core/config';
import { InjectDb } from '../../../core/db.module';
import { encryptField } from '../../../core/field-crypto';
import { type Actor, AdminBase, uuid } from '../../program/admin-base';

const iso = (d: Date | string) => new Date(d).toISOString();
export const hashKey = (k: string) => createHash('sha256').update(k).digest('hex');

/** Yönlendirme adresi: https; geliştirmede yalnızca localhost için http. Parça (#) olamaz. */
function okRedirect(u: string): boolean {
  try {
    const x = new URL(u);
    if (x.hash) return false;
    if (x.protocol === 'https:') return true;
    return (
      x.protocol === 'http:' && process.env.NODE_ENV !== 'production' && x.hostname === 'localhost'
    );
  } catch {
    return false;
  }
}

/**
 * İstemci kaydı ve dış anahtarlar (Üstad). Geniş yetkili işlemler `audit_log`'a yazılır. Gizli değerler (istemci sırrı,
 * anahtar) yalnızca oluşturulurken bir kez gösterilir; sır alan şifrelemesiyle, anahtar özetle saklanır.
 */
@Injectable()
export class OidcAdminService {
  constructor(
    @InjectDb() private readonly db: Kysely<DB>,
    private readonly admin: AdminBase,
  ) {}

  private async ustad(me: string): Promise<Actor> {
    const r = await this.admin.need(me, 'ustad');
    return { accountId: me, role: r.role };
  }

  async page(me: string): Promise<OAuthClientsPage> {
    await this.ustad(me);
    const [clients, keys, grants] = await Promise.all([
      this.db.selectFrom('oauth_clients').selectAll().orderBy('created_at', 'desc').execute(),
      this.db.selectFrom('api_keys').selectAll().orderBy('created_at', 'desc').execute(),
      this.db
        .selectFrom('oauth_grants')
        .select(['client_id', (eb) => eb.fn.countAll<number>().as('n')])
        .where('revoked_at', 'is', null)
        .groupBy('client_id')
        .execute(),
    ]);
    return {
      issuer: config.oidcIssuer,
      clients: clients.map((c) => ({
        id: c.id,
        name: c.name,
        type: c.client_type as 'web',
        redirectUris: c.redirect_uris,
        scopes: c.allowed_scopes as OidcScope[],
        allowsMinors: c.allows_minors,
        status: c.status as 'active',
        createdAt: iso(c.created_at),
        grants: Number(grants.find((g) => g.client_id === c.id)?.n ?? 0),
        keys: keys
          .filter((k) => k.client_id === c.id)
          .map((k) => ({
            id: k.id,
            prefix: k.prefix,
            scopes: k.scopes as ApiKeyScope[],
            expiresAt: iso(k.expires_at),
            revokedAt: k.revoked_at ? iso(k.revoked_at) : null,
            lastUsedAt: k.last_used_at ? iso(k.last_used_at) : null,
          })),
      })),
    };
  }

  async create(me: string, b: OAuthClientBody): Promise<OAuthClientCreated> {
    const actor = await this.ustad(me);
    if (b.type !== 'service' && !b.redirectUris.length)
      throw apiError(
        422,
        'redirect_uris',
        'Web ve mobil istemcinin en az bir yönlendirme adresi olmalı.',
        {
          redirectUris: 'Gerekli.',
        },
      );
    if (!b.redirectUris.every(okRedirect))
      throw apiError(
        422,
        'redirect_uris',
        'Yönlendirme adresleri https ile başlamalı ve parça (#) içermemeli.',
        { redirectUris: 'Geçersiz adres.' },
      );
    if (b.type === 'service' && b.scopes.some((s) => s !== 'openid'))
      throw apiError(
        422,
        'scopes',
        'Makine istemcisi yalnızca dış anahtar kullanır; kullanıcı kapsamı alamaz.',
      );
    const id = randomUUID();
    const secret = b.type === 'web' ? randomBytes(32).toString('base64url') : null;
    await this.db.transaction().execute(async (trx) => {
      await trx
        .insertInto('oauth_clients')
        .values({
          id,
          name: b.name,
          client_type: b.type,
          redirect_uris: b.redirectUris,
          allowed_scopes: b.scopes,
          allows_minors: b.allowsMinors,
          secret_enc: secret ? encryptField(secret, id) : null,
          created_by: me,
        })
        .execute();
      await this.admin.audit(trx, actor, 'oauth_client.create', 'oauth_client', id, {
        new: { name: b.name, type: b.type, scopes: b.scopes, allowsMinors: b.allowsMinors },
      });
    });
    return { id, secret };
  }

  async setStatus(me: string, id: string, b: OAuthClientStatusBody): Promise<Ok> {
    const actor = await this.ustad(me);
    await this.db.transaction().execute(async (trx) => {
      const c = await trx
        .updateTable('oauth_clients')
        .set({ status: b.status })
        .where('id', '=', uuid(id))
        .returning('id')
        .executeTakeFirst();
      if (!c) throw new NotFoundException();
      if (b.status === 'suspended') {
        // Askıya alınan istemcinin bütün jetonları düşer
        await sql`DELETE FROM oidc_store WHERE model IN ('AccessToken','RefreshToken','AuthorizationCode','Grant')
                  AND payload->>'clientId' = ${id}`.execute(trx);
      }
      await this.admin.audit(trx, actor, `oauth_client.${b.status}`, 'oauth_client', id, {
        reason: b.reason,
      });
    });
    return { ok: true };
  }

  async createKey(me: string, clientId: string, b: ApiKeyBody): Promise<ApiKeyCreated> {
    const actor = await this.ustad(me);
    const c = await this.db
      .selectFrom('oauth_clients')
      .select(['id', 'status'])
      .where('id', '=', uuid(clientId))
      .executeTakeFirst();
    if (!c) throw new NotFoundException();
    if (c.status !== 'active')
      throw apiError(
        409,
        'suspended',
        'Askıdaki istemciye anahtar verilmez. Önce istemciyi etkinleştirin.',
      );
    const key = `qlk_${randomBytes(32).toString('base64url')}`;
    const expires = new Date(Date.now() + b.days * 86_400_000);
    const row = await this.db.transaction().execute(async (trx) => {
      const r = await trx
        .insertInto('api_keys')
        .values({
          client_id: c.id,
          prefix: key.slice(0, 8),
          key_hash: hashKey(key),
          scopes: b.scopes,
          expires_at: expires,
          created_by: me,
        })
        .returning('id')
        .executeTakeFirstOrThrow();
      await this.admin.audit(trx, actor, 'api_key.create', 'api_key', r.id, {
        new: { clientId: c.id, scopes: b.scopes, expiresAt: expires.toISOString() },
      });
      return r;
    });
    return { id: row.id, key, expiresAt: expires.toISOString() };
  }

  async revokeKey(me: string, keyId: string): Promise<Ok> {
    const actor = await this.ustad(me);
    await this.db.transaction().execute(async (trx) => {
      const r = await trx
        .updateTable('api_keys')
        .set({ revoked_at: new Date() })
        .where('id', '=', uuid(keyId))
        .where('revoked_at', 'is', null)
        .returning('id')
        .executeTakeFirst();
      if (!r) throw new NotFoundException();
      await this.admin.audit(trx, actor, 'api_key.revoke', 'api_key', r.id);
    });
    return { ok: true };
  }

  /**
   * Dış anahtarı doğrular (kişisel olmayan veri uçları). Süresi dolmuş, iptal edilmiş ya da kapsamı yetmeyen anahtar
   * reddedilir; kapsam ihlali denetim kaydına yazılır. Her çağrı yalnızca günlük sayaca eklenir.
   */
  async authKey(
    authorization: string | undefined,
    scope: ApiKeyScope,
  ): Promise<{ keyId: string; clientId: string }> {
    const m = /^Bearer (qlk_[A-Za-z0-9_-]{20,})$/.exec(authorization ?? '');
    const bad = () =>
      apiError(
        401,
        'invalid_key',
        'Anahtar geçersiz, süresi dolmuş ya da iptal edilmiş. Yeni bir anahtar isteyin.',
      );
    if (!m) throw bad();
    const k = await this.db
      .selectFrom('api_keys as k')
      .innerJoin('oauth_clients as c', 'c.id', 'k.client_id')
      .select(['k.id', 'k.client_id', 'k.scopes', 'k.expires_at', 'k.revoked_at', 'c.status'])
      .where('k.key_hash', '=', hashKey(m[1] as string))
      .executeTakeFirst();
    if (!k || k.revoked_at || k.status !== 'active' || new Date(k.expires_at) <= new Date())
      throw bad();
    if (!k.scopes.includes(scope)) {
      await this.db
        .insertInto('audit_log')
        .values({
          actor_role: 'api_key',
          action: 'api_key.scope_violation',
          subject_type: 'api_key',
          subject_id: k.id,
          new_data: JSON.stringify({ wanted: scope }),
        })
        .execute();
      throw apiError(
        403,
        'scope',
        'Bu anahtarın bu veriyi okuma kapsamı yok. Kapsam için qLm ile iletişime geçin.',
      );
    }
    await this.db
      .updateTable('api_keys')
      .set({ last_used_at: new Date() })
      .where('id', '=', k.id)
      .execute();
    await sql`INSERT INTO api_key_usage (key_id, day, calls) VALUES (${k.id}, CURRENT_DATE, 1)
              ON CONFLICT (key_id, day) DO UPDATE SET calls = api_key_usage.calls + 1`.execute(
      this.db,
    );
    return { keyId: k.id, clientId: k.client_id };
  }
}
