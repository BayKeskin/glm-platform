-- Dilim 3, 5, 7 güvenlik gözden geçirmesi.

-- Yorum sürümü: okur yorumunu her düzenlediğinde artar. Ön tarama ve moderatör kararı yalnızca gördükleri sürüme
-- uygulanır; düzenleme ile karar arasındaki yarışta görülmemiş metin yayımlanmaz.
ALTER TABLE comments ADD COLUMN version integer NOT NULL DEFAULT 1;
