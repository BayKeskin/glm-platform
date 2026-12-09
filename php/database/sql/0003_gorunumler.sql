-- Görünümler. Okur tarafı yalnızca reader_* (değişmez kural 2), hakem tarafı yalnızca judge_* kullanır.
-- NOW() bağlantının saat dilimine göredir; bağlantı +00:00'a sabittir, bütün zamanlar UTC'dir.

CREATE VIEW judge_blind_parts AS
SELECT b.blind_code, w.genre_code, w.level_code, w.title AS work_title, p.part_no, p.title AS part_title,
       r.body, r.word_count
FROM blind_codes b
JOIN works w ON w.id = b.work_id
JOIN work_parts p ON p.work_id = w.id AND p.status = 'published'
JOIN part_revisions r ON r.id = p.published_revision_id
WHERE w.status = 'completed';

CREATE VIEW judge_blind_citations AS
SELECT b.blind_code, p.part_no, c.match_status
FROM blind_codes b
JOIN works w ON w.id = b.work_id
JOIN work_parts p ON p.work_id = w.id AND p.status = 'published'
JOIN scripture_citations c ON c.revision_id = p.published_revision_id
WHERE w.status = 'completed';

CREATE VIEW editor_queue AS
SELECT s.id AS submission_id, s.kind, s.status, s.language_code, s.required_specialty, s.submitted_at, s.target_at,
       s.due_at, s.assigned_editor_id, w.id AS work_id, w.author_account_id, w.genre_code, w.level_code, w.section,
       p.part_no, r.word_count,
       (SELECT sr.flag FROM screening_reports sr WHERE sr.submission_id = s.id ORDER BY sr.created_at DESC LIMIT 1) AS flag
FROM submissions s
JOIN work_parts p ON p.id = s.part_id
JOIN works w ON w.id = p.work_id
JOIN part_revisions r ON r.id = s.revision_id
WHERE s.status IN ('queued_review', 'in_review');

CREATE VIEW reader_parts AS
SELECT p.id AS part_id, p.work_id, p.part_no, p.title AS part_title, p.is_final, p.published_at, r.body, r.word_count,
       w.title AS work_title, w.synopsis, w.genre_code, w.level_code, w.section, w.language_code, w.category_id,
       w.status AS work_status, pr.pen_name, w.author_account_id, w.is_noncompeting, w.is_serial, w.completed_at,
       w.season_id, w.original_work_id, w.is_machine_translation
FROM work_parts p
JOIN part_revisions r ON r.id = p.published_revision_id
JOIN works w ON w.id = p.work_id
JOIN profiles pr ON pr.account_id = w.author_account_id
WHERE p.status = 'published'
  AND w.status IN ('active', 'completed', 'incomplete')
  AND w.section <> 'little_pens';

CREATE VIEW reader_ai_declarations AS
SELECT d.work_id, d.used_none, d.used_spellcheck, d.used_ideation, d.used_other, d.detail
FROM ai_declarations d
WHERE EXISTS (SELECT 1 FROM reader_parts rp WHERE rp.work_id = d.work_id);

-- 18 yaş altında biyografi dönmez (değişmez kural 4).
CREATE VIEW reader_profiles AS
SELECT pr.account_id, pr.pen_name,
       (TIMESTAMPDIFF(YEAR, a.birth_date, UTC_DATE()) >= 18) AS is_adult,
       CASE WHEN TIMESTAMPDIFF(YEAR, a.birth_date, UTC_DATE()) >= 18 THEN pr.bio ELSE NULL END AS bio
FROM profiles pr
JOIN accounts a ON a.id = pr.account_id
WHERE a.status IN ('active', 'suspended');

CREATE VIEW reader_author_titles AS
SELECT ac.account_id, ac.craft_code, ac.`rank`, c.rank_titles_i18n
FROM account_crafts ac
JOIN crafts c ON c.code = ac.craft_code
WHERE ac.valid_until IS NULL OR ac.valid_until > NOW(6);

CREATE VIEW reader_category_results AS
SELECT r.category_id, r.season_id, r.announced_at, r.no_award, r.update_note, r.revision
FROM category_results r
WHERE r.announced_at IS NOT NULL AND r.announced_at <= NOW(6);

CREATE VIEW reader_awards AS
SELECT a.id AS award_id, a.season_id, s.season_year, a.category_id, c.genre_code, c.level_code, c.section,
       c.public_ranking, a.kind, a.work_id, w.title AS work_title, pr.pen_name, a.public_name, a.announced_at,
       a.promoted_from
FROM awards a
JOIN works w ON w.id = a.work_id
JOIN profiles pr ON pr.account_id = w.author_account_id
JOIN seasons s ON s.id = a.season_id
JOIN categories c ON c.id = a.category_id
WHERE a.revoked_at IS NULL AND a.announced_at IS NOT NULL AND a.announced_at <= NOW(6)
  AND w.status IN ('active', 'completed', 'incomplete');

CREATE VIEW reader_anthologies AS
SELECT a.id AS anthology_id, a.season_id, a.title, a.status, a.printed_at, i.sort_order, w.title AS work_title,
       COALESCE(i.display_name, pr.pen_name) AS display_name
FROM anthologies a
JOIN anthology_items i ON i.anthology_id = a.id AND i.status = 'licensed'
JOIN works w ON w.id = i.work_id
JOIN profiles pr ON pr.account_id = w.author_account_id
WHERE a.status IN ('exported', 'printed');

CREATE VIEW reader_little_pens AS
SELECT w.id AS work_id, w.title AS work_title, w.genre_code, w.language_code, e.child_pen_name, e.child_age,
       p.published_at, r.body
FROM works w
JOIN little_pen_entries e ON e.work_id = w.id
JOIN work_parts p ON p.work_id = w.id AND p.part_no = 1 AND p.status = 'published'
JOIN part_revisions r ON r.id = p.published_revision_id
WHERE w.section = 'little_pens' AND w.status IN ('active', 'completed');

CREATE VIEW reader_part_media AS
SELECT p.id AS part_id, p.work_id, m.id AS media_id, m.kind, m.mime_type, m.external_url, m.alt_text, pm.caption,
       pm.sort_order, m.width, m.height, m.duration_ms
FROM work_parts p
JOIN part_media pm ON pm.revision_id = p.published_revision_id
JOIN media_assets m ON m.id = pm.media_id
JOIN works w ON w.id = p.work_id
WHERE p.status = 'published' AND w.status IN ('active', 'completed', 'incomplete') AND m.status = 'ready'
  AND (m.kind = 'link' OR m.scanned_at IS NOT NULL);

CREATE VIEW reader_translations AS
SELECT w.original_work_id, w.id AS translation_work_id, w.language_code, w.title AS translation_title,
       w.is_machine_translation AS machine, pr.pen_name AS translator_pen_name,
       (SELECT COUNT(*) FROM work_parts p WHERE p.work_id = w.id AND p.status = 'published') AS published_parts
FROM works w
JOIN profiles pr ON pr.account_id = w.translator_account_id
WHERE w.original_work_id IS NOT NULL AND w.status IN ('active', 'completed', 'incomplete')
  AND EXISTS (SELECT 1 FROM work_parts p WHERE p.work_id = w.id AND p.status = 'published');

CREATE VIEW reader_critiques AS
SELECT c.id AS critique_id, c.work_id, c.title, c.body, c.published_at, c.reply_body, c.replied_at,
       pr.pen_name AS critic_pen_name
FROM critiques c
JOIN works w ON w.id = c.work_id
JOIN profiles pr ON pr.account_id = c.critic_account_id
JOIN accounts a ON a.id = w.author_account_id
WHERE c.status = 'published' AND w.status IN ('active', 'completed', 'incomplete') AND w.section <> 'little_pens'
  AND a.birth_date <= DATE(NOW(6) - INTERVAL 18 YEAR)
  AND (w.category_id IS NULL OR EXISTS (
    SELECT 1 FROM category_results r
    WHERE r.category_id = w.category_id AND r.announced_at IS NOT NULL AND r.announced_at <= NOW(6)));

CREATE VIEW reader_work_contributors AS
SELECT c.work_id, c.account_id, p.pen_name, c.role_code, c.is_lead
FROM work_contributors c
JOIN profiles p ON p.account_id = c.account_id
JOIN accounts a ON a.id = c.account_id
WHERE c.status = 'accepted' AND c.shares_locked_at IS NOT NULL AND a.status IN ('active', 'suspended');
