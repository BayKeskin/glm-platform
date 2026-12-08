-- Dilim 7: kurul, itiraz, şikâyet, yorum denetimi, geri çekme.

-- Kurul oyu: görüş ayrıdır (note), "rehbere örnek karar" önerisi ve yaptırım önerisi oyla birlikte yazılır.
-- Çekilme `vote = 'recused'` satırıdır (neden `note` içinde); çekilen üyeye dosya görünmez.
ALTER TABLE board_votes
  ADD COLUMN guide_example     boolean NOT NULL DEFAULT false,
  ADD COLUMN guide_text        text,
  ADD COLUMN sanction_proposal text;

-- Kurul kararı: seçilen sonuç, kesinleştiren üye ve yazara gidecek gerekçe
ALTER TABLE board_cases
  ADD COLUMN outcome     text,
  ADD COLUMN decided_by  uuid REFERENCES accounts (id),
  ADD COLUMN guide_text  text;
CREATE INDEX board_cases_open_idx ON board_cases (status, is_urgent, opened_at);
CREATE UNIQUE INDEX board_cases_subject_open_idx ON board_cases (subject_type, subject_id) WHERE status = 'open';

-- İtiraz: aynı karara ikinci itiraz yok (geri çekilse de); ek açıklama; sonuç gerekçesi decision_note'ta
ALTER TABLE appeals ADD COLUMN extra text;
CREATE UNIQUE INDEX appeals_one_per_subject ON appeals (subject_type, subject_id);
CREATE INDEX appeals_queue_idx ON appeals (status, submitted_at);

-- Şikâyet sonucu ve şikâyet edene iletilen kısa yanıt
ALTER TABLE reports
  ADD COLUMN outcome         text CHECK (outcome IN ('dismissed', 'removed', 'changes_requested', 'board', 'legal')),
  ADD COLUMN reply_to_reporter text;

-- Yorum hakkı kaldırma ve yorum reddi nedeni kodları comments.moderation_reason içindedir.
-- Yazarın "bu okurun yorumlarını gizle" tercihi: yalnızca yazarın S-10 görünümünü süzer.
CREATE TABLE author_hidden_commenters (
  author_account_id    uuid NOT NULL REFERENCES accounts (id) ON DELETE CASCADE,
  commenter_account_id uuid NOT NULL REFERENCES accounts (id) ON DELETE CASCADE,
  created_at           timestamptz NOT NULL DEFAULT now(),
  PRIMARY KEY (author_account_id, commenter_account_id)
);

-- Geri çekilen eserin ek bilgisi: yazarın nedeni (isteğe bağlı)
ALTER TABLE works ADD COLUMN withdraw_reason text;

-- Yorum başına tek yanıt (B12); eşzamanlı iki yanıt ikinci kayıtta reddedilir
CREATE UNIQUE INDEX comments_one_reply_idx ON comments (parent_comment_id) WHERE parent_comment_id IS NOT NULL;

-- Düzey değişikliği kararında önceki düzey: itiraz kabul edilirse eser eski düzeyine döner (C5)
ALTER TABLE review_decisions ADD COLUMN previous_level_code text REFERENCES levels (code);
