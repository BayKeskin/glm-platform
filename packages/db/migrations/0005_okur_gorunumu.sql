-- Dilim 1 (Okuma): okur görünümü eser sayfası için dört sütun daha taşır; yapay zekâ beyanı okur görünümünde ayrı.
-- Görünümün mevcut sütunlarının sırası ve adları değişmez; yenileri sona eklenir.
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
  w.completed_at
FROM work_parts p
JOIN part_revisions r ON r.id = p.published_revision_id
JOIN works w ON w.id = p.work_id
JOIN profiles pr ON pr.account_id = w.author_account_id
WHERE p.status = 'published'
  AND w.status IN ('active', 'completed', 'incomplete');

-- Yalnızca okura açık eserlerin yapay zekâ beyanı
CREATE VIEW reader_ai_declarations AS
SELECT d.work_id, d.used_none, d.used_spellcheck, d.used_ideation, d.used_other, d.detail
FROM ai_declarations d
WHERE EXISTS (SELECT 1 FROM reader_parts rp WHERE rp.work_id = d.work_id);
