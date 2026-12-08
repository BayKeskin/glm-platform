-- Faz 2 güvenlik gözden geçirmesinden kalan kararlar (Hocam: önerilerle git).
-- Küçük Kalemler: onayı veren veli hesabı kaydedilir; veli (ya da gönderen) eseri sonradan yayından kaldırabilir.
-- (0023 Dilim 12'nin açık PR'ında.)
ALTER TABLE little_pen_entries
  ADD COLUMN guardian_account_id uuid REFERENCES accounts (id),   -- onayı veren yetişkin hesap
  ADD COLUMN withdrawn_at        timestamptz,
  ADD COLUMN withdrawn_by        uuid REFERENCES accounts (id);
