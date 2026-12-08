-- Dilim 4 (Stüdyo: yazım): yayın sıklığı seçimi, taslak sürümü (iki cihaz çakışması) ve zamanlı gönderim hatası.

-- 14-17 yaş yazar "her gün" ya da "gün aşırı" yazmayı seçer; üç gün kuralı buna göre işler.
ALTER TABLE works
  ADD COLUMN publish_pace text NOT NULL DEFAULT 'daily' CHECK (publish_pace IN ('daily', 'alternate'));

-- Her otomatik kayıtta artar. İstemci kaydederken bildiği sürümü yollar; uyuşmazsa başka cihazda
-- daha yeni bir taslak vardır ve yazara iki sürüm gösterilir.
ALTER TABLE work_parts
  ADD COLUMN draft_version integer NOT NULL DEFAULT 0,
  ADD COLUMN schedule_failed_reason text;  -- zamanlanan saatte gönderilemediyse nedeni (taslağa döner)
