import type { DB } from '@qlm/db';
import type { Kysely } from 'kysely';
import type { Adapter, AdapterPayload } from 'oidc-provider';
import { decryptField } from '../../../core/field-crypto';

const isoSeconds = (s: number) => new Date(Date.now() + s * 1000);

/** oauth_clients satırını sağlayıcının istemci üst verisine çevirir. Askıdaki ya da makine (service) istemcisi görünmez. */
export async function loadClient(db: Kysely<DB>, id: string): Promise<AdapterPayload | undefined> {
  if (!/^[0-9a-f-]{36}$/i.test(id)) return undefined;
  const c = await db
    .selectFrom('oauth_clients')
    .selectAll()
    .where('id', '=', id)
    .executeTakeFirst();
  if (!c || c.status !== 'active' || c.client_type === 'service') return undefined;
  const confidential = c.client_type === 'web' && !!c.secret_enc;
  return {
    client_id: c.id,
    client_name: c.name,
    ...(confidential && c.secret_enc ? { client_secret: decryptField(c.secret_enc, c.id) } : {}),
    redirect_uris: c.redirect_uris,
    grant_types: ['authorization_code', 'refresh_token'],
    response_types: ['code'],
    token_endpoint_auth_method: confidential ? 'client_secret_basic' : 'none',
    application_type: c.client_type === 'native' ? 'native' : 'web',
    scope: c.allowed_scopes.join(' '),
    id_token_signed_response_alg: 'ES256',
    subject_type: 'pairwise',
    require_auth_time: false,
  };
}

/**
 * oidc-provider durum deposu (Postgres). `Client` modeli oauth_clients tablosundan okunur ve yazılmaz; diğer modeller
 * (Session, AuthorizationCode, AccessToken, RefreshToken, Grant, Interaction …) oidc_store'dadır.
 */
export function createAdapter(db: Kysely<DB>): new (name: string) => Adapter {
  return class DbAdapter implements Adapter {
    constructor(readonly name: string) {}

    async upsert(id: string, payload: AdapterPayload, expiresIn: number): Promise<void> {
      if (this.name === 'Client') return;
      const row = {
        model: this.name,
        id,
        payload: JSON.stringify(payload),
        grant_id: payload.grantId ?? null,
        user_code: payload.userCode ?? null,
        uid: payload.uid ?? null,
        expires_at: expiresIn ? isoSeconds(expiresIn) : null,
      };
      await db
        .insertInto('oidc_store')
        .values(row)
        .onConflict((oc) =>
          oc.columns(['model', 'id']).doUpdateSet({
            payload: row.payload,
            grant_id: row.grant_id,
            user_code: row.user_code,
            uid: row.uid,
            expires_at: row.expires_at,
          }),
        )
        .execute();
    }

    private async one(where: 'id' | 'uid' | 'user_code', v: string) {
      const r = await db
        .selectFrom('oidc_store')
        .select(['payload', 'expires_at', 'consumed_at'])
        .where('model', '=', this.name)
        .where(where, '=', v)
        .executeTakeFirst();
      if (!r) return undefined;
      if (r.expires_at && new Date(r.expires_at).getTime() <= Date.now()) return undefined;
      return {
        ...(r.payload as AdapterPayload),
        ...(r.consumed_at
          ? { consumed: Math.floor(new Date(r.consumed_at).getTime() / 1000) }
          : {}),
      };
    }

    async find(id: string): Promise<AdapterPayload | undefined> {
      return this.name === 'Client' ? loadClient(db, id) : this.one('id', id);
    }
    async findByUid(uid: string) {
      return this.one('uid', uid);
    }
    async findByUserCode(code: string) {
      return this.one('user_code', code);
    }
    async consume(id: string): Promise<void> {
      await db
        .updateTable('oidc_store')
        .set({ consumed_at: new Date() })
        .where('model', '=', this.name)
        .where('id', '=', id)
        .execute();
    }
    async destroy(id: string): Promise<void> {
      await db
        .deleteFrom('oidc_store')
        .where('model', '=', this.name)
        .where('id', '=', id)
        .execute();
    }
    async revokeByGrantId(grantId: string): Promise<void> {
      await db.deleteFrom('oidc_store').where('grant_id', '=', grantId).execute();
    }
  };
}
