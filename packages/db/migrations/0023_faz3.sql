-- Dilim 12 (Faz 3): çeviri (G1), görsel ve video içerik (G2), eleştirmen yazısı (G4).

-- ---------------------------------------------------------------------------
-- G1. Çeviri
-- ---------------------------------------------------------------------------
-- Asıl yazarın izni: hedef diller ve makine çevirisi. İzin onay kaydına (content_licenses) bağlanır;
-- geri alınınca satır silinmez, `revoked_at` yazılır ve yazar yayımlanmış çeviriler için seçim yapar.
CREATE TABLE translation_grants (
  work_id              uuid PRIMARY KEY REFERENCES works (id) ON DELETE CASCADE,
  target_languages     text[] NOT NULL DEFAULT '{}',
  allow_machine        boolean NOT NULL DEFAULT false,
  license_id           uuid REFERENCES content_licenses (id),
  machine_license_id   uuid REFERENCES content_licenses (id),
  granted_at           timestamptz NOT NULL DEFAULT now(),
  revoked_at           timestamptz,
  on_revoke            text CHECK (on_revoke IN ('keep', 'remove')),
  CHECK (revoked_at IS NULL OR on_revoke IS NOT NULL)
);

-- Üstlenme: bir asıl eser ve dil için aynı anda tek etkin çevirmen. Çeviri ayrı bir `works` satırıdır
-- (`original_work_id`, `translator_account_id`).
CREATE TABLE translation_claims (
  id                    uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  original_work_id      uuid NOT NULL REFERENCES works (id) ON DELETE CASCADE,
  language_code         text NOT NULL REFERENCES languages (code),
  translator_account_id uuid NOT NULL REFERENCES accounts (id),
  translation_work_id   uuid NOT NULL REFERENCES works (id),
  machine               boolean NOT NULL DEFAULT false,
  status                text NOT NULL DEFAULT 'active' CHECK (status IN ('active', 'lapsed', 'released', 'revoked')),
  claimed_at            timestamptz NOT NULL DEFAULT now(),
  last_part_at          timestamptz,
  ended_at              timestamptz
);
CREATE UNIQUE INDEX translation_claims_active_idx
  ON translation_claims (original_work_id, language_code) WHERE status = 'active';
CREATE INDEX translation_claims_translator_idx ON translation_claims (translator_account_id, status);
CREATE UNIQUE INDEX translation_claims_work_idx ON translation_claims (translation_work_id);

-- Okur görünümü: yayımlanmış çeviriler (O-05 dil seçeneği). Makine çevirisi etiketiyle birlikte gelir.
CREATE VIEW reader_translations AS
SELECT
  w.original_work_id,
  w.id                      AS translation_work_id,
  w.language_code,
  w.title                   AS translation_title,
  w.is_machine_translation  AS machine,
  pr.pen_name               AS translator_pen_name,
  (SELECT count(*) FROM work_parts p WHERE p.work_id = w.id AND p.status = 'published') AS published_parts
FROM works w
JOIN profiles pr ON pr.account_id = w.translator_account_id
WHERE w.original_work_id IS NOT NULL
  AND w.status IN ('active', 'completed', 'incomplete')
  AND EXISTS (SELECT 1 FROM work_parts p WHERE p.work_id = w.id AND p.status = 'published');

-- Okur görünümü eser sayfasında asıl eser bağını da göstermek için bölüm görünümüne iki sütun eklenir.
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
  w.season_id,
  w.original_work_id,
  w.is_machine_translation
FROM work_parts p
JOIN part_revisions r ON r.id = p.published_revision_id
JOIN works w ON w.id = p.work_id
JOIN profiles pr ON pr.account_id = w.author_account_id
WHERE p.status = 'published'
  AND w.status IN ('active', 'completed', 'incomplete')
  AND w.section <> 'little_pens';

-- ---------------------------------------------------------------------------
-- G2. Görsel ve video
-- ---------------------------------------------------------------------------
-- Tür başına dosya kuralları: {"image": {"mime": [...], "maxBytes": n}, "video": {"mime": [...], "maxBytes": n, "maxSeconds": n}, "link": true}
-- Boşsa tür medya kabul etmez. Hedef ve sınır süreleri (denetim süresi) ayrı kalemlerdir.
ALTER TABLE genres
  ADD COLUMN media_rules jsonb,
  ADD COLUMN review_target_hours integer,
  ADD COLUMN review_limit_hours integer;

ALTER TABLE media_assets DROP CONSTRAINT media_assets_kind_check;
ALTER TABLE media_assets ADD CONSTRAINT media_assets_kind_check
  CHECK (kind IN ('image', 'video', 'audio', 'document', 'export', 'link'));
ALTER TABLE media_assets DROP CONSTRAINT media_assets_status_check;
ALTER TABLE media_assets ADD CONSTRAINT media_assets_status_check
  CHECK (status IN ('receiving', 'uploaded', 'processing', 'ready', 'rejected', 'failed', 'deleted'));
ALTER TABLE media_assets
  ADD COLUMN file_name            text,
  ADD COLUMN alt_text             text,
  ADD COLUMN external_url         text,
  ADD COLUMN third_party_declared boolean NOT NULL DEFAULT false,
  ADD COLUMN persons_declared     boolean NOT NULL DEFAULT false,
  ADD COLUMN received_bytes       bigint NOT NULL DEFAULT 0,
  ADD COLUMN failure_reason       text,
  ADD COLUMN sort_order           smallint NOT NULL DEFAULT 0,
  ADD COLUMN updated_at           timestamptz NOT NULL DEFAULT now(),
  ADD CONSTRAINT media_assets_link_check CHECK (kind <> 'link' OR external_url IS NOT NULL);

-- Bölüme eklenen medya taslak aşamasında değişebilir; gönderimde sürümün `part_media` satırlarına kopyalanır.
CREATE TABLE work_part_media (
  part_id     uuid NOT NULL REFERENCES work_parts (id) ON DELETE CASCADE,
  media_id    uuid NOT NULL REFERENCES media_assets (id),
  sort_order  smallint NOT NULL DEFAULT 0,
  caption     text,
  PRIMARY KEY (part_id, media_id)
);

-- Okur görünümü: yayımlanmış bölümün hazır medyası. Açıklama metni (erişilebilirlik) her zaman vardır.
CREATE VIEW reader_part_media AS
SELECT
  p.id           AS part_id,
  p.work_id,
  m.id           AS media_id,
  m.kind,
  m.mime_type,
  m.external_url,
  m.alt_text,
  pm.caption,
  pm.sort_order,
  m.width,
  m.height,
  m.duration_ms
FROM work_parts p
JOIN part_media pm ON pm.revision_id = p.published_revision_id
JOIN media_assets m ON m.id = pm.media_id
JOIN works w ON w.id = p.work_id
WHERE p.status = 'published'
  AND w.status IN ('active', 'completed', 'incomplete')
  AND m.status = 'ready';

-- ---------------------------------------------------------------------------
-- G4. Eleştirmen yazısı
-- ---------------------------------------------------------------------------
ALTER TABLE critiques
  ADD COLUMN review_note        text,
  ADD COLUMN reply_body         text,
  ADD COLUMN replied_at         timestamptz,
  ADD COLUMN submitted_at       timestamptz,
  ADD COLUMN updated_at         timestamptz NOT NULL DEFAULT now();
CREATE INDEX critiques_work_idx ON critiques (work_id, status);
CREATE INDEX critiques_critic_idx ON critiques (critic_account_id, status);

-- Yayımlanmış eleştiri geçmişi silinmez: kaldırma durum değişikliğidir (`removed`). Okur görünümü yalnızca
-- yayımlanmış, eseri okura açık ve sonucu ilan edilmiş (ya da yarışma dışı) eleştirileri taşır.
CREATE VIEW reader_critiques AS
SELECT
  c.id            AS critique_id,
  c.work_id,
  c.title,
  c.body,
  c.published_at,
  c.reply_body,
  c.replied_at,
  pr.pen_name     AS critic_pen_name
FROM critiques c
JOIN works w ON w.id = c.work_id
JOIN profiles pr ON pr.account_id = c.critic_account_id
JOIN accounts a ON a.id = w.author_account_id
WHERE c.status = 'published'
  AND w.status IN ('active', 'completed', 'incomplete')
  AND w.section <> 'little_pens'
  AND a.birth_date <= (now() - interval '18 years')::date
  AND (
    w.category_id IS NULL
    OR EXISTS (
      SELECT 1 FROM category_results r
      WHERE r.category_id = w.category_id AND r.announced_at IS NOT NULL AND r.announced_at <= now()
    )
  );

-- Asıl eser kaldırılır, geri çekilir ya da yarışmadan çıkarılırsa çevirileri de yayından kalkar (G1).
CREATE FUNCTION cascade_original_removal() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
  IF NEW.original_work_id IS NULL
     AND NEW.status IN ('removed', 'withdrawn', 'disqualified')
     AND OLD.status IS DISTINCT FROM NEW.status THEN
    UPDATE works SET status = 'removed'
     WHERE original_work_id = NEW.id AND status NOT IN ('removed', 'withdrawn');
    UPDATE translation_claims SET status = 'revoked', ended_at = now()
     WHERE original_work_id = NEW.id AND status = 'active';
  END IF;
  RETURN NEW;
END $$;
CREATE TRIGGER works_original_removal
  AFTER UPDATE OF status ON works
  FOR EACH ROW EXECUTE FUNCTION cascade_original_removal();
