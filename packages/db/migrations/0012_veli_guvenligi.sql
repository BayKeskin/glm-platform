-- Dilim 6 güvenlik gözden geçirmesi.

-- Veli davetinin her gönderimi (ilk davet ve yeniden gönderme) burada sayılır. Saatlik sınır yalnızca
-- yeni bağlantıları sayınca "yeniden gönder" ile aynı adrese dakikada bir ileti gidebiliyordu.
-- Sistemin hatırlatmaları sayılmaz.
CREATE TABLE guardian_invite_sends (
  id                uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  child_account_id  uuid NOT NULL REFERENCES accounts (id) ON DELETE CASCADE,
  link_id           uuid NOT NULL REFERENCES guardian_links (id) ON DELETE CASCADE,
  sent_at           timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX guardian_invite_sends_child_idx ON guardian_invite_sends (child_account_id, sent_at DESC);
