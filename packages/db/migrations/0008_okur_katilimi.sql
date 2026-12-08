-- Dilim 3 (Okur katılımı): oy, yorum, şikâyet, takip, kitaplık, yazar profili, arama, bildirim kuyruğu.

-- Okur görünümüne eserin sezonu eklenir (oylama dönemi ve arama süzgeci). Mevcut sütunların sırası değişmez.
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
  AND w.status IN ('active', 'completed', 'incomplete');

-- Yazar profili için okura açık alanlar. Gerçek ad, şehir, okul ve fotoğraf bu görünümde YOKTUR;
-- özgeçmiş yalnızca 18 yaş ve üstü hesaplarda dolu gelir (18 altında her zaman boş).
CREATE VIEW reader_profiles AS
SELECT
  pr.account_id,
  pr.pen_name,
  (date_part('year', age(a.birth_date)) >= 18) AS is_adult,
  CASE WHEN date_part('year', age(a.birth_date)) >= 18 THEN pr.bio END AS bio
FROM profiles pr
JOIN accounts a ON a.id = pr.account_id
WHERE a.status IN ('active', 'suspended');

-- Dallardaki basamaklar (Yazar Adayı, Tefrika Yazarı, Usta Şair). Süresi dolmuş statü görünmez.
CREATE VIEW reader_author_titles AS
SELECT ac.account_id, ac.craft_code, ac.rank, c.rank_titles_i18n
FROM account_crafts ac
JOIN crafts c ON c.code = ac.craft_code
WHERE ac.valid_until IS NULL OR ac.valid_until > now();

-- Bir okur bir bölüme tek (silinmemiş) yorum yazar; silince yeniden yazabilir.
CREATE UNIQUE INDEX comments_one_per_reader_idx
  ON comments (part_id, author_account_id)
  WHERE parent_comment_id IS NULL AND status <> 'removed';

-- Aynı içeriği aynı kişi ikinci kez şikâyet edemez (D5).
CREATE UNIQUE INDEX reports_once_idx
  ON reports (reporter_account_id, subject_type, subject_id)
  WHERE reporter_account_id IS NOT NULL;

-- Bildirim üretimi tekrar çalışsa da aynı bildirim iki kez yazılmaz (kuyruk, D6).
ALTER TABLE notifications ADD COLUMN dedupe_key text;
CREATE UNIQUE INDEX notifications_dedupe_idx
  ON notifications (account_id, kind, channel, dedupe_key)
  WHERE dedupe_key IS NOT NULL;
