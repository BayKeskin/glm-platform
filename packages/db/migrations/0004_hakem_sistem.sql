-- Bölüm 4/4: hakemlik, ödül, topluluk, sistem, görünümler, kurallar

-- ---------------------------------------------------------------------------
-- Hakemlik
-- ---------------------------------------------------------------------------
CREATE TABLE judging_rounds (
  id                    uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  season_id             uuid NOT NULL REFERENCES seasons (id) ON DELETE CASCADE,
  category_id           uuid NOT NULL REFERENCES categories (id),
  stage                 text NOT NULL CHECK (stage IN ('preliminary', 'final')),
  status                text NOT NULL DEFAULT 'planned' CHECK (status IN ('planned', 'open', 'closed', 'locked')),
  judges_per_work       smallint NOT NULL DEFAULT 2,
  divergence_threshold  numeric(5, 2) NOT NULL,  -- iki puan farkı bunu aşarsa üçüncü hakem
  shortlist_size        smallint,
  opens_at              timestamptz,
  closes_at             timestamptz,
  UNIQUE (category_id, stage)
);

-- Kör değerlendirme kodu; hakemler bu tabloya erişemez
CREATE TABLE blind_codes (
  work_id     uuid PRIMARY KEY REFERENCES works (id) ON DELETE CASCADE,
  blind_code  text NOT NULL UNIQUE,
  created_at  timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE judge_assignments (
  id                uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  round_id          uuid NOT NULL REFERENCES judging_rounds (id) ON DELETE CASCADE,
  judge_account_id  uuid NOT NULL REFERENCES accounts (id),
  blind_code        text NOT NULL REFERENCES blind_codes (blind_code),
  is_tiebreak       boolean NOT NULL DEFAULT false,   -- üçüncü hakem
  status            text NOT NULL DEFAULT 'assigned' CHECK (status IN ('assigned', 'in_progress', 'submitted', 'recused', 'reassigned')),
  recusal_reason    text,
  assigned_at       timestamptz NOT NULL DEFAULT now(),
  submitted_at      timestamptz,
  UNIQUE (round_id, judge_account_id, blind_code)
);
CREATE INDEX judge_assignments_judge_idx ON judge_assignments (judge_account_id, status);

CREATE TABLE judge_scores (
  assignment_id       uuid PRIMARY KEY REFERENCES judge_assignments (id) ON DELETE CASCADE,
  theme_fit           numeric(4, 1) NOT NULL CHECK (theme_fit BETWEEN 0 AND 100),    -- ağırlık %20
  accuracy            numeric(4, 1) NOT NULL CHECK (accuracy BETWEEN 0 AND 100),     -- %20
  literary_value      numeric(4, 1) NOT NULL CHECK (literary_value BETWEEN 0 AND 100), -- %25
  originality         numeric(4, 1) NOT NULL CHECK (originality BETWEEN 0 AND 100),  -- %20
  reader_impact       numeric(4, 1) NOT NULL CHECK (reader_impact BETWEEN 0 AND 100),-- %15
  weighted_total      numeric(5, 2) NOT NULL,
  serious_accuracy_error boolean NOT NULL DEFAULT false,  -- true ise eser ödül alamaz
  accuracy_error_note text,
  rationale           text NOT NULL,       -- kısa gerekçe
  share_with_author   boolean NOT NULL DEFAULT false,
  locked_at           timestamptz,
  CHECK (NOT serious_accuracy_error OR accuracy_error_note IS NOT NULL)
);

CREATE TABLE work_results (
  work_id            uuid PRIMARY KEY REFERENCES works (id) ON DELETE CASCADE,
  season_id          uuid NOT NULL REFERENCES seasons (id),
  category_id        uuid NOT NULL REFERENCES categories (id),
  reader_score       numeric(6, 3),
  reader_vote_count  integer,
  judge_score        numeric(6, 3),
  regularity_bonus   numeric(5, 3) NOT NULL DEFAULT 0,  -- düzenli yayın ek puanı
  combined_score     numeric(6, 3),
  rank               integer,
  shortlisted        boolean NOT NULL DEFAULT false,
  eligible           boolean NOT NULL DEFAULT true,
  ineligible_reason  text,                -- incomplete, noncompeting, disqualified, accuracy_error, min_votes
  breakdown          jsonb NOT NULL DEFAULT '{}',       -- yazara gösterilen puan dökümü
  computed_at        timestamptz NOT NULL DEFAULT now(),
  published_at       timestamptz
);
CREATE INDEX work_results_category_idx ON work_results (category_id, rank);

CREATE TABLE awards (
  id            uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  season_id     uuid NOT NULL REFERENCES seasons (id),
  category_id   uuid REFERENCES categories (id),
  kind          text NOT NULL CHECK (kind IN ('first', 'second', 'third', 'readers_choice')),
  work_id       uuid NOT NULL REFERENCES works (id),
  announced_at  timestamptz,
  public_name_consent_id uuid REFERENCES consents (id),  -- çocuk ödüllerinde velinin ayrıca verdiği onay
  delivery_status text NOT NULL DEFAULT 'pending' CHECK (delivery_status IN ('pending', 'contacted', 'delivered', 'declined')),
  revoked_at    timestamptz,
  revoke_reason text
);
CREATE UNIQUE INDEX awards_unique_idx ON awards (category_id, kind) WHERE revoked_at IS NULL;

CREATE TABLE anthologies (
  id            uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  season_id     uuid NOT NULL REFERENCES seasons (id),
  title         text NOT NULL,
  status        text NOT NULL DEFAULT 'selecting' CHECK (status IN ('selecting', 'licensing', 'exported', 'printed')),
  export_media_id uuid REFERENCES media_assets (id),
  printed_at    timestamptz
);

CREATE TABLE anthology_items (
  anthology_id  uuid NOT NULL REFERENCES anthologies (id) ON DELETE CASCADE,
  work_id       uuid NOT NULL REFERENCES works (id),
  license_id    uuid REFERENCES content_licenses (id),  -- ayrı ve açık antoloji izni
  status        text NOT NULL DEFAULT 'invited' CHECK (status IN ('invited', 'licensed', 'declined', 'no_response')),
  sort_order    smallint NOT NULL DEFAULT 0,
  PRIMARY KEY (anthology_id, work_id)
);

-- ---------------------------------------------------------------------------
-- Topluluk
-- ---------------------------------------------------------------------------
CREATE TABLE workshops (
  id                  uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  season_id           uuid NOT NULL REFERENCES seasons (id),
  title               text NOT NULL,
  description         text,
  language_code       text NOT NULL REFERENCES languages (code),
  genre_code          text REFERENCES genres (code),
  min_age             smallint,
  max_age             smallint,
  host_account_id     uuid NOT NULL REFERENCES accounts (id),
  starts_at           timestamptz NOT NULL,
  capacity            integer,
  join_url            text,
  recording_media_id  uuid REFERENCES media_assets (id)  -- çocuklu atölyelerde kayıt zorunlu
);

CREATE TABLE workshop_registrations (
  workshop_id    uuid NOT NULL REFERENCES workshops (id) ON DELETE CASCADE,
  account_id     uuid NOT NULL REFERENCES accounts (id) ON DELETE CASCADE,
  registered_at  timestamptz NOT NULL DEFAULT now(),
  attended       boolean,
  PRIMARY KEY (workshop_id, account_id)
);

-- Eleştirmen yazıları (Faz 3)
CREATE TABLE critiques (
  id                 uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  critic_account_id  uuid NOT NULL REFERENCES accounts (id),
  work_id            uuid NOT NULL REFERENCES works (id) ON DELETE CASCADE,
  title              text NOT NULL,
  body               text NOT NULL,
  status             text NOT NULL DEFAULT 'draft' CHECK (status IN ('draft', 'in_review', 'published', 'rejected', 'removed')),
  reviewed_by        uuid REFERENCES accounts (id),
  published_at       timestamptz,
  created_at         timestamptz NOT NULL DEFAULT now()
);

-- ---------------------------------------------------------------------------
-- Bildirim
-- ---------------------------------------------------------------------------
CREATE TABLE notifications (
  id             uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  account_id     uuid NOT NULL REFERENCES accounts (id) ON DELETE CASCADE,
  kind           text NOT NULL,          -- new_part, decision, changes_requested, appeal_result, list_entry, guardian_request ...
  payload        jsonb NOT NULL DEFAULT '{}',
  channel        text NOT NULL CHECK (channel IN ('in_app', 'push', 'email', 'sms')),
  scheduled_for  timestamptz NOT NULL DEFAULT now(),  -- sessiz saatlere göre ertelenir
  sent_at        timestamptz,
  read_at        timestamptz,
  failed_reason  text
);
CREATE INDEX notifications_account_idx ON notifications (account_id, read_at, scheduled_for);
CREATE INDEX notifications_pending_idx ON notifications (scheduled_for) WHERE sent_at IS NULL;

CREATE TABLE notification_preferences (
  account_id   uuid NOT NULL REFERENCES accounts (id) ON DELETE CASCADE,
  kind         text NOT NULL,
  in_app       boolean NOT NULL DEFAULT true,
  push         boolean NOT NULL DEFAULT true,
  email        boolean NOT NULL DEFAULT false,
  PRIMARY KEY (account_id, kind)
);

CREATE TABLE notification_settings (
  account_id        uuid PRIMARY KEY REFERENCES accounts (id) ON DELETE CASCADE,
  quiet_from        time,                -- çocuk hesaplarında varsayılan dolu gelir
  quiet_to          time,
  daily_push_limit  smallint
);

-- ---------------------------------------------------------------------------
-- Hukuk, koruma, denetim kaydı
-- ---------------------------------------------------------------------------
CREATE TABLE data_requests (
  id            uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  account_id    uuid NOT NULL REFERENCES accounts (id),
  requested_by  uuid REFERENCES accounts (id),          -- veli istediyse
  kind          text NOT NULL CHECK (kind IN ('access', 'rectify', 'erase', 'export', 'work_removal')),
  work_id       uuid REFERENCES works (id),
  detail        text,
  status        text NOT NULL DEFAULT 'open' CHECK (status IN ('open', 'in_progress', 'completed', 'rejected')),
  requested_at  timestamptz NOT NULL DEFAULT now(),
  due_at        timestamptz NOT NULL,
  handled_by    uuid REFERENCES accounts (id),
  completed_at  timestamptz,
  result_note   text,
  export_media_id uuid REFERENCES media_assets (id)
);

CREATE TABLE copyright_claims (
  id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  claimant_name   text NOT NULL,
  claimant_email  text NOT NULL,
  claimant_account_id uuid REFERENCES accounts (id),
  work_id         uuid NOT NULL REFERENCES works (id),
  original_ref    text NOT NULL,          -- asıl eserin kaynağı
  detail          text NOT NULL,
  status          text NOT NULL DEFAULT 'open' CHECK (status IN ('open', 'reviewing', 'upheld', 'rejected')),
  handled_by      uuid REFERENCES accounts (id),
  decided_at      timestamptz,
  created_at      timestamptz NOT NULL DEFAULT now()
);

-- Koruma vakaları; yalnızca koruma sorumlusu rolü erişir
CREATE TABLE safeguarding_cases (
  id                  uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  subject_account_id  uuid NOT NULL REFERENCES accounts (id),
  source              text NOT NULL CHECK (source IN ('ai_flag', 'report', 'editor', 'moderator', 'guardian')),
  source_ref_type     text,
  source_ref_id       uuid,
  concern             text NOT NULL CHECK (concern IN ('abuse', 'self_harm', 'bullying', 'grooming', 'other')),
  severity            text NOT NULL CHECK (severity IN ('low', 'medium', 'high', 'urgent')),
  status              text NOT NULL DEFAULT 'open' CHECK (status IN ('open', 'in_progress', 'referred', 'closed')),
  assigned_to         uuid REFERENCES accounts (id),
  notes               text,               -- uygulama katmanında şifrelenir
  guardian_contacted_at timestamptz,
  authority_referred_at timestamptz,
  opened_at           timestamptz NOT NULL DEFAULT now(),
  closed_at           timestamptz
);

-- Yalnızca eklenebilir denetim kaydı
CREATE TABLE audit_log (
  id                bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  actor_account_id  uuid,
  actor_role        text,
  action            text NOT NULL,        -- 'review.decide', 'role.grant', 'season.lock_rules', 'vote.invalidate' ...
  subject_type      text NOT NULL,
  subject_id        uuid,
  old_data          jsonb,
  new_data          jsonb,
  reason            text,
  ip_address        inet,
  created_at        timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX audit_log_subject_idx ON audit_log (subject_type, subject_id, created_at);
CREATE INDEX audit_log_actor_idx ON audit_log (actor_account_id, created_at);

-- ---------------------------------------------------------------------------
-- Veritabanı düzeyinde zorlanan kurallar
-- ---------------------------------------------------------------------------
-- 1. Sürümler ve denetim kaydı değiştirilemez
CREATE FUNCTION forbid_change() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
  RAISE EXCEPTION '% tablosundaki kayıtlar değiştirilemez', TG_TABLE_NAME;
END;
$$;

CREATE TRIGGER part_revisions_immutable
  BEFORE UPDATE ON part_revisions
  FOR EACH ROW EXECUTE FUNCTION forbid_change();

CREATE TRIGGER audit_log_immutable
  BEFORE UPDATE OR DELETE ON audit_log
  FOR EACH ROW EXECUTE FUNCTION forbid_change();

CREATE TRIGGER review_decisions_immutable
  BEFORE UPDATE OR DELETE ON review_decisions
  FOR EACH ROW EXECUTE FUNCTION forbid_change();

-- 2. Bir bölüm ancak "yayınla" kararı olan bir sürümle yayımlanabilir
CREATE FUNCTION require_publish_decision() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
  IF NEW.status = 'published' AND (
       NEW.published_revision_id IS NULL
       OR NOT EXISTS (
         SELECT 1
         FROM submissions s
         JOIN review_decisions d ON d.submission_id = s.id
         WHERE s.revision_id = NEW.published_revision_id
           AND d.outcome IN ('publish', 'change_level')
       )
     ) THEN
    RAISE EXCEPTION 'Yayın kararı olmayan sürüm yayımlanamaz';
  END IF;
  RETURN NEW;
END;
$$;

CREATE TRIGGER work_parts_require_decision
  BEFORE INSERT OR UPDATE OF status, published_revision_id ON work_parts
  FOR EACH ROW EXECUTE FUNCTION require_publish_decision();

-- 3. Aynı sezonda yayın editörü hakem olamaz, hakem editör olamaz
CREATE FUNCTION forbid_editor_judge_overlap() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
  IF NEW.role IN ('editor', 'judge') AND NEW.revoked_at IS NULL AND EXISTS (
       SELECT 1
       FROM staff_roles r
       WHERE r.account_id = NEW.account_id
         AND r.id <> NEW.id
         AND r.revoked_at IS NULL
         AND r.role IN ('editor', 'judge')
         AND r.role <> NEW.role
         AND (r.season_id IS NULL OR NEW.season_id IS NULL OR r.season_id = NEW.season_id)
     ) THEN
    RAISE EXCEPTION 'Aynı sezonda yayın editörü ile hakem görevi birlikte verilemez';
  END IF;
  RETURN NEW;
END;
$$;

CREATE TRIGGER staff_roles_editor_judge
  BEFORE INSERT OR UPDATE ON staff_roles
  FOR EACH ROW EXECUTE FUNCTION forbid_editor_judge_overlap();

-- ---------------------------------------------------------------------------
-- Veri görünümleri
-- ---------------------------------------------------------------------------
-- Okur görünümü: yalnızca yayımlanmış sürümler ve rumuz
CREATE VIEW reader_parts AS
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
  pr.pen_name
FROM work_parts p
JOIN part_revisions r ON r.id = p.published_revision_id
JOIN works w ON w.id = p.work_id
JOIN profiles pr ON pr.account_id = w.author_account_id
WHERE p.status = 'published'
  AND w.status IN ('active', 'completed', 'incomplete');

-- Hakem görünümü: yalnızca kod ve metin; yazar, rumuz ve okur puanı yoktur
CREATE VIEW judge_blind_parts AS
SELECT
  b.blind_code,
  w.genre_code,
  w.level_code,
  w.title         AS work_title,
  p.part_no,
  p.title         AS part_title,
  r.body,
  r.word_count
FROM blind_codes b
JOIN works w ON w.id = b.work_id
JOIN work_parts p ON p.work_id = w.id AND p.status = 'published'
JOIN part_revisions r ON r.id = p.published_revision_id
WHERE w.status = 'completed';

-- Editör kuyruğu: çıkar çatışması beyan edilen yazarların gönderimleri ilgili editöre görünmez
CREATE VIEW editor_queue AS
SELECT
  s.id            AS submission_id,
  s.kind,
  s.status,
  s.language_code,
  s.required_specialty,
  s.submitted_at,
  s.target_at,
  s.due_at,
  s.assigned_editor_id,
  w.id            AS work_id,
  w.author_account_id,
  w.genre_code,
  w.level_code,
  w.section,
  p.part_no,
  r.word_count,
  (SELECT sr.flag FROM screening_reports sr
    WHERE sr.submission_id = s.id
    ORDER BY sr.created_at DESC LIMIT 1) AS flag
FROM submissions s
JOIN work_parts p ON p.id = s.part_id
JOIN works w ON w.id = p.work_id
JOIN part_revisions r ON r.id = s.revision_id
WHERE s.status IN ('queued_review', 'in_review');
