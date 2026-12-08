-- Bölüm 2/4: program, sezon, rol, eser, bölüm

-- ---------------------------------------------------------------------------
-- Program ve sezon
-- ---------------------------------------------------------------------------
CREATE TABLE programs (
  id                uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  slug              text NOT NULL UNIQUE,              -- 'tefrika'
  name_i18n         jsonb NOT NULL,
  organizer         text NOT NULL,                     -- 'Ufka Yolculuk'
  region_code       char(2) REFERENCES regions (code), -- boşsa küresel
  default_language  text NOT NULL REFERENCES languages (code),
  timezone          text NOT NULL,                     -- "gün" sınırı bu saat dilimine göre
  created_at        timestamptz NOT NULL DEFAULT now()
);

CREATE TYPE season_status AS ENUM (
  'draft',       -- hazırlanıyor
  'announced',   -- tema ilan edildi
  'writing',     -- yazım dönemi
  'completion',  -- yalnızca son bölümler kabul edilir
  'reading',     -- okur dönemi
  'judging',     -- hakem değerlendirmesi
  'results',     -- sonuçlar ilan edildi, itiraz süresi
  'archived'
);

CREATE TABLE seasons (
  id                  uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  program_id          uuid NOT NULL REFERENCES programs (id),
  season_year         smallint NOT NULL,
  name_i18n           jsonb NOT NULL,
  status              season_status NOT NULL DEFAULT 'draft',
  announce_at         timestamptz,
  writing_starts_at   timestamptz,
  writing_ends_at     timestamptz,
  completion_ends_at  timestamptz,
  reading_ends_at     timestamptz,
  judging_ends_at     timestamptz,
  results_at          timestamptz,
  appeal_days         smallint NOT NULL DEFAULT 7,
  -- Kurallar: haftalık ara hakkı, üst üste kaçırılabilecek gün, yaşa göre yazım sıklığı,
  -- düzeltme süresi, denetim hedef ve sınır süreleri, katılım sınırı, düzenlilik ek puanı
  rules               jsonb NOT NULL DEFAULT '{}',
  rules_locked_at     timestamptz,                     -- yazım dönemi başlayınca kilitlenir
  UNIQUE (program_id, season_year)
);

CREATE TABLE themes (
  id             uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  season_id      uuid NOT NULL REFERENCES seasons (id) ON DELETE CASCADE,
  language_code  text NOT NULL REFERENCES languages (code),
  title          text NOT NULL,
  body           text NOT NULL,
  approved_by    uuid REFERENCES accounts (id),        -- ilmî ekip onayı
  approved_at    timestamptz,
  UNIQUE (season_id, language_code)
);

-- ---------------------------------------------------------------------------
-- Dallar, basamaklar ve görevler
-- ---------------------------------------------------------------------------
CREATE TABLE crafts (
  code              text PRIMARY KEY,   -- writer, poet, illustrator, screenwriter, copywriter, director, translator
  name_i18n         jsonb NOT NULL,     -- {"tr": "Yazar"}
  rank_titles_i18n  jsonb NOT NULL,     -- {"tr": {"candidate": "Yazar Adayı", "producer": "Yazar", "master": "Usta Yazar"}}
  is_open           boolean NOT NULL DEFAULT false
);

CREATE TYPE craft_rank AS ENUM ('candidate', 'producer', 'master');

CREATE TABLE account_crafts (
  account_id   uuid NOT NULL REFERENCES accounts (id) ON DELETE CASCADE,
  craft_code   text NOT NULL REFERENCES crafts (code),
  rank         craft_rank NOT NULL DEFAULT 'candidate',
  granted_at   timestamptz NOT NULL DEFAULT now(),
  granted_by   uuid REFERENCES accounts (id),
  valid_until  timestamptz,             -- "Tefrika Yazarı" statüsü her yıl yenilenir
  PRIMARY KEY (account_id, craft_code)
);

CREATE TYPE application_status AS ENUM ('submitted', 'under_review', 'approved', 'rejected', 'withdrawn');

-- Yazarlar Bölümü başvurusu ve basamak terfi başvurusu
CREATE TABLE rank_applications (
  id             uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  account_id     uuid NOT NULL REFERENCES accounts (id) ON DELETE CASCADE,
  craft_code     text NOT NULL REFERENCES crafts (code),
  target_rank    craft_rank NOT NULL,
  season_id      uuid REFERENCES seasons (id),
  resume_text    text NOT NULL,
  sample_text    text,
  sample_media_id uuid,
  publications   jsonb NOT NULL DEFAULT '[]',  -- yayımlanmış eserler ya da eğitim bilgisi
  status         application_status NOT NULL DEFAULT 'submitted',
  decided_by     uuid REFERENCES accounts (id),
  decided_at     timestamptz,
  decision_note  text,
  created_at     timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX rank_applications_status_idx ON rank_applications (status, created_at);

CREATE TYPE staff_role AS ENUM (
  'ustad', 'coordinator', 'editor', 'board_member', 'applications_board',
  'judge', 'critic', 'comment_moderator', 'data_officer',
  'safeguarding_officer', 'legal_officer', 'mentor', 'translator_reviewer'
);

CREATE TABLE staff_roles (
  id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  account_id      uuid NOT NULL REFERENCES accounts (id) ON DELETE CASCADE,
  role            staff_role NOT NULL,
  program_id      uuid REFERENCES programs (id),   -- kapsam: boşsa bütün programlar
  season_id       uuid REFERENCES seasons (id),
  language_code   text REFERENCES languages (code),
  craft_code      text REFERENCES crafts (code),   -- Üstad için dal kapsamı
  specialties     text[] NOT NULL DEFAULT '{}',    -- theology, pedagogy, literature, genre:poetry ...
  valid_from      timestamptz NOT NULL DEFAULT now(),
  valid_until     timestamptz,
  granted_by      uuid REFERENCES accounts (id),
  revoked_at      timestamptz,
  revoke_reason   text
);
CREATE INDEX staff_roles_account_idx ON staff_roles (account_id) WHERE revoked_at IS NULL;
CREATE INDEX staff_roles_role_idx ON staff_roles (role, season_id) WHERE revoked_at IS NULL;

-- Editör ve hakemlerin çıkar çatışması beyanları
CREATE TABLE conflict_declarations (
  id                   uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  declarer_account_id  uuid NOT NULL REFERENCES accounts (id) ON DELETE CASCADE,
  subject_account_id   uuid REFERENCES accounts (id),   -- boşsa "çatışmam yok" genel beyanı
  season_id            uuid REFERENCES seasons (id),
  reason               text NOT NULL CHECK (reason IN ('none', 'kinship', 'student', 'business', 'friendship', 'other')),
  declared_at          timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX conflict_declarations_idx ON conflict_declarations (declarer_account_id, subject_account_id);

CREATE TABLE editor_shifts (
  id             uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  account_id     uuid NOT NULL REFERENCES accounts (id) ON DELETE CASCADE,
  language_code  text NOT NULL REFERENCES languages (code),
  starts_at      timestamptz NOT NULL,
  ends_at        timestamptz NOT NULL,
  CHECK (ends_at > starts_at)
);
CREATE INDEX editor_shifts_time_idx ON editor_shifts (language_code, starts_at, ends_at);

-- ---------------------------------------------------------------------------
-- Tür, düzey, kategori
-- ---------------------------------------------------------------------------
CREATE TABLE genres (
  code            text PRIMARY KEY,   -- story, essay, poem, letter, question, screenplay, play, comic, short_film ...
  name_i18n       jsonb NOT NULL,
  craft_code      text NOT NULL REFERENCES crafts (code),
  publish_mode    text NOT NULL CHECK (publish_mode IN ('single', 'serial')),
  editor_mode     text NOT NULL CHECK (editor_mode IN ('prose', 'poetry', 'script', 'visual', 'video')),
  min_words       integer,
  max_words       integer,
  max_lines       integer,            -- şiir: toplam 100 dize
  max_pieces      smallint,           -- şiir: en fazla 3 şiir
  max_pages       smallint,           -- senaryo: en fazla 15 sayfa
  min_part_words  integer,            -- bölümlü türlerde listeye girme alt sınırı (300)
  requires_media  boolean NOT NULL DEFAULT false
);

CREATE TABLE levels (
  code            text PRIMARY KEY,   -- primary, middle, high, adult
  name_i18n       jsonb NOT NULL,
  reader_min_age  smallint NOT NULL,
  reader_max_age  smallint,
  sort_order      smallint NOT NULL,
  content_rules   text                -- düzeyin içerik ölçüsü (editör ve ön tarama için)
);

CREATE TYPE work_section AS ENUM ('authors', 'everyone', 'little_pens');  -- Yazarlar Bölümü, Herkesin Kalemi, Küçük Kalemler

-- Sıralama, ödül ve hakemliğin birimi: tür x düzey x bölüm x dil
CREATE TABLE categories (
  id               uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  season_id        uuid NOT NULL REFERENCES seasons (id) ON DELETE CASCADE,
  genre_code       text NOT NULL REFERENCES genres (code),
  level_code       text NOT NULL REFERENCES levels (code),
  section          work_section NOT NULL,
  language_code    text NOT NULL REFERENCES languages (code),
  is_open          boolean NOT NULL DEFAULT false,
  judge_weight     numeric(4, 3) NOT NULL,     -- hikâye: 0.500; diğer, Yazarlar: 0.700; diğer, Herkesin Kalemi: 0.600
  reader_weight    numeric(4, 3) NOT NULL,
  min_votes        integer NOT NULL DEFAULT 1, -- okur ortalaması için en az oy sayısı
  max_votes_per_reader smallint,               -- tek parça türlerde okur başına en fazla 10 eser
  public_ranking   boolean NOT NULL DEFAULT true, -- çocuk kategorilerinde yalnızca ilk 3 duyurulur
  UNIQUE (season_id, genre_code, level_code, section, language_code),
  CHECK (judge_weight + reader_weight = 1)
);

CREATE TABLE ranking_formulas (
  id                   uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  season_id            uuid NOT NULL REFERENCES seasons (id) ON DELETE CASCADE,
  version              smallint NOT NULL,
  w_verified_reads     numeric(4, 3) NOT NULL,  -- 0.350
  w_votes              numeric(4, 3) NOT NULL,  -- 0.350
  w_continuation       numeric(4, 3) NOT NULL,  -- 0.200
  w_consistency        numeric(4, 3) NOT NULL,  -- 0.100
  lookback_days        smallint NOT NULL DEFAULT 7,
  params               jsonb NOT NULL DEFAULT '{}', -- rozet ağırlıkları, 10-13 yaş beğeni ağırlığı vb.
  locked_at            timestamptz,
  UNIQUE (season_id, version)
);

-- Kesinti ya da bakım nedeniyle "sayılmayan gün": üç gün kuralı ve süreklilik puanında yok sayılır
CREATE TABLE season_excluded_days (
  season_id    uuid NOT NULL REFERENCES seasons (id) ON DELETE CASCADE,
  excluded_on  date NOT NULL,          -- programın saat dilimine göre gün
  reason       text NOT NULL,
  marked_by    uuid NOT NULL REFERENCES accounts (id),
  marked_at    timestamptz NOT NULL DEFAULT now(),
  PRIMARY KEY (season_id, excluded_on)
);

-- ---------------------------------------------------------------------------
-- Medya
-- ---------------------------------------------------------------------------
CREATE TABLE media_assets (
  id                uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  owner_account_id  uuid REFERENCES accounts (id),
  kind              text NOT NULL CHECK (kind IN ('image', 'video', 'audio', 'document', 'export')),
  storage_key       text NOT NULL UNIQUE,
  mime_type         text NOT NULL,
  byte_size         bigint NOT NULL,
  width             integer,
  height            integer,
  duration_ms       integer,
  checksum          text NOT NULL,
  status            text NOT NULL DEFAULT 'uploaded' CHECK (status IN ('uploaded', 'processing', 'ready', 'rejected', 'deleted')),
  created_at        timestamptz NOT NULL DEFAULT now()
);

ALTER TABLE profiles
  ADD CONSTRAINT profiles_avatar_fk FOREIGN KEY (avatar_media_id) REFERENCES media_assets (id);
ALTER TABLE rank_applications
  ADD CONSTRAINT rank_applications_sample_fk FOREIGN KEY (sample_media_id) REFERENCES media_assets (id);

-- Tema sayfası kaynakları: ayet ve hadis seçkisi, yazım rehberi, örnek metin, örnek soru
CREATE TABLE theme_resources (
  id          uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  theme_id    uuid NOT NULL REFERENCES themes (id) ON DELETE CASCADE,
  kind        text NOT NULL CHECK (kind IN ('verse', 'hadith', 'writing_guide', 'sample_text', 'sample_question', 'common_mistakes')),
  genre_code  text REFERENCES genres (code),
  level_code  text REFERENCES levels (code),
  title       text NOT NULL,
  body        text NOT NULL,
  media_id    uuid REFERENCES media_assets (id),
  sort_order  smallint NOT NULL DEFAULT 0
);

-- ---------------------------------------------------------------------------
-- Eser ve bölüm
-- ---------------------------------------------------------------------------
CREATE TYPE work_status AS ENUM (
  'draft',         -- başlatıldı, henüz yayımlanmış bölümü yok
  'active',        -- en az bir bölümü yayında, devam ediyor
  'completed',     -- son bölüm yayımlandı; ödüle aday
  'incomplete',    -- dönem bitti, tamamlanmadı; okunur ama ödül dışı
  'withdrawn',     -- yazar geri çekti
  'removed',       -- yayından kaldırıldı
  'disqualified'   -- yarışmadan çıkarıldı (intihal, beyan edilmemiş yapay zekâ, hile)
);

CREATE TABLE works (
  id                 uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  author_account_id  uuid NOT NULL REFERENCES accounts (id),
  submitted_by_account_id uuid REFERENCES accounts (id),  -- Küçük Kalemler: öğretmen ya da veli
  institution_id     uuid REFERENCES institutions (id),
  season_id          uuid REFERENCES seasons (id),        -- boşsa program dışı eser
  category_id        uuid REFERENCES categories (id),
  genre_code         text NOT NULL REFERENCES genres (code),
  level_code         text NOT NULL REFERENCES levels (code),
  section            work_section NOT NULL,
  language_code      text NOT NULL REFERENCES languages (code),
  is_serial          boolean NOT NULL,                    -- genres.publish_mode = 'serial'
  title              text NOT NULL,
  synopsis           text,                                -- en fazla 100 kelime
  estimated_parts    smallint,
  status             work_status NOT NULL DEFAULT 'draft',
  is_noncompeting    boolean NOT NULL DEFAULT false,      -- yarışma dışı
  listed             boolean NOT NULL DEFAULT true,       -- üç gün kuralı: false ise günlük listeye girmez
  original_work_id   uuid REFERENCES works (id),          -- çeviri ise aslı
  translator_account_id uuid REFERENCES accounts (id),
  is_machine_translation boolean NOT NULL DEFAULT false,
  cover_media_id     uuid REFERENCES media_assets (id),
  first_published_at timestamptz,
  completed_at       timestamptz,
  withdrawn_at       timestamptz,
  created_at         timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX works_author_idx ON works (author_account_id);
CREATE INDEX works_category_idx ON works (category_id, status);
-- Katılım sınırı: sezon başına bir bölümlü eser ve bir tek parça eser
CREATE UNIQUE INDEX works_participation_limit_idx
  ON works (author_account_id, season_id, is_serial)
  WHERE season_id IS NOT NULL
    AND original_work_id IS NULL
    AND NOT is_noncompeting
    AND status IN ('active', 'completed', 'incomplete');

CREATE TABLE ai_declarations (
  work_id      uuid PRIMARY KEY REFERENCES works (id) ON DELETE CASCADE,
  used_none    boolean NOT NULL DEFAULT true,
  used_spellcheck boolean NOT NULL DEFAULT false,
  used_ideation   boolean NOT NULL DEFAULT false,
  used_other      boolean NOT NULL DEFAULT false,
  detail       text,
  declared_at  timestamptz NOT NULL DEFAULT now(),
  updated_at   timestamptz NOT NULL DEFAULT now()
);

CREATE TYPE part_status AS ENUM (
  'draft',              -- taslak
  'scheduled',          -- ileri tarihli gönderim bekliyor
  'submitted',          -- gönderildi, ön tarama kuyruğunda
  'screening',          -- ön taramada
  'in_review',          -- editör kuyruğunda ya da incelemede
  'changes_requested',  -- düzeltme istendi
  'at_board',           -- yayın kurulunda
  'published',
  'rejected',
  'unpublished'         -- yayından kaldırıldı
);

CREATE TABLE work_parts (
  id                     uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  work_id                uuid NOT NULL REFERENCES works (id) ON DELETE CASCADE,
  part_no                integer NOT NULL,              -- tek parça eserde 1
  title                  text,
  is_final               boolean NOT NULL DEFAULT false, -- "son bölüm"
  status                 part_status NOT NULL DEFAULT 'draft',
  draft_body             jsonb,                         -- otomatik kaydedilen çalışma kopyası
  draft_saved_at         timestamptz,
  published_revision_id  uuid,                          -- okurun gördüğü sürüm; part_revisions'a bağ aşağıda
  scheduled_for          timestamptz,
  first_submitted_at     timestamptz,                   -- günlük listede esas alınan gönderim saati
  published_at           timestamptz,
  typo_fix_until         timestamptz,                   -- yayından sonraki 24 saat
  unpublished_at         timestamptz,
  unpublish_reason       text,
  created_at             timestamptz NOT NULL DEFAULT now(),
  UNIQUE (work_id, part_no)
);
CREATE INDEX work_parts_status_idx ON work_parts (status);
CREATE INDEX work_parts_scheduled_idx ON work_parts (scheduled_for) WHERE status = 'scheduled';

-- Gönderilen her sürüm değiştirilemez kayıttır
CREATE TABLE part_revisions (
  id            uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  part_id       uuid NOT NULL REFERENCES work_parts (id) ON DELETE CASCADE,
  revision_no   integer NOT NULL,
  kind          text NOT NULL CHECK (kind IN ('original', 'resubmission', 'typo_fix')),
  body          jsonb NOT NULL,       -- yapılandırılmış belge
  body_text     text NOT NULL,        -- arama ve tarama için düz metin
  word_count    integer NOT NULL,
  line_count    integer,
  page_count    smallint,
  content_hash  text NOT NULL,
  created_by    uuid NOT NULL REFERENCES accounts (id),
  created_at    timestamptz NOT NULL DEFAULT now(),
  UNIQUE (part_id, revision_no)
);

ALTER TABLE work_parts
  ADD CONSTRAINT work_parts_published_revision_fk
  FOREIGN KEY (published_revision_id) REFERENCES part_revisions (id);

CREATE TABLE part_media (
  revision_id  uuid NOT NULL REFERENCES part_revisions (id) ON DELETE CASCADE,
  media_id     uuid NOT NULL REFERENCES media_assets (id),
  sort_order   smallint NOT NULL DEFAULT 0,
  caption      text,
  PRIMARY KEY (revision_id, media_id)
);

-- ---------------------------------------------------------------------------
-- Ayet ve hadis kaynakları
-- ---------------------------------------------------------------------------
CREATE TABLE scripture_sources (
  id             uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  kind           text NOT NULL CHECK (kind IN ('quran', 'hadith')),
  ref_label      text NOT NULL,        -- 'Bakara 2:255' ya da 'Buhârî, Îmân 1'
  language_code  text NOT NULL REFERENCES languages (code),
  content_text   text NOT NULL,
  translation_source text,             -- meal ya da çeviri kaynağı
  authenticity   text,                 -- hadis için sıhhat notu
  verified_by    uuid REFERENCES accounts (id),
  verified_at    timestamptz,
  UNIQUE (kind, ref_label, language_code, translation_source)
);

CREATE TABLE scripture_citations (
  id            uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  revision_id   uuid NOT NULL REFERENCES part_revisions (id) ON DELETE CASCADE,
  source_id     uuid REFERENCES scripture_sources (id),  -- yazar kaynaktan seçtiyse
  quoted_text   text NOT NULL,
  cited_ref     text,                                    -- yazarın yazdığı kaynak
  origin        text NOT NULL CHECK (origin IN ('author_block', 'detected')),
  match_status  text NOT NULL DEFAULT 'unverified' CHECK (match_status IN ('matched', 'altered', 'unverified', 'not_found')),
  position_no   integer NOT NULL
);
CREATE INDEX scripture_citations_revision_idx ON scripture_citations (revision_id);

-- ---------------------------------------------------------------------------
-- Kullanım izinleri (telif)
-- ---------------------------------------------------------------------------
CREATE TABLE content_licenses (
  id           uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  work_id      uuid NOT NULL REFERENCES works (id) ON DELETE CASCADE,
  kind         text NOT NULL CHECK (kind IN ('platform', 'anthology', 'question_reuse', 'translation', 'machine_translation')),
  consent_id   uuid NOT NULL REFERENCES consents (id),
  granted_at   timestamptz NOT NULL DEFAULT now(),
  revoked_at   timestamptz
);
CREATE INDEX content_licenses_work_idx ON content_licenses (work_id, kind);
