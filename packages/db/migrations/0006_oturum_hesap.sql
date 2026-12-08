-- Dilim 2: oturum, doğrulama amacı, şifre sıfırlama, giriş denemeleri, rumuz kuralları, açılış bekleme listesi.

-- Kayıtta en düşük yaş: Faz 1'de 10-13 dalı kapalıdır; bölge satırı hangi yaştan itibaren kayıt alındığını söyler.
ALTER TABLE regions ADD COLUMN open_min_age smallint;
COMMENT ON COLUMN regions.open_min_age IS 'Kayda açık en düşük yaş (boşsa min_account_age). TR Faz 1: 14; 10-13 dalı Faz 2';

-- Oturumlar: jetonun yalnızca özeti saklanır.
CREATE TABLE sessions (
  id            uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  account_id    uuid NOT NULL REFERENCES accounts (id) ON DELETE CASCADE,
  device_id     uuid REFERENCES devices (id) ON DELETE SET NULL,
  token_hash    text NOT NULL UNIQUE,
  user_agent    text,
  created_at    timestamptz NOT NULL DEFAULT now(),
  last_seen_at  timestamptz NOT NULL DEFAULT now(),
  expires_at    timestamptz NOT NULL,
  revoked_at    timestamptz
);
CREATE INDEX sessions_account_idx ON sessions (account_id) WHERE revoked_at IS NULL;

-- Doğrulama kodunun amacı: kayıt, yeni cihaz / ikinci adım, iletişim adresi değişikliği.
ALTER TABLE account_verifications
  ADD COLUMN purpose text NOT NULL DEFAULT 'register'
    CHECK (purpose IN ('register', 'login', 'contact_change')),
  ADD COLUMN device_fingerprint text;  -- giriş kodunda: kod doğrulanınca kaydedilecek cihaz

ALTER TABLE accounts ADD COLUMN password_changed_at timestamptz;

CREATE TABLE password_resets (
  id          uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  account_id  uuid NOT NULL REFERENCES accounts (id) ON DELETE CASCADE,
  token_hash  text NOT NULL UNIQUE,
  expires_at  timestamptz NOT NULL,
  used_at     timestamptz,
  created_at  timestamptz NOT NULL DEFAULT now()
);

-- Hatalı giriş denemeleri: artan bekleme süresi için (anahtar: kanal adresinin özeti).
CREATE TABLE login_attempts (
  id          bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  key_hash    text NOT NULL,
  succeeded   boolean NOT NULL,
  created_at  timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX login_attempts_key_idx ON login_attempts (key_hash, created_at);

-- Rumuz: yılda bir değişiklik ve uygunsuz sözcük listesi.
ALTER TABLE profiles
  ADD COLUMN pen_name_changed_at timestamptz,
  ADD COLUMN interest_genres text[] NOT NULL DEFAULT '{}';  -- H-08: ilgilenilen türler (isteğe bağlı)
CREATE TABLE pen_name_blocklist (word citext PRIMARY KEY);

-- Bölge henüz kapalıysa haber verme kaydı.
CREATE TABLE region_waitlist (
  id           uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  region_code  char(2) NOT NULL,
  email        citext NOT NULL,
  created_at   timestamptz NOT NULL DEFAULT now(),
  UNIQUE (region_code, email)
);


-- Sözleşme güncellemesinde önceki sürümden farkların özeti (H-09).
ALTER TABLE legal_documents ADD COLUMN change_summary text;
