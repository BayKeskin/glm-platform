-- Yıllık kademe değerlendirmesi: ölçütü tutturamayan zanaat kademesi bir yıl "dinlenmede" kalır, yine tutturamazsa bir kademe düşer.
ALTER TABLE `account_crafts` ADD COLUMN `resting_since` DATETIME(6) NULL;
