-- Dilim 9: koruma vakaları (K-12), veri talepleri ve telif (K-13), yaptırımlar (K-14), denetim kaydı (K-15)

-- K-12: endişe veliyle ilgiliyse veliyle iletişim kurulmaz (F6); kapanış türü ve gerekçesi; yükseltme anı
ALTER TABLE safeguarding_cases
  ADD COLUMN guardian_is_concern boolean NOT NULL DEFAULT false,
  ADD COLUMN closure_kind        text CHECK (closure_kind IN ('resolved', 'false_alarm', 'referred')),
  ADD COLUMN closure_reason      text,
  ADD COLUMN escalated_at        timestamptz,
  ADD COLUMN assigned_at         timestamptz,
  ADD CONSTRAINT safeguarding_closed_has_reason
    CHECK (status <> 'closed' OR (closure_kind IS NOT NULL AND closure_reason IS NOT NULL));
CREATE INDEX safeguarding_cases_open_idx ON safeguarding_cases (status, severity, opened_at);
CREATE INDEX safeguarding_cases_subject_idx ON safeguarding_cases (subject_account_id);

-- K-13: hazırlanan veri dosyası (nesne deposu yok; dosya veritabanında, teslimden sonra silinir),
-- silme özeti (saklanan kayıtlar ayrı gösterilir) ve telif şikâyeti ayrıntıları
ALTER TABLE data_requests
  ADD COLUMN export_data         jsonb,
  ADD COLUMN export_prepared_at  timestamptz,
  ADD COLUMN retention_summary   jsonb;

ALTER TABLE copyright_claims
  ADD COLUMN explanation_requested_at timestamptz,
  ADD COLUMN author_explanation       text,
  ADD COLUMN decision_note            text,
  ADD COLUMN board_case_id            uuid REFERENCES board_cases (id),
  ADD COLUMN claimant_notified_at     timestamptz;
CREATE INDEX copyright_claims_status_idx ON copyright_claims (status, created_at);
CREATE INDEX data_requests_open_idx ON data_requests (status, due_at);

-- K-14: kurul kararına bağlı yaptırımlar ve kaldırma kaydı
ALTER TABLE sanctions
  ADD COLUMN board_case_id uuid REFERENCES board_cases (id),
  ADD COLUMN lifted_by     uuid REFERENCES accounts (id),
  ADD COLUMN lift_reason   text;
CREATE INDEX sanctions_active_idx ON sanctions (kind) WHERE lifted_at IS NULL;

-- Yarışmadan çıkarma, sonraki yıl yasağı ve ödül geri alma yalnızca sonuçlanmış kurul dosyasıyla yazılır
-- (CLAUDE.md kural 1 ve 8'in aynısı: kodda atlatma yolu yok, veritabanı da reddeder).
CREATE FUNCTION require_board_for_sanction() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
  IF NEW.kind IN ('disqualification', 'next_season_ban', 'award_revoked') THEN
    IF NEW.board_case_id IS NULL
       OR NOT EXISTS (SELECT 1 FROM board_cases c WHERE c.id = NEW.board_case_id AND c.status = 'decided') THEN
      RAISE EXCEPTION 'Bu yaptırım yalnızca sonuçlanmış bir kurul kararıyla uygulanır';
    END IF;
  END IF;
  RETURN NEW;
END;
$$;
CREATE TRIGGER sanctions_board_required BEFORE INSERT ON sanctions
  FOR EACH ROW EXECUTE FUNCTION require_board_for_sanction();
