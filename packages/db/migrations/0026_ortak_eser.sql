-- Ortak eser (senarist ve yönetmen, G2 son satır). Karar (Hocam): bir eser, en çok üç yetişkin katkıcı, rol ve pay
-- kişi başına; eser tek puan alır, ödül paya göre bölüşülür. Küçük Kalemler ve çeviri eserlerinde ortak eser yoktur.

CREATE TABLE work_contributors (
  work_id          uuid NOT NULL REFERENCES works (id) ON DELETE CASCADE,
  account_id       uuid NOT NULL REFERENCES accounts (id),
  role_code        text NOT NULL REFERENCES crafts (code),
  is_lead          boolean NOT NULL DEFAULT false,         -- sorumlu yazar: works.author_account_id
  share_bp         smallint NOT NULL CHECK (share_bp BETWEEN 0 AND 10000),  -- 10000 = %100
  status           text NOT NULL DEFAULT 'invited' CHECK (status IN ('invited', 'accepted', 'declined', 'left')),
  invited_at       timestamptz NOT NULL DEFAULT now(),
  accepted_at      timestamptz,
  shares_locked_at timestamptz,
  PRIMARY KEY (work_id, account_id)
);
CREATE UNIQUE INDEX work_contributors_one_lead_idx ON work_contributors (work_id) WHERE is_lead;
CREATE INDEX work_contributors_account_idx ON work_contributors (account_id) WHERE status = 'accepted';

-- Katılım sınırı: sezon başına bir bölümlü ve bir tek parça eser, kişi başına; ortak eser her katkıcının hakkından sayılır.
CREATE FUNCTION contributor_participation_conflict(p_work uuid, p_account uuid) RETURNS boolean
LANGUAGE sql STABLE AS $$
  SELECT EXISTS (
    SELECT 1
    FROM works w0
    JOIN works w ON w.season_id = w0.season_id AND w.is_serial = w0.is_serial AND w.id <> w0.id
    WHERE w0.id = p_work
      AND w0.season_id IS NOT NULL AND NOT w0.is_noncompeting
      AND w.original_work_id IS NULL AND NOT w.is_noncompeting
      AND w.status IN ('active', 'completed', 'incomplete')
      AND (w.author_account_id = p_account
           OR EXISTS (SELECT 1 FROM work_contributors c
                      WHERE c.work_id = w.id AND c.account_id = p_account AND c.status = 'accepted'))
  )
$$;

CREATE FUNCTION work_contributors_guard() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE
  w works%ROWTYPE;
  a accounts%ROWTYPE;
  locked boolean;
BEGIN
  SELECT * INTO w FROM works WHERE id = NEW.work_id;
  SELECT EXISTS (SELECT 1 FROM work_contributors WHERE work_id = NEW.work_id AND shares_locked_at IS NOT NULL)
    INTO locked;
  -- Paylar gönderimde kilitlenir; sonra yalnızca koordinatör (işlemde qlm.allow_contributor_change = on) değiştirir.
  IF locked AND current_setting('qlm.allow_contributor_change', true) IS DISTINCT FROM 'on'
     AND (TG_OP = 'INSERT' OR NEW.share_bp <> OLD.share_bp OR NEW.role_code <> OLD.role_code
          OR NEW.status <> OLD.status OR NEW.account_id <> OLD.account_id) THEN
    RAISE EXCEPTION 'contributors_locked: paylar gönderimde kilitlenir' USING ERRCODE = 'check_violation';
  END IF;
  IF TG_OP = 'INSERT' OR NEW.account_id <> OLD.account_id OR NEW.role_code <> OLD.role_code THEN
    SELECT * INTO a FROM accounts WHERE id = NEW.account_id;
    IF a.status <> 'active' OR a.birth_date > (CURRENT_DATE - INTERVAL '18 years') THEN
      RAISE EXCEPTION 'contributor_not_adult: ortak eser yalnızca yetişkin hesaplar içindir' USING ERRCODE = 'check_violation';
    END IF;
    IF w.section = 'little_pens' OR w.submitted_by_account_id IS NOT NULL OR w.original_work_id IS NOT NULL THEN
      RAISE EXCEPTION 'contributor_work_kind: Küçük Kalemler ve çeviri eserlerinde ortak eser yoktur' USING ERRCODE = 'check_violation';
    END IF;
    IF NOT EXISTS (SELECT 1 FROM account_crafts WHERE account_id = NEW.account_id AND craft_code = NEW.role_code) THEN
      RAISE EXCEPTION 'contributor_no_craft: katkıcının bu dalda basamağı yok' USING ERRCODE = 'check_violation';
    END IF;
  END IF;
  IF NEW.is_lead AND NEW.account_id <> w.author_account_id THEN
    RAISE EXCEPTION 'contributor_lead: sorumlu yazar eserin sahibi olmalı' USING ERRCODE = 'check_violation';
  END IF;
  IF NEW.status IN ('invited', 'accepted') AND (TG_OP = 'INSERT' OR OLD.status NOT IN ('invited', 'accepted')) THEN
    IF (SELECT count(*) FROM work_contributors
        WHERE work_id = NEW.work_id AND status IN ('invited', 'accepted') AND account_id <> NEW.account_id) >= 3 THEN
      RAISE EXCEPTION 'contributor_limit: bir eserde en çok üç kişi olur' USING ERRCODE = 'check_violation';
    END IF;
  END IF;
  IF NEW.status = 'accepted' AND NOT NEW.is_lead AND (TG_OP = 'INSERT' OR OLD.status <> 'accepted')
     AND contributor_participation_conflict(NEW.work_id, NEW.account_id) THEN
    RAISE EXCEPTION 'contributor_participation: bu sezondaki katılım hakkı dolu' USING ERRCODE = 'unique_violation';
  END IF;
  IF NEW.shares_locked_at IS NOT NULL AND (TG_OP = 'INSERT' OR OLD.shares_locked_at IS NULL) THEN
    IF (SELECT coalesce(sum(share_bp), 0) FROM work_contributors
        WHERE work_id = NEW.work_id AND status = 'accepted' AND account_id <> NEW.account_id) + NEW.share_bp <> 10000
       OR EXISTS (SELECT 1 FROM work_contributors WHERE work_id = NEW.work_id AND status = 'invited') THEN
      RAISE EXCEPTION 'contributor_shares: paylar toplamı yüzde yüz olmalı ve bekleyen davet kalmamalı' USING ERRCODE = 'check_violation';
    END IF;
  END IF;
  RETURN NEW;
END $$;
CREATE TRIGGER work_contributors_guard_trg
  BEFORE INSERT OR UPDATE ON work_contributors
  FOR EACH ROW EXECUTE FUNCTION work_contributors_guard();

-- Eser yarışmaya girerken (active) her kabul eden katkıcının hakkı da denetlenir.
CREATE FUNCTION works_contributor_participation() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
  IF NEW.status = 'active' AND OLD.status IS DISTINCT FROM 'active' AND EXISTS (
    SELECT 1 FROM work_contributors c
    WHERE c.work_id = NEW.id AND c.status = 'accepted' AND NOT c.is_lead
      AND contributor_participation_conflict(NEW.id, c.account_id)
  ) THEN
    RAISE EXCEPTION 'contributor_participation: bir katkıcının bu sezondaki katılım hakkı dolu' USING ERRCODE = 'unique_violation';
  END IF;
  RETURN NEW;
END $$;
CREATE TRIGGER works_contributor_participation_trg
  BEFORE UPDATE OF status ON works
  FOR EACH ROW EXECUTE FUNCTION works_contributor_participation();

-- Ödül alıcıları: ödül esere kalır, teslimat kişi başınadır. Tek yazarlı eserde tek satır (%100).
CREATE TABLE award_recipients (
  award_id        uuid NOT NULL REFERENCES awards (id) ON DELETE CASCADE,
  account_id      uuid NOT NULL REFERENCES accounts (id),
  share_bp        smallint NOT NULL CHECK (share_bp BETWEEN 0 AND 10000),
  public_name     text,                       -- ilanda gösterilen ad (gerçek ad rızası verilmişse), yoksa rumuz gösterilir
  delivery_status text NOT NULL DEFAULT 'pending' CHECK (delivery_status IN ('pending', 'contacted', 'delivered', 'declined')),
  delivery_note   text,
  PRIMARY KEY (award_id, account_id)
);

CREATE FUNCTION award_recipients_fill() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
  IF EXISTS (SELECT 1 FROM work_contributors WHERE work_id = NEW.work_id AND status = 'accepted' AND shares_locked_at IS NOT NULL) THEN
    INSERT INTO award_recipients (award_id, account_id, share_bp)
    SELECT NEW.id, account_id, share_bp FROM work_contributors
    WHERE work_id = NEW.work_id AND status = 'accepted';
  ELSE
    INSERT INTO award_recipients (award_id, account_id, share_bp)
    SELECT NEW.id, w.author_account_id, 10000 FROM works w WHERE w.id = NEW.work_id;
  END IF;
  RETURN NEW;
END $$;
CREATE TRIGGER awards_recipients_trg AFTER INSERT ON awards
  FOR EACH ROW EXECUTE FUNCTION award_recipients_fill();

INSERT INTO award_recipients (award_id, account_id, share_bp)
SELECT a.id, w.author_account_id, 10000 FROM awards a JOIN works w ON w.id = a.work_id;

-- Okur görünümü: yalnızca kilitlenmiş (gönderilmiş) ortak eserin kabul eden katkıcıları, rumuzla.
CREATE VIEW reader_work_contributors AS
SELECT c.work_id, c.account_id, p.pen_name, c.role_code, c.is_lead
FROM work_contributors c
JOIN profiles p ON p.account_id = c.account_id
JOIN accounts a ON a.id = c.account_id
WHERE c.status = 'accepted' AND c.shares_locked_at IS NOT NULL AND a.status IN ('active', 'suspended');
