-- Eser adı ve tanıtım editör denetiminden geçer
-- Değişmez kural 1 (Hocam kararı): yayından sonra değiştirilen tanıtım editör onayı bekler.
-- Bir sonraki bölüm yayımlanınca `synopsis`'e geçer; o zamana dek okur eski tanıtımı görür.
ALTER TABLE works
  ADD COLUMN pending_synopsis text,
  ADD COLUMN pending_synopsis_at timestamptz;
