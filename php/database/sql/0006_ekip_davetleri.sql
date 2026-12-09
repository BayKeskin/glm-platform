-- Ekip davetleri (P9): ilk açılış yalnızca ekibe (QLM_REGISTRATION=invite). Üstad ya da koordinatör K-06'da bir
-- e-posta adresini davet eder; kayıt (H-02) bu kipte yalnızca geçerli daveti olan adresle başlar. Davet tek
-- kullanımlıktır: adres doğrulanınca used_at dolar. Davetin kendisi kişisel veri tutmaz, yalnızca adres ve not.
CREATE TABLE `registration_invites` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `email` VARCHAR(191) NOT NULL,
  `note` VARCHAR(200),
  `invited_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `expires_at` DATETIME(6) NOT NULL,
  `used_at` DATETIME(6),
  `used_by` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  `revoked_at` DATETIME(6),
  PRIMARY KEY (`id`),
  KEY `registration_invites_email_idx` (`email`),
  CONSTRAINT `registration_invites_invited_by_fkey` FOREIGN KEY (`invited_by`) REFERENCES `accounts` (`id`),
  CONSTRAINT `registration_invites_used_by_fkey` FOREIGN KEY (`used_by`) REFERENCES `accounts` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

