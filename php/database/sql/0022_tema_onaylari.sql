-- Tema ilmî onayı (Hocam'ın kararı, 2026-12-30): temayı birden çok kurul üyesi onaylar; gereken sayı seasons.rules
-- theme_approvals (yoksa 3). Her üyenin onayı bir satırdır; sayı dolunca themes.approved_at yazılır. Metin ya da kaynak
-- değişince satırlar silinir (onay o hâle verilmiştir); kimin ne zaman onayladığı audit_log'da kalır.
CREATE TABLE `theme_approvals` (
  `theme_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `approved_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`theme_id`, `account_id`),
  CONSTRAINT `theme_approvals_theme_fkey` FOREIGN KEY (`theme_id`) REFERENCES `themes` (`id`) ON DELETE CASCADE,
  CONSTRAINT `theme_approvals_account_fkey` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};
