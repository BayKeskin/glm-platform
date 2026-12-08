import { randomUUID } from 'node:crypto';
import type { DB } from '@qlm/db';
import { exportJWK, generateKeyPair } from 'jose';
import type { Kysely } from 'kysely';
import { decryptField, encryptField } from '../../../core/field-crypto';

type PrivateJwk = Record<string, unknown> & { kid: string };

/** Yeni ES256 imza anahtarı üretir ve özel anahtarı alan şifrelemesiyle saklar. */
export async function createSigningKey(db: Kysely<DB>): Promise<string> {
  const { privateKey, publicKey } = await generateKeyPair('ES256', { extractable: true });
  const kid = randomUUID();
  const priv = { ...(await exportJWK(privateKey)), kid, use: 'sig', alg: 'ES256' };
  const pub = { ...(await exportJWK(publicKey)), kid, use: 'sig', alg: 'ES256' };
  await db
    .insertInto('oidc_signing_keys')
    .values({
      kid,
      private_enc: encryptField(JSON.stringify(priv), kid),
      public_jwk: JSON.stringify(pub),
    })
    .execute();
  return kid;
}

/**
 * Sağlayıcının JWKS'i: yayımlanmış (süresi dolmamış) anahtarlar, en yenisi önce (imza onunla atılır). Hiç anahtar
 * yoksa ilki üretilir. Döndürme: yeni anahtar eklenir (`createSigningKey`), eskisi `retired_at` ile kapatılana dek
 * doğrulama için JWKS'te kalır.
 */
export async function loadJwks(db: Kysely<DB>): Promise<{ keys: PrivateJwk[] }> {
  let rows = await db
    .selectFrom('oidc_signing_keys')
    .select(['kid', 'private_enc'])
    .where('retired_at', 'is', null)
    .orderBy('created_at', 'desc')
    .execute();
  if (!rows.length) {
    await createSigningKey(db);
    rows = await db
      .selectFrom('oidc_signing_keys')
      .select(['kid', 'private_enc'])
      .where('retired_at', 'is', null)
      .orderBy('created_at', 'desc')
      .execute();
  }
  return { keys: rows.map((r) => JSON.parse(decryptField(r.private_enc, r.kid)) as PrivateJwk) };
}
