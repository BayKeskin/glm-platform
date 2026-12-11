-- Rol tanımları ve uzmanlık etiketleri (Hocam'ın kararı, 2026-12-11).
-- K-06'da önce roller tanımlanır; görev verirken ve ekip davetinde rol yalnızca bu listeden seçilir. Başlangıç rolleri
-- boş (kimseye verilmemiş) olarak gelir; Üstad ve koordinatör yeni rol ekleyebilir. Kod içi kurallar (Üstad ve
-- koordinatörü yalnız koordinatör verir, kendine görev yok, 18 yaş altına görev yok, aynı sezonda editör ve hakem
-- olunmaz, editörlük dile bağlı) rol koduna bağlıdır ve değişmez; sonradan eklenen rollerin kod içi bir yetkisi yoktur.
CREATE TABLE `role_definitions` (
  `code` VARCHAR(40) NOT NULL,
  `name` VARCHAR(80) NOT NULL,
  `is_system` BOOLEAN NOT NULL DEFAULT FALSE,
  `sort_order` INT NOT NULL DEFAULT 1000,
  `created_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`code`),
  UNIQUE KEY `role_definitions_name_key` (`name`),
  CONSTRAINT `role_definitions_created_by_fkey` FOREIGN KEY (`created_by`) REFERENCES `accounts` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

-- Kurul üyesi ve başvuru kurulu kodda kullanıldığı için (kurul oylaması, Yazarlar Bölümü başvuruları) listede kalır.
INSERT INTO `role_definitions` (`code`, `name`, `is_system`, `sort_order`) VALUES
  ('ustad', 'Üstad', TRUE, 10),
  ('coordinator', 'Koordinatör', TRUE, 20),
  ('editor', 'Editör', TRUE, 30),
  ('judge', 'Hakem', TRUE, 40),
  ('critic', 'Eleştirmen', TRUE, 50),
  ('comment_moderator', 'Yorum Denetçisi', TRUE, 60),
  ('data_officer', 'Veri Görevlisi', TRUE, 70),
  ('safeguarding_officer', 'Koruma Görevlisi', TRUE, 80),
  ('legal_officer', 'Hukuk Görevlisi', TRUE, 90),
  ('mentor', 'Yol Gösterici', TRUE, 100),
  ('translator_reviewer', 'Çeviri Editörü', TRUE, 110),
  ('translator', 'Tercüman', TRUE, 120),
  ('writer', 'Yazar', TRUE, 130),
  ('poet', 'Şair', TRUE, 140),
  ('illustrator', 'Çizer', TRUE, 150),
  ('board_member', 'Kurul Üyesi', TRUE, 160),
  ('applications_board', 'Başvuru Kurulu', TRUE, 170);

-- Görev ve davetteki rol artık sabit listeden değil, tanımlı rollerden gelir.
ALTER TABLE `staff_roles` MODIFY `role` VARCHAR(40) NOT NULL;
ALTER TABLE `staff_roles` ADD CONSTRAINT `staff_roles_role_fkey` FOREIGN KEY (`role`) REFERENCES `role_definitions` (`code`);
ALTER TABLE `registration_invites` ADD CONSTRAINT `registration_invites_role_fkey` FOREIGN KEY (`role`) REFERENCES `role_definitions` (`code`);

-- Uzmanlık alanları etiketleri. staff_roles.specialties etiket kodlarını tutar (pedagogy ve theology kodda anlam taşır).
-- Görev verilirken yazılan her yeni uzmanlık buraya etiket olarak eklenir; sonrakiler listeden seçer.
CREATE TABLE `specialty_tags` (
  `code` VARCHAR(40) NOT NULL,
  `name` VARCHAR(40) NOT NULL,
  `created_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`code`),
  UNIQUE KEY `specialty_tags_name_key` (`name`),
  CONSTRAINT `specialty_tags_created_by_fkey` FOREIGN KEY (`created_by`) REFERENCES `accounts` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

INSERT INTO `specialty_tags` (`code`, `name`) VALUES ('pedagogy', 'Pedagoji'), ('theology', 'İlahiyat');

-- Daha önce verilmiş görevlerdeki uzmanlıklar da etiket olur (adı kodu olarak).
INSERT IGNORE INTO `specialty_tags` (`code`, `name`)
  SELECT DISTINCT LEFT(jt.v, 40), LEFT(jt.v, 40)
  FROM `staff_roles` sr, JSON_TABLE(sr.`specialties`, '$[*]' COLUMNS (`v` VARCHAR(191) PATH '$')) AS jt
  WHERE jt.v IS NOT NULL AND CHAR_LENGTH(TRIM(jt.v)) >= 2;
