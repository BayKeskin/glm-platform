-- Hakem notları (Hocam'ın isteği, 2026-12-12). J-03'te hakem metinde bir yeri seçer, yanda açılan not kâğıdına yazar;
-- not kendiliğinden kaydedilir. Notlar yalnızca o hakemin kendi atamasına bağlıdır: yazar, diğer hakemler ve okur
-- görmez (kör okuma). Konumlar, J-03'te dizilen metnin kod noktası cinsindendir; alıntı yer bulunamazsa gösterilir.
CREATE TABLE `judge_passages` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `assignment_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `start_pos` INT NOT NULL,
  `end_pos` INT NOT NULL,
  `excerpt` MEDIUMTEXT NOT NULL,
  `note` MEDIUMTEXT NOT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  KEY `judge_passages_assignment_id_idx` (`assignment_id`, `start_pos`),
  CONSTRAINT `judge_passages_check` CHECK ((`end_pos` > `start_pos`) AND (`start_pos` >= 0)),
  CONSTRAINT `judge_passages_assignment_id_fkey` FOREIGN KEY (`assignment_id`) REFERENCES `judge_assignments` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};
