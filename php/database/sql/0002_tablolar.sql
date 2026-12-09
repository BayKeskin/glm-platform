-- Uygulama tabloları: PostgreSQL göçleri 0001–0027'nin son hâli (TypeScript sürümü, packages/db/migrations).
-- Kimlikler CHAR(36) UUID, zamanlar UTC DATETIME(6), dizi ve jsonb sütunları JSON.
-- FK eylemli sütunlara bağlı ve dizi içeren CHECK'ler 0004_kurallar.sql'de tetikleyiciyle korunur.

CREATE TABLE `account_badges` (
  `account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `badge_code` VARCHAR(191) NOT NULL,
  `season_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `earned_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`account_id`,`badge_code`,`season_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `account_blocks` (
  `blocker_account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `blocked_account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`blocker_account_id`,`blocked_account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `account_crafts` (
  `account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `craft_code` VARCHAR(191) NOT NULL,
  `rank` ENUM('candidate','producer','master') NOT NULL DEFAULT 'candidate',
  `granted_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `granted_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `valid_until` DATETIME(6),
  PRIMARY KEY (`account_id`,`craft_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `account_verifications` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `channel` MEDIUMTEXT NOT NULL,
  `target` VARCHAR(191) NOT NULL,
  `code_hash` MEDIUMTEXT NOT NULL,
  `attempts` SMALLINT NOT NULL DEFAULT 0,
  `expires_at` DATETIME(6) NOT NULL,
  `verified_at` DATETIME(6),
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `purpose` VARCHAR(191) NOT NULL DEFAULT 'register',
  `device_fingerprint` MEDIUMTEXT,
  CONSTRAINT `account_verifications_channel_check` CHECK ((`channel` IN ('email', 'phone'))),
  PRIMARY KEY (`id`),
  CONSTRAINT `account_verifications_purpose_check` CHECK ((`purpose` IN ('register', 'login', 'contact_change')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `accounts` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `email` VARCHAR(191),
  `phone` VARCHAR(191),
  `password_hash` MEDIUMTEXT,
  `status` ENUM('pending_verification','pending_guardian','active','suspended','closed') NOT NULL DEFAULT 'pending_verification',
  `birth_date` DATE NOT NULL,
  `region_code` CHAR(2) NOT NULL,
  `ui_language` VARCHAR(191) NOT NULL,
  `timezone` MEDIUMTEXT NOT NULL,
  `is_noncompeting` BOOLEAN NOT NULL DEFAULT FALSE,
  `noncompeting_reason` MEDIUMTEXT,
  `analytics_pseudo_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `two_factor_enabled` BOOLEAN NOT NULL DEFAULT FALSE,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `last_login_at` DATETIME(6),
  `closed_at` DATETIME(6),
  `password_changed_at` DATETIME(6),
  UNIQUE KEY `accounts_analytics_pseudo_id_key` (`analytics_pseudo_id`),
  CONSTRAINT `accounts_check` CHECK (((`email` IS NOT NULL) OR (`phone` IS NOT NULL))),
  UNIQUE KEY `accounts_email_key` (`email`),
  UNIQUE KEY `accounts_phone_key` (`phone`),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `ai_calls` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `purpose` MEDIUMTEXT NOT NULL,
  `subject_type` VARCHAR(191) NOT NULL,
  `subject_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `provider` MEDIUMTEXT NOT NULL,
  `model` MEDIUMTEXT NOT NULL,
  `prompt_version` MEDIUMTEXT NOT NULL,
  `input_hash` MEDIUMTEXT NOT NULL,
  `request_key` MEDIUMTEXT,
  `response_key` MEDIUMTEXT,
  `tokens_in` INT,
  `tokens_out` INT,
  `cost_micros` BIGINT,
  `status` MEDIUMTEXT NOT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  CONSTRAINT `ai_calls_status_check` CHECK ((`status` IN ('ok', 'error', 'timeout', 'refused')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `ai_declarations` (
  `work_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `used_none` BOOLEAN NOT NULL DEFAULT TRUE,
  `used_spellcheck` BOOLEAN NOT NULL DEFAULT FALSE,
  `used_ideation` BOOLEAN NOT NULL DEFAULT FALSE,
  `used_other` BOOLEAN NOT NULL DEFAULT FALSE,
  `detail` MEDIUMTEXT,
  `declared_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`work_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `anthologies` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `season_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `title` MEDIUMTEXT NOT NULL,
  `status` VARCHAR(191) NOT NULL DEFAULT 'selecting',
  `export_media_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `printed_at` DATETIME(6),
  `scope` MEDIUMTEXT,
  `respond_by` DATETIME(6),
  `created_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  CONSTRAINT `anthologies_status_check` CHECK ((`status` IN ('selecting', 'licensing', 'exported', 'printed')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `anthology_items` (
  `anthology_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `work_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `license_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `status` VARCHAR(191) NOT NULL DEFAULT 'invited',
  `sort_order` SMALLINT NOT NULL DEFAULT 0,
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `invited_at` DATETIME(6),
  `responded_at` DATETIME(6),
  `responded_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `display_name` MEDIUMTEXT,
  `contact_enc` MEDIUMTEXT,
  `guardian_request_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `withdrawn_at` DATETIME(6),
  UNIQUE KEY `anthology_items_id_key` (`id`),
  PRIMARY KEY (`anthology_id`,`work_id`),
  CONSTRAINT `anthology_items_status_check` CHECK ((`status` IN ('invited', 'licensed', 'declined', 'no_response')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `api_key_usage` (
  `key_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `day` DATE NOT NULL DEFAULT (CURRENT_DATE),
  `calls` INT NOT NULL DEFAULT 0,
  PRIMARY KEY (`key_id`,`day`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `api_keys` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `client_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `prefix` MEDIUMTEXT NOT NULL,
  `key_hash` VARCHAR(191) NOT NULL,
  `scopes` JSON NOT NULL,
  `expires_at` DATETIME(6) NOT NULL,
  `revoked_at` DATETIME(6),
  `created_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `last_used_at` DATETIME(6),
  UNIQUE KEY `api_keys_key_hash_key` (`key_hash`),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `appeals` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `appellant_account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `subject_type` VARCHAR(191) NOT NULL,
  `subject_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `grounds` MEDIUMTEXT NOT NULL,
  `status` ENUM('submitted','under_review','upheld','overturned','partially_overturned','withdrawn','rejected_late') NOT NULL DEFAULT 'submitted',
  `submitted_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `deadline_at` DATETIME(6) NOT NULL,
  `original_decider_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `reviewer_account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `decided_at` DATETIME(6),
  `decision_note` MEDIUMTEXT,
  `extra` MEDIUMTEXT,
  CONSTRAINT `appeals_check` CHECK (((`reviewer_account_id` IS NULL) OR (`reviewer_account_id` <> `original_decider_id`))),
  PRIMARY KEY (`id`),
  CONSTRAINT `appeals_subject_type_check` CHECK ((`subject_type` IN ('review_decision', 'work_result', 'sanction', 'fraud_flag', 'rank_application')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `audit_log` (
  `id` BIGINT NOT NULL AUTO_INCREMENT,
  `actor_account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `actor_role` MEDIUMTEXT,
  `action` MEDIUMTEXT NOT NULL,
  `subject_type` VARCHAR(191) NOT NULL,
  `subject_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `old_data` JSON,
  `new_data` JSON,
  `reason` MEDIUMTEXT,
  `ip_address` VARCHAR(45),
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `author_hidden_commenters` (
  `author_account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `commenter_account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`author_account_id`,`commenter_account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `award_recipients` (
  `award_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `share_bp` SMALLINT NOT NULL,
  `public_name` MEDIUMTEXT,
  `delivery_status` VARCHAR(191) NOT NULL DEFAULT 'pending',
  `delivery_note` MEDIUMTEXT,
  CONSTRAINT `award_recipients_delivery_status_check` CHECK ((`delivery_status` IN ('pending', 'contacted', 'delivered', 'declined'))),
  PRIMARY KEY (`award_id`,`account_id`),
  CONSTRAINT `award_recipients_share_bp_check` CHECK (((`share_bp` >= 0) AND (`share_bp` <= 10000)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `awards` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `season_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `category_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `kind` VARCHAR(191) NOT NULL,
  `work_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `announced_at` DATETIME(6),
  `public_name_consent_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `delivery_status` VARCHAR(191) NOT NULL DEFAULT 'pending',
  `revoked_at` DATETIME(6),
  `revoke_reason` MEDIUMTEXT,
  `promoted_from` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `contacted_at` DATETIME(6),
  `delivery_note` MEDIUMTEXT,
  `public_name` MEDIUMTEXT,
  CONSTRAINT `awards_delivery_status_check` CHECK ((`delivery_status` IN ('pending', 'contacted', 'delivered', 'declined'))),
  CONSTRAINT `awards_kind_check` CHECK ((`kind` IN ('first', 'second', 'third', 'readers_choice'))),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `badges` (
  `code` VARCHAR(191) NOT NULL,
  `name_i18n` JSON NOT NULL,
  `tier` SMALLINT NOT NULL,
  `required_days` SMALLINT NOT NULL,
  `vote_weight` DECIMAL(4,3) NOT NULL DEFAULT 1,
  PRIMARY KEY (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `blind_codes` (
  `work_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `blind_code` VARCHAR(191) NOT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `identity_hits` INT NOT NULL DEFAULT 0,
  UNIQUE KEY `blind_codes_blind_code_key` (`blind_code`),
  PRIMARY KEY (`work_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `board_cases` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `submission_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `subject_type` VARCHAR(191) NOT NULL,
  `subject_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `reason` MEDIUMTEXT NOT NULL,
  `is_urgent` BOOLEAN NOT NULL DEFAULT FALSE,
  `status` VARCHAR(191) NOT NULL DEFAULT 'open',
  `opened_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `opened_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `decided_at` DATETIME(6),
  `outcome_note` MEDIUMTEXT,
  `guide_update_needed` BOOLEAN NOT NULL DEFAULT FALSE,
  `outcome` MEDIUMTEXT,
  `decided_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `guide_text` MEDIUMTEXT,
  PRIMARY KEY (`id`),
  CONSTRAINT `board_cases_reason_check` CHECK ((`reason` IN ('religious_dispute', 'borderline', 'repeat_violation', 'appeal', 'second_review_mismatch', 'other'))),
  CONSTRAINT `board_cases_status_check` CHECK ((`status` IN ('open', 'decided')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `board_votes` (
  `case_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `member_account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `vote` MEDIUMTEXT NOT NULL,
  `note` MEDIUMTEXT,
  `voted_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `guide_example` BOOLEAN NOT NULL DEFAULT FALSE,
  `guide_text` MEDIUMTEXT,
  `sanction_proposal` MEDIUMTEXT,
  PRIMARY KEY (`case_id`,`member_account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `categories` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `season_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `genre_code` VARCHAR(191) NOT NULL,
  `level_code` VARCHAR(191) NOT NULL,
  `section` ENUM('authors','everyone','little_pens') NOT NULL,
  `language_code` VARCHAR(191) NOT NULL,
  `is_open` BOOLEAN NOT NULL DEFAULT FALSE,
  `judge_weight` DECIMAL(4,3) NOT NULL,
  `reader_weight` DECIMAL(4,3) NOT NULL,
  `min_votes` INT NOT NULL DEFAULT 1,
  `max_votes_per_reader` SMALLINT,
  `public_ranking` BOOLEAN NOT NULL DEFAULT TRUE,
  CONSTRAINT `categories_check` CHECK (((`judge_weight` + `reader_weight`) = (1))),
  PRIMARY KEY (`id`),
  UNIQUE KEY `categories_season_id_genre_code_level_code_section_language_key` (`season_id`,`genre_code`,`level_code`,`section`,`language_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `category_results` (
  `category_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `season_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `revision` SMALLINT NOT NULL DEFAULT 1,
  `computed_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `computed_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `coordinator_approved_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `coordinator_approved_at` DATETIME(6),
  `data_approved_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `data_approved_at` DATETIME(6),
  `announce_at` DATETIME(6),
  `announced_at` DATETIME(6),
  `no_award` BOOLEAN NOT NULL DEFAULT FALSE,
  `update_note` MEDIUMTEXT,
  CONSTRAINT `category_results_check` CHECK (((`coordinator_approved_by` IS NULL) OR (`data_approved_by` IS NULL) OR (`coordinator_approved_by` <> `data_approved_by`))),
  PRIMARY KEY (`category_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `comments` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `part_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `author_account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `parent_comment_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `liked_aspect` MEDIUMTEXT,
  `improvable_aspect` MEDIUMTEXT,
  `reply_body` MEDIUMTEXT,
  `status` VARCHAR(191) NOT NULL DEFAULT 'pending',
  `premoderated` BOOLEAN NOT NULL,
  `screening_flag` MEDIUMTEXT,
  `moderated_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `moderated_at` DATETIME(6),
  `moderation_reason` MEDIUMTEXT,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `version` INT NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  CONSTRAINT `comments_screening_flag_check` CHECK ((`screening_flag` IN ('green', 'yellow', 'red', 'unscanned'))),
  CONSTRAINT `comments_status_check` CHECK ((`status` IN ('pending', 'published', 'rejected', 'removed')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `conflict_declarations` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `declarer_account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `subject_account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `season_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `reason` MEDIUMTEXT NOT NULL,
  `declared_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  CONSTRAINT `conflict_declarations_reason_check` CHECK ((`reason` IN ('none', 'kinship', 'student', 'business', 'friendship', 'other')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `consents` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `document_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `granted_by_account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `guardian_link_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `subject_type` MEDIUMTEXT,
  `subject_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `granted_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `revoked_at` DATETIME(6),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `content_licenses` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `work_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `kind` VARCHAR(191) NOT NULL,
  `consent_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `granted_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `revoked_at` DATETIME(6),
  CONSTRAINT `content_licenses_kind_check` CHECK ((`kind` IN ('platform', 'anthology', 'question_reuse', 'translation', 'machine_translation'))),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `copyright_claims` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `claimant_name` MEDIUMTEXT NOT NULL,
  `claimant_email` MEDIUMTEXT NOT NULL,
  `claimant_account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `work_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `original_ref` MEDIUMTEXT NOT NULL,
  `detail` MEDIUMTEXT NOT NULL,
  `status` VARCHAR(191) NOT NULL DEFAULT 'open',
  `handled_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `decided_at` DATETIME(6),
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `explanation_requested_at` DATETIME(6),
  `author_explanation` MEDIUMTEXT,
  `decision_note` MEDIUMTEXT,
  `board_case_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `claimant_notified_at` DATETIME(6),
  PRIMARY KEY (`id`),
  CONSTRAINT `copyright_claims_status_check` CHECK ((`status` IN ('open', 'reviewing', 'upheld', 'rejected')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `crafts` (
  `code` VARCHAR(191) NOT NULL,
  `name_i18n` JSON NOT NULL,
  `rank_titles_i18n` JSON NOT NULL,
  `is_open` BOOLEAN NOT NULL DEFAULT FALSE,
  PRIMARY KEY (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `critiques` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `critic_account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `work_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `title` MEDIUMTEXT NOT NULL,
  `body` MEDIUMTEXT NOT NULL,
  `status` VARCHAR(191) NOT NULL DEFAULT 'draft',
  `reviewed_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `published_at` DATETIME(6),
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `review_note` MEDIUMTEXT,
  `reply_body` MEDIUMTEXT,
  `replied_at` DATETIME(6),
  `submitted_at` DATETIME(6),
  `updated_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  CONSTRAINT `critiques_status_check` CHECK ((`status` IN ('draft', 'in_review', 'published', 'rejected', 'removed')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `daily_list_entries` (
  `list_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `rank` SMALLINT NOT NULL,
  `work_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `score` DECIMAL(8,5),
  UNIQUE KEY `daily_list_entries_list_id_work_id_key` (`list_id`,`work_id`),
  PRIMARY KEY (`list_id`,`rank`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `daily_list_recomputes` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `list_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `entries` JSON NOT NULL,
  `differs` BOOLEAN NOT NULL,
  `created_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `published_at` DATETIME(6),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `daily_lists` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `category_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `list_date` DATE NOT NULL,
  `kind` VARCHAR(191) NOT NULL,
  `formula_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `computed_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `published_at` DATETIME(6),
  `revision` SMALLINT NOT NULL DEFAULT 1,
  `correction_reason` MEDIUMTEXT,
  UNIQUE KEY `daily_lists_category_id_list_date_kind_key` (`category_id`,`list_date`,`kind`),
  CONSTRAINT `daily_lists_kind_check` CHECK ((`kind` IN ('top10', 'new_works', 'readers_discovery'))),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `data_requests` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `requested_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `kind` MEDIUMTEXT NOT NULL,
  `work_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `detail` MEDIUMTEXT,
  `status` VARCHAR(191) NOT NULL DEFAULT 'open',
  `requested_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `due_at` DATETIME(6) NOT NULL,
  `handled_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `completed_at` DATETIME(6),
  `result_note` MEDIUMTEXT,
  `export_media_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `works_choice` MEDIUMTEXT,
  `export_data` JSON,
  `export_prepared_at` DATETIME(6),
  `retention_summary` JSON,
  CONSTRAINT `data_requests_kind_check` CHECK ((`kind` IN ('access', 'rectify', 'erase', 'export', 'work_removal'))),
  PRIMARY KEY (`id`),
  CONSTRAINT `data_requests_status_check` CHECK ((`status` IN ('open', 'in_progress', 'completed', 'rejected', 'withdrawn'))),
  CONSTRAINT `data_requests_works_choice_check` CHECK ((`works_choice` IN ('remove', 'keep_pen_name')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `devices` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `fingerprint_hash` VARCHAR(191) NOT NULL,
  `platform` MEDIUMTEXT NOT NULL,
  `push_token` MEDIUMTEXT,
  `first_seen_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `last_seen_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  UNIQUE KEY `devices_account_id_fingerprint_hash_key` (`account_id`,`fingerprint_hash`),
  PRIMARY KEY (`id`),
  CONSTRAINT `devices_platform_check` CHECK ((`platform` IN ('web', 'ios', 'android')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `editor_shifts` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `language_code` VARCHAR(191) NOT NULL,
  `starts_at` DATETIME(6) NOT NULL,
  `ends_at` DATETIME(6) NOT NULL,
  `shift_date` DATE,
  `slot` VARCHAR(191),
  `assigned_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `handover_reason` MEDIUMTEXT,
  `handover_requested_at` DATETIME(6),
  `backup_called_at` DATETIME(6),
  `no_show_notified_at` DATETIME(6),
  `cancelled_at` DATETIME(6),
  CONSTRAINT `editor_shifts_check` CHECK ((`ends_at` > `starts_at`)),
  PRIMARY KEY (`id`),
  CONSTRAINT `editor_shifts_slot_check` CHECK ((`slot` IN ('morning', 'noon', 'evening')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `final_minutes` (
  `round_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `no_award` BOOLEAN NOT NULL DEFAULT FALSE,
  `approved_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`round_id`,`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `final_panel_members` (
  `category_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `added_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `added_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`category_id`,`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `follows` (
  `account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `work_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `notify` BOOLEAN NOT NULL DEFAULT TRUE,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`account_id`,`work_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `fraud_flags` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `subject_type` MEDIUMTEXT NOT NULL,
  `subject_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `work_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `signal` MEDIUMTEXT NOT NULL,
  `score` DECIMAL(4,3),
  `evidence` JSON NOT NULL DEFAULT ('{}'),
  `status` VARCHAR(191) NOT NULL DEFAULT 'open',
  `author_involved` BOOLEAN,
  `reviewed_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `reviewed_at` DATETIME(6),
  `note` MEDIUMTEXT,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  CONSTRAINT `fraud_flags_signal_check` CHECK ((`signal` IN ('same_device', 'same_network', 'burst', 'too_fast', 'campaign', 'automation', 'report'))),
  CONSTRAINT `fraud_flags_status_check` CHECK ((`status` IN ('open', 'confirmed', 'cleared'))),
  CONSTRAINT `fraud_flags_subject_type_check` CHECK ((`subject_type` IN ('vote', 'account', 'work', 'reading')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `genres` (
  `code` VARCHAR(191) NOT NULL,
  `name_i18n` JSON NOT NULL,
  `craft_code` VARCHAR(191) NOT NULL,
  `publish_mode` MEDIUMTEXT NOT NULL,
  `editor_mode` MEDIUMTEXT NOT NULL,
  `min_words` INT,
  `max_words` INT,
  `max_lines` INT,
  `max_pieces` SMALLINT,
  `max_pages` SMALLINT,
  `min_part_words` INT,
  `requires_media` BOOLEAN NOT NULL DEFAULT FALSE,
  `media_rules` JSON,
  `review_target_hours` INT,
  `review_limit_hours` INT,
  CONSTRAINT `genres_editor_mode_check` CHECK ((`editor_mode` IN ('prose', 'poetry', 'script', 'visual', 'video'))),
  PRIMARY KEY (`code`),
  CONSTRAINT `genres_publish_mode_check` CHECK ((`publish_mode` IN ('single', 'serial')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `guardian_invite_sends` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `child_account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `link_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `sent_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `guardian_links` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `child_account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `guardian_account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `guardian_contact` VARCHAR(191) NOT NULL,
  `relationship` MEDIUMTEXT,
  `status` ENUM('pending','approved','rejected','revoked','expired') NOT NULL DEFAULT 'pending',
  `token_hash` MEDIUMTEXT NOT NULL,
  `reminder_count` SMALLINT NOT NULL DEFAULT 0,
  `requested_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `expires_at` DATETIME(6) NOT NULL,
  `decided_at` DATETIME(6),
  `guardian_name` MEDIUMTEXT,
  `verification_method` MEDIUMTEXT,
  `token_enc` MEDIUMTEXT,
  `last_sent_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `frozen_at` DATETIME(6),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `guardian_requests` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `link_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `kind` MEDIUMTEXT NOT NULL,
  `subject_type` MEDIUMTEXT,
  `subject_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `detail` MEDIUMTEXT,
  `announce_name` MEDIUMTEXT,
  `status` VARCHAR(191) NOT NULL DEFAULT 'pending',
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `due_at` DATETIME(6) NOT NULL,
  `decided_at` DATETIME(6),
  `decided_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  CONSTRAINT `guardian_requests_kind_check` CHECK ((`kind` IN ('anthology', 'public_name', 'workshop'))),
  PRIMARY KEY (`id`),
  CONSTRAINT `guardian_requests_status_check` CHECK ((`status` IN ('pending', 'approved', 'rejected', 'expired')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `guide_acknowledgements` (
  `account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `language_code` VARCHAR(191) NOT NULL,
  `version` INT NOT NULL,
  `acknowledged_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`account_id`,`language_code`,`version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `institution_members` (
  `institution_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `member_role` MEDIUMTEXT NOT NULL,
  `approved_at` DATETIME(6),
  `position` MEDIUMTEXT,
  `evidence_kind` MEDIUMTEXT,
  `evidence` MEDIUMTEXT,
  `requested_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `decided_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `rejected_at` DATETIME(6),
  `reject_reason` MEDIUMTEXT,
  `ended_at` DATETIME(6),
  CONSTRAINT `institution_members_evidence_kind_check` CHECK ((`evidence_kind` IN ('email', 'document'))),
  CONSTRAINT `institution_members_member_role_check` CHECK ((`member_role` IN ('teacher', 'admin'))),
  PRIMARY KEY (`institution_id`,`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `institutions` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `kind` MEDIUMTEXT NOT NULL,
  `name` MEDIUMTEXT NOT NULL,
  `region_code` CHAR(2) NOT NULL,
  `city` MEDIUMTEXT,
  `verified_at` DATETIME(6),
  `verified_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `created_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  CONSTRAINT `institutions_kind_check` CHECK ((`kind` IN ('school', 'publisher', 'studio'))),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `judge_assignments` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `round_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `judge_account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `blind_code` VARCHAR(191) NOT NULL,
  `is_tiebreak` BOOLEAN NOT NULL DEFAULT FALSE,
  `status` VARCHAR(191) NOT NULL DEFAULT 'assigned',
  `recusal_reason` MEDIUMTEXT,
  `assigned_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `submitted_at` DATETIME(6),
  `recusal_note` MEDIUMTEXT,
  `recusal_requested_at` DATETIME(6),
  `recusal_decided_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `committee_note` MEDIUMTEXT,
  `reminded_at` DATETIME(6),
  `replaces_assignment_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  PRIMARY KEY (`id`),
  UNIQUE KEY `judge_assignments_round_id_judge_account_id_blind_code_key` (`round_id`,`judge_account_id`,`blind_code`),
  CONSTRAINT `judge_assignments_status_check` CHECK ((`status` IN ('assigned', 'in_progress', 'submitted', 'recused', 'reassigned')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `judge_score_drafts` (
  `assignment_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `data` JSON NOT NULL,
  `saved_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`assignment_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `judge_scores` (
  `assignment_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `theme_fit` DECIMAL(4,1) NOT NULL,
  `accuracy` DECIMAL(4,1) NOT NULL,
  `literary_value` DECIMAL(4,1) NOT NULL,
  `originality` DECIMAL(4,1) NOT NULL,
  `reader_impact` DECIMAL(4,1) NOT NULL,
  `weighted_total` DECIMAL(5,2) NOT NULL,
  `serious_accuracy_error` BOOLEAN NOT NULL DEFAULT FALSE,
  `accuracy_error_note` MEDIUMTEXT,
  `rationale` MEDIUMTEXT NOT NULL,
  `share_with_author` BOOLEAN NOT NULL DEFAULT FALSE,
  `locked_at` DATETIME(6),
  `accuracy_verdict` MEDIUMTEXT,
  `accuracy_verified_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `accuracy_verified_at` DATETIME(6),
  CONSTRAINT `judge_scores_accuracy_check` CHECK (((`accuracy` >= (0)) AND (`accuracy` <= (100)))),
  CONSTRAINT `judge_scores_accuracy_verdict_check` CHECK ((`accuracy_verdict` IN ('confirmed', 'dismissed'))),
  CONSTRAINT `judge_scores_check` CHECK (((NOT `serious_accuracy_error`) OR (`accuracy_error_note` IS NOT NULL))),
  CONSTRAINT `judge_scores_literary_value_check` CHECK (((`literary_value` >= (0)) AND (`literary_value` <= (100)))),
  CONSTRAINT `judge_scores_originality_check` CHECK (((`originality` >= (0)) AND (`originality` <= (100)))),
  PRIMARY KEY (`assignment_id`),
  CONSTRAINT `judge_scores_reader_impact_check` CHECK (((`reader_impact` >= (0)) AND (`reader_impact` <= (100)))),
  CONSTRAINT `judge_scores_theme_fit_check` CHECK (((`theme_fit` >= (0)) AND (`theme_fit` <= (100))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `judging_rounds` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `season_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `category_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `stage` VARCHAR(191) NOT NULL,
  `status` VARCHAR(191) NOT NULL DEFAULT 'planned',
  `judges_per_work` SMALLINT NOT NULL DEFAULT 2,
  `divergence_threshold` DECIMAL(5,2) NOT NULL,
  `shortlist_size` SMALLINT,
  `opens_at` DATETIME(6),
  `closes_at` DATETIME(6),
  `locked_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `locked_at` DATETIME(6),
  `no_award` BOOLEAN NOT NULL DEFAULT FALSE,
  UNIQUE KEY `judging_rounds_category_id_stage_key` (`category_id`,`stage`),
  PRIMARY KEY (`id`),
  CONSTRAINT `judging_rounds_stage_check` CHECK ((`stage` IN ('preliminary', 'final'))),
  CONSTRAINT `judging_rounds_status_check` CHECK ((`status` IN ('planned', 'open', 'closed', 'locked')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `languages` (
  `code` VARCHAR(191) NOT NULL,
  `name_native` MEDIUMTEXT NOT NULL,
  `direction` VARCHAR(191) NOT NULL DEFAULT 'ltr',
  `ui_enabled` BOOLEAN NOT NULL DEFAULT FALSE,
  `content_enabled` BOOLEAN NOT NULL DEFAULT FALSE,
  `search_config` MEDIUMTEXT,
  `word_count_mode` VARCHAR(191) NOT NULL DEFAULT 'space',
  `ui_translation_ready_at` DATETIME(6),
  `guide_approved_at` DATETIME(6),
  `screening_test_at` DATETIME(6),
  `screening_test_note` MEDIUMTEXT,
  CONSTRAINT `languages_direction_check` CHECK ((`direction` IN ('ltr', 'rtl'))),
  PRIMARY KEY (`code`),
  CONSTRAINT `languages_word_count_mode_check` CHECK ((`word_count_mode` IN ('space', 'segmenter')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `legal_documents` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `kind` ENUM('terms','privacy_notice','contest_rules','content_license','anthology_license','guardian_consent','public_name_consent','translation_license','data_transfer_notice','conflict_declaration') NOT NULL,
  `version` VARCHAR(191) NOT NULL,
  `language_code` VARCHAR(191) NOT NULL,
  `region_code` CHAR(2),
  `title` MEDIUMTEXT NOT NULL,
  `body` MEDIUMTEXT NOT NULL,
  `effective_from` DATETIME(6) NOT NULL,
  `change_summary` MEDIUMTEXT,
  `published_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  UNIQUE KEY `legal_documents_kind_version_language_code_region_code_key` (`kind`,`version`,`language_code`,`region_code`),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `legal_drafts` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `kind` ENUM('terms','privacy_notice','contest_rules','content_license','anthology_license','guardian_consent','public_name_consent','translation_license','data_transfer_notice','conflict_declaration') NOT NULL,
  `version` MEDIUMTEXT NOT NULL,
  `language_code` VARCHAR(191) NOT NULL,
  `region_code` CHAR(2),
  `title` MEDIUMTEXT NOT NULL,
  `body` MEDIUMTEXT NOT NULL,
  `effective_from` DATETIME(6) NOT NULL,
  `change_summary` MEDIUMTEXT NOT NULL,
  `created_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `levels` (
  `code` VARCHAR(191) NOT NULL,
  `name_i18n` JSON NOT NULL,
  `reader_min_age` SMALLINT NOT NULL,
  `reader_max_age` SMALLINT,
  `sort_order` SMALLINT NOT NULL,
  `content_rules` MEDIUMTEXT,
  PRIMARY KEY (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `list_runs` (
  `season_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `stat_date` DATE NOT NULL,
  `status` MEDIUMTEXT NOT NULL,
  `attempts` SMALLINT NOT NULL DEFAULT 1,
  `error` MEDIUMTEXT,
  `started_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `finished_at` DATETIME(6),
  PRIMARY KEY (`season_id`,`stat_date`),
  CONSTRAINT `list_runs_status_check` CHECK ((`status` IN ('running', 'done', 'failed')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `little_pen_entries` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `work_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `child_pen_name` MEDIUMTEXT NOT NULL,
  `child_age` SMALLINT NOT NULL,
  `submitted_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `submitter_kind` MEDIUMTEXT NOT NULL,
  `institution_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `guardian_contact_enc` MEDIUMTEXT,
  `guardian_token_hash` VARCHAR(191),
  `guardian_status` MEDIUMTEXT NOT NULL,
  `guardian_due_at` DATETIME(6),
  `guardian_decided_at` DATETIME(6),
  `own_work_declared_at` DATETIME(6) NOT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `guardian_account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `withdrawn_at` DATETIME(6),
  `withdrawn_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  CONSTRAINT `little_pen_entries_check` CHECK (((`submitter_kind` = 'guardian') OR (`guardian_contact_enc` IS NOT NULL))),
  CONSTRAINT `little_pen_entries_child_age_check` CHECK (((`child_age` >= 3) AND (`child_age` <= 17))),
  CONSTRAINT `little_pen_entries_guardian_status_check` CHECK ((`guardian_status` IN ('pending', 'approved', 'rejected', 'expired'))),
  UNIQUE KEY `little_pen_entries_guardian_token_hash_key` (`guardian_token_hash`),
  PRIMARY KEY (`id`),
  CONSTRAINT `little_pen_entries_submitter_kind_check` CHECK ((`submitter_kind` IN ('teacher', 'guardian'))),
  UNIQUE KEY `little_pen_entries_work_id_key` (`work_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `login_attempts` (
  `id` BIGINT NOT NULL AUTO_INCREMENT,
  `key_hash` VARCHAR(191) NOT NULL,
  `succeeded` BOOLEAN NOT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `media_assets` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `owner_account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `kind` MEDIUMTEXT NOT NULL,
  `storage_key` VARCHAR(191) NOT NULL,
  `mime_type` MEDIUMTEXT NOT NULL,
  `byte_size` BIGINT NOT NULL,
  `width` INT,
  `height` INT,
  `duration_ms` INT,
  `checksum` MEDIUMTEXT NOT NULL,
  `status` VARCHAR(191) NOT NULL DEFAULT 'uploaded',
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `file_name` MEDIUMTEXT,
  `alt_text` MEDIUMTEXT,
  `external_url` MEDIUMTEXT,
  `third_party_declared` BOOLEAN NOT NULL DEFAULT FALSE,
  `persons_declared` BOOLEAN NOT NULL DEFAULT FALSE,
  `received_bytes` BIGINT NOT NULL DEFAULT 0,
  `failure_reason` MEDIUMTEXT,
  `sort_order` SMALLINT NOT NULL DEFAULT 0,
  `updated_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `scanned_at` DATETIME(6),
  `scan_engine` MEDIUMTEXT,
  CONSTRAINT `media_assets_kind_check` CHECK ((`kind` IN ('image', 'video', 'audio', 'document', 'export', 'link'))),
  CONSTRAINT `media_assets_link_check` CHECK (((`kind` <> 'link') OR (`external_url` IS NOT NULL))),
  PRIMARY KEY (`id`),
  CONSTRAINT `media_assets_status_check` CHECK ((`status` IN ('receiving', 'uploaded', 'processing', 'ready', 'rejected', 'failed', 'deleted'))),
  UNIQUE KEY `media_assets_storage_key_key` (`storage_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `notification_preferences` (
  `account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `kind` VARCHAR(191) NOT NULL,
  `in_app` BOOLEAN NOT NULL DEFAULT TRUE,
  `push` BOOLEAN NOT NULL DEFAULT TRUE,
  `email` BOOLEAN NOT NULL DEFAULT FALSE,
  PRIMARY KEY (`account_id`,`kind`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `notification_settings` (
  `account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `quiet_from` TIME,
  `quiet_to` TIME,
  `daily_push_limit` SMALLINT,
  `daily_read_minutes` SMALLINT,
  `comments_allowed` BOOLEAN NOT NULL DEFAULT TRUE,
  CONSTRAINT `notification_settings_daily_read_minutes_check` CHECK ((`daily_read_minutes` > 0)),
  PRIMARY KEY (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `notifications` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `kind` VARCHAR(191) NOT NULL,
  `payload` JSON NOT NULL DEFAULT ('{}'),
  `channel` VARCHAR(191) NOT NULL,
  `scheduled_for` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `sent_at` DATETIME(6),
  `read_at` DATETIME(6),
  `failed_reason` MEDIUMTEXT,
  `dedupe_key` VARCHAR(191),
  CONSTRAINT `notifications_channel_check` CHECK ((`channel` IN ('in_app', 'push', 'email', 'sms'))),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `oauth_clients` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `name` MEDIUMTEXT NOT NULL,
  `client_type` MEDIUMTEXT NOT NULL,
  `redirect_uris` JSON NOT NULL DEFAULT ('[]'),
  `allowed_scopes` JSON NOT NULL,
  `allows_minors` BOOLEAN NOT NULL DEFAULT FALSE,
  `secret_enc` MEDIUMTEXT,
  `status` VARCHAR(191) NOT NULL DEFAULT 'active',
  `created_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  CONSTRAINT `oauth_clients_client_type_check` CHECK ((`client_type` IN ('web', 'native', 'service'))),
  PRIMARY KEY (`id`),
  CONSTRAINT `oauth_clients_status_check` CHECK ((`status` IN ('active', 'suspended')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `oauth_grants` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `client_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `scopes` JSON NOT NULL,
  `pairwise_sub` VARCHAR(191) NOT NULL,
  `consent_text_version` MEDIUMTEXT NOT NULL,
  `granted_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `revoked_at` DATETIME(6),
  UNIQUE KEY `oauth_grants_account_id_client_id_key` (`account_id`,`client_id`),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `oidc_signing_keys` (
  `kid` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `private_enc` MEDIUMTEXT NOT NULL,
  `public_jwk` JSON NOT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `retired_at` DATETIME(6),
  PRIMARY KEY (`kid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `oidc_store` (
  `model` VARCHAR(191) NOT NULL,
  `id` VARCHAR(191) NOT NULL,
  `payload` JSON NOT NULL,
  `grant_id` VARCHAR(191),
  `user_code` VARCHAR(191),
  `uid` VARCHAR(191),
  `expires_at` DATETIME(6),
  `consumed_at` DATETIME(6),
  PRIMARY KEY (`model`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `part_daily_stats` (
  `part_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `stat_date` DATE NOT NULL,
  `verified_readers` INT NOT NULL DEFAULT 0,
  `weighted_readers` DECIMAL(12,3) NOT NULL DEFAULT 0,
  `vote_count` INT NOT NULL DEFAULT 0,
  `vote_avg` DECIMAL(5,3),
  `continuation_rate` DECIMAL(5,4),
  PRIMARY KEY (`part_id`,`stat_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `part_media` (
  `revision_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `media_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `sort_order` SMALLINT NOT NULL DEFAULT 0,
  `caption` MEDIUMTEXT,
  PRIMARY KEY (`revision_id`,`media_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `part_revisions` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `part_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `revision_no` INT NOT NULL,
  `kind` MEDIUMTEXT NOT NULL,
  `body` JSON NOT NULL,
  `body_text` MEDIUMTEXT NOT NULL,
  `word_count` INT NOT NULL,
  `line_count` INT,
  `page_count` SMALLINT,
  `content_hash` MEDIUMTEXT NOT NULL,
  `created_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  CONSTRAINT `part_revisions_kind_check` CHECK ((`kind` IN ('original', 'resubmission', 'typo_fix'))),
  UNIQUE KEY `part_revisions_part_id_revision_no_key` (`part_id`,`revision_no`),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `password_resets` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `token_hash` VARCHAR(191) NOT NULL,
  `expires_at` DATETIME(6) NOT NULL,
  `used_at` DATETIME(6),
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `password_resets_token_hash_key` (`token_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `pen_name_blocklist` (
  `word` VARCHAR(191) NOT NULL,
  PRIMARY KEY (`word`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `profiles` (
  `account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `pen_name` VARCHAR(191) NOT NULL,
  `real_name` MEDIUMTEXT,
  `show_real_name` BOOLEAN NOT NULL DEFAULT FALSE,
  `bio` MEDIUMTEXT,
  `avatar_media_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `content_languages` JSON NOT NULL DEFAULT ('[]'),
  `updated_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `pen_name_changed_at` DATETIME(6),
  `interest_genres` JSON NOT NULL DEFAULT ('[]'),
  UNIQUE KEY `profiles_pen_name_key` (`pen_name`),
  PRIMARY KEY (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `programs` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `slug` VARCHAR(191) NOT NULL,
  `name_i18n` JSON NOT NULL,
  `organizer` MEDIUMTEXT NOT NULL,
  `region_code` CHAR(2),
  `default_language` VARCHAR(191) NOT NULL,
  `timezone` MEDIUMTEXT NOT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `programs_slug_key` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `publishing_guide_entries` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `code` VARCHAR(191) NOT NULL,
  `language_code` VARCHAR(191) NOT NULL,
  `version` INT NOT NULL,
  `title` MEDIUMTEXT NOT NULL,
  `body` MEDIUMTEXT NOT NULL,
  `example_decisions` JSON NOT NULL DEFAULT ('[]'),
  `source_case_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `effective_from` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `section` VARCHAR(191) NOT NULL DEFAULT 'general',
  UNIQUE KEY `publishing_guide_entries_code_language_code_version_key` (`code`,`language_code`,`version`),
  PRIMARY KEY (`id`),
  CONSTRAINT `publishing_guide_entries_section_check` CHECK ((`section` IN ('general', 'level', 'scripture', 'sacred_figures', 'decision')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `question_exports` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `work_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `license_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `exported_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `exported_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `rank_application_reviews` (
  `application_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `reviewer_account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `verdict` MEDIUMTEXT,
  `note` MEDIUMTEXT,
  `recused` BOOLEAN NOT NULL DEFAULT FALSE,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  CONSTRAINT `rank_application_reviews_check` CHECK ((`recused` OR (`verdict` IS NOT NULL))),
  CONSTRAINT `rank_application_reviews_check1` CHECK (((`verdict` <> 'reject') OR (`note` IS NOT NULL))),
  PRIMARY KEY (`application_id`,`reviewer_account_id`),
  CONSTRAINT `rank_application_reviews_verdict_check` CHECK ((`verdict` IN ('approve', 'reject')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `rank_applications` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `craft_code` VARCHAR(191) NOT NULL,
  `target_rank` ENUM('candidate','producer','master') NOT NULL,
  `season_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `resume_text` MEDIUMTEXT NOT NULL,
  `sample_text` MEDIUMTEXT,
  `sample_media_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `publications` JSON NOT NULL DEFAULT ('[]'),
  `status` ENUM('submitted','under_review','approved','rejected','withdrawn') NOT NULL DEFAULT 'submitted',
  `decided_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `decided_at` DATETIME(6),
  `decision_note` MEDIUMTEXT,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `is_renewal` BOOLEAN NOT NULL DEFAULT FALSE,
  `truth_declared_at` DATETIME(6),
  `withdrawn_at` DATETIME(6),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `ranking_formulas` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `season_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `version` SMALLINT NOT NULL,
  `w_verified_reads` DECIMAL(4,3) NOT NULL,
  `w_votes` DECIMAL(4,3) NOT NULL,
  `w_continuation` DECIMAL(4,3) NOT NULL,
  `w_consistency` DECIMAL(4,3) NOT NULL,
  `lookback_days` SMALLINT NOT NULL DEFAULT 7,
  `params` JSON NOT NULL DEFAULT ('{}'),
  `locked_at` DATETIME(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `ranking_formulas_season_id_version_key` (`season_id`,`version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `reader_daily_activity` (
  `account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `activity_date` DATE NOT NULL,
  `active_seconds` INT NOT NULL DEFAULT 0,
  `parts_read` INT NOT NULL DEFAULT 0,
  PRIMARY KEY (`account_id`,`activity_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `reading_list_items` (
  `account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `work_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `added_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`account_id`,`work_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `reading_progress` (
  `account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `part_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `max_scroll_pct` SMALLINT NOT NULL DEFAULT 0,
  `active_seconds` INT NOT NULL DEFAULT 0,
  `verified_read` BOOLEAN NOT NULL DEFAULT FALSE,
  `verified_at` DATETIME(6),
  `device_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `offline_synced` BOOLEAN NOT NULL DEFAULT FALSE,
  `updated_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  CONSTRAINT `reading_progress_max_scroll_pct_check` CHECK (((`max_scroll_pct` >= 0) AND (`max_scroll_pct` <= 100))),
  PRIMARY KEY (`account_id`,`part_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `region_waitlist` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `region_code` CHAR(2) NOT NULL,
  `email` VARCHAR(191) NOT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `region_waitlist_region_code_email_key` (`region_code`,`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `regions` (
  `code` CHAR(2) NOT NULL,
  `name_i18n` JSON NOT NULL,
  `default_timezone` MEDIUMTEXT NOT NULL,
  `default_language` VARCHAR(191) NOT NULL,
  `min_account_age` SMALLINT NOT NULL,
  `guardian_until_age` SMALLINT NOT NULL,
  `pen_name_required_until_age` SMALLINT NOT NULL,
  `full_vote_min_age` SMALLINT NOT NULL,
  `verification_channels` JSON NOT NULL DEFAULT ('["email"]'),
  `data_residency` VARCHAR(191) NOT NULL DEFAULT 'global',
  `legal_reviewed_at` DATETIME(6),
  `is_open` BOOLEAN NOT NULL DEFAULT FALSE,
  `open_min_age` SMALLINT,
  `guardian_verification` VARCHAR(191) NOT NULL DEFAULT 'adult_account',
  `child_daily_read_minutes` SMALLINT,
  CONSTRAINT `regions_child_daily_read_minutes_check` CHECK ((`child_daily_read_minutes` > 0)),
  CONSTRAINT `regions_guardian_verification_check` CHECK ((`guardian_verification` IN ('contact_link', 'adult_account'))),
  PRIMARY KEY (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `reports` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `reporter_account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `subject_type` VARCHAR(191) NOT NULL,
  `subject_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `reason` MEDIUMTEXT NOT NULL,
  `detail` MEDIUMTEXT,
  `status` VARCHAR(191) NOT NULL DEFAULT 'open',
  `handled_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `handled_at` DATETIME(6),
  `resolution_note` MEDIUMTEXT,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `outcome` MEDIUMTEXT,
  `reply_to_reporter` MEDIUMTEXT,
  CONSTRAINT `reports_outcome_check` CHECK ((`outcome` IN ('dismissed', 'removed', 'changes_requested', 'board', 'legal'))),
  PRIMARY KEY (`id`),
  CONSTRAINT `reports_reason_check` CHECK ((`reason` IN ('harmful_content', 'plagiarism', 'wrong_level', 'scripture_error', 'personal_data', 'harassment', 'vote_fraud', 'child_safety', 'other'))),
  CONSTRAINT `reports_status_check` CHECK ((`status` IN ('open', 'reviewing', 'actioned', 'dismissed'))),
  CONSTRAINT `reports_subject_type_check` CHECK ((`subject_type` IN ('part', 'comment', 'work', 'profile', 'critique')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `review_decisions` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `submission_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `decided_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `decider_kind` MEDIUMTEXT NOT NULL,
  `outcome` ENUM('publish','request_changes','change_level','reject','escalate') NOT NULL,
  `new_level_code` VARCHAR(191),
  `reason_code` MEDIUMTEXT,
  `note_to_author` MEDIUMTEXT,
  `internal_note` MEDIUMTEXT,
  `read_seconds` INT,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `previous_level_code` VARCHAR(191),
  CONSTRAINT `review_decisions_check` CHECK (((`outcome` NOT IN ('reject', 'request_changes')) OR (`note_to_author` IS NOT NULL))),
  CONSTRAINT `review_decisions_check1` CHECK (((`outcome` <> 'change_level') OR (`new_level_code` IS NOT NULL))),
  CONSTRAINT `review_decisions_decider_kind_check` CHECK ((`decider_kind` IN ('editor', 'board', 'appeal'))),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `safeguarding_cases` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `subject_account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `source` MEDIUMTEXT NOT NULL,
  `source_ref_type` MEDIUMTEXT,
  `source_ref_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `concern` MEDIUMTEXT NOT NULL,
  `severity` VARCHAR(191) NOT NULL,
  `status` VARCHAR(191) NOT NULL DEFAULT 'open',
  `assigned_to` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `notes` MEDIUMTEXT,
  `guardian_contacted_at` DATETIME(6),
  `authority_referred_at` DATETIME(6),
  `opened_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `closed_at` DATETIME(6),
  `guardian_is_concern` BOOLEAN NOT NULL DEFAULT FALSE,
  `closure_kind` MEDIUMTEXT,
  `closure_reason` MEDIUMTEXT,
  `escalated_at` DATETIME(6),
  `assigned_at` DATETIME(6),
  CONSTRAINT `safeguarding_cases_closure_kind_check` CHECK ((`closure_kind` IN ('resolved', 'false_alarm', 'referred'))),
  CONSTRAINT `safeguarding_cases_concern_check` CHECK ((`concern` IN ('abuse', 'self_harm', 'bullying', 'grooming', 'other'))),
  PRIMARY KEY (`id`),
  CONSTRAINT `safeguarding_cases_severity_check` CHECK ((`severity` IN ('low', 'medium', 'high', 'urgent'))),
  CONSTRAINT `safeguarding_cases_source_check` CHECK ((`source` IN ('ai_flag', 'report', 'editor', 'moderator', 'guardian'))),
  CONSTRAINT `safeguarding_cases_status_check` CHECK ((`status` IN ('open', 'in_progress', 'referred', 'closed'))),
  CONSTRAINT `safeguarding_closed_has_reason` CHECK (((`status` <> 'closed') OR ((`closure_kind` IS NOT NULL) AND (`closure_reason` IS NOT NULL))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `sanctions` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `kind` VARCHAR(191) NOT NULL,
  `reason_code` MEDIUMTEXT NOT NULL,
  `subject_type` MEDIUMTEXT,
  `subject_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `note_to_account` MEDIUMTEXT NOT NULL,
  `imposed_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `starts_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `ends_at` DATETIME(6),
  `lifted_at` DATETIME(6),
  `board_case_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `lifted_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `lift_reason` MEDIUMTEXT,
  CONSTRAINT `sanctions_kind_check` CHECK ((`kind` IN ('comment_removed', 'comment_ban', 'part_blocked', 'suspension', 'disqualification', 'next_season_ban', 'award_revoked', 'votes_invalidated', 'role_removed'))),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `screening_reports` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `submission_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `ai_call_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `flag` MEDIUMTEXT NOT NULL,
  `editor_note` MEDIUMTEXT,
  `findings` JSON NOT NULL DEFAULT ('[]'),
  `similarity_max` DECIMAL(4,3),
  `ai_likelihood` DECIMAL(4,3),
  `suggested_level` VARCHAR(191),
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  CONSTRAINT `screening_reports_flag_check` CHECK ((`flag` IN ('green', 'yellow', 'red', 'unscanned'))),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `scripture_citations` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `revision_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `source_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `quoted_text` MEDIUMTEXT NOT NULL,
  `cited_ref` MEDIUMTEXT,
  `origin` MEDIUMTEXT NOT NULL,
  `match_status` VARCHAR(191) NOT NULL DEFAULT 'unverified',
  `position_no` INT NOT NULL,
  CONSTRAINT `scripture_citations_match_status_check` CHECK ((`match_status` IN ('matched', 'altered', 'unverified', 'not_found'))),
  CONSTRAINT `scripture_citations_origin_check` CHECK ((`origin` IN ('author_block', 'detected'))),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `scripture_sources` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `kind` VARCHAR(191) NOT NULL,
  `ref_label` VARCHAR(191) NOT NULL,
  `language_code` VARCHAR(191) NOT NULL,
  `content_text` MEDIUMTEXT NOT NULL,
  `translation_source` VARCHAR(191),
  `authenticity` MEDIUMTEXT,
  `verified_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `verified_at` DATETIME(6),
  `unusable_reason` MEDIUMTEXT,
  `version` INT NOT NULL DEFAULT 1,
  `replaced_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `created_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  CONSTRAINT `scripture_sources_kind_check` CHECK ((`kind` IN ('quran', 'hadith'))),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `scripture_suggestions` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `kind` MEDIUMTEXT NOT NULL,
  `cited_ref` MEDIUMTEXT NOT NULL,
  `quoted_text` MEDIUMTEXT NOT NULL,
  `language_code` VARCHAR(191) NOT NULL,
  `suggested_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `status` VARCHAR(191) NOT NULL DEFAULT 'open',
  `source_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `handled_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `handled_at` DATETIME(6),
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  CONSTRAINT `scripture_suggestions_kind_check` CHECK ((`kind` IN ('quran', 'hadith'))),
  PRIMARY KEY (`id`),
  CONSTRAINT `scripture_suggestions_status_check` CHECK ((`status` IN ('open', 'accepted', 'rejected')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `season_excluded_days` (
  `season_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `excluded_on` DATE NOT NULL,
  `reason` MEDIUMTEXT NOT NULL,
  `marked_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `marked_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`season_id`,`excluded_on`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `season_extensions` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `season_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `field` MEDIUMTEXT NOT NULL,
  `old_value` DATETIME(6) NOT NULL,
  `new_value` DATETIME(6) NOT NULL,
  `reason` MEDIUMTEXT NOT NULL,
  `proposed_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `approved_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `approved_at` DATETIME(6),
  `status` VARCHAR(191) NOT NULL DEFAULT 'pending',
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  CONSTRAINT `season_extensions_check` CHECK ((`new_value` > `old_value`)),
  CONSTRAINT `season_extensions_field_check` CHECK ((`field` IN ('writing_ends_at', 'completion_ends_at', 'reading_ends_at', 'judging_ends_at', 'results_at'))),
  PRIMARY KEY (`id`),
  CONSTRAINT `season_extensions_status_check` CHECK ((`status` IN ('pending', 'approved', 'cancelled')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `seasons` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `program_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `season_year` SMALLINT NOT NULL,
  `name_i18n` JSON NOT NULL,
  `status` ENUM('draft','announced','writing','completion','reading','judging','results','archived') NOT NULL DEFAULT 'draft',
  `announce_at` DATETIME(6),
  `writing_starts_at` DATETIME(6),
  `writing_ends_at` DATETIME(6),
  `completion_ends_at` DATETIME(6),
  `reading_ends_at` DATETIME(6),
  `judging_ends_at` DATETIME(6),
  `results_at` DATETIME(6),
  `appeal_days` SMALLINT NOT NULL DEFAULT 7,
  `rules` JSON NOT NULL DEFAULT ('{}'),
  `rules_locked_at` DATETIME(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `seasons_program_id_season_year_key` (`program_id`,`season_year`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `second_reviews` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `decision_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `reviewer_account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `sampled_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `second_outcome` ENUM('publish','request_changes','change_level','reject','escalate'),
  `agrees` BOOLEAN,
  `note` MEDIUMTEXT,
  `reviewed_at` DATETIME(6),
  `origin` VARCHAR(191) NOT NULL DEFAULT 'removal',
  `sample_week` DATE,
  `board_case_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  UNIQUE KEY `second_reviews_decision_id_key` (`decision_id`),
  CONSTRAINT `second_reviews_origin_check` CHECK ((`origin` IN ('removal', 'weekly'))),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `sessions` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `device_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `token_hash` VARCHAR(191) NOT NULL,
  `user_agent` MEDIUMTEXT,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `last_seen_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `expires_at` DATETIME(6) NOT NULL,
  `revoked_at` DATETIME(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `sessions_token_hash_key` (`token_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `staff_roles` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `role` ENUM('ustad','coordinator','editor','board_member','applications_board','judge','critic','comment_moderator','data_officer','safeguarding_officer','legal_officer','mentor','translator_reviewer') NOT NULL,
  `program_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `season_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `language_code` VARCHAR(191),
  `craft_code` VARCHAR(191),
  `specialties` JSON NOT NULL DEFAULT ('[]'),
  `valid_from` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `valid_until` DATETIME(6),
  `granted_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `revoked_at` DATETIME(6),
  `revoke_reason` MEDIUMTEXT,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `submission_passages` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `submission_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `start_pos` INT NOT NULL,
  `end_pos` INT NOT NULL,
  `excerpt` MEDIUMTEXT NOT NULL,
  `note` MEDIUMTEXT,
  `created_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  CONSTRAINT `submission_passages_check` CHECK ((`end_pos` > `start_pos`)),
  PRIMARY KEY (`id`),
  CONSTRAINT `submission_passages_start_pos_check` CHECK ((`start_pos` >= 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `submissions` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `part_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `revision_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `kind` MEDIUMTEXT NOT NULL,
  `status` ENUM('queued_screening','screening','queued_review','in_review','at_board','decided','cancelled') NOT NULL DEFAULT 'queued_screening',
  `language_code` VARCHAR(191) NOT NULL,
  `required_specialty` MEDIUMTEXT,
  `priority` SMALLINT NOT NULL DEFAULT 0,
  `submitted_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `target_at` DATETIME(6) NOT NULL,
  `due_at` DATETIME(6) NOT NULL,
  `assigned_editor_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `assigned_at` DATETIME(6),
  `decided_at` DATETIME(6),
  `last_activity_at` DATETIME(6),
  `read_started_at` DATETIME(6),
  `read_end_at` DATETIME(6),
  `screening_attempts` SMALLINT NOT NULL DEFAULT 0,
  CONSTRAINT `submissions_kind_check` CHECK ((`kind` IN ('new', 'resubmission', 'typo_fix'))),
  PRIMARY KEY (`id`),
  UNIQUE KEY `submissions_revision_id_key` (`revision_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `theme_resources` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `theme_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `kind` MEDIUMTEXT NOT NULL,
  `genre_code` VARCHAR(191),
  `level_code` VARCHAR(191),
  `title` MEDIUMTEXT NOT NULL,
  `body` MEDIUMTEXT NOT NULL,
  `media_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `sort_order` SMALLINT NOT NULL DEFAULT 0,
  CONSTRAINT `theme_resources_kind_check` CHECK ((`kind` IN ('verse', 'hadith', 'writing_guide', 'sample_text', 'sample_question', 'common_mistakes'))),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `themes` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `season_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `language_code` VARCHAR(191) NOT NULL,
  `title` MEDIUMTEXT NOT NULL,
  `body` MEDIUMTEXT NOT NULL,
  `approved_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `approved_at` DATETIME(6),
  `review_requested_at` DATETIME(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `themes_season_id_language_code_key` (`season_id`,`language_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `translation_claims` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `original_work_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `language_code` VARCHAR(191) NOT NULL,
  `translator_account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `translation_work_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `machine` BOOLEAN NOT NULL DEFAULT FALSE,
  `status` VARCHAR(191) NOT NULL DEFAULT 'active',
  `claimed_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `last_part_at` DATETIME(6),
  `ended_at` DATETIME(6),
  PRIMARY KEY (`id`),
  CONSTRAINT `translation_claims_status_check` CHECK ((`status` IN ('active', 'lapsed', 'released', 'revoked')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `translation_grants` (
  `work_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `target_languages` JSON NOT NULL DEFAULT ('[]'),
  `allow_machine` BOOLEAN NOT NULL DEFAULT FALSE,
  `license_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `machine_license_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `granted_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `revoked_at` DATETIME(6),
  `on_revoke` MEDIUMTEXT,
  CONSTRAINT `translation_grants_check` CHECK (((`revoked_at` IS NULL) OR (`on_revoke` IS NOT NULL))),
  CONSTRAINT `translation_grants_on_revoke_check` CHECK ((`on_revoke` IN ('keep', 'remove'))),
  PRIMARY KEY (`work_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `votes` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `part_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `work_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `kind` MEDIUMTEXT NOT NULL,
  `q_theme` SMALLINT,
  `q_thought` SMALLINT,
  `q_recommend` SMALLINT,
  `weight` DECIMAL(4,3) NOT NULL DEFAULT 1,
  `status` VARCHAR(191) NOT NULL DEFAULT 'valid',
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  UNIQUE KEY `votes_account_id_part_id_key` (`account_id`,`part_id`),
  CONSTRAINT `votes_check` CHECK (((`kind` = 'like') OR ((`q_theme` IS NOT NULL) AND (`q_thought` IS NOT NULL) AND (`q_recommend` IS NOT NULL)))),
  CONSTRAINT `votes_kind_check` CHECK ((`kind` IN ('three_question', 'like'))),
  PRIMARY KEY (`id`),
  CONSTRAINT `votes_q_recommend_check` CHECK (((`q_recommend` >= 1) AND (`q_recommend` <= 5))),
  CONSTRAINT `votes_q_theme_check` CHECK (((`q_theme` >= 1) AND (`q_theme` <= 5))),
  CONSTRAINT `votes_q_thought_check` CHECK (((`q_thought` >= 1) AND (`q_thought` <= 5))),
  CONSTRAINT `votes_status_check` CHECK ((`status` IN ('valid', 'suspicious', 'invalid')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `work_contributors` (
  `work_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `role_code` VARCHAR(191) NOT NULL,
  `is_lead` BOOLEAN NOT NULL DEFAULT FALSE,
  `share_bp` SMALLINT NOT NULL,
  `status` VARCHAR(191) NOT NULL DEFAULT 'invited',
  `invited_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `accepted_at` DATETIME(6),
  `shares_locked_at` DATETIME(6),
  PRIMARY KEY (`work_id`,`account_id`),
  CONSTRAINT `work_contributors_share_bp_check` CHECK (((`share_bp` >= 0) AND (`share_bp` <= 10000))),
  CONSTRAINT `work_contributors_status_check` CHECK ((`status` IN ('invited', 'accepted', 'declined', 'left')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `work_daily_scores` (
  `work_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `stat_date` DATE NOT NULL,
  `formula_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `read_score` DECIMAL(8,5) NOT NULL,
  `vote_score` DECIMAL(8,5) NOT NULL,
  `continuation_score` DECIMAL(8,5) NOT NULL,
  `consistency_score` DECIMAL(8,5) NOT NULL,
  `total_score` DECIMAL(8,5) NOT NULL,
  `eligible` BOOLEAN NOT NULL,
  `inputs` JSON NOT NULL,
  PRIMARY KEY (`work_id`,`stat_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `work_part_media` (
  `part_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `media_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `sort_order` SMALLINT NOT NULL DEFAULT 0,
  `caption` MEDIUMTEXT,
  PRIMARY KEY (`part_id`,`media_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `work_parts` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `work_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `part_no` INT NOT NULL,
  `title` MEDIUMTEXT,
  `is_final` BOOLEAN NOT NULL DEFAULT FALSE,
  `status` ENUM('draft','scheduled','submitted','screening','in_review','changes_requested','at_board','published','rejected','unpublished') NOT NULL DEFAULT 'draft',
  `draft_body` JSON,
  `draft_saved_at` DATETIME(6),
  `published_revision_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `scheduled_for` DATETIME(6),
  `first_submitted_at` DATETIME(6),
  `published_at` DATETIME(6),
  `typo_fix_until` DATETIME(6),
  `unpublished_at` DATETIME(6),
  `unpublish_reason` MEDIUMTEXT,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `draft_version` INT NOT NULL DEFAULT 0,
  `schedule_failed_reason` MEDIUMTEXT,
  PRIMARY KEY (`id`),
  UNIQUE KEY `work_parts_work_id_part_no_key` (`work_id`,`part_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `work_results` (
  `work_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `season_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `category_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `reader_score` DECIMAL(6,3),
  `reader_vote_count` INT,
  `judge_score` DECIMAL(6,3),
  `regularity_bonus` DECIMAL(5,3) NOT NULL DEFAULT 0,
  `combined_score` DECIMAL(6,3),
  `rank` INT,
  `shortlisted` BOOLEAN NOT NULL DEFAULT FALSE,
  `eligible` BOOLEAN NOT NULL DEFAULT TRUE,
  `ineligible_reason` MEDIUMTEXT,
  `breakdown` JSON NOT NULL DEFAULT ('{}'),
  `computed_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `published_at` DATETIME(6),
  PRIMARY KEY (`work_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `works` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `author_account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `submitted_by_account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `institution_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `season_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `category_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `genre_code` VARCHAR(191) NOT NULL,
  `level_code` VARCHAR(191) NOT NULL,
  `section` ENUM('authors','everyone','little_pens') NOT NULL,
  `language_code` VARCHAR(191) NOT NULL,
  `is_serial` BOOLEAN NOT NULL,
  `title` MEDIUMTEXT NOT NULL,
  `synopsis` MEDIUMTEXT,
  `estimated_parts` SMALLINT,
  `status` ENUM('draft','active','completed','incomplete','withdrawn','removed','disqualified') NOT NULL DEFAULT 'draft',
  `is_noncompeting` BOOLEAN NOT NULL DEFAULT FALSE,
  `listed` BOOLEAN NOT NULL DEFAULT TRUE,
  `original_work_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `translator_account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `is_machine_translation` BOOLEAN NOT NULL DEFAULT FALSE,
  `cover_media_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `first_published_at` DATETIME(6),
  `completed_at` DATETIME(6),
  `withdrawn_at` DATETIME(6),
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `publish_pace` VARCHAR(191) NOT NULL DEFAULT 'daily',
  `withdraw_reason` MEDIUMTEXT,
  `delist_reason` MEDIUMTEXT,
  `pending_synopsis` MEDIUMTEXT,
  `pending_synopsis_at` DATETIME(6),
  CONSTRAINT `works_delist_reason_check` CHECK ((`delist_reason` IN ('three_day', 'other'))),
  PRIMARY KEY (`id`),
  CONSTRAINT `works_publish_pace_check` CHECK ((`publish_pace` IN ('daily', 'alternate')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `workshop_registrations` (
  `workshop_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `registered_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `attended` BOOLEAN,
  `status` VARCHAR(191) NOT NULL DEFAULT 'registered',
  `cancelled_at` DATETIME(6),
  PRIMARY KEY (`workshop_id`,`account_id`),
  CONSTRAINT `workshop_registrations_status_check` CHECK ((`status` IN ('registered', 'waitlisted', 'cancelled')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE `workshops` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT (UUID()),
  `season_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `title` MEDIUMTEXT NOT NULL,
  `description` MEDIUMTEXT,
  `language_code` VARCHAR(191) NOT NULL,
  `genre_code` VARCHAR(191),
  `min_age` SMALLINT,
  `max_age` SMALLINT,
  `host_account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `starts_at` DATETIME(6) NOT NULL,
  `capacity` INT,
  `join_url` MEDIUMTEXT,
  `recording_media_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `status` VARCHAR(191) NOT NULL DEFAULT 'scheduled',
  `duration_minutes` SMALLINT NOT NULL DEFAULT 60,
  `recording_url` MEDIUMTEXT,
  `cancelled_at` DATETIME(6),
  `cancel_reason` MEDIUMTEXT,
  `completed_at` DATETIME(6),
  `created_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  CONSTRAINT `workshops_age_range` CHECK (((`min_age` IS NULL) OR (`max_age` IS NULL) OR (`min_age` <= `max_age`))),
  CONSTRAINT `workshops_capacity` CHECK (((`capacity` IS NULL) OR (`capacity` > 0))),
  CONSTRAINT `workshops_child_recording` CHECK (((`status` <> 'completed') OR ((`min_age` IS NOT NULL) AND (`min_age` >= 18)) OR (`recording_url` IS NOT NULL) OR (`recording_media_id` IS NOT NULL))),
  CONSTRAINT `workshops_duration_minutes_check` CHECK (((`duration_minutes` >= 15) AND (`duration_minutes` <= 480))),
  PRIMARY KEY (`id`),
  CONSTRAINT `workshops_status_check` CHECK ((`status` IN ('scheduled', 'cancelled', 'completed')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE INDEX `account_verifications_account_idx` ON `account_verifications` (`account_id`);
CREATE INDEX `account_verifications_target_idx` ON `account_verifications` (`target`,`purpose`,`created_at`);
CREATE INDEX `ai_calls_subject_idx` ON `ai_calls` (`subject_type`,`subject_id`);
CREATE UNIQUE INDEX `appeals_one_per_subject` ON `appeals` (`subject_type`,`subject_id`);
CREATE INDEX `appeals_queue_idx` ON `appeals` (`status`,`submitted_at`);
CREATE INDEX `appeals_subject_idx` ON `appeals` (`subject_type`,`subject_id`);
CREATE INDEX `audit_log_actor_idx` ON `audit_log` (`actor_account_id`,`created_at`);
CREATE INDEX `audit_log_subject_idx` ON `audit_log` (`subject_type`,`subject_id`,`created_at`);
CREATE INDEX `board_cases_open_idx` ON `board_cases` (`status`,`is_urgent`,`opened_at`);
CREATE INDEX `comments_part_idx` ON `comments` (`part_id`,`status`,`created_at`);
CREATE INDEX `conflict_declarations_idx` ON `conflict_declarations` (`declarer_account_id`,`subject_account_id`);
CREATE INDEX `consents_account_idx` ON `consents` (`account_id`,`document_id`);
CREATE INDEX `content_licenses_work_idx` ON `content_licenses` (`work_id`,`kind`);
CREATE INDEX `copyright_claims_status_idx` ON `copyright_claims` (`status`,`created_at`);
CREATE INDEX `critiques_critic_idx` ON `critiques` (`critic_account_id`,`status`);
CREATE INDEX `critiques_work_idx` ON `critiques` (`work_id`,`status`);
CREATE INDEX `daily_list_recomputes_list_idx` ON `daily_list_recomputes` (`list_id`,`created_at`);
CREATE INDEX `data_requests_account_idx` ON `data_requests` (`account_id`,`requested_at`);
CREATE INDEX `data_requests_open_idx` ON `data_requests` (`status`,`due_at`);
CREATE INDEX `devices_fingerprint_idx` ON `devices` (`fingerprint_hash`);
CREATE INDEX `editor_shifts_time_idx` ON `editor_shifts` (`language_code`,`starts_at`,`ends_at`);
CREATE INDEX `fraud_flags_queue_idx` ON `fraud_flags` (`status`,`created_at`);
CREATE INDEX `guardian_invite_sends_child_idx` ON `guardian_invite_sends` (`child_account_id`,`sent_at`);
CREATE INDEX `guardian_links_child_idx` ON `guardian_links` (`child_account_id`);
CREATE INDEX `guardian_links_guardian_idx` ON `guardian_links` (`guardian_account_id`);
CREATE INDEX `guardian_requests_link_idx` ON `guardian_requests` (`link_id`,`status`);
CREATE INDEX `judge_assignments_judge_idx` ON `judge_assignments` (`judge_account_id`,`status`);
CREATE INDEX `little_pen_entries_submitter_idx` ON `little_pen_entries` (`submitted_by`,`created_at`);
CREATE INDEX `login_attempts_key_idx` ON `login_attempts` (`key_hash`,`created_at`);
CREATE INDEX `notifications_account_idx` ON `notifications` (`account_id`,`read_at`,`scheduled_for`);
CREATE UNIQUE INDEX `oauth_grants_sub_idx` ON `oauth_grants` (`client_id`,`pairwise_sub`);
CREATE INDEX `oidc_store_expires_idx` ON `oidc_store` (`expires_at`);
CREATE INDEX `oidc_store_grant_idx` ON `oidc_store` (`grant_id`);
CREATE INDEX `oidc_store_uid_idx` ON `oidc_store` (`uid`);
CREATE INDEX `oidc_store_user_code_idx` ON `oidc_store` (`user_code`);
CREATE INDEX `publishing_guide_code_idx` ON `publishing_guide_entries` (`language_code`,`code`,`version`);
CREATE INDEX `rank_applications_status_idx` ON `rank_applications` (`status`,`created_at`);
CREATE INDEX `reports_queue_idx` ON `reports` (`status`,`created_at`);
CREATE INDEX `reports_subject_idx` ON `reports` (`subject_type`,`subject_id`);
CREATE INDEX `review_decisions_editor_idx` ON `review_decisions` (`decided_by`,`created_at`);
CREATE INDEX `review_decisions_submission_idx` ON `review_decisions` (`submission_id`);
CREATE INDEX `safeguarding_cases_open_idx` ON `safeguarding_cases` (`status`,`severity`,`opened_at`);
CREATE INDEX `safeguarding_cases_subject_idx` ON `safeguarding_cases` (`subject_account_id`);
CREATE INDEX `sanctions_account_idx` ON `sanctions` (`account_id`);
CREATE INDEX `screening_reports_submission_idx` ON `screening_reports` (`submission_id`);
CREATE INDEX `scripture_citations_revision_idx` ON `scripture_citations` (`revision_id`);
CREATE INDEX `scripture_suggestions_open_idx` ON `scripture_suggestions` (`status`,`created_at`);
CREATE INDEX `season_extensions_season_idx` ON `season_extensions` (`season_id`,`status`);
CREATE INDEX `submission_passages_idx` ON `submission_passages` (`submission_id`);
CREATE INDEX `submissions_part_idx` ON `submissions` (`part_id`);
CREATE INDEX `submissions_queue_idx` ON `submissions` (`status`,`language_code`,`due_at`);
CREATE INDEX `translation_claims_translator_idx` ON `translation_claims` (`translator_account_id`,`status`);
CREATE UNIQUE INDEX `translation_claims_work_idx` ON `translation_claims` (`translation_work_id`);
CREATE INDEX `votes_work_idx` ON `votes` (`work_id`);
CREATE INDEX `work_parts_status_idx` ON `work_parts` (`status`);
CREATE INDEX `work_results_category_idx` ON `work_results` (`category_id`,`rank`);
CREATE INDEX `works_author_idx` ON `works` (`author_account_id`);
CREATE INDEX `works_category_idx` ON `works` (`category_id`,`status`);
CREATE INDEX `workshop_registrations_account_idx` ON `workshop_registrations` (`account_id`);
CREATE INDEX `workshops_starts_idx` ON `workshops` (`starts_at`);

ALTER TABLE `account_badges` ADD CONSTRAINT `account_badges_account_id_fkey` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE;
ALTER TABLE `account_badges` ADD CONSTRAINT `account_badges_badge_code_fkey` FOREIGN KEY (`badge_code`) REFERENCES `badges` (`code`);
ALTER TABLE `account_badges` ADD CONSTRAINT `account_badges_season_id_fkey` FOREIGN KEY (`season_id`) REFERENCES `seasons` (`id`);
ALTER TABLE `account_blocks` ADD CONSTRAINT `account_blocks_blocked_account_id_fkey` FOREIGN KEY (`blocked_account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE;
ALTER TABLE `account_blocks` ADD CONSTRAINT `account_blocks_blocker_account_id_fkey` FOREIGN KEY (`blocker_account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE;
ALTER TABLE `account_crafts` ADD CONSTRAINT `account_crafts_account_id_fkey` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE;
ALTER TABLE `account_crafts` ADD CONSTRAINT `account_crafts_craft_code_fkey` FOREIGN KEY (`craft_code`) REFERENCES `crafts` (`code`);
ALTER TABLE `account_crafts` ADD CONSTRAINT `account_crafts_granted_by_fkey` FOREIGN KEY (`granted_by`) REFERENCES `accounts` (`id`);
ALTER TABLE `account_verifications` ADD CONSTRAINT `account_verifications_account_id_fkey` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE;
ALTER TABLE `accounts` ADD CONSTRAINT `accounts_region_code_fkey` FOREIGN KEY (`region_code`) REFERENCES `regions` (`code`);
ALTER TABLE `accounts` ADD CONSTRAINT `accounts_ui_language_fkey` FOREIGN KEY (`ui_language`) REFERENCES `languages` (`code`);
ALTER TABLE `ai_declarations` ADD CONSTRAINT `ai_declarations_work_id_fkey` FOREIGN KEY (`work_id`) REFERENCES `works` (`id`) ON DELETE CASCADE;
ALTER TABLE `anthologies` ADD CONSTRAINT `anthologies_created_by_fkey` FOREIGN KEY (`created_by`) REFERENCES `accounts` (`id`);
ALTER TABLE `anthologies` ADD CONSTRAINT `anthologies_export_media_id_fkey` FOREIGN KEY (`export_media_id`) REFERENCES `media_assets` (`id`);
ALTER TABLE `anthologies` ADD CONSTRAINT `anthologies_season_id_fkey` FOREIGN KEY (`season_id`) REFERENCES `seasons` (`id`);
ALTER TABLE `anthology_items` ADD CONSTRAINT `anthology_items_anthology_id_fkey` FOREIGN KEY (`anthology_id`) REFERENCES `anthologies` (`id`) ON DELETE CASCADE;
ALTER TABLE `anthology_items` ADD CONSTRAINT `anthology_items_guardian_request_id_fkey` FOREIGN KEY (`guardian_request_id`) REFERENCES `guardian_requests` (`id`);
ALTER TABLE `anthology_items` ADD CONSTRAINT `anthology_items_license_id_fkey` FOREIGN KEY (`license_id`) REFERENCES `content_licenses` (`id`);
ALTER TABLE `anthology_items` ADD CONSTRAINT `anthology_items_responded_by_fkey` FOREIGN KEY (`responded_by`) REFERENCES `accounts` (`id`);
ALTER TABLE `anthology_items` ADD CONSTRAINT `anthology_items_work_id_fkey` FOREIGN KEY (`work_id`) REFERENCES `works` (`id`);
ALTER TABLE `api_key_usage` ADD CONSTRAINT `api_key_usage_key_id_fkey` FOREIGN KEY (`key_id`) REFERENCES `api_keys` (`id`) ON DELETE CASCADE;
ALTER TABLE `api_keys` ADD CONSTRAINT `api_keys_client_id_fkey` FOREIGN KEY (`client_id`) REFERENCES `oauth_clients` (`id`);
ALTER TABLE `api_keys` ADD CONSTRAINT `api_keys_created_by_fkey` FOREIGN KEY (`created_by`) REFERENCES `accounts` (`id`);
ALTER TABLE `appeals` ADD CONSTRAINT `appeals_appellant_account_id_fkey` FOREIGN KEY (`appellant_account_id`) REFERENCES `accounts` (`id`);
ALTER TABLE `appeals` ADD CONSTRAINT `appeals_original_decider_id_fkey` FOREIGN KEY (`original_decider_id`) REFERENCES `accounts` (`id`);
ALTER TABLE `appeals` ADD CONSTRAINT `appeals_reviewer_account_id_fkey` FOREIGN KEY (`reviewer_account_id`) REFERENCES `accounts` (`id`);
ALTER TABLE `author_hidden_commenters` ADD CONSTRAINT `author_hidden_commenters_author_account_id_fkey` FOREIGN KEY (`author_account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE;
ALTER TABLE `author_hidden_commenters` ADD CONSTRAINT `author_hidden_commenters_commenter_account_id_fkey` FOREIGN KEY (`commenter_account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE;
ALTER TABLE `award_recipients` ADD CONSTRAINT `award_recipients_account_id_fkey` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`);
ALTER TABLE `award_recipients` ADD CONSTRAINT `award_recipients_award_id_fkey` FOREIGN KEY (`award_id`) REFERENCES `awards` (`id`) ON DELETE CASCADE;
ALTER TABLE `awards` ADD CONSTRAINT `awards_category_id_fkey` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`);
ALTER TABLE `awards` ADD CONSTRAINT `awards_promoted_from_fkey` FOREIGN KEY (`promoted_from`) REFERENCES `awards` (`id`);
ALTER TABLE `awards` ADD CONSTRAINT `awards_public_name_consent_id_fkey` FOREIGN KEY (`public_name_consent_id`) REFERENCES `consents` (`id`);
ALTER TABLE `awards` ADD CONSTRAINT `awards_season_id_fkey` FOREIGN KEY (`season_id`) REFERENCES `seasons` (`id`);
ALTER TABLE `awards` ADD CONSTRAINT `awards_work_id_fkey` FOREIGN KEY (`work_id`) REFERENCES `works` (`id`);
ALTER TABLE `blind_codes` ADD CONSTRAINT `blind_codes_work_id_fkey` FOREIGN KEY (`work_id`) REFERENCES `works` (`id`) ON DELETE CASCADE;
ALTER TABLE `board_cases` ADD CONSTRAINT `board_cases_decided_by_fkey` FOREIGN KEY (`decided_by`) REFERENCES `accounts` (`id`);
ALTER TABLE `board_cases` ADD CONSTRAINT `board_cases_opened_by_fkey` FOREIGN KEY (`opened_by`) REFERENCES `accounts` (`id`);
ALTER TABLE `board_cases` ADD CONSTRAINT `board_cases_submission_id_fkey` FOREIGN KEY (`submission_id`) REFERENCES `submissions` (`id`);
ALTER TABLE `board_votes` ADD CONSTRAINT `board_votes_case_id_fkey` FOREIGN KEY (`case_id`) REFERENCES `board_cases` (`id`) ON DELETE CASCADE;
ALTER TABLE `board_votes` ADD CONSTRAINT `board_votes_member_account_id_fkey` FOREIGN KEY (`member_account_id`) REFERENCES `accounts` (`id`);
ALTER TABLE `categories` ADD CONSTRAINT `categories_genre_code_fkey` FOREIGN KEY (`genre_code`) REFERENCES `genres` (`code`);
ALTER TABLE `categories` ADD CONSTRAINT `categories_language_code_fkey` FOREIGN KEY (`language_code`) REFERENCES `languages` (`code`);
ALTER TABLE `categories` ADD CONSTRAINT `categories_level_code_fkey` FOREIGN KEY (`level_code`) REFERENCES `levels` (`code`);
ALTER TABLE `categories` ADD CONSTRAINT `categories_season_id_fkey` FOREIGN KEY (`season_id`) REFERENCES `seasons` (`id`) ON DELETE CASCADE;
ALTER TABLE `category_results` ADD CONSTRAINT `category_results_category_id_fkey` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE CASCADE;
ALTER TABLE `category_results` ADD CONSTRAINT `category_results_computed_by_fkey` FOREIGN KEY (`computed_by`) REFERENCES `accounts` (`id`);
ALTER TABLE `category_results` ADD CONSTRAINT `category_results_coordinator_approved_by_fkey` FOREIGN KEY (`coordinator_approved_by`) REFERENCES `accounts` (`id`);
ALTER TABLE `category_results` ADD CONSTRAINT `category_results_data_approved_by_fkey` FOREIGN KEY (`data_approved_by`) REFERENCES `accounts` (`id`);
ALTER TABLE `category_results` ADD CONSTRAINT `category_results_season_id_fkey` FOREIGN KEY (`season_id`) REFERENCES `seasons` (`id`);
ALTER TABLE `comments` ADD CONSTRAINT `comments_author_account_id_fkey` FOREIGN KEY (`author_account_id`) REFERENCES `accounts` (`id`);
ALTER TABLE `comments` ADD CONSTRAINT `comments_moderated_by_fkey` FOREIGN KEY (`moderated_by`) REFERENCES `accounts` (`id`);
ALTER TABLE `comments` ADD CONSTRAINT `comments_parent_comment_id_fkey` FOREIGN KEY (`parent_comment_id`) REFERENCES `comments` (`id`) ON DELETE CASCADE;
ALTER TABLE `comments` ADD CONSTRAINT `comments_part_id_fkey` FOREIGN KEY (`part_id`) REFERENCES `work_parts` (`id`) ON DELETE CASCADE;
ALTER TABLE `conflict_declarations` ADD CONSTRAINT `conflict_declarations_declarer_account_id_fkey` FOREIGN KEY (`declarer_account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE;
ALTER TABLE `conflict_declarations` ADD CONSTRAINT `conflict_declarations_season_id_fkey` FOREIGN KEY (`season_id`) REFERENCES `seasons` (`id`);
ALTER TABLE `conflict_declarations` ADD CONSTRAINT `conflict_declarations_subject_account_id_fkey` FOREIGN KEY (`subject_account_id`) REFERENCES `accounts` (`id`);
ALTER TABLE `consents` ADD CONSTRAINT `consents_account_id_fkey` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE;
ALTER TABLE `consents` ADD CONSTRAINT `consents_document_id_fkey` FOREIGN KEY (`document_id`) REFERENCES `legal_documents` (`id`);
ALTER TABLE `consents` ADD CONSTRAINT `consents_granted_by_account_id_fkey` FOREIGN KEY (`granted_by_account_id`) REFERENCES `accounts` (`id`);
ALTER TABLE `consents` ADD CONSTRAINT `consents_guardian_link_id_fkey` FOREIGN KEY (`guardian_link_id`) REFERENCES `guardian_links` (`id`);
ALTER TABLE `content_licenses` ADD CONSTRAINT `content_licenses_consent_id_fkey` FOREIGN KEY (`consent_id`) REFERENCES `consents` (`id`);
ALTER TABLE `content_licenses` ADD CONSTRAINT `content_licenses_work_id_fkey` FOREIGN KEY (`work_id`) REFERENCES `works` (`id`) ON DELETE CASCADE;
ALTER TABLE `copyright_claims` ADD CONSTRAINT `copyright_claims_board_case_id_fkey` FOREIGN KEY (`board_case_id`) REFERENCES `board_cases` (`id`);
ALTER TABLE `copyright_claims` ADD CONSTRAINT `copyright_claims_claimant_account_id_fkey` FOREIGN KEY (`claimant_account_id`) REFERENCES `accounts` (`id`);
ALTER TABLE `copyright_claims` ADD CONSTRAINT `copyright_claims_handled_by_fkey` FOREIGN KEY (`handled_by`) REFERENCES `accounts` (`id`);
ALTER TABLE `copyright_claims` ADD CONSTRAINT `copyright_claims_work_id_fkey` FOREIGN KEY (`work_id`) REFERENCES `works` (`id`);
ALTER TABLE `critiques` ADD CONSTRAINT `critiques_critic_account_id_fkey` FOREIGN KEY (`critic_account_id`) REFERENCES `accounts` (`id`);
ALTER TABLE `critiques` ADD CONSTRAINT `critiques_reviewed_by_fkey` FOREIGN KEY (`reviewed_by`) REFERENCES `accounts` (`id`);
ALTER TABLE `critiques` ADD CONSTRAINT `critiques_work_id_fkey` FOREIGN KEY (`work_id`) REFERENCES `works` (`id`) ON DELETE CASCADE;
ALTER TABLE `daily_list_entries` ADD CONSTRAINT `daily_list_entries_list_id_fkey` FOREIGN KEY (`list_id`) REFERENCES `daily_lists` (`id`) ON DELETE CASCADE;
ALTER TABLE `daily_list_entries` ADD CONSTRAINT `daily_list_entries_work_id_fkey` FOREIGN KEY (`work_id`) REFERENCES `works` (`id`);
ALTER TABLE `daily_list_recomputes` ADD CONSTRAINT `daily_list_recomputes_created_by_fkey` FOREIGN KEY (`created_by`) REFERENCES `accounts` (`id`);
ALTER TABLE `daily_list_recomputes` ADD CONSTRAINT `daily_list_recomputes_list_id_fkey` FOREIGN KEY (`list_id`) REFERENCES `daily_lists` (`id`) ON DELETE CASCADE;
ALTER TABLE `daily_lists` ADD CONSTRAINT `daily_lists_category_id_fkey` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE CASCADE;
ALTER TABLE `daily_lists` ADD CONSTRAINT `daily_lists_formula_id_fkey` FOREIGN KEY (`formula_id`) REFERENCES `ranking_formulas` (`id`);
ALTER TABLE `data_requests` ADD CONSTRAINT `data_requests_account_id_fkey` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`);
ALTER TABLE `data_requests` ADD CONSTRAINT `data_requests_export_media_id_fkey` FOREIGN KEY (`export_media_id`) REFERENCES `media_assets` (`id`);
ALTER TABLE `data_requests` ADD CONSTRAINT `data_requests_handled_by_fkey` FOREIGN KEY (`handled_by`) REFERENCES `accounts` (`id`);
ALTER TABLE `data_requests` ADD CONSTRAINT `data_requests_requested_by_fkey` FOREIGN KEY (`requested_by`) REFERENCES `accounts` (`id`);
ALTER TABLE `data_requests` ADD CONSTRAINT `data_requests_work_id_fkey` FOREIGN KEY (`work_id`) REFERENCES `works` (`id`);
ALTER TABLE `devices` ADD CONSTRAINT `devices_account_id_fkey` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE;
ALTER TABLE `editor_shifts` ADD CONSTRAINT `editor_shifts_account_id_fkey` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE;
ALTER TABLE `editor_shifts` ADD CONSTRAINT `editor_shifts_assigned_by_fkey` FOREIGN KEY (`assigned_by`) REFERENCES `accounts` (`id`);
ALTER TABLE `editor_shifts` ADD CONSTRAINT `editor_shifts_language_code_fkey` FOREIGN KEY (`language_code`) REFERENCES `languages` (`code`);
ALTER TABLE `final_minutes` ADD CONSTRAINT `final_minutes_account_id_fkey` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`);
ALTER TABLE `final_minutes` ADD CONSTRAINT `final_minutes_round_id_fkey` FOREIGN KEY (`round_id`) REFERENCES `judging_rounds` (`id`) ON DELETE CASCADE;
ALTER TABLE `final_panel_members` ADD CONSTRAINT `final_panel_members_account_id_fkey` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`);
ALTER TABLE `final_panel_members` ADD CONSTRAINT `final_panel_members_added_by_fkey` FOREIGN KEY (`added_by`) REFERENCES `accounts` (`id`);
ALTER TABLE `final_panel_members` ADD CONSTRAINT `final_panel_members_category_id_fkey` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE CASCADE;
ALTER TABLE `follows` ADD CONSTRAINT `follows_account_id_fkey` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE;
ALTER TABLE `follows` ADD CONSTRAINT `follows_work_id_fkey` FOREIGN KEY (`work_id`) REFERENCES `works` (`id`) ON DELETE CASCADE;
ALTER TABLE `fraud_flags` ADD CONSTRAINT `fraud_flags_reviewed_by_fkey` FOREIGN KEY (`reviewed_by`) REFERENCES `accounts` (`id`);
ALTER TABLE `fraud_flags` ADD CONSTRAINT `fraud_flags_work_id_fkey` FOREIGN KEY (`work_id`) REFERENCES `works` (`id`);
ALTER TABLE `genres` ADD CONSTRAINT `genres_craft_code_fkey` FOREIGN KEY (`craft_code`) REFERENCES `crafts` (`code`);
ALTER TABLE `guardian_invite_sends` ADD CONSTRAINT `guardian_invite_sends_child_account_id_fkey` FOREIGN KEY (`child_account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE;
ALTER TABLE `guardian_invite_sends` ADD CONSTRAINT `guardian_invite_sends_link_id_fkey` FOREIGN KEY (`link_id`) REFERENCES `guardian_links` (`id`) ON DELETE CASCADE;
ALTER TABLE `guardian_links` ADD CONSTRAINT `guardian_links_child_account_id_fkey` FOREIGN KEY (`child_account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE;
ALTER TABLE `guardian_links` ADD CONSTRAINT `guardian_links_guardian_account_id_fkey` FOREIGN KEY (`guardian_account_id`) REFERENCES `accounts` (`id`);
ALTER TABLE `guardian_requests` ADD CONSTRAINT `guardian_requests_decided_by_fkey` FOREIGN KEY (`decided_by`) REFERENCES `accounts` (`id`);
ALTER TABLE `guardian_requests` ADD CONSTRAINT `guardian_requests_link_id_fkey` FOREIGN KEY (`link_id`) REFERENCES `guardian_links` (`id`) ON DELETE CASCADE;
ALTER TABLE `guide_acknowledgements` ADD CONSTRAINT `guide_acknowledgements_account_id_fkey` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE;
ALTER TABLE `guide_acknowledgements` ADD CONSTRAINT `guide_acknowledgements_language_code_fkey` FOREIGN KEY (`language_code`) REFERENCES `languages` (`code`);
ALTER TABLE `institution_members` ADD CONSTRAINT `institution_members_account_id_fkey` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE;
ALTER TABLE `institution_members` ADD CONSTRAINT `institution_members_decided_by_fkey` FOREIGN KEY (`decided_by`) REFERENCES `accounts` (`id`);
ALTER TABLE `institution_members` ADD CONSTRAINT `institution_members_institution_id_fkey` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE;
ALTER TABLE `institutions` ADD CONSTRAINT `institutions_created_by_fkey` FOREIGN KEY (`created_by`) REFERENCES `accounts` (`id`);
ALTER TABLE `institutions` ADD CONSTRAINT `institutions_region_code_fkey` FOREIGN KEY (`region_code`) REFERENCES `regions` (`code`);
ALTER TABLE `institutions` ADD CONSTRAINT `institutions_verified_by_fkey` FOREIGN KEY (`verified_by`) REFERENCES `accounts` (`id`);
ALTER TABLE `judge_assignments` ADD CONSTRAINT `judge_assignments_blind_code_fkey` FOREIGN KEY (`blind_code`) REFERENCES `blind_codes` (`blind_code`);
ALTER TABLE `judge_assignments` ADD CONSTRAINT `judge_assignments_judge_account_id_fkey` FOREIGN KEY (`judge_account_id`) REFERENCES `accounts` (`id`);
ALTER TABLE `judge_assignments` ADD CONSTRAINT `judge_assignments_recusal_decided_by_fkey` FOREIGN KEY (`recusal_decided_by`) REFERENCES `accounts` (`id`);
ALTER TABLE `judge_assignments` ADD CONSTRAINT `judge_assignments_replaces_assignment_id_fkey` FOREIGN KEY (`replaces_assignment_id`) REFERENCES `judge_assignments` (`id`);
ALTER TABLE `judge_assignments` ADD CONSTRAINT `judge_assignments_round_id_fkey` FOREIGN KEY (`round_id`) REFERENCES `judging_rounds` (`id`) ON DELETE CASCADE;
ALTER TABLE `judge_score_drafts` ADD CONSTRAINT `judge_score_drafts_assignment_id_fkey` FOREIGN KEY (`assignment_id`) REFERENCES `judge_assignments` (`id`) ON DELETE CASCADE;
ALTER TABLE `judge_scores` ADD CONSTRAINT `judge_scores_accuracy_verified_by_fkey` FOREIGN KEY (`accuracy_verified_by`) REFERENCES `accounts` (`id`);
ALTER TABLE `judge_scores` ADD CONSTRAINT `judge_scores_assignment_id_fkey` FOREIGN KEY (`assignment_id`) REFERENCES `judge_assignments` (`id`) ON DELETE CASCADE;
ALTER TABLE `judging_rounds` ADD CONSTRAINT `judging_rounds_category_id_fkey` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`);
ALTER TABLE `judging_rounds` ADD CONSTRAINT `judging_rounds_locked_by_fkey` FOREIGN KEY (`locked_by`) REFERENCES `accounts` (`id`);
ALTER TABLE `judging_rounds` ADD CONSTRAINT `judging_rounds_season_id_fkey` FOREIGN KEY (`season_id`) REFERENCES `seasons` (`id`) ON DELETE CASCADE;
ALTER TABLE `legal_documents` ADD CONSTRAINT `legal_documents_language_code_fkey` FOREIGN KEY (`language_code`) REFERENCES `languages` (`code`);
ALTER TABLE `legal_documents` ADD CONSTRAINT `legal_documents_published_by_fkey` FOREIGN KEY (`published_by`) REFERENCES `accounts` (`id`);
ALTER TABLE `legal_documents` ADD CONSTRAINT `legal_documents_region_code_fkey` FOREIGN KEY (`region_code`) REFERENCES `regions` (`code`);
ALTER TABLE `legal_drafts` ADD CONSTRAINT `legal_drafts_created_by_fkey` FOREIGN KEY (`created_by`) REFERENCES `accounts` (`id`);
ALTER TABLE `legal_drafts` ADD CONSTRAINT `legal_drafts_language_code_fkey` FOREIGN KEY (`language_code`) REFERENCES `languages` (`code`);
ALTER TABLE `legal_drafts` ADD CONSTRAINT `legal_drafts_region_code_fkey` FOREIGN KEY (`region_code`) REFERENCES `regions` (`code`);
ALTER TABLE `list_runs` ADD CONSTRAINT `list_runs_season_id_fkey` FOREIGN KEY (`season_id`) REFERENCES `seasons` (`id`) ON DELETE CASCADE;
ALTER TABLE `little_pen_entries` ADD CONSTRAINT `little_pen_entries_guardian_account_id_fkey` FOREIGN KEY (`guardian_account_id`) REFERENCES `accounts` (`id`);
ALTER TABLE `little_pen_entries` ADD CONSTRAINT `little_pen_entries_institution_id_fkey` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`);
ALTER TABLE `little_pen_entries` ADD CONSTRAINT `little_pen_entries_submitted_by_fkey` FOREIGN KEY (`submitted_by`) REFERENCES `accounts` (`id`);
ALTER TABLE `little_pen_entries` ADD CONSTRAINT `little_pen_entries_withdrawn_by_fkey` FOREIGN KEY (`withdrawn_by`) REFERENCES `accounts` (`id`);
ALTER TABLE `little_pen_entries` ADD CONSTRAINT `little_pen_entries_work_id_fkey` FOREIGN KEY (`work_id`) REFERENCES `works` (`id`) ON DELETE CASCADE;
ALTER TABLE `media_assets` ADD CONSTRAINT `media_assets_owner_account_id_fkey` FOREIGN KEY (`owner_account_id`) REFERENCES `accounts` (`id`);
ALTER TABLE `notification_preferences` ADD CONSTRAINT `notification_preferences_account_id_fkey` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE;
ALTER TABLE `notification_settings` ADD CONSTRAINT `notification_settings_account_id_fkey` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE;
ALTER TABLE `notifications` ADD CONSTRAINT `notifications_account_id_fkey` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE;
ALTER TABLE `oauth_clients` ADD CONSTRAINT `oauth_clients_created_by_fkey` FOREIGN KEY (`created_by`) REFERENCES `accounts` (`id`);
ALTER TABLE `oauth_grants` ADD CONSTRAINT `oauth_grants_account_id_fkey` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`);
ALTER TABLE `oauth_grants` ADD CONSTRAINT `oauth_grants_client_id_fkey` FOREIGN KEY (`client_id`) REFERENCES `oauth_clients` (`id`);
ALTER TABLE `part_daily_stats` ADD CONSTRAINT `part_daily_stats_part_id_fkey` FOREIGN KEY (`part_id`) REFERENCES `work_parts` (`id`) ON DELETE CASCADE;
ALTER TABLE `part_media` ADD CONSTRAINT `part_media_media_id_fkey` FOREIGN KEY (`media_id`) REFERENCES `media_assets` (`id`);
ALTER TABLE `part_media` ADD CONSTRAINT `part_media_revision_id_fkey` FOREIGN KEY (`revision_id`) REFERENCES `part_revisions` (`id`) ON DELETE CASCADE;
ALTER TABLE `part_revisions` ADD CONSTRAINT `part_revisions_created_by_fkey` FOREIGN KEY (`created_by`) REFERENCES `accounts` (`id`);
ALTER TABLE `part_revisions` ADD CONSTRAINT `part_revisions_part_id_fkey` FOREIGN KEY (`part_id`) REFERENCES `work_parts` (`id`) ON DELETE CASCADE;
ALTER TABLE `password_resets` ADD CONSTRAINT `password_resets_account_id_fkey` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE;
ALTER TABLE `profiles` ADD CONSTRAINT `profiles_account_id_fkey` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE;
ALTER TABLE `profiles` ADD CONSTRAINT `profiles_avatar_fk` FOREIGN KEY (`avatar_media_id`) REFERENCES `media_assets` (`id`);
ALTER TABLE `programs` ADD CONSTRAINT `programs_default_language_fkey` FOREIGN KEY (`default_language`) REFERENCES `languages` (`code`);
ALTER TABLE `programs` ADD CONSTRAINT `programs_region_code_fkey` FOREIGN KEY (`region_code`) REFERENCES `regions` (`code`);
ALTER TABLE `publishing_guide_entries` ADD CONSTRAINT `publishing_guide_entries_language_code_fkey` FOREIGN KEY (`language_code`) REFERENCES `languages` (`code`);
ALTER TABLE `publishing_guide_entries` ADD CONSTRAINT `publishing_guide_entries_source_case_id_fkey` FOREIGN KEY (`source_case_id`) REFERENCES `board_cases` (`id`);
ALTER TABLE `question_exports` ADD CONSTRAINT `question_exports_exported_by_fkey` FOREIGN KEY (`exported_by`) REFERENCES `accounts` (`id`);
ALTER TABLE `question_exports` ADD CONSTRAINT `question_exports_license_id_fkey` FOREIGN KEY (`license_id`) REFERENCES `content_licenses` (`id`);
ALTER TABLE `question_exports` ADD CONSTRAINT `question_exports_work_id_fkey` FOREIGN KEY (`work_id`) REFERENCES `works` (`id`);
ALTER TABLE `rank_application_reviews` ADD CONSTRAINT `rank_application_reviews_application_id_fkey` FOREIGN KEY (`application_id`) REFERENCES `rank_applications` (`id`) ON DELETE CASCADE;
ALTER TABLE `rank_application_reviews` ADD CONSTRAINT `rank_application_reviews_reviewer_account_id_fkey` FOREIGN KEY (`reviewer_account_id`) REFERENCES `accounts` (`id`);
ALTER TABLE `rank_applications` ADD CONSTRAINT `rank_applications_account_id_fkey` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE;
ALTER TABLE `rank_applications` ADD CONSTRAINT `rank_applications_craft_code_fkey` FOREIGN KEY (`craft_code`) REFERENCES `crafts` (`code`);
ALTER TABLE `rank_applications` ADD CONSTRAINT `rank_applications_decided_by_fkey` FOREIGN KEY (`decided_by`) REFERENCES `accounts` (`id`);
ALTER TABLE `rank_applications` ADD CONSTRAINT `rank_applications_sample_fk` FOREIGN KEY (`sample_media_id`) REFERENCES `media_assets` (`id`);
ALTER TABLE `rank_applications` ADD CONSTRAINT `rank_applications_season_id_fkey` FOREIGN KEY (`season_id`) REFERENCES `seasons` (`id`);
ALTER TABLE `ranking_formulas` ADD CONSTRAINT `ranking_formulas_season_id_fkey` FOREIGN KEY (`season_id`) REFERENCES `seasons` (`id`) ON DELETE CASCADE;
ALTER TABLE `reader_daily_activity` ADD CONSTRAINT `reader_daily_activity_account_id_fkey` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE;
ALTER TABLE `reading_list_items` ADD CONSTRAINT `reading_list_items_account_id_fkey` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE;
ALTER TABLE `reading_list_items` ADD CONSTRAINT `reading_list_items_work_id_fkey` FOREIGN KEY (`work_id`) REFERENCES `works` (`id`) ON DELETE CASCADE;
ALTER TABLE `reading_progress` ADD CONSTRAINT `reading_progress_account_id_fkey` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE;
ALTER TABLE `reading_progress` ADD CONSTRAINT `reading_progress_device_id_fkey` FOREIGN KEY (`device_id`) REFERENCES `devices` (`id`);
ALTER TABLE `reading_progress` ADD CONSTRAINT `reading_progress_part_id_fkey` FOREIGN KEY (`part_id`) REFERENCES `work_parts` (`id`) ON DELETE CASCADE;
ALTER TABLE `regions` ADD CONSTRAINT `regions_default_language_fkey` FOREIGN KEY (`default_language`) REFERENCES `languages` (`code`);
ALTER TABLE `reports` ADD CONSTRAINT `reports_handled_by_fkey` FOREIGN KEY (`handled_by`) REFERENCES `accounts` (`id`);
ALTER TABLE `reports` ADD CONSTRAINT `reports_reporter_account_id_fkey` FOREIGN KEY (`reporter_account_id`) REFERENCES `accounts` (`id`);
ALTER TABLE `review_decisions` ADD CONSTRAINT `review_decisions_decided_by_fkey` FOREIGN KEY (`decided_by`) REFERENCES `accounts` (`id`);
ALTER TABLE `review_decisions` ADD CONSTRAINT `review_decisions_new_level_code_fkey` FOREIGN KEY (`new_level_code`) REFERENCES `levels` (`code`);
ALTER TABLE `review_decisions` ADD CONSTRAINT `review_decisions_previous_level_code_fkey` FOREIGN KEY (`previous_level_code`) REFERENCES `levels` (`code`);
ALTER TABLE `review_decisions` ADD CONSTRAINT `review_decisions_submission_id_fkey` FOREIGN KEY (`submission_id`) REFERENCES `submissions` (`id`) ON DELETE CASCADE;
ALTER TABLE `safeguarding_cases` ADD CONSTRAINT `safeguarding_cases_assigned_to_fkey` FOREIGN KEY (`assigned_to`) REFERENCES `accounts` (`id`);
ALTER TABLE `safeguarding_cases` ADD CONSTRAINT `safeguarding_cases_subject_account_id_fkey` FOREIGN KEY (`subject_account_id`) REFERENCES `accounts` (`id`);
ALTER TABLE `sanctions` ADD CONSTRAINT `sanctions_account_id_fkey` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`);
ALTER TABLE `sanctions` ADD CONSTRAINT `sanctions_board_case_id_fkey` FOREIGN KEY (`board_case_id`) REFERENCES `board_cases` (`id`);
ALTER TABLE `sanctions` ADD CONSTRAINT `sanctions_imposed_by_fkey` FOREIGN KEY (`imposed_by`) REFERENCES `accounts` (`id`);
ALTER TABLE `sanctions` ADD CONSTRAINT `sanctions_lifted_by_fkey` FOREIGN KEY (`lifted_by`) REFERENCES `accounts` (`id`);
ALTER TABLE `screening_reports` ADD CONSTRAINT `screening_reports_ai_call_id_fkey` FOREIGN KEY (`ai_call_id`) REFERENCES `ai_calls` (`id`);
ALTER TABLE `screening_reports` ADD CONSTRAINT `screening_reports_submission_id_fkey` FOREIGN KEY (`submission_id`) REFERENCES `submissions` (`id`) ON DELETE CASCADE;
ALTER TABLE `screening_reports` ADD CONSTRAINT `screening_reports_suggested_level_fkey` FOREIGN KEY (`suggested_level`) REFERENCES `levels` (`code`);
ALTER TABLE `scripture_citations` ADD CONSTRAINT `scripture_citations_revision_id_fkey` FOREIGN KEY (`revision_id`) REFERENCES `part_revisions` (`id`) ON DELETE CASCADE;
ALTER TABLE `scripture_citations` ADD CONSTRAINT `scripture_citations_source_id_fkey` FOREIGN KEY (`source_id`) REFERENCES `scripture_sources` (`id`);
ALTER TABLE `scripture_sources` ADD CONSTRAINT `scripture_sources_created_by_fkey` FOREIGN KEY (`created_by`) REFERENCES `accounts` (`id`);
ALTER TABLE `scripture_sources` ADD CONSTRAINT `scripture_sources_language_code_fkey` FOREIGN KEY (`language_code`) REFERENCES `languages` (`code`);
ALTER TABLE `scripture_sources` ADD CONSTRAINT `scripture_sources_replaced_by_fkey` FOREIGN KEY (`replaced_by`) REFERENCES `scripture_sources` (`id`);
ALTER TABLE `scripture_sources` ADD CONSTRAINT `scripture_sources_verified_by_fkey` FOREIGN KEY (`verified_by`) REFERENCES `accounts` (`id`);
ALTER TABLE `scripture_suggestions` ADD CONSTRAINT `scripture_suggestions_handled_by_fkey` FOREIGN KEY (`handled_by`) REFERENCES `accounts` (`id`);
ALTER TABLE `scripture_suggestions` ADD CONSTRAINT `scripture_suggestions_language_code_fkey` FOREIGN KEY (`language_code`) REFERENCES `languages` (`code`);
ALTER TABLE `scripture_suggestions` ADD CONSTRAINT `scripture_suggestions_source_id_fkey` FOREIGN KEY (`source_id`) REFERENCES `scripture_sources` (`id`);
ALTER TABLE `scripture_suggestions` ADD CONSTRAINT `scripture_suggestions_suggested_by_fkey` FOREIGN KEY (`suggested_by`) REFERENCES `accounts` (`id`);
ALTER TABLE `season_excluded_days` ADD CONSTRAINT `season_excluded_days_marked_by_fkey` FOREIGN KEY (`marked_by`) REFERENCES `accounts` (`id`);
ALTER TABLE `season_excluded_days` ADD CONSTRAINT `season_excluded_days_season_id_fkey` FOREIGN KEY (`season_id`) REFERENCES `seasons` (`id`) ON DELETE CASCADE;
ALTER TABLE `season_extensions` ADD CONSTRAINT `season_extensions_approved_by_fkey` FOREIGN KEY (`approved_by`) REFERENCES `accounts` (`id`);
ALTER TABLE `season_extensions` ADD CONSTRAINT `season_extensions_proposed_by_fkey` FOREIGN KEY (`proposed_by`) REFERENCES `accounts` (`id`);
ALTER TABLE `season_extensions` ADD CONSTRAINT `season_extensions_season_id_fkey` FOREIGN KEY (`season_id`) REFERENCES `seasons` (`id`) ON DELETE CASCADE;
ALTER TABLE `seasons` ADD CONSTRAINT `seasons_program_id_fkey` FOREIGN KEY (`program_id`) REFERENCES `programs` (`id`);
ALTER TABLE `second_reviews` ADD CONSTRAINT `second_reviews_board_case_id_fkey` FOREIGN KEY (`board_case_id`) REFERENCES `board_cases` (`id`);
ALTER TABLE `second_reviews` ADD CONSTRAINT `second_reviews_decision_id_fkey` FOREIGN KEY (`decision_id`) REFERENCES `review_decisions` (`id`) ON DELETE CASCADE;
ALTER TABLE `second_reviews` ADD CONSTRAINT `second_reviews_reviewer_account_id_fkey` FOREIGN KEY (`reviewer_account_id`) REFERENCES `accounts` (`id`);
ALTER TABLE `sessions` ADD CONSTRAINT `sessions_account_id_fkey` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE;
ALTER TABLE `sessions` ADD CONSTRAINT `sessions_device_id_fkey` FOREIGN KEY (`device_id`) REFERENCES `devices` (`id`) ON DELETE SET NULL;
ALTER TABLE `staff_roles` ADD CONSTRAINT `staff_roles_account_id_fkey` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE;
ALTER TABLE `staff_roles` ADD CONSTRAINT `staff_roles_craft_code_fkey` FOREIGN KEY (`craft_code`) REFERENCES `crafts` (`code`);
ALTER TABLE `staff_roles` ADD CONSTRAINT `staff_roles_granted_by_fkey` FOREIGN KEY (`granted_by`) REFERENCES `accounts` (`id`);
ALTER TABLE `staff_roles` ADD CONSTRAINT `staff_roles_language_code_fkey` FOREIGN KEY (`language_code`) REFERENCES `languages` (`code`);
ALTER TABLE `staff_roles` ADD CONSTRAINT `staff_roles_program_id_fkey` FOREIGN KEY (`program_id`) REFERENCES `programs` (`id`);
ALTER TABLE `staff_roles` ADD CONSTRAINT `staff_roles_season_id_fkey` FOREIGN KEY (`season_id`) REFERENCES `seasons` (`id`);
ALTER TABLE `submission_passages` ADD CONSTRAINT `submission_passages_created_by_fkey` FOREIGN KEY (`created_by`) REFERENCES `accounts` (`id`);
ALTER TABLE `submission_passages` ADD CONSTRAINT `submission_passages_submission_id_fkey` FOREIGN KEY (`submission_id`) REFERENCES `submissions` (`id`) ON DELETE CASCADE;
ALTER TABLE `submissions` ADD CONSTRAINT `submissions_assigned_editor_id_fkey` FOREIGN KEY (`assigned_editor_id`) REFERENCES `accounts` (`id`);
ALTER TABLE `submissions` ADD CONSTRAINT `submissions_language_code_fkey` FOREIGN KEY (`language_code`) REFERENCES `languages` (`code`);
ALTER TABLE `submissions` ADD CONSTRAINT `submissions_part_id_fkey` FOREIGN KEY (`part_id`) REFERENCES `work_parts` (`id`) ON DELETE CASCADE;
ALTER TABLE `submissions` ADD CONSTRAINT `submissions_revision_id_fkey` FOREIGN KEY (`revision_id`) REFERENCES `part_revisions` (`id`);
ALTER TABLE `theme_resources` ADD CONSTRAINT `theme_resources_genre_code_fkey` FOREIGN KEY (`genre_code`) REFERENCES `genres` (`code`);
ALTER TABLE `theme_resources` ADD CONSTRAINT `theme_resources_level_code_fkey` FOREIGN KEY (`level_code`) REFERENCES `levels` (`code`);
ALTER TABLE `theme_resources` ADD CONSTRAINT `theme_resources_media_id_fkey` FOREIGN KEY (`media_id`) REFERENCES `media_assets` (`id`);
ALTER TABLE `theme_resources` ADD CONSTRAINT `theme_resources_theme_id_fkey` FOREIGN KEY (`theme_id`) REFERENCES `themes` (`id`) ON DELETE CASCADE;
ALTER TABLE `themes` ADD CONSTRAINT `themes_approved_by_fkey` FOREIGN KEY (`approved_by`) REFERENCES `accounts` (`id`);
ALTER TABLE `themes` ADD CONSTRAINT `themes_language_code_fkey` FOREIGN KEY (`language_code`) REFERENCES `languages` (`code`);
ALTER TABLE `themes` ADD CONSTRAINT `themes_season_id_fkey` FOREIGN KEY (`season_id`) REFERENCES `seasons` (`id`) ON DELETE CASCADE;
ALTER TABLE `translation_claims` ADD CONSTRAINT `translation_claims_language_code_fkey` FOREIGN KEY (`language_code`) REFERENCES `languages` (`code`);
ALTER TABLE `translation_claims` ADD CONSTRAINT `translation_claims_original_work_id_fkey` FOREIGN KEY (`original_work_id`) REFERENCES `works` (`id`) ON DELETE CASCADE;
ALTER TABLE `translation_claims` ADD CONSTRAINT `translation_claims_translation_work_id_fkey` FOREIGN KEY (`translation_work_id`) REFERENCES `works` (`id`);
ALTER TABLE `translation_claims` ADD CONSTRAINT `translation_claims_translator_account_id_fkey` FOREIGN KEY (`translator_account_id`) REFERENCES `accounts` (`id`);
ALTER TABLE `translation_grants` ADD CONSTRAINT `translation_grants_license_id_fkey` FOREIGN KEY (`license_id`) REFERENCES `content_licenses` (`id`);
ALTER TABLE `translation_grants` ADD CONSTRAINT `translation_grants_machine_license_id_fkey` FOREIGN KEY (`machine_license_id`) REFERENCES `content_licenses` (`id`);
ALTER TABLE `translation_grants` ADD CONSTRAINT `translation_grants_work_id_fkey` FOREIGN KEY (`work_id`) REFERENCES `works` (`id`) ON DELETE CASCADE;
ALTER TABLE `votes` ADD CONSTRAINT `votes_account_id_fkey` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE;
ALTER TABLE `votes` ADD CONSTRAINT `votes_part_id_fkey` FOREIGN KEY (`part_id`) REFERENCES `work_parts` (`id`) ON DELETE CASCADE;
ALTER TABLE `votes` ADD CONSTRAINT `votes_work_id_fkey` FOREIGN KEY (`work_id`) REFERENCES `works` (`id`) ON DELETE CASCADE;
ALTER TABLE `work_contributors` ADD CONSTRAINT `work_contributors_account_id_fkey` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`);
ALTER TABLE `work_contributors` ADD CONSTRAINT `work_contributors_role_code_fkey` FOREIGN KEY (`role_code`) REFERENCES `crafts` (`code`);
ALTER TABLE `work_contributors` ADD CONSTRAINT `work_contributors_work_id_fkey` FOREIGN KEY (`work_id`) REFERENCES `works` (`id`) ON DELETE CASCADE;
ALTER TABLE `work_daily_scores` ADD CONSTRAINT `work_daily_scores_formula_id_fkey` FOREIGN KEY (`formula_id`) REFERENCES `ranking_formulas` (`id`);
ALTER TABLE `work_daily_scores` ADD CONSTRAINT `work_daily_scores_work_id_fkey` FOREIGN KEY (`work_id`) REFERENCES `works` (`id`) ON DELETE CASCADE;
ALTER TABLE `work_part_media` ADD CONSTRAINT `work_part_media_media_id_fkey` FOREIGN KEY (`media_id`) REFERENCES `media_assets` (`id`);
ALTER TABLE `work_part_media` ADD CONSTRAINT `work_part_media_part_id_fkey` FOREIGN KEY (`part_id`) REFERENCES `work_parts` (`id`) ON DELETE CASCADE;
ALTER TABLE `work_parts` ADD CONSTRAINT `work_parts_published_revision_fk` FOREIGN KEY (`published_revision_id`) REFERENCES `part_revisions` (`id`);
ALTER TABLE `work_parts` ADD CONSTRAINT `work_parts_work_id_fkey` FOREIGN KEY (`work_id`) REFERENCES `works` (`id`) ON DELETE CASCADE;
ALTER TABLE `work_results` ADD CONSTRAINT `work_results_category_id_fkey` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`);
ALTER TABLE `work_results` ADD CONSTRAINT `work_results_season_id_fkey` FOREIGN KEY (`season_id`) REFERENCES `seasons` (`id`);
ALTER TABLE `work_results` ADD CONSTRAINT `work_results_work_id_fkey` FOREIGN KEY (`work_id`) REFERENCES `works` (`id`) ON DELETE CASCADE;
ALTER TABLE `works` ADD CONSTRAINT `works_author_account_id_fkey` FOREIGN KEY (`author_account_id`) REFERENCES `accounts` (`id`);
ALTER TABLE `works` ADD CONSTRAINT `works_category_id_fkey` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`);
ALTER TABLE `works` ADD CONSTRAINT `works_cover_media_id_fkey` FOREIGN KEY (`cover_media_id`) REFERENCES `media_assets` (`id`);
ALTER TABLE `works` ADD CONSTRAINT `works_genre_code_fkey` FOREIGN KEY (`genre_code`) REFERENCES `genres` (`code`);
ALTER TABLE `works` ADD CONSTRAINT `works_institution_id_fkey` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`);
ALTER TABLE `works` ADD CONSTRAINT `works_language_code_fkey` FOREIGN KEY (`language_code`) REFERENCES `languages` (`code`);
ALTER TABLE `works` ADD CONSTRAINT `works_level_code_fkey` FOREIGN KEY (`level_code`) REFERENCES `levels` (`code`);
ALTER TABLE `works` ADD CONSTRAINT `works_original_work_id_fkey` FOREIGN KEY (`original_work_id`) REFERENCES `works` (`id`);
ALTER TABLE `works` ADD CONSTRAINT `works_season_id_fkey` FOREIGN KEY (`season_id`) REFERENCES `seasons` (`id`);
ALTER TABLE `works` ADD CONSTRAINT `works_submitted_by_account_id_fkey` FOREIGN KEY (`submitted_by_account_id`) REFERENCES `accounts` (`id`);
ALTER TABLE `works` ADD CONSTRAINT `works_translator_account_id_fkey` FOREIGN KEY (`translator_account_id`) REFERENCES `accounts` (`id`);
ALTER TABLE `workshop_registrations` ADD CONSTRAINT `workshop_registrations_account_id_fkey` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE;
ALTER TABLE `workshop_registrations` ADD CONSTRAINT `workshop_registrations_workshop_id_fkey` FOREIGN KEY (`workshop_id`) REFERENCES `workshops` (`id`) ON DELETE CASCADE;
ALTER TABLE `workshops` ADD CONSTRAINT `workshops_created_by_fkey` FOREIGN KEY (`created_by`) REFERENCES `accounts` (`id`);
ALTER TABLE `workshops` ADD CONSTRAINT `workshops_genre_code_fkey` FOREIGN KEY (`genre_code`) REFERENCES `genres` (`code`);
ALTER TABLE `workshops` ADD CONSTRAINT `workshops_host_account_id_fkey` FOREIGN KEY (`host_account_id`) REFERENCES `accounts` (`id`);
ALTER TABLE `workshops` ADD CONSTRAINT `workshops_language_code_fkey` FOREIGN KEY (`language_code`) REFERENCES `languages` (`code`);
ALTER TABLE `workshops` ADD CONSTRAINT `workshops_recording_media_id_fkey` FOREIGN KEY (`recording_media_id`) REFERENCES `media_assets` (`id`);
ALTER TABLE `workshops` ADD CONSTRAINT `workshops_season_id_fkey` FOREIGN KEY (`season_id`) REFERENCES `seasons` (`id`);

-- Kısmi dizinler. MySQL kısmi dizin desteklemez:
-- benzersiz olanlar, koşul tutmadığında NULL olan sanal bir bayrak sütununu da içeren benzersiz dizinle
-- (NULL içeren satırlar çakışmaz; PostgreSQL'deki gibi NULL alanlar da birbirinden ayrı sayılır);
-- diğerleri koşulsuz dizinle karşılanır (sorgu koşulu yine uygulamadadır).

CREATE INDEX `awards_category_idx` ON `awards` (`category_id`);
ALTER TABLE `awards` ADD COLUMN `uq_awards_unique` TINYINT GENERATED ALWAYS AS (IF((revoked_at IS NULL), 1, NULL)) VIRTUAL INVISIBLE,
  ADD UNIQUE KEY `awards_unique_idx` (`category_id`, `kind`, `work_id`, `uq_awards_unique`);
ALTER TABLE `board_cases` ADD COLUMN `uq_board_cases_subject_open` TINYINT GENERATED ALWAYS AS (IF((status = 'open'), 1, NULL)) VIRTUAL INVISIBLE,
  ADD UNIQUE KEY `board_cases_subject_open_idx` (`subject_type`, `subject_id`, `uq_board_cases_subject_open`);
ALTER TABLE `comments` ADD COLUMN `uq_comments_one_per_reader` TINYINT GENERATED ALWAYS AS (IF(((parent_comment_id IS NULL) AND (status <> 'removed')), 1, NULL)) VIRTUAL INVISIBLE,
  ADD UNIQUE KEY `comments_one_per_reader_idx` (`part_id`, `author_account_id`, `uq_comments_one_per_reader`);
-- Koşul (parent_comment_id IS NOT NULL) dizinin kendisinde: NULL satırlar zaten çakışmaz.
CREATE UNIQUE INDEX `comments_one_reply_idx` ON `comments` (`parent_comment_id`);
CREATE INDEX `comments_queue_idx` ON `comments` (`status`, `created_at`);
ALTER TABLE `editor_shifts` ADD COLUMN `uq_editor_shifts_slot` TINYINT GENERATED ALWAYS AS (IF((cancelled_at IS NULL), 1, NULL)) VIRTUAL INVISIBLE,
  ADD UNIQUE KEY `editor_shifts_slot_idx` (`shift_date`, `slot`, `account_id`, `uq_editor_shifts_slot`);
CREATE INDEX `guardian_links_contact_idx` ON `guardian_links` (`guardian_contact`);
ALTER TABLE `guardian_links` ADD COLUMN `uq_guardian_links_one_pending` TINYINT GENERATED ALWAYS AS (IF((status = 'pending'), 1, NULL)) VIRTUAL INVISIBLE,
  ADD UNIQUE KEY `guardian_links_one_pending` (`child_account_id`, `uq_guardian_links_one_pending`);
-- Koşul (dedupe_key IS NOT NULL) dizinin kendisinde: NULL satırlar zaten çakışmaz.
CREATE UNIQUE INDEX `notifications_dedupe_idx` ON `notifications` (`account_id`, `kind`, `channel`, `dedupe_key`);
CREATE INDEX `notifications_pending_idx` ON `notifications` (`scheduled_for`);
ALTER TABLE `rank_applications` ADD COLUMN `uq_rank_applications_open` TINYINT GENERATED ALWAYS AS (IF((status IN ('submitted', 'under_review')), 1, NULL)) VIRTUAL INVISIBLE,
  ADD UNIQUE KEY `rank_applications_open_idx` (`account_id`, `uq_rank_applications_open`);
CREATE INDEX `reading_progress_part_idx` ON `reading_progress` (`part_id`);
-- Koşul (reporter_account_id IS NOT NULL) dizinin kendisinde: NULL satırlar zaten çakışmaz.
CREATE UNIQUE INDEX `reports_once_idx` ON `reports` (`reporter_account_id`, `subject_type`, `subject_id`);
CREATE INDEX `sanctions_active_idx` ON `sanctions` (`kind`);
-- MariaDB, kendi tablosuna başvuran yabancı anahtar sütununa bağlı sanal sütunu dizinlemez: bayrak düz sütundur,
-- tetikleyici doldurur (0004: scripture_sources_current_flag_*, works_participation_flag_*).
ALTER TABLE `scripture_sources` ADD COLUMN `uq_scripture_sources_current` TINYINT NULL DEFAULT NULL INVISIBLE,
  ADD COLUMN `uq_scripture_sources_current_translation_source` VARCHAR(191) GENERATED ALWAYS AS (COALESCE(`translation_source`, '')) VIRTUAL INVISIBLE,
  ADD UNIQUE KEY `scripture_sources_current_idx` (`kind`, `ref_label`, `language_code`, `uq_scripture_sources_current_translation_source`, `uq_scripture_sources_current`);
ALTER TABLE `season_extensions` ADD COLUMN `uq_season_extensions_one_pending` TINYINT GENERATED ALWAYS AS (IF((status = 'pending'), 1, NULL)) VIRTUAL INVISIBLE,
  ADD UNIQUE KEY `season_extensions_one_pending_idx` (`season_id`, `uq_season_extensions_one_pending`);
CREATE INDEX `second_reviews_open_idx` ON `second_reviews` (`reviewer_account_id`);
CREATE INDEX `sessions_account_idx` ON `sessions` (`account_id`);
CREATE INDEX `staff_roles_account_idx` ON `staff_roles` (`account_id`);
CREATE INDEX `staff_roles_role_idx` ON `staff_roles` (`role`, `season_id`);
CREATE INDEX `submissions_lock_idx` ON `submissions` (`last_activity_at`);
CREATE INDEX `submissions_screening_idx` ON `submissions` (`submitted_at`);
ALTER TABLE `translation_claims` ADD COLUMN `uq_translation_claims_active` TINYINT GENERATED ALWAYS AS (IF((status = 'active'), 1, NULL)) VIRTUAL INVISIBLE,
  ADD UNIQUE KEY `translation_claims_active_idx` (`original_work_id`, `language_code`, `uq_translation_claims_active`);
CREATE INDEX `votes_part_idx` ON `votes` (`part_id`);
CREATE INDEX `work_contributors_account_idx` ON `work_contributors` (`account_id`);
ALTER TABLE `work_contributors` ADD COLUMN `uq_work_contributors_one_lead` TINYINT GENERATED ALWAYS AS (IF(is_lead, 1, NULL)) VIRTUAL INVISIBLE,
  ADD UNIQUE KEY `work_contributors_one_lead_idx` (`work_id`, `uq_work_contributors_one_lead`);
CREATE INDEX `work_parts_scheduled_idx` ON `work_parts` (`scheduled_for`);
ALTER TABLE `works` ADD COLUMN `uq_works_participation_limit` TINYINT NULL DEFAULT NULL INVISIBLE,
  ADD UNIQUE KEY `works_participation_limit_idx` (`author_account_id`, `season_id`, `is_serial`, `uq_works_participation_limit`);
