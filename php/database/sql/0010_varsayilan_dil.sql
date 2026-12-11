-- Varsayılan dil (Hocam'ın kararı, 2026-12-11). K-07'de arayüzü açık dillerden biri varsayılan seçilir; yeni hesaplar,
-- dili belirsiz sayfalar ve eksik çeviriler bu dile düşer. En çok bir dil varsayılandır (LanguagesService denetler).
-- Hiçbiri işaretli değilse config('qlm.default_language') kullanılır.
ALTER TABLE `languages` ADD COLUMN `is_default` BOOLEAN NOT NULL DEFAULT FALSE;
UPDATE `languages` SET `is_default` = TRUE WHERE `code` = 'tr';
