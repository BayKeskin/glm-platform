-- Dilim 10 güvenlik gözden geçirmesi.

-- O-15 / O-12: yayından kaldırılmış ya da yazarınca geri çekilmiş eserin ödülü okura görünmez (ad ve eser adı
-- herkese açık listede kalmasın). Ödül kaydı K-11'de durur; geri alma kurul kararıyla yapılır (E6).
-- Yarışmadan çıkarılan eserin ödülü çıkarma anında yeniden türetilir; görünüm onu da ayrıca süzer.
CREATE OR REPLACE VIEW reader_awards AS
SELECT
  a.id            AS award_id,
  a.season_id,
  s.season_year,
  a.category_id,
  c.genre_code,
  c.level_code,
  c.section,
  c.public_ranking,
  a.kind,
  a.work_id,
  w.title         AS work_title,
  pr.pen_name,
  a.public_name,
  a.announced_at,
  a.promoted_from
FROM awards a
JOIN works w ON w.id = a.work_id
JOIN profiles pr ON pr.account_id = w.author_account_id
JOIN seasons s ON s.id = a.season_id
JOIN categories c ON c.id = a.category_id
WHERE a.revoked_at IS NULL
  AND a.announced_at IS NOT NULL
  AND a.announced_at <= now()
  AND w.status IN ('active', 'completed', 'incomplete');
