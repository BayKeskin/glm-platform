-- Veli kimliği (Hocam kararı, 2026-12-06): onay, davetin gittiği adresle doğrulanmış yetişkin hesabıyla
-- verilir ("adult_account"). "contact_link" (bağlantıya ulaşmak yeterli) çocuğun kendi ikinci adresini
-- veli diye yazıp onaylamasına açıktı; yalnızca daha zayıf kural kabul eden bölge için kalır.
ALTER TABLE regions DROP CONSTRAINT regions_guardian_verification_check;
ALTER TABLE regions
  ADD CONSTRAINT regions_guardian_verification_check
    CHECK (guardian_verification IN ('contact_link', 'adult_account'));
ALTER TABLE regions ALTER COLUMN guardian_verification SET DEFAULT 'adult_account';
UPDATE regions SET guardian_verification = 'adult_account' WHERE guardian_verification = 'contact_link';
