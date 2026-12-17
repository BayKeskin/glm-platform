-- Tefrika önerisi §10: editör ve üstadlar bölümleri yedi ölçütle (1-5) puanlar, kısa notla gerekçelendirir. Her eserin ilk
-- bölümü ile her beşinci bölümü puanlanır. Puanlanmış bölümlerin ortalaması liste formülünde "editör puanı" bileşenidir
-- (w_editor; eski formüller 0 kalır). Puan yalnızca puanı veren editörün kaydıdır; yazara gerekçesiyle gösterilir.
CREATE TABLE `part_editor_scores` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `part_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `revision_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `editor_account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `language_style` TINYINT NOT NULL,
  `voice` TINYINT NOT NULL,
  `depth` TINYINT NOT NULL,
  `accuracy` TINYINT NOT NULL,
  `flow` TINYINT NOT NULL,
  `plot` TINYINT NOT NULL,
  `theme_fit` TINYINT,
  `total` DECIMAL(4,3) NOT NULL,
  `note` MEDIUMTEXT NOT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `part_editor_scores_part_editor_key` (`part_id`, `editor_account_id`),
  CONSTRAINT `part_editor_scores_range_check` CHECK (
    `language_style` BETWEEN 1 AND 5 AND `voice` BETWEEN 1 AND 5 AND `depth` BETWEEN 1 AND 5 AND `accuracy` BETWEEN 1 AND 5
    AND `flow` BETWEEN 1 AND 5 AND `plot` BETWEEN 1 AND 5 AND (`theme_fit` IS NULL OR `theme_fit` BETWEEN 1 AND 5)),
  CONSTRAINT `part_editor_scores_part_fkey` FOREIGN KEY (`part_id`) REFERENCES `work_parts` (`id`),
  CONSTRAINT `part_editor_scores_revision_fkey` FOREIGN KEY (`revision_id`) REFERENCES `part_revisions` (`id`),
  CONSTRAINT `part_editor_scores_editor_fkey` FOREIGN KEY (`editor_account_id`) REFERENCES `accounts` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

ALTER TABLE `ranking_formulas` ADD COLUMN `w_editor` DECIMAL(4,3) NOT NULL DEFAULT 0;
ALTER TABLE `work_daily_scores` ADD COLUMN `editor_score` DECIMAL(8,5) NOT NULL DEFAULT 0;
