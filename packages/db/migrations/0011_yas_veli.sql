-- Dilim 6: yaş ve veli (H-04…H-07, H-14, H-15, V-01, V-03, çocuk mola ekranı).

-- Veli kimlik doğrulama yöntemi bölge kuralıdır. Pilotta ("contact_link"): davetin gittiği adrese
-- ulaşmak + velinin beyanı. Daha güçlü yöntem gerektiren bölge buraya yeni değer ekler.
ALTER TABLE regions
  ADD COLUMN guardian_verification text NOT NULL DEFAULT 'contact_link'
    CHECK (guardian_verification IN ('contact_link')),
  ADD COLUMN child_daily_read_minutes smallint CHECK (child_daily_read_minutes > 0);
COMMENT ON COLUMN regions.child_daily_read_minutes IS 'Veli başka süre seçmediyse çocuk hesabında günlük okuma üst sınırı (dakika); boşsa sınır yok';

-- Veli ayarı (V-02, Faz 2) gelene dek boş kalır; doluysa bölgenin varsayılanını geçersiz kılar.
ALTER TABLE notification_settings ADD COLUMN daily_read_minutes smallint CHECK (daily_read_minutes > 0);

-- Veli bağı: ad soyad ve jeton uygulama katmanında şifrelenir; son gönderim yeniden gönderme beklemesini sayar.
ALTER TABLE guardian_links
  ADD COLUMN guardian_name text,
  ADD COLUMN verification_method text,
  ADD COLUMN token_enc text,                 -- hatırlatmada aynı bağlantıyı yollamak için şifreli jeton
  ADD COLUMN last_sent_at timestamptz NOT NULL DEFAULT now();
-- Çocuk için aynı anda tek bekleyen davet vardır.
CREATE UNIQUE INDEX guardian_links_one_pending ON guardian_links (child_account_id) WHERE status = 'pending';
CREATE INDEX guardian_links_contact_idx ON guardian_links (guardian_contact) WHERE status = 'approved';

-- Veli onayı gereken talepler (V-03). Yeni sözleşme sürümü talebi tabloda tutulmaz; çocuğun
-- onaylamadığı güncel metinlerden türetilir.
CREATE TABLE guardian_requests (
  id            uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  link_id       uuid NOT NULL REFERENCES guardian_links (id) ON DELETE CASCADE,
  kind          text NOT NULL CHECK (kind IN ('anthology', 'public_name', 'workshop')),
  subject_type  text,
  subject_id    uuid,
  detail        text,
  announce_name text,                      -- ödülde ilan edilecek ad (velinin yazımıyla)
  status        text NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'approved', 'rejected', 'expired')),
  created_at    timestamptz NOT NULL DEFAULT now(),
  due_at        timestamptz NOT NULL,
  decided_at    timestamptz,
  decided_by    uuid REFERENCES accounts (id)
);
CREATE INDEX guardian_requests_link_idx ON guardian_requests (link_id, status);

-- Veri talepleri: silmede eser seçimi, vazgeçme ve hesaba göre listeleme.
ALTER TABLE data_requests
  ADD COLUMN works_choice text CHECK (works_choice IN ('remove', 'keep_pen_name'));
ALTER TABLE data_requests DROP CONSTRAINT data_requests_status_check;
ALTER TABLE data_requests
  ADD CONSTRAINT data_requests_status_check
    CHECK (status IN ('open', 'in_progress', 'completed', 'rejected', 'withdrawn'));
CREATE INDEX data_requests_account_idx ON data_requests (account_id, requested_at DESC);

