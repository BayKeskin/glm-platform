-- Geri alınan oy (Hocam'ın kararı, 2026-12-08; TS tarafında PR #33, göç 0028): okur oyunu geri alabilir ama aynı
-- bölüme yeniden oy veremez. Oy satırı kategori sınırında yer açmak için votes'tan çıkar; kaydı burada kalır. Böylece
-- 24 saatlik değiştirme süresi geri alıp yeniden vererek sıfırlanamaz ve şüpheli oyun kanıtı (fraud_flags) kaybolmaz.
CREATE TABLE `vote_withdrawals` (
  `account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `part_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `work_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `vote_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `vote_status` VARCHAR(20) NOT NULL,
  `vote_kind` VARCHAR(20) NOT NULL,
  `q_theme` SMALLINT,
  `q_thought` SMALLINT,
  `q_recommend` SMALLINT,
  `weight` DECIMAL(4,3) NOT NULL,
  `voted_at` DATETIME(6) NOT NULL,
  `withdrawn_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`account_id`, `part_id`),
  CONSTRAINT `vote_withdrawals_account_id_fkey` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `vote_withdrawals_part_id_fkey` FOREIGN KEY (`part_id`) REFERENCES `work_parts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `vote_withdrawals_work_id_fkey` FOREIGN KEY (`work_id`) REFERENCES `works` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};
