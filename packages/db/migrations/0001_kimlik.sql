-- qLm Platform veritabanı şeması (PostgreSQL 16+)
-- Bölüm 1/4: dil, bölge, kimlik, onay
-- Adlar İngilizce, açıklamalar Türkçedir. Bütün zaman alanları timestamptz (UTC) tutulur.

CREATE EXTENSION IF NOT EXISTS citext;

-- ---------------------------------------------------------------------------
-- Dil ve bölge
-- ---------------------------------------------------------------------------
CREATE TABLE languages (
  code             text PRIMARY KEY,                 -- BCP-47: tr, en, ar
  name_native      text NOT NULL,
  direction        text NOT NULL DEFAULT 'ltr' CHECK (direction IN ('ltr', 'rtl')),
  ui_enabled       boolean NOT NULL DEFAULT false,   -- arayüz dili olarak açık
  content_enabled  boolean NOT NULL DEFAULT false,   -- içerik gönderimine açık (editör havuzu hazır)
  search_config    text,                             -- arama çözümleyicisi
  word_count_mode  text NOT NULL DEFAULT 'space' CHECK (word_count_mode IN ('space', 'segmenter'))
);

CREATE TABLE regions (
  code                         char(2) PRIMARY KEY,  -- ISO 3166-1
  name_i18n                    jsonb NOT NULL,       -- {"tr": "Türkiye", "en": "Türkiye"}
  default_timezone             text NOT NULL,
  default_language             text NOT NULL REFERENCES languages (code),
  min_account_age              smallint NOT NULL,    -- TR: 10
  guardian_until_age           smallint NOT NULL,    -- TR: 18 (bu yaşın altı veli onayı ister)
  pen_name_required_until_age  smallint NOT NULL,    -- TR: 14 (bu yaşın altı yalnızca rumuz)
  full_vote_min_age            smallint NOT NULL,    -- TR: 14 (altı yalnızca "beğendim")
  verification_channels        text[] NOT NULL DEFAULT '{email}',
  data_residency               text NOT NULL DEFAULT 'global',
  legal_reviewed_at            timestamptz,          -- hukuk incelemesi yapılmadan bölge açılmaz
  is_open                      boolean NOT NULL DEFAULT false
);

-- ---------------------------------------------------------------------------
-- Hesap ve profil
-- ---------------------------------------------------------------------------
CREATE TYPE account_status AS ENUM (
  'pending_verification',  -- e-posta ya da telefon doğrulaması bekliyor
  'pending_guardian',      -- veli onayı bekliyor
  'active',
  'suspended',
  'closed'
);

CREATE TABLE accounts (
  id                  uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  email               citext UNIQUE,
  phone               text UNIQUE,                   -- E.164
  password_hash       text,
  status              account_status NOT NULL DEFAULT 'pending_verification',
  birth_date          date NOT NULL,
  region_code         char(2) NOT NULL REFERENCES regions (code),
  ui_language         text NOT NULL REFERENCES languages (code),
  timezone            text NOT NULL,
  is_noncompeting     boolean NOT NULL DEFAULT false, -- organizasyon çalışanı, hakem, editör ya da yakını
  noncompeting_reason text,
  analytics_pseudo_id uuid NOT NULL DEFAULT gen_random_uuid() UNIQUE, -- analitik depoda hesap kimliği yerine
  two_factor_enabled  boolean NOT NULL DEFAULT false,
  created_at          timestamptz NOT NULL DEFAULT now(),
  last_login_at       timestamptz,
  closed_at           timestamptz,
  CHECK (email IS NOT NULL OR phone IS NOT NULL)
);

CREATE TABLE account_verifications (
  id           uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  account_id   uuid NOT NULL REFERENCES accounts (id) ON DELETE CASCADE,
  channel      text NOT NULL CHECK (channel IN ('email', 'phone')),
  target       text NOT NULL,
  code_hash    text NOT NULL,
  attempts     smallint NOT NULL DEFAULT 0,
  expires_at   timestamptz NOT NULL,
  verified_at  timestamptz,
  created_at   timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX account_verifications_account_idx ON account_verifications (account_id);

CREATE TABLE profiles (
  account_id         uuid PRIMARY KEY REFERENCES accounts (id) ON DELETE CASCADE,
  pen_name           citext NOT NULL UNIQUE,         -- rumuz
  real_name          text,                           -- uygulama katmanında şifrelenir
  show_real_name     boolean NOT NULL DEFAULT false, -- 18 yaş altında her zaman false
  bio                text,
  avatar_media_id    uuid,                           -- media_assets'e bağ, bölüm 2'de eklenir
  content_languages  text[] NOT NULL DEFAULT '{}',   -- okumak istediği içerik dilleri
  updated_at         timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE devices (
  id                uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  account_id        uuid NOT NULL REFERENCES accounts (id) ON DELETE CASCADE,
  fingerprint_hash  text NOT NULL,                   -- hile tespiti için; ham cihaz bilgisi tutulmaz
  platform          text NOT NULL CHECK (platform IN ('web', 'ios', 'android')),
  push_token        text,
  first_seen_at     timestamptz NOT NULL DEFAULT now(),
  last_seen_at      timestamptz NOT NULL DEFAULT now(),
  UNIQUE (account_id, fingerprint_hash)
);
CREATE INDEX devices_fingerprint_idx ON devices (fingerprint_hash);

-- ---------------------------------------------------------------------------
-- Veli bağı
-- ---------------------------------------------------------------------------
CREATE TYPE guardian_link_status AS ENUM ('pending', 'approved', 'rejected', 'revoked', 'expired');

CREATE TABLE guardian_links (
  id                   uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  child_account_id     uuid NOT NULL REFERENCES accounts (id) ON DELETE CASCADE,
  guardian_account_id  uuid REFERENCES accounts (id), -- veli hesap açınca dolar
  guardian_contact     text NOT NULL,                 -- davetin gittiği e-posta ya da telefon
  relationship         text,
  status               guardian_link_status NOT NULL DEFAULT 'pending',
  token_hash           text NOT NULL,
  reminder_count       smallint NOT NULL DEFAULT 0,
  requested_at         timestamptz NOT NULL DEFAULT now(),
  expires_at           timestamptz NOT NULL,
  decided_at           timestamptz
);
CREATE INDEX guardian_links_child_idx ON guardian_links (child_account_id);
CREATE INDEX guardian_links_guardian_idx ON guardian_links (guardian_account_id);

-- ---------------------------------------------------------------------------
-- Hukuki metinler ve rızalar
-- ---------------------------------------------------------------------------
CREATE TYPE legal_document_kind AS ENUM (
  'terms', 'privacy_notice', 'contest_rules', 'content_license',
  'anthology_license', 'guardian_consent', 'public_name_consent',
  'translation_license', 'data_transfer_notice', 'conflict_declaration'
);

CREATE TABLE legal_documents (
  id             uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  kind           legal_document_kind NOT NULL,
  version        text NOT NULL,
  language_code  text NOT NULL REFERENCES languages (code),
  region_code    char(2) REFERENCES regions (code),  -- boşsa bütün bölgeler
  title          text NOT NULL,
  body           text NOT NULL,
  effective_from timestamptz NOT NULL,
  UNIQUE NULLS NOT DISTINCT (kind, version, language_code, region_code)
);

CREATE TABLE consents (
  id                     uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  account_id             uuid NOT NULL REFERENCES accounts (id) ON DELETE CASCADE, -- rızanın konusu olan hesap
  document_id            uuid NOT NULL REFERENCES legal_documents (id),
  granted_by_account_id  uuid REFERENCES accounts (id),  -- veli verdiyse velinin hesabı
  guardian_link_id       uuid REFERENCES guardian_links (id),
  subject_type           text,                           -- 'work', 'award', 'season' ...
  subject_id             uuid,
  granted_at             timestamptz NOT NULL DEFAULT now(),
  revoked_at             timestamptz
);
CREATE INDEX consents_account_idx ON consents (account_id, document_id);

-- ---------------------------------------------------------------------------
-- Kurumlar (okul, ileride yayınevi ve yapım şirketi)
-- ---------------------------------------------------------------------------
CREATE TABLE institutions (
  id           uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  kind         text NOT NULL CHECK (kind IN ('school', 'publisher', 'studio')),
  name         text NOT NULL,
  region_code  char(2) NOT NULL REFERENCES regions (code),
  city         text,
  verified_at  timestamptz,
  verified_by  uuid REFERENCES accounts (id),
  created_at   timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE institution_members (
  institution_id  uuid NOT NULL REFERENCES institutions (id) ON DELETE CASCADE,
  account_id      uuid NOT NULL REFERENCES accounts (id) ON DELETE CASCADE,
  member_role     text NOT NULL CHECK (member_role IN ('teacher', 'admin')),
  approved_at     timestamptz,
  PRIMARY KEY (institution_id, account_id)
);

-- Bir okurun başka bir kullanıcının yorumlarını görmemeyi seçmesi
CREATE TABLE account_blocks (
  blocker_account_id  uuid NOT NULL REFERENCES accounts (id) ON DELETE CASCADE,
  blocked_account_id  uuid NOT NULL REFERENCES accounts (id) ON DELETE CASCADE,
  created_at          timestamptz NOT NULL DEFAULT now(),
  PRIMARY KEY (blocker_account_id, blocked_account_id),
  CHECK (blocker_account_id <> blocked_account_id)
);
