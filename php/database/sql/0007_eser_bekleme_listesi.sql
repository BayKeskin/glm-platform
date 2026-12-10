-- Eser başlatma bekleme listesi (Hocam'ın kararı, 2026-12-10). Bir dilde etkin editör sayısı en azın altındayken
-- (F4) yeni eser başlatılamaz; sihirbazdaki talep reddedilmek yerine burada saklanır. Editör sayısı yeterli olunca
-- `qlm:gorev:eser-daveti` işçisi bekleyen yazarlara uygulama içi bildirim ve e-posta (bildirim kuyruğu üzerinden)
-- gönderir; bağlantı sihirbazı eski talebin seçimleriyle doldurur. Onaylar (özgünlük, lisans, kurallar) saklanmaz;
-- yazar sihirbazda yeniden verir.
--   waiting: kapasite bekleniyor · invited: davet gitti · used: talepten eser başlatıldı · cancelled: yazar vazgeçti
CREATE TABLE `work_start_requests` (
  `id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `account_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `language_code` VARCHAR(191) NOT NULL,
  `payload` JSON NOT NULL,
  `status` VARCHAR(20) NOT NULL DEFAULT 'waiting',
  `created_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `invited_at` DATETIME(6),
  `used_at` DATETIME(6),
  `work_id` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
  PRIMARY KEY (`id`),
  KEY `work_start_requests_status_idx` (`status`, `language_code`, `created_at`),
  KEY `work_start_requests_account_idx` (`account_id`, `status`),
  CONSTRAINT `work_start_requests_status_check` CHECK ((`status` IN ('waiting', 'invited', 'used', 'cancelled'))),
  CONSTRAINT `work_start_requests_account_id_fkey` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `work_start_requests_language_code_fkey` FOREIGN KEY (`language_code`) REFERENCES `languages` (`code`),
  CONSTRAINT `work_start_requests_work_id_fkey` FOREIGN KEY (`work_id`) REFERENCES `works` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};
