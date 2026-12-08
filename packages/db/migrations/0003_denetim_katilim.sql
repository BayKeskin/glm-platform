-- Bölüm 3/4: yayın denetimi, katılım, sıralama

-- ---------------------------------------------------------------------------
-- Yayın denetimi
-- ---------------------------------------------------------------------------
CREATE TYPE submission_status AS ENUM (
  'queued_screening', 'screening', 'queued_review', 'in_review',
  'at_board', 'decided', 'cancelled'
);

-- Her gönderim bir sürümü denetime sokar
CREATE TABLE submissions (
  id                  uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  part_id             uuid NOT NULL REFERENCES work_parts (id) ON DELETE CASCADE,
  revision_id         uuid NOT NULL UNIQUE REFERENCES part_revisions (id),
  kind                text NOT NULL CHECK (kind IN ('new', 'resubmission', 'typo_fix')),
  status              submission_status NOT NULL DEFAULT 'queued_screening',
  language_code       text NOT NULL REFERENCES languages (code),
  required_specialty  text,                -- theology (ayet, hadis), pedagogy (ilkokul, ortaokul)
  priority            smallint NOT NULL DEFAULT 0,
  submitted_at        timestamptz NOT NULL DEFAULT now(),
  target_at           timestamptz NOT NULL, -- hedef: 6 saat
  due_at              timestamptz NOT NULL, -- sınır: 24 saat
  assigned_editor_id  uuid REFERENCES accounts (id),
  assigned_at         timestamptz,
  decided_at          timestamptz
);
CREATE INDEX submissions_queue_idx ON submissions (status, language_code, due_at);
CREATE INDEX submissions_part_idx ON submissions (part_id);

-- Yapay zekâ geçidinden geçen her çağrının kaydı
CREATE TABLE ai_calls (
  id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  purpose         text NOT NULL,           -- screening, similarity, scripture_match, comment_screening, translation_draft ...
  subject_type    text NOT NULL,
  subject_id      uuid NOT NULL,
  provider        text NOT NULL,
  model           text NOT NULL,
  prompt_version  text NOT NULL,
  input_hash      text NOT NULL,
  request_key     text,                    -- kişisel verisi ayıklanmış girdinin nesne deposu anahtarı
  response_key    text,
  tokens_in       integer,
  tokens_out      integer,
  cost_micros     bigint,
  status          text NOT NULL CHECK (status IN ('ok', 'error', 'timeout', 'refused')),
  created_at      timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX ai_calls_subject_idx ON ai_calls (subject_type, subject_id);

CREATE TABLE screening_reports (
  id             uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  submission_id  uuid NOT NULL REFERENCES submissions (id) ON DELETE CASCADE,
  ai_call_id     uuid REFERENCES ai_calls (id),
  flag           text NOT NULL CHECK (flag IN ('green', 'yellow', 'red', 'unscanned')),
  editor_note    text,                     -- editör için kısa not
  -- Bulgular: [{category, severity, start, end, excerpt, explanation}]
  -- category: plagiarism, obscenity, violence, insult, hate, personal_data, scripture, level_fit, ai_generated, safeguarding
  findings       jsonb NOT NULL DEFAULT '[]',
  similarity_max numeric(4, 3),
  ai_likelihood  numeric(4, 3),            -- yalnızca inceleme işareti
  suggested_level text REFERENCES levels (code),
  created_at     timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX screening_reports_submission_idx ON screening_reports (submission_id);

CREATE TYPE review_outcome AS ENUM ('publish', 'request_changes', 'change_level', 'reject', 'escalate');

-- Editör ve kurul kararları; karar değiştirilmez, yeni karar eklenir
CREATE TABLE review_decisions (
  id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  submission_id   uuid NOT NULL REFERENCES submissions (id) ON DELETE CASCADE,
  decided_by      uuid NOT NULL REFERENCES accounts (id),
  decider_kind    text NOT NULL CHECK (decider_kind IN ('editor', 'board', 'appeal')),
  outcome         review_outcome NOT NULL,
  new_level_code  text REFERENCES levels (code),
  reason_code     text,                    -- Yayın Rehberi maddesi
  note_to_author  text,                    -- ret ve düzeltmede zorunlu
  internal_note   text,
  read_seconds    integer,                 -- editörün inceleme süresi
  created_at      timestamptz NOT NULL DEFAULT now(),
  CHECK (outcome NOT IN ('reject', 'request_changes') OR note_to_author IS NOT NULL),
  CHECK (outcome <> 'change_level' OR new_level_code IS NOT NULL)
);
CREATE INDEX review_decisions_submission_idx ON review_decisions (submission_id);
CREATE INDEX review_decisions_editor_idx ON review_decisions (decided_by, created_at);

CREATE TABLE board_cases (
  id             uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  submission_id  uuid REFERENCES submissions (id),
  subject_type   text NOT NULL,            -- submission, appeal, account, work
  subject_id     uuid NOT NULL,
  reason         text NOT NULL CHECK (reason IN ('religious_dispute', 'borderline', 'repeat_violation', 'appeal', 'second_review_mismatch', 'other')),
  is_urgent      boolean NOT NULL DEFAULT false,
  status         text NOT NULL DEFAULT 'open' CHECK (status IN ('open', 'decided')),
  opened_by      uuid NOT NULL REFERENCES accounts (id),
  opened_at      timestamptz NOT NULL DEFAULT now(),
  decided_at     timestamptz,
  outcome_note   text,
  guide_update_needed boolean NOT NULL DEFAULT false
);

CREATE TABLE board_votes (
  case_id            uuid NOT NULL REFERENCES board_cases (id) ON DELETE CASCADE,
  member_account_id  uuid NOT NULL REFERENCES accounts (id),
  vote               text NOT NULL,
  note               text,
  voted_at           timestamptz NOT NULL DEFAULT now(),
  PRIMARY KEY (case_id, member_account_id)
);

CREATE TYPE appeal_status AS ENUM ('submitted', 'under_review', 'upheld', 'overturned', 'partially_overturned', 'withdrawn', 'rejected_late');

CREATE TABLE appeals (
  id                    uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  appellant_account_id  uuid NOT NULL REFERENCES accounts (id),
  subject_type          text NOT NULL CHECK (subject_type IN ('review_decision', 'work_result', 'sanction', 'fraud_flag', 'rank_application')),
  subject_id            uuid NOT NULL,
  grounds               text NOT NULL,
  status                appeal_status NOT NULL DEFAULT 'submitted',
  submitted_at          timestamptz NOT NULL DEFAULT now(),
  deadline_at           timestamptz NOT NULL,
  original_decider_id   uuid REFERENCES accounts (id),
  reviewer_account_id   uuid REFERENCES accounts (id),
  decided_at            timestamptz,
  decision_note         text,
  CHECK (reviewer_account_id IS NULL OR reviewer_account_id <> original_decider_id)  -- itirazı ilk kararı veren incelemez
);
CREATE INDEX appeals_subject_idx ON appeals (subject_type, subject_id);

-- Haftalık yüzde 5 ikinci inceleme
CREATE TABLE second_reviews (
  id                   uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  decision_id          uuid NOT NULL UNIQUE REFERENCES review_decisions (id) ON DELETE CASCADE,
  reviewer_account_id  uuid REFERENCES accounts (id),
  sampled_at           timestamptz NOT NULL DEFAULT now(),
  second_outcome       review_outcome,
  agrees               boolean,
  note                 text,
  reviewed_at          timestamptz
);

CREATE TABLE publishing_guide_entries (
  id             uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  code           text NOT NULL,            -- 'YR-4.2'
  language_code  text NOT NULL REFERENCES languages (code),
  version        integer NOT NULL,
  title          text NOT NULL,
  body           text NOT NULL,
  example_decisions jsonb NOT NULL DEFAULT '[]',
  source_case_id uuid REFERENCES board_cases (id),
  effective_from timestamptz NOT NULL DEFAULT now(),
  UNIQUE (code, language_code, version)
);

CREATE TABLE sanctions (
  id            uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  account_id    uuid NOT NULL REFERENCES accounts (id),
  kind          text NOT NULL CHECK (kind IN (
                  'comment_removed', 'comment_ban', 'part_blocked', 'suspension',
                  'disqualification', 'next_season_ban', 'award_revoked',
                  'votes_invalidated', 'role_removed')),
  reason_code   text NOT NULL,             -- plagiarism, undeclared_ai, fraud, harmful_content, conflict_hidden ...
  subject_type  text,
  subject_id    uuid,
  note_to_account text NOT NULL,           -- her yaptırımda gerekçe bildirilir
  imposed_by    uuid NOT NULL REFERENCES accounts (id),
  starts_at     timestamptz NOT NULL DEFAULT now(),
  ends_at       timestamptz,
  lifted_at     timestamptz
);
CREATE INDEX sanctions_account_idx ON sanctions (account_id);

-- ---------------------------------------------------------------------------
-- Okuma, oy, yorum
-- ---------------------------------------------------------------------------
-- Ham okuma olayları analitik depoda tutulur; burada okur başına bölüm özeti vardır
CREATE TABLE reading_progress (
  account_id      uuid NOT NULL REFERENCES accounts (id) ON DELETE CASCADE,
  part_id         uuid NOT NULL REFERENCES work_parts (id) ON DELETE CASCADE,
  max_scroll_pct  smallint NOT NULL DEFAULT 0 CHECK (max_scroll_pct BETWEEN 0 AND 100),
  active_seconds  integer NOT NULL DEFAULT 0,
  verified_read   boolean NOT NULL DEFAULT false,  -- sunucunun "gerçek okuma" kararı
  verified_at     timestamptz,
  device_id       uuid REFERENCES devices (id),
  offline_synced  boolean NOT NULL DEFAULT false,
  updated_at      timestamptz NOT NULL DEFAULT now(),
  PRIMARY KEY (account_id, part_id)
);
CREATE INDEX reading_progress_part_idx ON reading_progress (part_id) WHERE verified_read;

CREATE TABLE votes (
  id            uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  account_id    uuid NOT NULL REFERENCES accounts (id) ON DELETE CASCADE,
  part_id       uuid NOT NULL REFERENCES work_parts (id) ON DELETE CASCADE,
  work_id       uuid NOT NULL REFERENCES works (id) ON DELETE CASCADE,
  kind          text NOT NULL CHECK (kind IN ('three_question', 'like')),  -- like: 10-13 yaş "beğendim"
  q_theme       smallint CHECK (q_theme BETWEEN 1 AND 5),      -- Tema ile bağı güçlü mü?
  q_thought     smallint CHECK (q_thought BETWEEN 1 AND 5),    -- Beni düşündürdü mü?
  q_recommend   smallint CHECK (q_recommend BETWEEN 1 AND 5),  -- Başkasına önerir miyim?
  weight        numeric(4, 3) NOT NULL DEFAULT 1,  -- rozet ve yaşa göre ağırlık (oy anında sabitlenir)
  status        text NOT NULL DEFAULT 'valid' CHECK (status IN ('valid', 'suspicious', 'invalid')),
  created_at    timestamptz NOT NULL DEFAULT now(),
  UNIQUE (account_id, part_id),
  CHECK (kind = 'like' OR (q_theme IS NOT NULL AND q_thought IS NOT NULL AND q_recommend IS NOT NULL))
);
CREATE INDEX votes_part_idx ON votes (part_id) WHERE status = 'valid';
CREATE INDEX votes_work_idx ON votes (work_id);

CREATE TABLE comments (
  id                   uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  part_id              uuid NOT NULL REFERENCES work_parts (id) ON DELETE CASCADE,
  author_account_id    uuid NOT NULL REFERENCES accounts (id),
  parent_comment_id    uuid REFERENCES comments (id) ON DELETE CASCADE,  -- yazarın yanıtı
  liked_aspect         text,               -- "Beğendiğim yön"
  improvable_aspect    text,               -- "Geliştirilebilecek yön"
  reply_body           text,               -- yalnızca yanıtlarda
  status               text NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'published', 'rejected', 'removed')),
  premoderated         boolean NOT NULL,   -- 18 yaş altı yazar ya da yorumcu ise true
  screening_flag       text CHECK (screening_flag IN ('green', 'yellow', 'red', 'unscanned')),
  moderated_by         uuid REFERENCES accounts (id),
  moderated_at         timestamptz,
  moderation_reason    text,
  created_at           timestamptz NOT NULL DEFAULT now(),
  CHECK (
    (parent_comment_id IS NULL AND (liked_aspect IS NOT NULL OR improvable_aspect IS NOT NULL))
    OR (parent_comment_id IS NOT NULL AND reply_body IS NOT NULL)
  )
);
CREATE INDEX comments_part_idx ON comments (part_id, status, created_at);
CREATE INDEX comments_queue_idx ON comments (status, created_at) WHERE status = 'pending';

CREATE TABLE follows (
  account_id  uuid NOT NULL REFERENCES accounts (id) ON DELETE CASCADE,
  work_id     uuid NOT NULL REFERENCES works (id) ON DELETE CASCADE,
  notify      boolean NOT NULL DEFAULT true,
  created_at  timestamptz NOT NULL DEFAULT now(),
  PRIMARY KEY (account_id, work_id)
);

CREATE TABLE reading_list_items (
  account_id  uuid NOT NULL REFERENCES accounts (id) ON DELETE CASCADE,
  work_id     uuid NOT NULL REFERENCES works (id) ON DELETE CASCADE,
  added_at    timestamptz NOT NULL DEFAULT now(),
  PRIMARY KEY (account_id, work_id)
);

CREATE TABLE reports (
  id                   uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  reporter_account_id  uuid REFERENCES accounts (id),
  subject_type         text NOT NULL CHECK (subject_type IN ('part', 'comment', 'work', 'profile', 'critique')),
  subject_id           uuid NOT NULL,
  reason               text NOT NULL CHECK (reason IN (
                         'harmful_content', 'plagiarism', 'wrong_level', 'scripture_error',
                         'personal_data', 'harassment', 'vote_fraud', 'child_safety', 'other')),
  detail               text,
  status               text NOT NULL DEFAULT 'open' CHECK (status IN ('open', 'reviewing', 'actioned', 'dismissed')),
  handled_by           uuid REFERENCES accounts (id),
  handled_at           timestamptz,
  resolution_note      text,
  created_at           timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX reports_queue_idx ON reports (status, created_at);
CREATE INDEX reports_subject_idx ON reports (subject_type, subject_id);

-- Düzenli okur rozetleri
CREATE TABLE badges (
  code           text PRIMARY KEY,
  name_i18n      jsonb NOT NULL,
  tier           smallint NOT NULL,
  required_days  smallint NOT NULL,
  vote_weight    numeric(4, 3) NOT NULL DEFAULT 1
);

CREATE TABLE account_badges (
  account_id  uuid NOT NULL REFERENCES accounts (id) ON DELETE CASCADE,
  badge_code  text NOT NULL REFERENCES badges (code),
  season_id   uuid NOT NULL REFERENCES seasons (id),
  earned_at   timestamptz NOT NULL DEFAULT now(),
  PRIMARY KEY (account_id, badge_code, season_id)
);

CREATE TABLE reader_daily_activity (
  account_id      uuid NOT NULL REFERENCES accounts (id) ON DELETE CASCADE,
  activity_date   date NOT NULL,           -- programın saat dilimine göre gün
  active_seconds  integer NOT NULL DEFAULT 0,
  parts_read      integer NOT NULL DEFAULT 0,
  PRIMARY KEY (account_id, activity_date)
);

CREATE TABLE fraud_flags (
  id            uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  subject_type  text NOT NULL CHECK (subject_type IN ('vote', 'account', 'work', 'reading')),
  subject_id    uuid NOT NULL,
  work_id       uuid REFERENCES works (id),
  signal        text NOT NULL CHECK (signal IN ('same_device', 'same_network', 'burst', 'too_fast', 'campaign', 'automation', 'report')),
  score         numeric(4, 3),
  evidence      jsonb NOT NULL DEFAULT '{}',
  status        text NOT NULL DEFAULT 'open' CHECK (status IN ('open', 'confirmed', 'cleared')),
  author_involved boolean,                 -- yazarın bilgisi dahilinde mi
  reviewed_by   uuid REFERENCES accounts (id),
  reviewed_at   timestamptz,
  note          text,
  created_at    timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX fraud_flags_queue_idx ON fraud_flags (status, created_at);

-- ---------------------------------------------------------------------------
-- Sıralama ve listeler
-- ---------------------------------------------------------------------------
CREATE TABLE part_daily_stats (
  part_id            uuid NOT NULL REFERENCES work_parts (id) ON DELETE CASCADE,
  stat_date          date NOT NULL,
  verified_readers   integer NOT NULL DEFAULT 0,
  weighted_readers   numeric(12, 3) NOT NULL DEFAULT 0,
  vote_count         integer NOT NULL DEFAULT 0,
  vote_avg           numeric(5, 3),
  continuation_rate  numeric(5, 4),        -- önceki bölümü okuyanların bu bölümü okuma oranı
  PRIMARY KEY (part_id, stat_date)
);

CREATE TABLE work_daily_scores (
  work_id             uuid NOT NULL REFERENCES works (id) ON DELETE CASCADE,
  stat_date           date NOT NULL,
  formula_id          uuid NOT NULL REFERENCES ranking_formulas (id),
  read_score          numeric(8, 5) NOT NULL,
  vote_score          numeric(8, 5) NOT NULL,
  continuation_score  numeric(8, 5) NOT NULL,
  consistency_score   numeric(8, 5) NOT NULL,
  total_score         numeric(8, 5) NOT NULL,
  eligible            boolean NOT NULL,     -- 300 kelime, üç gün kuralı, yarışma dışı olmama
  inputs              jsonb NOT NULL,       -- yeniden hesaplama için girdiler
  PRIMARY KEY (work_id, stat_date)
);

CREATE TABLE daily_lists (
  id            uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  category_id   uuid NOT NULL REFERENCES categories (id) ON DELETE CASCADE,
  list_date     date NOT NULL,
  kind          text NOT NULL CHECK (kind IN ('top10', 'new_works', 'readers_discovery')),
  formula_id    uuid REFERENCES ranking_formulas (id),
  computed_at   timestamptz NOT NULL DEFAULT now(),
  published_at  timestamptz,
  UNIQUE (category_id, list_date, kind)
);

CREATE TABLE daily_list_entries (
  list_id   uuid NOT NULL REFERENCES daily_lists (id) ON DELETE CASCADE,
  rank      smallint NOT NULL,
  work_id   uuid NOT NULL REFERENCES works (id),
  score     numeric(8, 5),
  PRIMARY KEY (list_id, rank),
  UNIQUE (list_id, work_id)
);
