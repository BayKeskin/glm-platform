-- Veritabanı kuralları (tetikleyiciler). Değişmez kural 1 (denetimsiz yayın yok), 3 (değiştirilemez kayıtlar),
-- 4 (18 altı gerçek ad), 6 (kilitli kurallar), 8 (editör-hakem ayrımı) burada korunur; kodda atlatma yolu yazılmaz.
--
-- PostgreSQL'den farklar:
-- - Hatalar SQLSTATE '45000' ile döner; ileti "kod: açıklama" biçimindedir (uygulama kodu ileti önekinden tanır).
-- - "INSERT OR UPDATE" tetikleyicileri ikiye bölünür; "UPDATE OF sütun" koşulu gövdede denetlenir.
-- - qlm.allow_contributor_change oturum ayarı yerine @qlm_allow_contributor_change = 'on' kullanılır.
-- - works_original_removal (özgün eser kaldırılınca çevirileri kaldır) MySQL'de aynı tabloyu güncelleyemediği
--   için uygulamadadır: App\Modules\Works\WorkStatus::cascadeOriginalRemoval().
-- - FK eylemli sütuna bağlı ve dizi içeren CHECK kısıtları burada tetikleyiciyle korunur.

DELIMITER $$

-- Değiştirilemez kayıtlar
CREATE TRIGGER part_revisions_immutable BEFORE UPDATE ON part_revisions FOR EACH ROW
BEGIN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'immutable: part_revisions tablosundaki kayıtlar değiştirilemez';
END$$
CREATE TRIGGER audit_log_immutable_u BEFORE UPDATE ON audit_log FOR EACH ROW
BEGIN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'immutable: audit_log tablosundaki kayıtlar değiştirilemez';
END$$
CREATE TRIGGER audit_log_immutable_d BEFORE DELETE ON audit_log FOR EACH ROW
BEGIN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'immutable: audit_log tablosundaki kayıtlar değiştirilemez';
END$$
CREATE TRIGGER review_decisions_immutable_u BEFORE UPDATE ON review_decisions FOR EACH ROW
BEGIN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'immutable: review_decisions tablosundaki kayıtlar değiştirilemez';
END$$
CREATE TRIGGER review_decisions_immutable_d BEFORE DELETE ON review_decisions FOR EACH ROW
BEGIN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'immutable: review_decisions tablosundaki kayıtlar değiştirilemez';
END$$
CREATE TRIGGER legal_documents_immutable BEFORE UPDATE ON legal_documents FOR EACH ROW
BEGIN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'immutable: legal_documents tablosundaki kayıtlar değiştirilemez';
END$$

-- Yayın kararı olmayan sürüm yayımlanamaz (değişmez kural 1)
CREATE TRIGGER work_parts_require_decision_i BEFORE INSERT ON work_parts FOR EACH ROW
BEGIN
  IF NEW.status = 'published' AND (NEW.published_revision_id IS NULL OR NOT EXISTS (
       SELECT 1 FROM submissions s JOIN review_decisions d ON d.submission_id = s.id
       WHERE s.revision_id = NEW.published_revision_id AND d.outcome IN ('publish', 'change_level'))) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'publish_without_decision: Yayın kararı olmayan sürüm yayımlanamaz';
  END IF;
END$$
CREATE TRIGGER work_parts_require_decision_u BEFORE UPDATE ON work_parts FOR EACH ROW
BEGIN
  IF (NOT (NEW.status <=> OLD.status) OR NOT (NEW.published_revision_id <=> OLD.published_revision_id))
     AND NEW.status = 'published' AND (NEW.published_revision_id IS NULL OR NOT EXISTS (
       SELECT 1 FROM submissions s JOIN review_decisions d ON d.submission_id = s.id
       WHERE s.revision_id = NEW.published_revision_id AND d.outcome IN ('publish', 'change_level'))) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'publish_without_decision: Yayın kararı olmayan sürüm yayımlanamaz';
  END IF;
END$$

-- Editör ile hakem aynı sezonda aynı kişi olamaz (değişmez kural 8)
CREATE TRIGGER staff_roles_editor_judge_i BEFORE INSERT ON staff_roles FOR EACH ROW
BEGIN
  IF NEW.role IN ('editor', 'judge') AND NEW.revoked_at IS NULL AND EXISTS (
       SELECT 1 FROM staff_roles r
       WHERE r.account_id = NEW.account_id AND r.id <> NEW.id AND r.revoked_at IS NULL
         AND r.role IN ('editor', 'judge') AND r.role <> NEW.role
         AND (r.season_id IS NULL OR NEW.season_id IS NULL OR r.season_id = NEW.season_id)) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'editor_judge_overlap: Aynı sezonda yayın editörü ile hakem görevi birlikte verilemez';
  END IF;
END$$
CREATE TRIGGER staff_roles_editor_judge_u BEFORE UPDATE ON staff_roles FOR EACH ROW
BEGIN
  IF NEW.role IN ('editor', 'judge') AND NEW.revoked_at IS NULL AND EXISTS (
       SELECT 1 FROM staff_roles r
       WHERE r.account_id = NEW.account_id AND r.id <> NEW.id AND r.revoked_at IS NULL
         AND r.role IN ('editor', 'judge') AND r.role <> NEW.role
         AND (r.season_id IS NULL OR NEW.season_id IS NULL OR r.season_id = NEW.season_id)) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'editor_judge_overlap: Aynı sezonda yayın editörü ile hakem görevi birlikte verilemez';
  END IF;
END$$

-- 18 yaş altında gerçek ad tutulmaz ve gösterilmez (değişmez kural 4)
CREATE TRIGGER profiles_minor_real_name_i BEFORE INSERT ON profiles FOR EACH ROW
BEGIN
  IF (NEW.real_name IS NOT NULL OR NEW.show_real_name) AND EXISTS (
       SELECT 1 FROM accounts a WHERE a.id = NEW.account_id AND a.birth_date > (UTC_DATE() - INTERVAL 18 YEAR)) THEN
    SET NEW.real_name = NULL;
    SET NEW.show_real_name = FALSE;
  END IF;
END$$
CREATE TRIGGER profiles_minor_real_name_u BEFORE UPDATE ON profiles FOR EACH ROW
BEGIN
  IF (NOT (NEW.real_name <=> OLD.real_name) OR NOT (NEW.show_real_name <=> OLD.show_real_name))
     AND (NEW.real_name IS NOT NULL OR NEW.show_real_name) AND EXISTS (
       SELECT 1 FROM accounts a WHERE a.id = NEW.account_id AND a.birth_date > (UTC_DATE() - INTERVAL 18 YEAR)) THEN
    SET NEW.real_name = NULL;
    SET NEW.show_real_name = FALSE;
  END IF;
END$$

-- Kilitli sezon kuralları ve liste formülü değişmez (değişmez kural 6)
CREATE TRIGGER seasons_rules_locked BEFORE UPDATE ON seasons FOR EACH ROW
BEGIN
  IF OLD.rules_locked_at IS NOT NULL
     AND (NOT (NEW.rules <=> OLD.rules) OR NOT (NEW.rules_locked_at <=> OLD.rules_locked_at)) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'season_rules_locked: Kilitli sezonun kuralları değiştirilemez';
  END IF;
END$$
CREATE TRIGGER ranking_formulas_locked_u BEFORE UPDATE ON ranking_formulas FOR EACH ROW
BEGIN
  IF OLD.locked_at IS NOT NULL THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'formula_locked: Kilitli formül değiştirilemez';
  END IF;
END$$
CREATE TRIGGER ranking_formulas_locked_d BEFORE DELETE ON ranking_formulas FOR EACH ROW
BEGIN
  IF OLD.locked_at IS NOT NULL THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'formula_locked: Kilitli formül değiştirilemez';
  END IF;
END$$

-- Ağır yaptırım yalnızca sonuçlanmış kurul kararıyla
CREATE TRIGGER sanctions_board_required BEFORE INSERT ON sanctions FOR EACH ROW
BEGIN
  IF NEW.kind IN ('disqualification', 'next_season_ban', 'award_revoked') AND (NEW.board_case_id IS NULL
     OR NOT EXISTS (SELECT 1 FROM board_cases c WHERE c.id = NEW.board_case_id AND c.status = 'decided')) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'board_required: Bu yaptırım yalnızca sonuçlanmış bir kurul kararıyla uygulanır';
  END IF;
END$$

-- Kilitli hakem puanı değişmez ve silinmez
CREATE TRIGGER judge_scores_locked_u BEFORE UPDATE ON judge_scores FOR EACH ROW
BEGIN
  IF OLD.locked_at IS NOT NULL AND NOT (
       NEW.theme_fit <=> OLD.theme_fit AND NEW.accuracy <=> OLD.accuracy AND NEW.literary_value <=> OLD.literary_value
       AND NEW.originality <=> OLD.originality AND NEW.reader_impact <=> OLD.reader_impact
       AND NEW.weighted_total <=> OLD.weighted_total AND NEW.serious_accuracy_error <=> OLD.serious_accuracy_error
       AND NEW.accuracy_error_note <=> OLD.accuracy_error_note AND NEW.rationale <=> OLD.rationale
       AND NEW.share_with_author <=> OLD.share_with_author) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'score_locked: Kilitli hakem puanı değiştirilemez';
  END IF;
END$$
CREATE TRIGGER judge_scores_locked_d BEFORE DELETE ON judge_scores FOR EACH ROW
BEGIN
  IF OLD.locked_at IS NOT NULL THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'score_locked: Kilitli hakem puanı silinemez';
  END IF;
END$$

-- Görsel ve video taranmadan hazır olamaz
CREATE TRIGGER media_assets_scan_gate_i BEFORE INSERT ON media_assets FOR EACH ROW
BEGIN
  IF NEW.status = 'ready' AND NEW.kind IN ('image', 'video') AND NEW.scanned_at IS NULL THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'media_not_scanned: dosya taranmadan hazır olamaz';
  END IF;
END$$
CREATE TRIGGER media_assets_scan_gate_u BEFORE UPDATE ON media_assets FOR EACH ROW
BEGIN
  IF (NOT (NEW.status <=> OLD.status) OR NOT (NEW.scanned_at <=> OLD.scanned_at))
     AND NEW.status = 'ready' AND NEW.kind IN ('image', 'video') AND NEW.scanned_at IS NULL THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'media_not_scanned: dosya taranmadan hazır olamaz';
  END IF;
END$$

-- Ortak eser: katılım hakkı (sezon başına bir bölümlü, bir tek parça; ortak eser her katkıcının hakkından sayılır)
CREATE TRIGGER works_contributor_participation_trg BEFORE UPDATE ON works FOR EACH ROW
BEGIN
  IF NEW.status = 'active' AND NOT (OLD.status <=> 'active') AND NEW.season_id IS NOT NULL AND NOT NEW.is_noncompeting
     AND EXISTS (
       SELECT 1 FROM work_contributors c
       WHERE c.work_id = NEW.id AND c.status = 'accepted' AND NOT c.is_lead AND EXISTS (
         SELECT 1 FROM works w
         WHERE w.season_id = NEW.season_id AND w.is_serial = NEW.is_serial AND w.id <> NEW.id
           AND w.original_work_id IS NULL AND NOT w.is_noncompeting AND w.status IN ('active', 'completed', 'incomplete')
           AND (w.author_account_id = c.account_id OR EXISTS (
             SELECT 1 FROM work_contributors c2 WHERE c2.work_id = w.id AND c2.account_id = c.account_id AND c2.status = 'accepted')))) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'contributor_participation: bir katkıcının bu sezondaki katılım hakkı dolu';
  END IF;
END$$

CREATE TRIGGER work_contributors_guard_i BEFORE INSERT ON work_contributors FOR EACH ROW
BEGIN
  DECLARE w_author CHAR(36);
  DECLARE w_section VARCHAR(32);
  DECLARE w_submitted_by CHAR(36);
  DECLARE w_original CHAR(36);
  DECLARE w_season CHAR(36);
  DECLARE w_serial BOOLEAN;
  DECLARE w_noncompeting BOOLEAN;
  DECLARE a_status VARCHAR(32);
  DECLARE a_birth DATE;
  SELECT author_account_id, section, submitted_by_account_id, original_work_id, season_id, is_serial, is_noncompeting
    INTO w_author, w_section, w_submitted_by, w_original, w_season, w_serial, w_noncompeting
    FROM works WHERE id = NEW.work_id;
  IF EXISTS (SELECT 1 FROM work_contributors WHERE work_id = NEW.work_id AND shares_locked_at IS NOT NULL)
     AND NOT (@qlm_allow_contributor_change <=> 'on') THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'contributors_locked: paylar gönderimde kilitlenir';
  END IF;
  SELECT status, birth_date INTO a_status, a_birth FROM accounts WHERE id = NEW.account_id;
  IF NOT (a_status <=> 'active') OR a_birth IS NULL OR a_birth > (UTC_DATE() - INTERVAL 18 YEAR) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'contributor_not_adult: ortak eser yalnızca yetişkin hesaplar içindir';
  END IF;
  IF w_section = 'little_pens' OR w_submitted_by IS NOT NULL OR w_original IS NOT NULL THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'contributor_work_kind: Küçük Kalemler ve çeviri eserlerinde ortak eser yoktur';
  END IF;
  IF NOT EXISTS (SELECT 1 FROM account_crafts WHERE account_id = NEW.account_id AND craft_code = NEW.role_code) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'contributor_no_craft: katkıcının bu dalda basamağı yok';
  END IF;
  IF NEW.is_lead AND NEW.account_id <> w_author THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'contributor_lead: sorumlu yazar eserin sahibi olmalı';
  END IF;
  IF NEW.status IN ('invited', 'accepted') AND (SELECT COUNT(*) FROM work_contributors
       WHERE work_id = NEW.work_id AND status IN ('invited', 'accepted') AND account_id <> NEW.account_id) >= 3 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'contributor_limit: bir eserde en çok üç kişi olur';
  END IF;
  IF NEW.status = 'accepted' AND NOT NEW.is_lead AND w_season IS NOT NULL AND NOT w_noncompeting AND EXISTS (
       SELECT 1 FROM works w
       WHERE w.season_id = w_season AND w.is_serial = w_serial AND w.id <> NEW.work_id
         AND w.original_work_id IS NULL AND NOT w.is_noncompeting AND w.status IN ('active', 'completed', 'incomplete')
         AND (w.author_account_id = NEW.account_id OR EXISTS (
           SELECT 1 FROM work_contributors c WHERE c.work_id = w.id AND c.account_id = NEW.account_id AND c.status = 'accepted'))) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'contributor_participation: bu sezondaki katılım hakkı dolu';
  END IF;
  IF NEW.shares_locked_at IS NOT NULL AND (
       (SELECT COALESCE(SUM(share_bp), 0) FROM work_contributors
        WHERE work_id = NEW.work_id AND status = 'accepted' AND account_id <> NEW.account_id) + NEW.share_bp <> 10000
       OR EXISTS (SELECT 1 FROM work_contributors WHERE work_id = NEW.work_id AND status = 'invited')) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'contributor_shares: paylar toplamı yüzde yüz olmalı ve bekleyen davet kalmamalı';
  END IF;
END$$

CREATE TRIGGER work_contributors_guard_u BEFORE UPDATE ON work_contributors FOR EACH ROW
BEGIN
  DECLARE w_author CHAR(36);
  DECLARE w_section VARCHAR(32);
  DECLARE w_submitted_by CHAR(36);
  DECLARE w_original CHAR(36);
  DECLARE w_season CHAR(36);
  DECLARE w_serial BOOLEAN;
  DECLARE w_noncompeting BOOLEAN;
  DECLARE a_status VARCHAR(32);
  DECLARE a_birth DATE;
  SELECT author_account_id, section, submitted_by_account_id, original_work_id, season_id, is_serial, is_noncompeting
    INTO w_author, w_section, w_submitted_by, w_original, w_season, w_serial, w_noncompeting
    FROM works WHERE id = NEW.work_id;
  IF EXISTS (SELECT 1 FROM work_contributors WHERE work_id = NEW.work_id AND shares_locked_at IS NOT NULL)
     AND NOT (@qlm_allow_contributor_change <=> 'on')
     AND (NEW.share_bp <> OLD.share_bp OR NEW.role_code <> OLD.role_code OR NEW.status <> OLD.status
          OR NEW.account_id <> OLD.account_id) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'contributors_locked: paylar gönderimde kilitlenir';
  END IF;
  IF NEW.account_id <> OLD.account_id OR NEW.role_code <> OLD.role_code THEN
    SELECT status, birth_date INTO a_status, a_birth FROM accounts WHERE id = NEW.account_id;
    IF NOT (a_status <=> 'active') OR a_birth IS NULL OR a_birth > (UTC_DATE() - INTERVAL 18 YEAR) THEN
      SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'contributor_not_adult: ortak eser yalnızca yetişkin hesaplar içindir';
    END IF;
    IF w_section = 'little_pens' OR w_submitted_by IS NOT NULL OR w_original IS NOT NULL THEN
      SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'contributor_work_kind: Küçük Kalemler ve çeviri eserlerinde ortak eser yoktur';
    END IF;
    IF NOT EXISTS (SELECT 1 FROM account_crafts WHERE account_id = NEW.account_id AND craft_code = NEW.role_code) THEN
      SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'contributor_no_craft: katkıcının bu dalda basamağı yok';
    END IF;
  END IF;
  IF NEW.is_lead AND NEW.account_id <> w_author THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'contributor_lead: sorumlu yazar eserin sahibi olmalı';
  END IF;
  IF NEW.status IN ('invited', 'accepted') AND OLD.status NOT IN ('invited', 'accepted') AND (SELECT COUNT(*) FROM work_contributors
       WHERE work_id = NEW.work_id AND status IN ('invited', 'accepted') AND account_id <> NEW.account_id) >= 3 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'contributor_limit: bir eserde en çok üç kişi olur';
  END IF;
  IF NEW.status = 'accepted' AND NOT NEW.is_lead AND OLD.status <> 'accepted' AND w_season IS NOT NULL AND NOT w_noncompeting AND EXISTS (
       SELECT 1 FROM works w
       WHERE w.season_id = w_season AND w.is_serial = w_serial AND w.id <> NEW.work_id
         AND w.original_work_id IS NULL AND NOT w.is_noncompeting AND w.status IN ('active', 'completed', 'incomplete')
         AND (w.author_account_id = NEW.account_id OR EXISTS (
           SELECT 1 FROM work_contributors c WHERE c.work_id = w.id AND c.account_id = NEW.account_id AND c.status = 'accepted'))) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'contributor_participation: bu sezondaki katılım hakkı dolu';
  END IF;
  IF NEW.shares_locked_at IS NOT NULL AND OLD.shares_locked_at IS NULL AND (
       (SELECT COALESCE(SUM(share_bp), 0) FROM work_contributors
        WHERE work_id = NEW.work_id AND status = 'accepted' AND account_id <> NEW.account_id) + NEW.share_bp <> 10000
       OR EXISTS (SELECT 1 FROM work_contributors WHERE work_id = NEW.work_id AND status = 'invited')) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'contributor_shares: paylar toplamı yüzde yüz olmalı ve bekleyen davet kalmamalı';
  END IF;
END$$

-- Ödül alıcıları: kilitli paylı ortak eserde katkıcılar, değilse eser sahibi (tamamı)
CREATE TRIGGER awards_recipients_trg AFTER INSERT ON awards FOR EACH ROW
BEGIN
  IF EXISTS (SELECT 1 FROM work_contributors WHERE work_id = NEW.work_id AND status = 'accepted' AND shares_locked_at IS NOT NULL) THEN
    INSERT INTO award_recipients (award_id, account_id, share_bp)
    SELECT NEW.id, account_id, share_bp FROM work_contributors WHERE work_id = NEW.work_id AND status = 'accepted';
  ELSE
    INSERT INTO award_recipients (award_id, account_id, share_bp)
    SELECT NEW.id, w.author_account_id, 10000 FROM works w WHERE w.id = NEW.work_id;
  END IF;
END$$

-- CHECK karşılıkları (MySQL'de FK eylemli sütunda CHECK olmaz; dizi kapsamı CHECK ile yazılamaz)
CREATE TRIGGER account_blocks_self_i BEFORE INSERT ON account_blocks FOR EACH ROW
BEGIN
  IF NEW.blocker_account_id = NEW.blocked_account_id THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'check_violation: hesap kendini engelleyemez';
  END IF;
END$$
CREATE TRIGGER comments_shape_i BEFORE INSERT ON comments FOR EACH ROW
BEGIN
  IF NOT ((NEW.parent_comment_id IS NULL AND (NEW.liked_aspect IS NOT NULL OR NEW.improvable_aspect IS NOT NULL))
          OR (NEW.parent_comment_id IS NOT NULL AND NEW.reply_body IS NOT NULL)) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'check_violation: yorum ya da yanıt metni eksik';
  END IF;
END$$
CREATE TRIGGER comments_shape_u BEFORE UPDATE ON comments FOR EACH ROW
BEGIN
  IF NOT ((NEW.parent_comment_id IS NULL AND (NEW.liked_aspect IS NOT NULL OR NEW.improvable_aspect IS NOT NULL))
          OR (NEW.parent_comment_id IS NOT NULL AND NEW.reply_body IS NOT NULL)) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'check_violation: yorum ya da yanıt metni eksik';
  END IF;
END$$
CREATE TRIGGER api_keys_scopes_i BEFORE INSERT ON api_keys FOR EACH ROW
BEGIN
  IF JSON_LENGTH(NEW.scopes) <> (
       (CASE WHEN JSON_CONTAINS(NEW.scopes, '"catalog:read"') THEN 1 ELSE 0 END)
     + (CASE WHEN JSON_CONTAINS(NEW.scopes, '"connections:close"') THEN 1 ELSE 0 END)) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'check_violation: geçersiz anahtar kapsamı';
  END IF;
END$$
CREATE TRIGGER api_keys_scopes_u BEFORE UPDATE ON api_keys FOR EACH ROW
BEGIN
  IF JSON_LENGTH(NEW.scopes) <> (
       (CASE WHEN JSON_CONTAINS(NEW.scopes, '"catalog:read"') THEN 1 ELSE 0 END)
     + (CASE WHEN JSON_CONTAINS(NEW.scopes, '"connections:close"') THEN 1 ELSE 0 END)) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'check_violation: geçersiz anahtar kapsamı';
  END IF;
END$$
CREATE TRIGGER oauth_clients_shape_i BEFORE INSERT ON oauth_clients FOR EACH ROW
BEGIN
  IF JSON_LENGTH(NEW.allowed_scopes) <> (
       (CASE WHEN JSON_CONTAINS(NEW.allowed_scopes, '"openid"') THEN 1 ELSE 0 END)
     + (CASE WHEN JSON_CONTAINS(NEW.allowed_scopes, '"nickname"') THEN 1 ELSE 0 END)
     + (CASE WHEN JSON_CONTAINS(NEW.allowed_scopes, '"email"') THEN 1 ELSE 0 END)
     + (CASE WHEN JSON_CONTAINS(NEW.allowed_scopes, '"age_band"') THEN 1 ELSE 0 END)
     + (CASE WHEN JSON_CONTAINS(NEW.allowed_scopes, '"offline_access"') THEN 1 ELSE 0 END)
     + (CASE WHEN JSON_CONTAINS(NEW.allowed_scopes, '"competition_record:read"') THEN 1 ELSE 0 END)) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'check_violation: geçersiz istemci kapsamı';
  END IF;
  IF NEW.client_type <> 'service' AND JSON_LENGTH(NEW.redirect_uris) = 0 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'check_violation: istemcinin dönüş adresi yok';
  END IF;
END$$
CREATE TRIGGER oauth_clients_shape_u BEFORE UPDATE ON oauth_clients FOR EACH ROW
BEGIN
  IF JSON_LENGTH(NEW.allowed_scopes) <> (
       (CASE WHEN JSON_CONTAINS(NEW.allowed_scopes, '"openid"') THEN 1 ELSE 0 END)
     + (CASE WHEN JSON_CONTAINS(NEW.allowed_scopes, '"nickname"') THEN 1 ELSE 0 END)
     + (CASE WHEN JSON_CONTAINS(NEW.allowed_scopes, '"email"') THEN 1 ELSE 0 END)
     + (CASE WHEN JSON_CONTAINS(NEW.allowed_scopes, '"age_band"') THEN 1 ELSE 0 END)
     + (CASE WHEN JSON_CONTAINS(NEW.allowed_scopes, '"offline_access"') THEN 1 ELSE 0 END)
     + (CASE WHEN JSON_CONTAINS(NEW.allowed_scopes, '"competition_record:read"') THEN 1 ELSE 0 END)) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'check_violation: geçersiz istemci kapsamı';
  END IF;
  IF NEW.client_type <> 'service' AND JSON_LENGTH(NEW.redirect_uris) = 0 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'check_violation: istemcinin dönüş adresi yok';
  END IF;
END$$

-- Kısmi benzersiz dizin bayrakları (0002'de düz sütun; koşul burada hesaplanır)
CREATE TRIGGER scripture_sources_current_flag_i BEFORE INSERT ON scripture_sources FOR EACH ROW
BEGIN
  SET NEW.uq_scripture_sources_current = IF(NEW.replaced_by IS NULL, 1, NULL);
END$$
CREATE TRIGGER scripture_sources_current_flag_u BEFORE UPDATE ON scripture_sources FOR EACH ROW
BEGIN
  SET NEW.uq_scripture_sources_current = IF(NEW.replaced_by IS NULL, 1, NULL);
END$$
CREATE TRIGGER works_participation_flag_i BEFORE INSERT ON works FOR EACH ROW
BEGIN
  SET NEW.uq_works_participation_limit = IF(NEW.season_id IS NOT NULL AND NEW.original_work_id IS NULL
    AND NOT NEW.is_noncompeting AND NEW.status IN ('active', 'completed', 'incomplete'), 1, NULL);
END$$
CREATE TRIGGER works_participation_flag_u BEFORE UPDATE ON works FOR EACH ROW
BEGIN
  SET NEW.uq_works_participation_limit = IF(NEW.season_id IS NOT NULL AND NEW.original_work_id IS NULL
    AND NOT NEW.is_noncompeting AND NEW.status IN ('active', 'completed', 'incomplete'), 1, NULL);
END$$

DELIMITER ;
