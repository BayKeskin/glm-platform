import { z } from 'zod';
import { IsoDateTime, Uuid } from './common.js';

/**
 * Ortak kimlik ve açık arayüz (G5). Karar (Hocam): OpenID Connect (Authorization Code + PKCE), qLm hesapları kimlik
 * sağlayıcısı; Doğru Soru ve haritalı okuma istemci. Gerçek ad, okul, şehir ve doğum tarihi hiçbir kapsamda yoktur;
 * kullanıcı kimliği (`sub`) istemciye özeldir. 18 yaş altı için üçüncü taraf girişi yalnızca istemci izin verirse ve
 * onaylı veliyle; varsayılan kapalı.
 */

export const OidcScope = z.enum([
  'openid',
  'nickname',
  'email',
  'age_band',
  'offline_access',
  'competition_record:read',
]);
export type OidcScope = z.infer<typeof OidcScope>;

export const ClientType = z.enum(['web', 'native', 'service']);

export const ApiKeyScope = z.enum(['catalog:read', 'connections:close']);
export type ApiKeyScope = z.infer<typeof ApiKeyScope>;

// ------------------------------------------------------------------ istemci kaydı (Üstad)
export const OAuthClientBody = z.object({
  name: z.string().trim().min(2).max(80),
  type: ClientType,
  redirectUris: z.array(z.url().max(500)).max(10).default([]),
  scopes: z.array(OidcScope).min(1),
  allowsMinors: z.boolean().default(false),
});
export type OAuthClientBody = z.infer<typeof OAuthClientBody>;

export const OAuthClientRow = z.object({
  id: Uuid,
  name: z.string(),
  type: ClientType,
  redirectUris: z.array(z.string()),
  scopes: z.array(OidcScope),
  allowsMinors: z.boolean(),
  status: z.enum(['active', 'suspended']),
  createdAt: IsoDateTime,
  grants: z.number().int(),
  keys: z.array(
    z.object({
      id: Uuid,
      prefix: z.string(),
      scopes: z.array(ApiKeyScope),
      expiresAt: IsoDateTime,
      revokedAt: IsoDateTime.nullable(),
      lastUsedAt: IsoDateTime.nullable(),
    }),
  ),
});
export type OAuthClientRow = z.infer<typeof OAuthClientRow>;

export const OAuthClientsPage = z.object({ clients: z.array(OAuthClientRow), issuer: z.string() });
export type OAuthClientsPage = z.infer<typeof OAuthClientsPage>;

/** Gizli değerler yalnızca oluşturulurken bir kez döner. */
export const OAuthClientCreated = z.object({ id: Uuid, secret: z.string().nullable() });
export type OAuthClientCreated = z.infer<typeof OAuthClientCreated>;

export const OAuthClientStatusBody = z.object({
  status: z.enum(['active', 'suspended']),
  reason: z.string().trim().min(10).max(500),
});
export type OAuthClientStatusBody = z.infer<typeof OAuthClientStatusBody>;

export const ApiKeyBody = z.object({
  scopes: z.array(ApiKeyScope).min(1),
  /** Gün; en çok 365. */
  days: z.number().int().min(1).max(365),
});
export type ApiKeyBody = z.infer<typeof ApiKeyBody>;
export const ApiKeyCreated = z.object({ id: Uuid, key: z.string(), expiresAt: IsoDateTime });
export type ApiKeyCreated = z.infer<typeof ApiKeyCreated>;

// ------------------------------------------------------------------ giriş ve izin (etkileşim)
export const ScopeInfo = z.object({ scope: OidcScope, label: z.string() });
export const InteractionView = z.object({
  uid: z.string(),
  prompt: z.enum(['login', 'consent']),
  clientName: z.string(),
  /** İstemcinin istediği ve bu hesabın verebileceği kapsamlar (sade dille). */
  scopes: z.array(ScopeInfo),
  /** Verilemezse nedeni; boşsa onaylanabilir. */
  blocked: z.enum(['minors_closed', 'guardian_needed', 'client_suspended']).nullable(),
});
export type InteractionView = z.infer<typeof InteractionView>;

export const InteractionResult = z.object({ redirectTo: z.string() });
export type InteractionResult = z.infer<typeof InteractionResult>;

export const InteractionConfirmBody = z.object({ consent: z.literal(true) });
export type InteractionConfirmBody = z.infer<typeof InteractionConfirmBody>;

// ------------------------------------------------------------------ bağlı uygulamalar (hesap ayarı)
export const ConnectionsPage = z.object({
  connections: z.array(
    z.object({
      clientId: Uuid,
      name: z.string(),
      scopes: z.array(z.string()),
      grantedAt: IsoDateTime,
    }),
  ),
});
export type ConnectionsPage = z.infer<typeof ConnectionsPage>;

/** Karşı uygulamadaki hesap kapanınca istemci bildirir (client kimliği anahtardan gelir). */
export const ConnectionClosedBody = z.object({ sub: z.string().min(8).max(200) });
export type ConnectionClosedBody = z.infer<typeof ConnectionClosedBody>;

// ------------------------------------------------------------------ açık arayüz: kişisel olmayan veri
export const OpenCatalogPage = z.object({
  works: z.array(
    z.object({
      workId: Uuid,
      title: z.string(),
      penName: z.string(),
      genre: z.string(),
      language: z.string(),
      status: z.string(),
      parts: z.number().int(),
    }),
  ),
  nextCursor: z.string().nullable(),
});
export type OpenCatalogPage = z.infer<typeof OpenCatalogPage>;
export const OpenCatalogQuery = z.object({
  cursor: z.string().optional(),
  limit: z.coerce.number().int().min(1).max(100).default(50),
});
export type OpenCatalogQuery = z.infer<typeof OpenCatalogQuery>;

/** Kapsamı `competition_record:read` olan jetonla kullanıcının kendi yarışma kaydı (içerik yok). */
export const CompetitionRecord = z.object({
  works: z.array(
    z.object({
      workId: Uuid,
      title: z.string(),
      genre: z.string(),
      status: z.string(),
      seasonYear: z.number().int().nullable(),
    }),
  ),
});
export type CompetitionRecord = z.infer<typeof CompetitionRecord>;
