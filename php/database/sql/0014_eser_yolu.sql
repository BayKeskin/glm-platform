-- Tefrika önerisi §4: her eser bir yola yazılır. Tema Yolu (Ufka Yolculuk'un temaları) ve Serbest Yol (konusu serbest eserler;
-- içerik ilkeleri ve etik kurallar aynen geçerlidir). Mevcut eserler Tema Yolu sayılır.
ALTER TABLE `works` ADD COLUMN `path` ENUM('theme','free') NOT NULL DEFAULT 'theme';
