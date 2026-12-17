-- Tefrika proje önerisi (Taslak 4, 16 Aralık 2026) ile uyum: beş düzey, ilkokul okur yaşı 7, şiirde bir gönderimde en
-- fazla 5 şiir, düzenleyen kurum Ufka Yolculuk. Yeni kural tablo verisidir (değişmez kural 6); kod yalnızca okur.
-- Üniversite düzeyi (18-24) eklenir (düzey tablosu henüz boşsa kurulum yazar); yetişkin düzeyi 24 ve üstüdür. Bundan önceki yetişkin kayıtları olduğu gibi kalır.
UPDATE `levels` SET `reader_min_age` = 7 WHERE `code` = 'primary';
INSERT IGNORE INTO `levels` (`code`, `name_i18n`, `reader_min_age`, `reader_max_age`, `sort_order`)
  SELECT 'university', '{"tr": "Üniversite düzeyi"}', 18, 24, 4 FROM DUAL WHERE EXISTS (SELECT 1 FROM `levels` WHERE `code` = 'adult');
UPDATE `levels` SET `reader_min_age` = 24, `sort_order` = 5 WHERE `code` = 'adult';
UPDATE `genres` SET `max_pieces` = 5 WHERE `code` = 'poem' AND (`max_pieces` IS NULL OR `max_pieces` < 5);
UPDATE `programs` SET `organizer` = 'Ufka Yolculuk' WHERE `slug` = 'tefrika' AND `organizer` IN ('qLm', 'Tefrika');
