-- Dilim 11 (Faz 2): rozetler, arşiv, atölyeler, Küçük Kalemler, Yazarlar Bölümü başvurusu ve terfi, antoloji izni,
-- veli ekranı, öğretmen doğrulaması, ikinci inceleme, vardiyalar, dil ve bölge açma, analiz.

-- ---------------------------------------------------------------------------
-- D7 Düzenli okur rozetleri. Basamaklar ve oy ağırlıkları tablodadır (Varsayım: 7, 21, 45 gün).
-- ---------------------------------------------------------------------------
INSERT INTO badges (code, name_i18n, tier, required_days, vote_weight) VALUES
  ('regular_reader_1', '{"tr": "Düzenli Okur"}', 1, 7, 1.050),
  ('regular_reader_2', '{"tr": "Sadık Okur"}', 2, 21, 1.100),
  ('regular_reader_3', '{"tr": "Kitap Dostu"}', 3, 45, 1.200)
ON CONFLICT (code) DO NOTHING;

-- ---------------------------------------------------------------------------
-- D8, F9 Atölyeler
-- ---------------------------------------------------------------------------
ALTER TABLE workshops
  ADD COLUMN status           text NOT NULL DEFAULT 'scheduled'
    CHECK (status IN ('scheduled', 'cancelled', 'completed')),
  ADD COLUMN duration_minutes smallint NOT NULL DEFAULT 60 CHECK (duration_minutes BETWEEN 15 AND 480),
  ADD COLUMN recording_url    text,            -- dosya deposu bağlanana dek kaydın adresi
  ADD COLUMN cancelled_at     timestamptz,
  ADD COLUMN cancel_reason    text,
  ADD COLUMN completed_at     timestamptz,
  ADD COLUMN created_by       uuid REFERENCES accounts (id),
  ADD COLUMN created_at       timestamptz NOT NULL DEFAULT now(),
  ADD CONSTRAINT workshops_age_range CHECK (min_age IS NULL OR max_age IS NULL OR min_age <= max_age),
  ADD CONSTRAINT workshops_capacity CHECK (capacity IS NULL OR capacity > 0),
  -- Çocukların katılabildiği atölye kayıt yüklenmeden "tamamlandı" olmaz (F9)
  ADD CONSTRAINT workshops_child_recording CHECK (
    status <> 'completed'
    OR (min_age IS NOT NULL AND min_age >= 18)
    OR recording_url IS NOT NULL
    OR recording_media_id IS NOT NULL
  );
CREATE INDEX workshops_starts_idx ON workshops (starts_at);

ALTER TABLE workshop_registrations
  ADD COLUMN status       text NOT NULL DEFAULT 'registered'
    CHECK (status IN ('registered', 'waitlisted', 'cancelled')),
  ADD COLUMN cancelled_at timestamptz;
CREATE INDEX workshop_registrations_account_idx ON workshop_registrations (account_id);

-- ---------------------------------------------------------------------------
-- B10, B11 Yazarlar Bölümü başvurusu, yıllık yenileme ve terfi
-- ---------------------------------------------------------------------------
ALTER TABLE rank_applications
  ADD COLUMN is_renewal        boolean NOT NULL DEFAULT false,
  ADD COLUMN truth_declared_at timestamptz,
  ADD COLUMN withdrawn_at      timestamptz;
-- Açık başvuru varken ikincisi olmaz (S-12)
CREATE UNIQUE INDEX rank_applications_open_idx
  ON rank_applications (account_id) WHERE status IN ('submitted', 'under_review');

-- Kurul üyelerinin görüşleri ve çekilmeler (Y-13). Karar, aynı yöndeki görüşler çoğunluğa ulaşınca kesinleşir.
CREATE TABLE rank_application_reviews (
  application_id       uuid NOT NULL REFERENCES rank_applications (id) ON DELETE CASCADE,
  reviewer_account_id  uuid NOT NULL REFERENCES accounts (id),
  verdict              text CHECK (verdict IN ('approve', 'reject')),
  note                 text,
  recused              boolean NOT NULL DEFAULT false,
  created_at           timestamptz NOT NULL DEFAULT now(),
  PRIMARY KEY (application_id, reviewer_account_id),
  CHECK (recused OR verdict IS NOT NULL),
  CHECK (verdict <> 'reject' OR note IS NOT NULL)
);

-- ---------------------------------------------------------------------------
-- E7 Antoloji izni
-- ---------------------------------------------------------------------------
ALTER TABLE anthologies
  ADD COLUMN scope       text,
  ADD COLUMN respond_by  timestamptz,
  ADD COLUMN created_by  uuid REFERENCES accounts (id),
  ADD COLUMN created_at  timestamptz NOT NULL DEFAULT now();

ALTER TABLE anthology_items
  ADD COLUMN id                  uuid NOT NULL DEFAULT gen_random_uuid() UNIQUE,  -- S-14 bağlantısı
  ADD COLUMN invited_at          timestamptz,
  ADD COLUMN responded_at        timestamptz,
  ADD COLUMN responded_by        uuid REFERENCES accounts (id),   -- 18 altında veli
  ADD COLUMN display_name        text,                            -- kitapta görünecek ad
  ADD COLUMN contact_enc         text,                            -- yazar nüshası adresi (şifreli)
  ADD COLUMN guardian_request_id uuid REFERENCES guardian_requests (id),
  ADD COLUMN withdrawn_at        timestamptz;

-- Okur görünümü (O-16): dışa aktarılmış ya da basılmış antolojide izinli eserler. Ad, yazarın kitap için seçtiği addır.
CREATE VIEW reader_anthologies AS
SELECT
  a.id            AS anthology_id,
  a.season_id,
  a.title,
  a.status,
  a.printed_at,
  i.sort_order,
  w.title         AS work_title,
  COALESCE(i.display_name, pr.pen_name) AS display_name
FROM anthologies a
JOIN anthology_items i ON i.anthology_id = a.id AND i.status = 'licensed'
JOIN works w ON w.id = i.work_id
JOIN profiles pr ON pr.account_id = w.author_account_id
WHERE a.status IN ('exported', 'printed');

-- ---------------------------------------------------------------------------
-- A6 Öğretmen ve okul hesabı
-- ---------------------------------------------------------------------------
ALTER TABLE institutions ADD COLUMN created_by uuid REFERENCES accounts (id);
ALTER TABLE institution_members
  ADD COLUMN position      text,
  ADD COLUMN evidence_kind text CHECK (evidence_kind IN ('email', 'document')),
  ADD COLUMN evidence      text,
  ADD COLUMN requested_at  timestamptz NOT NULL DEFAULT now(),
  ADD COLUMN decided_by    uuid REFERENCES accounts (id),
  ADD COLUMN rejected_at   timestamptz,
  ADD COLUMN reject_reason text,
  ADD COLUMN ended_at      timestamptz;

-- ---------------------------------------------------------------------------
-- B9 Küçük Kalemler: 10 yaşından küçük çocuğun eseri. Çocuğun hesabı yoktur; eser gönderenin (öğretmen ya da
-- veli) hesabındadır, okura yalnızca bu tablodaki rumuz ve yaş görünür.
-- ---------------------------------------------------------------------------
CREATE TABLE little_pen_entries (
  id                    uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  work_id               uuid NOT NULL UNIQUE REFERENCES works (id) ON DELETE CASCADE,
  child_pen_name        text NOT NULL,
  child_age             smallint NOT NULL CHECK (child_age BETWEEN 3 AND 17),
  submitted_by          uuid NOT NULL REFERENCES accounts (id),
  submitter_kind        text NOT NULL CHECK (submitter_kind IN ('teacher', 'guardian')),
  institution_id        uuid REFERENCES institutions (id),
  guardian_contact_enc  text,                 -- öğretmen gönderiyorsa velinin adresi (şifreli)
  guardian_token_hash   text UNIQUE,
  guardian_status       text NOT NULL CHECK (guardian_status IN ('pending', 'approved', 'rejected', 'expired')),
  guardian_due_at       timestamptz,
  guardian_decided_at   timestamptz,
  own_work_declared_at  timestamptz NOT NULL,
  created_at            timestamptz NOT NULL DEFAULT now(),
  CHECK (submitter_kind = 'guardian' OR guardian_contact_enc IS NOT NULL)
);
CREATE INDEX little_pen_entries_submitter_idx ON little_pen_entries (submitted_by, created_at DESC);

-- Okur görünümü Küçük Kalemler eserlerini içermez: oy, yorum, liste, arama ve paylaşım bu görünümden beslenir (O-18).
CREATE OR REPLACE VIEW reader_parts AS
SELECT
  p.id            AS part_id,
  p.work_id,
  p.part_no,
  p.title         AS part_title,
  p.is_final,
  p.published_at,
  r.body,
  r.word_count,
  w.title         AS work_title,
  w.synopsis,
  w.genre_code,
  w.level_code,
  w.section,
  w.language_code,
  w.category_id,
  w.status        AS work_status,
  pr.pen_name,
  w.author_account_id,
  w.is_noncompeting,
  w.is_serial,
  w.completed_at,
  w.season_id
FROM work_parts p
JOIN part_revisions r ON r.id = p.published_revision_id
JOIN works w ON w.id = p.work_id
JOIN profiles pr ON pr.account_id = w.author_account_id
WHERE p.status = 'published'
  AND w.status IN ('active', 'completed', 'incomplete')
  AND w.section <> 'little_pens';

-- O-18: yalnızca çocuğun rumuzu ve yaşı; gönderenin kimliği, okul ve şehir bu görünümde YOKTUR.
CREATE VIEW reader_little_pens AS
SELECT
  w.id            AS work_id,
  w.title         AS work_title,
  w.genre_code,
  w.language_code,
  e.child_pen_name,
  e.child_age,
  p.published_at,
  r.body
FROM works w
JOIN little_pen_entries e ON e.work_id = w.id
JOIN work_parts p ON p.work_id = w.id AND p.part_no = 1 AND p.status = 'published'
JOIN part_revisions r ON r.id = p.published_revision_id
WHERE w.section = 'little_pens'
  AND w.status IN ('active', 'completed');

-- ---------------------------------------------------------------------------
-- V-02 Veli ayarları
-- ---------------------------------------------------------------------------
ALTER TABLE notification_settings ADD COLUMN comments_allowed boolean NOT NULL DEFAULT true;
ALTER TABLE guardian_links ADD COLUMN frozen_at timestamptz;   -- velinin dondurduğu hesap

-- ---------------------------------------------------------------------------
-- C8 İkinci inceleme
-- ---------------------------------------------------------------------------
ALTER TABLE second_reviews
  ADD COLUMN origin        text NOT NULL DEFAULT 'removal' CHECK (origin IN ('removal', 'weekly')),
  ADD COLUMN sample_week   date,                 -- haftalık örneklemin haftası (pazartesi)
  ADD COLUMN board_case_id uuid REFERENCES board_cases (id);
CREATE INDEX second_reviews_open_idx ON second_reviews (reviewer_account_id) WHERE reviewed_at IS NULL;

-- ---------------------------------------------------------------------------
-- F3 Editör vardiyaları
-- ---------------------------------------------------------------------------
ALTER TABLE editor_shifts
  ADD COLUMN shift_date            date,
  ADD COLUMN slot                  text CHECK (slot IN ('morning', 'noon', 'evening')),
  ADD COLUMN assigned_by           uuid REFERENCES accounts (id),
  ADD COLUMN handover_reason       text,
  ADD COLUMN handover_requested_at timestamptz,
  ADD COLUMN backup_called_at      timestamptz,
  ADD COLUMN no_show_notified_at   timestamptz,
  ADD COLUMN cancelled_at          timestamptz;
CREATE UNIQUE INDEX editor_shifts_slot_idx
  ON editor_shifts (shift_date, slot, account_id) WHERE cancelled_at IS NULL;

-- ---------------------------------------------------------------------------
-- F4 Dil açma şartları
-- ---------------------------------------------------------------------------
ALTER TABLE languages
  ADD COLUMN ui_translation_ready_at timestamptz,   -- arayüz çeviri dosyaları tamam (koordinatör onayı)
  ADD COLUMN guide_approved_at       timestamptz,   -- Yayın Rehberi çevirisi ilmî danışman onaylı
  ADD COLUMN screening_test_at       timestamptz,   -- o dilde ön tarama sınama kümesi sonucu kayıtlı
  ADD COLUMN screening_test_note     text;

-- ---------------------------------------------------------------------------
-- F10 Soru yazılarının Doğru Soru'ya aktarım kaydı
-- ---------------------------------------------------------------------------
CREATE TABLE question_exports (
  id           uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  work_id      uuid NOT NULL REFERENCES works (id),
  license_id   uuid NOT NULL REFERENCES content_licenses (id),
  exported_by  uuid NOT NULL REFERENCES accounts (id),
  exported_at  timestamptz NOT NULL DEFAULT now()
);
