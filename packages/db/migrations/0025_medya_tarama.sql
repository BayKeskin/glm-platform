-- Medya: tarama bitmeden dosya yayına girmez. `ready` durumu yalnızca zararlı yazılım taramasından ve biçim
-- çözümlemesinden geçmiş dosyaya verilir; bunu kod değil veritabanı zorlar (yayın hattında atlatma yolu yok).
ALTER TABLE media_assets
  ADD COLUMN scanned_at timestamptz,
  ADD COLUMN scan_engine text;

CREATE FUNCTION require_scan_before_ready() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
  IF NEW.status = 'ready' AND NEW.kind IN ('image', 'video') AND NEW.scanned_at IS NULL THEN
    RAISE EXCEPTION 'media_not_scanned: dosya taranmadan hazır olamaz' USING ERRCODE = 'check_violation';
  END IF;
  RETURN NEW;
END $$;

CREATE TRIGGER media_assets_scan_gate
  BEFORE INSERT OR UPDATE OF status, scanned_at ON media_assets
  FOR EACH ROW EXECUTE FUNCTION require_scan_before_ready();

-- Okur görünümü de aynı koşulu arar (kemer ve pantolon): taranmamış dosya bölümde görünmez.
CREATE OR REPLACE VIEW reader_part_media AS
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
  AND m.status = 'ready'
  AND (m.kind = 'link' OR m.scanned_at IS NOT NULL);
