-- Dilim 10: hakemlik ve sonuç (J-01…J-05, K-09…K-11, S-13, O-15; akışlar E3…E6)

-- K-09: kategorinin final kurulu (3-5 üye). Çocuk düzeylerinde en az bir pedagog ister (uygulama denetler).
CREATE TABLE final_panel_members (
  category_id  uuid NOT NULL REFERENCES categories (id) ON DELETE CASCADE,
  account_id   uuid NOT NULL REFERENCES accounts (id),
  added_by     uuid REFERENCES accounts (id),
  added_at     timestamptz NOT NULL DEFAULT now(),
  PRIMARY KEY (category_id, account_id)
);

-- Tur kilidi ve final kurulunun "ödüle değer eser yok" kararı
ALTER TABLE judging_rounds
  ADD COLUMN locked_by  uuid REFERENCES accounts (id),
  ADD COLUMN locked_at  timestamptz,
  ADD COLUMN no_award   boolean NOT NULL DEFAULT false;

-- Kod üretiminde metinde yazarın rumuzu ya da adı geçen yer sayısı (koordinatör maskeler)
ALTER TABLE blind_codes ADD COLUMN identity_hits integer NOT NULL DEFAULT 0;

-- Çekilme: puan gönderildikten sonra koordinatör onayı bekler. Yeniden atamada önceki atama.
ALTER TABLE judge_assignments
  ADD COLUMN recusal_note           text,
  ADD COLUMN recusal_requested_at   timestamptz,
  ADD COLUMN recusal_decided_by     uuid REFERENCES accounts (id),
  ADD COLUMN committee_note         text,
  ADD COLUMN reminded_at            timestamptz,
  ADD COLUMN replaces_assignment_id uuid REFERENCES judge_assignments (id);

-- Taslak puan: gönderilmeden önce yarım form (J-03 "Taslağı kaydet")
CREATE TABLE judge_score_drafts (
  assignment_id  uuid PRIMARY KEY REFERENCES judge_assignments (id) ON DELETE CASCADE,
  data           jsonb NOT NULL,
  saved_at       timestamptz NOT NULL DEFAULT now()
);

-- Doğruluk hatası işaretini ilmî ekip (ilahiyat uzmanlığı olan kurul üyesi) doğrular ya da reddeder
ALTER TABLE judge_scores
  ADD COLUMN accuracy_verdict     text CHECK (accuracy_verdict IN ('confirmed', 'dismissed')),
  ADD COLUMN accuracy_verified_by uuid REFERENCES accounts (id),
  ADD COLUMN accuracy_verified_at timestamptz;

-- Kilitli puan değiştirilemez. Kilidi yalnızca koordinatör açar (locked_at boşaltılır); açıkken hakem yeniden gönderir.
-- Doğrulama sütunları kilitliyken de yazılabilir.
CREATE FUNCTION forbid_locked_score_change() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
  IF TG_OP = 'DELETE' THEN
    IF OLD.locked_at IS NOT NULL THEN
      RAISE EXCEPTION 'Kilitli hakem puanı silinemez';
    END IF;
    RETURN OLD;
  END IF;
  IF OLD.locked_at IS NOT NULL AND (
       (OLD.theme_fit, OLD.accuracy, OLD.literary_value, OLD.originality, OLD.reader_impact, OLD.weighted_total,
        OLD.serious_accuracy_error, OLD.accuracy_error_note, OLD.rationale, OLD.share_with_author)
       IS DISTINCT FROM
       (NEW.theme_fit, NEW.accuracy, NEW.literary_value, NEW.originality, NEW.reader_impact, NEW.weighted_total,
        NEW.serious_accuracy_error, NEW.accuracy_error_note, NEW.rationale, NEW.share_with_author)
     ) THEN
    RAISE EXCEPTION 'Kilitli hakem puanı değiştirilemez';
  END IF;
  RETURN NEW;
END;
$$;
CREATE TRIGGER judge_scores_locked
  BEFORE UPDATE OR DELETE ON judge_scores
  FOR EACH ROW EXECUTE FUNCTION forbid_locked_score_change();

-- J-05: final kurulu tutanak onayı; "ödüle değer eser yok" oybirliğiyle
CREATE TABLE final_minutes (
  round_id     uuid NOT NULL REFERENCES judging_rounds (id) ON DELETE CASCADE,
  account_id   uuid NOT NULL REFERENCES accounts (id),
  no_award     boolean NOT NULL DEFAULT false,
  approved_at  timestamptz NOT NULL DEFAULT now(),
  PRIMARY KEY (round_id, account_id)
);

-- K-10: kategori sonucu. İki onay ayrı kişilerden; yeniden hesap onayları sıfırlar.
CREATE TABLE category_results (
  category_id              uuid PRIMARY KEY REFERENCES categories (id) ON DELETE CASCADE,
  season_id                uuid NOT NULL REFERENCES seasons (id),
  revision                 smallint NOT NULL DEFAULT 1,
  computed_at              timestamptz NOT NULL DEFAULT now(),
  computed_by              uuid REFERENCES accounts (id),
  coordinator_approved_by  uuid REFERENCES accounts (id),
  coordinator_approved_at  timestamptz,
  data_approved_by         uuid REFERENCES accounts (id),
  data_approved_at         timestamptz,
  announce_at              timestamptz,
  announced_at             timestamptz,
  no_award                 boolean NOT NULL DEFAULT false,
  update_note              text,           -- itiraz ya da geri alma sonrası okura gösterilen güncelleme notu
  CHECK (coordinator_approved_by IS NULL OR data_approved_by IS NULL OR coordinator_approved_by <> data_approved_by)
);

-- Ödül: eşitlikte paylaşılır (aynı tür, iki eser); geri alınınca yükselen eser öncekine bağlanır
DROP INDEX awards_unique_idx;
CREATE UNIQUE INDEX awards_unique_idx ON awards (category_id, kind, work_id) WHERE revoked_at IS NULL;
ALTER TABLE awards
  ADD COLUMN promoted_from  uuid REFERENCES awards (id),
  ADD COLUMN contacted_at   timestamptz,
  ADD COLUMN delivery_note  text,
  ADD COLUMN public_name    text;            -- ilan edilen ad: yetişkinde tercihle, çocukta veli onayıyla; yoksa rumuz
CREATE INDEX awards_category_idx ON awards (category_id) WHERE revoked_at IS NULL;

-- Hakem görünümü: alıntıların eşleşme durumu (kimliksiz)
CREATE VIEW judge_blind_citations AS
SELECT
  b.blind_code,
  p.part_no,
  c.match_status
FROM blind_codes b
JOIN works w ON w.id = b.work_id
JOIN work_parts p ON p.work_id = w.id AND p.status = 'published'
JOIN scripture_citations c ON c.revision_id = p.published_revision_id
WHERE w.status = 'completed';

-- Okur görünümü: ilan edilmiş, geri alınmamış ödüller (O-15, O-11)
CREATE VIEW reader_awards AS
SELECT
  a.id            AS award_id,
  a.season_id,
  s.season_year,
  a.category_id,
  c.genre_code,
  c.level_code,
  c.section,
  c.public_ranking,
  a.kind,
  a.work_id,
  w.title         AS work_title,
  pr.pen_name,
  a.public_name,
  a.announced_at,
  a.promoted_from
FROM awards a
JOIN works w ON w.id = a.work_id
JOIN profiles pr ON pr.account_id = w.author_account_id
JOIN seasons s ON s.id = a.season_id
JOIN categories c ON c.id = a.category_id
WHERE a.revoked_at IS NULL
  AND a.announced_at IS NOT NULL
  AND a.announced_at <= now();

-- Okur görünümü: kategori ilanı ve güncelleme notu
CREATE VIEW reader_category_results AS
SELECT
  r.category_id,
  r.season_id,
  r.announced_at,
  r.no_award,
  r.update_note,
  r.revision
FROM category_results r
WHERE r.announced_at IS NOT NULL
  AND r.announced_at <= now();
