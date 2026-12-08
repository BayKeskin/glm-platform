-- Dilim 2 güvenlik gözden geçirmesi.

-- 18 yaş altında gerçek ad hiç saklanmaz (Değişmez kural 4). Uygulama zaten null yazar; tetikleyici
-- başka bir yoldan (yeni bir uç nokta, betik, elle düzeltme) yazılsa da veritabanına girmesini engeller.
-- Eşik, koddaki yetişkinlik yaşıyla (identity.service ADULT_AGE) aynıdır.
CREATE FUNCTION profiles_minor_real_name() RETURNS trigger
LANGUAGE plpgsql AS $$
BEGIN
  IF (NEW.real_name IS NOT NULL OR NEW.show_real_name) AND EXISTS (
    SELECT 1 FROM accounts a
    WHERE a.id = NEW.account_id AND a.birth_date > (current_date - interval '18 years')
  ) THEN
    NEW.real_name := NULL;
    NEW.show_real_name := false;
  END IF;
  RETURN NEW;
END;
$$;

CREATE TRIGGER profiles_minor_real_name
  BEFORE INSERT OR UPDATE OF real_name, show_real_name ON profiles
  FOR EACH ROW EXECUTE FUNCTION profiles_minor_real_name();

-- Adres ve amaç başına saatlik kod sınırı bu dizinle sayılır.
CREATE INDEX account_verifications_target_idx
  ON account_verifications (target, purpose, created_at);
