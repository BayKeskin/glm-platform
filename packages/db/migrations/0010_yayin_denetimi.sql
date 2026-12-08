-- Dilim 5: yayın denetimi. Editör kilidi ve okuma kaydı, işaretlenen pasajlar, rehber onayı.

-- Editörün gönderimde son işlem anı (60 dakika işlem yoksa kilit düşer) ve metnin sonuna ulaştığı an
ALTER TABLE submissions
  ADD COLUMN last_activity_at  timestamptz,
  ADD COLUMN read_started_at   timestamptz,
  ADD COLUMN read_end_at       timestamptz,
  ADD COLUMN screening_attempts smallint NOT NULL DEFAULT 0;

-- Ön tarama kuyruğu (queued_screening) ve vadesi gelen kilitler için
CREATE INDEX submissions_screening_idx ON submissions (submitted_at) WHERE status = 'queued_screening';
CREATE INDEX submissions_lock_idx ON submissions (last_activity_at) WHERE status = 'in_review';

-- Editörün metinde işaretlediği pasajlar ve notları; yazara düzeltme isteğinde gider (S-06, S-04)
CREATE TABLE submission_passages (
  id             uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  submission_id  uuid NOT NULL REFERENCES submissions (id) ON DELETE CASCADE,
  start_pos      integer NOT NULL CHECK (start_pos >= 0),
  end_pos        integer NOT NULL,
  excerpt        text NOT NULL,
  note           text,
  created_by     uuid NOT NULL REFERENCES accounts (id),
  created_at     timestamptz NOT NULL DEFAULT now(),
  CHECK (end_pos > start_pos)
);
CREATE INDEX submission_passages_idx ON submission_passages (submission_id);

-- Editörün Yayın Rehberi'nin hangi sürümünü okuduğunu onaylaması (C10)
CREATE TABLE guide_acknowledgements (
  account_id       uuid NOT NULL REFERENCES accounts (id) ON DELETE CASCADE,
  language_code    text NOT NULL REFERENCES languages (code),
  version          integer NOT NULL,
  acknowledged_at  timestamptz NOT NULL DEFAULT now(),
  PRIMARY KEY (account_id, language_code, version)
);

-- Rehber maddesi: bir kodun her sürümü ayrı satırdır; yürürlükteki sürüm en yüksek geçerli olandır
ALTER TABLE publishing_guide_entries
  ADD COLUMN section text NOT NULL DEFAULT 'general'
    CHECK (section IN ('general', 'level', 'scripture', 'sacred_figures', 'decision'));
CREATE INDEX publishing_guide_code_idx ON publishing_guide_entries (language_code, code, version DESC);
