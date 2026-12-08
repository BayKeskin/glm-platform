-- Dilim 1, 4, 8 güvenlik gözden geçirmesi

-- K-02: bir sezonda aynı anda tek bekleyen süre uzatması (eşzamanlı iki öneri ikinci onayı karıştırmasın)
CREATE UNIQUE INDEX season_extensions_one_pending_idx
  ON season_extensions (season_id) WHERE status = 'pending';

-- Düzey değişikliği eserin kategorisini de taşır (E1: "yeni kategoride sonraki günden itibaren").
-- Önceden yalnızca level_code değişiyordu; eser eski düzeyin kategorisinde, listesinde ve köşesinde kalıyordu.
UPDATE works w
SET category_id = c.id
FROM categories old, categories c
WHERE old.id = w.category_id
  AND old.level_code <> w.level_code
  AND c.season_id = old.season_id
  AND c.genre_code = old.genre_code
  AND c.section = old.section
  AND c.language_code = old.language_code
  AND c.level_code = w.level_code;
