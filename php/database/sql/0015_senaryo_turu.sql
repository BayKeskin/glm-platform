-- Tefrika önerisi §5: senaryo türü (kısa film ve animasyon için) en az "yazar" kademesinde açılır. Türün en düşük kademesi
-- tabloda durur (kural koda gömülmez); boşsa her kademe yazabilir. Tür kurulu bir sistemde eklenir; boş kurulumda başlangıç
-- verisi yazar.
ALTER TABLE `genres` ADD COLUMN `min_rank` ENUM('producer','master') NULL;
INSERT IGNORE INTO `genres` (`code`, `name_i18n`, `craft_code`, `publish_mode`, `editor_mode`, `min_words`, `max_words`, `min_rank`)
  SELECT 'script', '{"tr": "Senaryo"}', 'writer', 'single', 'prose', 300, 20000, 'producer' FROM DUAL
  WHERE EXISTS (SELECT 1 FROM `genres` WHERE `code` = 'letter');
