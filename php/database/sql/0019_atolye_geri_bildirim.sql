-- Atölye (Taslak 4): atölyeye kayıtlı yazarlar taslak ya da özet paylaşır, grup yapılandırılmış geri bildirim verir.
-- Metin kopyalanamaz ya da dışarı aktarılmaz (dışa aktarma yolu yoktur); her kayıt zaman damgalıdır, silinmez.
CREATE TABLE `workshop_drafts` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `workshop_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `author_account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `kind` VARCHAR(191) NOT NULL,
  `body` MEDIUMTEXT NOT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  CONSTRAINT `workshop_drafts_kind_check` CHECK ((`kind` IN ('draft', 'synopsis'))),
  CONSTRAINT `workshop_drafts_workshop_fkey` FOREIGN KEY (`workshop_id`) REFERENCES `workshops` (`id`) ON DELETE CASCADE,
  CONSTRAINT `workshop_drafts_author_fkey` FOREIGN KEY (`author_account_id`) REFERENCES `accounts` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `workshop_feedback` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `draft_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `reviewer_account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `liked` MEDIUMTEXT NOT NULL,
  `improve` MEDIUMTEXT NOT NULL,
  `suggestion` MEDIUMTEXT NOT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `workshop_feedback_once` (`draft_id`, `reviewer_account_id`),
  CONSTRAINT `workshop_feedback_draft_fkey` FOREIGN KEY (`draft_id`) REFERENCES `workshop_drafts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `workshop_feedback_reviewer_fkey` FOREIGN KEY (`reviewer_account_id`) REFERENCES `accounts` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};
