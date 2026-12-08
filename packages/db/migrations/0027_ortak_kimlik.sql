-- Ortak kimlik ve açık arayüz (G5). Karar (Hocam): OpenID Connect (Authorization Code + PKCE), qLm hesapları kimlik
-- sağlayıcısı; Doğru Soru ve haritalı okuma istemci. 18 yaş altı için üçüncü taraf girişi varsayılan kapalı.

-- Kayıtlı istemciler (karşı uygulamalar). Yalnızca Üstad ekler; her işlem audit_log'a yazılır.
CREATE TABLE oauth_clients (
  id             uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  name           text NOT NULL,
  client_type    text NOT NULL CHECK (client_type IN ('web', 'native', 'service')),
  redirect_uris  text[] NOT NULL DEFAULT '{}',
  allowed_scopes text[] NOT NULL,
  allows_minors  boolean NOT NULL DEFAULT false,   -- 18 yaş altı hesapların bu istemciye girişi
  secret_enc     text,                             -- gizli istemci: alan şifreleme anahtarıyla (field-crypto)
  status         text NOT NULL DEFAULT 'active' CHECK (status IN ('active', 'suspended')),
  created_by     uuid NOT NULL REFERENCES accounts (id),
  created_at     timestamptz NOT NULL DEFAULT now(),
  CHECK (client_type = 'service' OR cardinality(redirect_uris) > 0),
  CHECK (allowed_scopes <@ ARRAY['openid', 'nickname', 'email', 'age_band', 'offline_access',
                                 'competition_record:read']::text[])
);

-- Kullanıcının istemciye verdiği izin (kişisel veri için kullanıcı izni). Geri alınınca istemcinin jetonları düşer.
CREATE TABLE oauth_grants (
  id           uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  account_id   uuid NOT NULL REFERENCES accounts (id),
  client_id    uuid NOT NULL REFERENCES oauth_clients (id),
  scopes       text[] NOT NULL,
  pairwise_sub text NOT NULL,                      -- istemciye özel kimlik: uygulamalar arası eşleştirme yapılamaz
  consent_text_version text NOT NULL,              -- kullanıcıya gösterilen izin metninin sürümü
  granted_at   timestamptz NOT NULL DEFAULT now(),
  revoked_at   timestamptz,
  UNIQUE (account_id, client_id)
);
CREATE UNIQUE INDEX oauth_grants_sub_idx ON oauth_grants (client_id, pairwise_sub);

-- Kişisel olmayan veri için kapsamı sınırlı anahtarlar: yalnızca özeti saklanır, ilk 8 karakter önek olarak gösterilir.
CREATE TABLE api_keys (
  id          uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  client_id   uuid NOT NULL REFERENCES oauth_clients (id),
  prefix      text NOT NULL,
  key_hash    text NOT NULL UNIQUE,
  scopes      text[] NOT NULL,
  expires_at  timestamptz NOT NULL,
  revoked_at  timestamptz,
  created_by  uuid NOT NULL REFERENCES accounts (id),
  created_at  timestamptz NOT NULL DEFAULT now(),
  last_used_at timestamptz,
  CHECK (scopes <@ ARRAY['catalog:read', 'connections:close']::text[])
);

-- Anahtar kullanım sayacı (hacim); kapsam ihlali denetim kaydına yazılır, her çağrı değil.
CREATE TABLE api_key_usage (
  key_id uuid NOT NULL REFERENCES api_keys (id) ON DELETE CASCADE,
  day    date NOT NULL DEFAULT CURRENT_DATE,
  calls  integer NOT NULL DEFAULT 0,
  PRIMARY KEY (key_id, day)
);

-- Sağlayıcının durum deposu (oturum, kod, jeton, etkileşim): oidc-provider bağdaştırıcı biçimi.
CREATE TABLE oidc_store (
  model       text NOT NULL,
  id          text NOT NULL,
  payload     jsonb NOT NULL,
  grant_id    text,
  user_code   text,
  uid         text,
  expires_at  timestamptz,
  consumed_at timestamptz,
  PRIMARY KEY (model, id)
);
CREATE INDEX oidc_store_grant_idx ON oidc_store (grant_id);
CREATE INDEX oidc_store_uid_idx ON oidc_store (uid);
CREATE INDEX oidc_store_user_code_idx ON oidc_store (user_code);
CREATE INDEX oidc_store_expires_idx ON oidc_store (expires_at);

-- Sağlayıcının imza anahtarları (ES256). Özel anahtar alan şifreleme anahtarıyla saklanır; yeni anahtar eklenir,
-- eskisi süresi dolana dek kalır (döndürme).
CREATE TABLE oidc_signing_keys (
  kid         uuid PRIMARY KEY DEFAULT gen_random_uuid(),   -- JWKS kid; alan şifrelemede satır kimliği
  private_enc text NOT NULL,
  public_jwk  jsonb NOT NULL,
  created_at  timestamptz NOT NULL DEFAULT now(),
  retired_at  timestamptz
);
