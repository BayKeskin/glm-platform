-- Dilim 8: yönetim (sezon, tema, kategori, kural, rol, liste denetimi, hukuki metin, kaynak)

-- K-03: ilmî onaya gönderilme zamanı
ALTER TABLE themes ADD COLUMN review_requested_at timestamptz;

-- K-05: kilitli kuralları ve formülü veritabanı da korur (CLAUDE.md kural 6)
CREATE FUNCTION forbid_locked_season_rules() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
  IF OLD.rules_locked_at IS NOT NULL
     AND (NEW.rules IS DISTINCT FROM OLD.rules OR NEW.rules_locked_at IS DISTINCT FROM OLD.rules_locked_at) THEN
    RAISE EXCEPTION 'Kilitli sezonun kuralları değiştirilemez';
  END IF;
  RETURN NEW;
END;
$$;
CREATE TRIGGER seasons_rules_locked BEFORE UPDATE ON seasons
  FOR EACH ROW EXECUTE FUNCTION forbid_locked_season_rules();

CREATE FUNCTION forbid_locked_formula() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
  IF OLD.locked_at IS NOT NULL THEN
    RAISE EXCEPTION 'Kilitli formül değiştirilemez';
  END IF;
  IF TG_OP = 'DELETE' THEN RETURN OLD; END IF;
  RETURN NEW;
END;
$$;
CREATE TRIGGER ranking_formulas_locked BEFORE UPDATE OR DELETE ON ranking_formulas
  FOR EACH ROW EXECUTE FUNCTION forbid_locked_formula();

-- K-02: süre uzatma, koordinatör önerir, Üstad onaylar (F1)
CREATE TABLE season_extensions (
  id           uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  season_id    uuid NOT NULL REFERENCES seasons (id) ON DELETE CASCADE,
  field        text NOT NULL CHECK (field IN ('writing_ends_at', 'completion_ends_at', 'reading_ends_at', 'judging_ends_at', 'results_at')),
  old_value    timestamptz NOT NULL,
  new_value    timestamptz NOT NULL,
  reason       text NOT NULL,
  proposed_by  uuid NOT NULL REFERENCES accounts (id),
  approved_by  uuid REFERENCES accounts (id),
  approved_at  timestamptz,
  status       text NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'approved', 'cancelled')),
  created_at   timestamptz NOT NULL DEFAULT now(),
  CHECK (new_value > old_value)
);
CREATE INDEX season_extensions_season_idx ON season_extensions (season_id, status);

-- K-17: taslak hukuki metin; yayımlanan sürüm legal_documents'a geçer ve değişmez
CREATE TABLE legal_drafts (
  id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  kind            legal_document_kind NOT NULL,
  version         text NOT NULL,
  language_code   text NOT NULL REFERENCES languages (code),
  region_code     char(2) REFERENCES regions (code),
  title           text NOT NULL,
  body            text NOT NULL,
  effective_from  timestamptz NOT NULL,
  change_summary  text NOT NULL,
  created_by      uuid NOT NULL REFERENCES accounts (id),
  created_at      timestamptz NOT NULL DEFAULT now(),
  updated_at      timestamptz NOT NULL DEFAULT now()
);
CREATE TRIGGER legal_documents_immutable BEFORE UPDATE ON legal_documents
  FOR EACH ROW EXECUTE FUNCTION forbid_change();
ALTER TABLE legal_documents ADD COLUMN published_by uuid REFERENCES accounts (id);

-- K-19: kaynaklar sürümlenir; düzeltme yeni satırdır, eski satır `replaced_by` ile kapanır
ALTER TABLE scripture_sources
  ADD COLUMN unusable_reason text,
  ADD COLUMN version integer NOT NULL DEFAULT 1,
  ADD COLUMN replaced_by uuid REFERENCES scripture_sources (id),
  ADD COLUMN created_by uuid REFERENCES accounts (id);
ALTER TABLE scripture_sources DROP CONSTRAINT scripture_sources_kind_ref_label_language_code_translation__key;
CREATE UNIQUE INDEX scripture_sources_current_idx
  ON scripture_sources (kind, ref_label, language_code, COALESCE(translation_source, ''))
  WHERE replaced_by IS NULL;

-- Editörlerin "eklenmesi önerilir" dediği alıntılar
CREATE TABLE scripture_suggestions (
  id            uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  kind          text NOT NULL CHECK (kind IN ('quran', 'hadith')),
  cited_ref     text NOT NULL,
  quoted_text   text NOT NULL,
  language_code text NOT NULL REFERENCES languages (code),
  suggested_by  uuid NOT NULL REFERENCES accounts (id),
  status        text NOT NULL DEFAULT 'open' CHECK (status IN ('open', 'accepted', 'rejected')),
  source_id     uuid REFERENCES scripture_sources (id),
  handled_by    uuid REFERENCES accounts (id),
  handled_at    timestamptz,
  created_at    timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX scripture_suggestions_open_idx ON scripture_suggestions (status, created_at);

-- E1: üç gün kuralıyla listeden çıkma nedeni ve günlük liste işleri
ALTER TABLE works ADD COLUMN delist_reason text CHECK (delist_reason IN ('three_day', 'other'));
UPDATE works SET delist_reason = 'other' WHERE NOT listed;

ALTER TABLE daily_lists
  ADD COLUMN revision smallint NOT NULL DEFAULT 1,
  ADD COLUMN correction_reason text;

-- Yeniden hesaplanan liste önerisi: yayımlanana dek yalnızca K-08'de görünür
CREATE TABLE daily_list_recomputes (
  id            uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  list_id       uuid NOT NULL REFERENCES daily_lists (id) ON DELETE CASCADE,
  entries       jsonb NOT NULL,       -- [{ rank, workId, score }]
  differs       boolean NOT NULL,
  created_by    uuid NOT NULL REFERENCES accounts (id),
  created_at    timestamptz NOT NULL DEFAULT now(),
  published_at  timestamptz
);
CREATE INDEX daily_list_recomputes_list_idx ON daily_list_recomputes (list_id, created_at);

-- Günlük liste işinin kaydı: başarısızsa yeniden denenir, veri sorumlusuna uyarı gider
CREATE TABLE list_runs (
  season_id    uuid NOT NULL REFERENCES seasons (id) ON DELETE CASCADE,
  stat_date    date NOT NULL,          -- hesaplanan gün (programın saat dilimine göre)
  status       text NOT NULL CHECK (status IN ('running', 'done', 'failed')),
  attempts     smallint NOT NULL DEFAULT 1,
  error        text,
  started_at   timestamptz NOT NULL DEFAULT now(),
  finished_at  timestamptz,
  PRIMARY KEY (season_id, stat_date)
);

-- Okur görünümü: listeye girme ve düzeltilmiş listeler okurda aynı kalır; yeni sütun eklenmez.
