-- Tefrika önerisi §10-11: hakem, editörlerin kullandığı yedi ölçütü kullanır (Dil ve anlatım, Üslup, Konuyu işleme gücü,
-- Gerçeklerle uyum, Akıcılık, Kurgu ve karakter, Tema ile bağ). Mevcut sütunlar yeni adlarıyla sürer: literary_value = Dil ve
-- anlatım, originality = Üslup, reader_impact = Akıcılık, accuracy = Gerçeklerle uyum, theme_fit = Tema ile bağ. İki sütun eklenir.
-- Eski puanlarda yeni iki ölçüt 0 kalır ve eski sezonların ağırlığı onlara sıfırdır (Results::weights).
ALTER TABLE `judge_scores`
  ADD COLUMN `depth` DECIMAL(4,1) NOT NULL DEFAULT 0,
  ADD COLUMN `plot` DECIMAL(4,1) NOT NULL DEFAULT 0,
  ADD CONSTRAINT `judge_scores_depth_check` CHECK (`depth` >= 0 AND `depth` <= 100),
  ADD CONSTRAINT `judge_scores_plot_check` CHECK (`plot` >= 0 AND `plot` <= 100);
