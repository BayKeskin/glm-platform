-- Sistem tabloları: önbellek ve kilitler (zamanlanmış görevlerin çakışmaması), iş kuyruğu, görev kaydı.
-- Laravel'in beklediği yapılar; uygulama verisi 0002 ve sonrasındadır.

CREATE TABLE cache (
  `key` VARCHAR(191) NOT NULL PRIMARY KEY,
  `value` MEDIUMTEXT NOT NULL,
  `expiration` INT NOT NULL,
  KEY cache_expiration_index (`expiration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE cache_locks (
  `key` VARCHAR(191) NOT NULL PRIMARY KEY,
  `owner` VARCHAR(191) NOT NULL,
  `expiration` INT NOT NULL,
  KEY cache_locks_expiration_index (`expiration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE jobs (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `queue` VARCHAR(191) NOT NULL,
  `payload` LONGTEXT NOT NULL,
  `attempts` TINYINT UNSIGNED NOT NULL,
  `reserved_at` INT UNSIGNED NULL,
  `available_at` INT UNSIGNED NOT NULL,
  `created_at` INT UNSIGNED NOT NULL,
  KEY jobs_queue_index (`queue`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE job_batches (
  `id` VARCHAR(191) NOT NULL PRIMARY KEY,
  `name` VARCHAR(191) NOT NULL,
  `total_jobs` INT NOT NULL,
  `pending_jobs` INT NOT NULL,
  `failed_jobs` INT NOT NULL,
  `failed_job_ids` LONGTEXT NOT NULL,
  `options` MEDIUMTEXT NULL,
  `cancelled_at` INT NULL,
  `created_at` INT NOT NULL,
  `finished_at` INT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

CREATE TABLE failed_jobs (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `uuid` VARCHAR(191) NOT NULL UNIQUE,
  `connection` TEXT NOT NULL,
  `queue` TEXT NOT NULL,
  `payload` LONGTEXT NOT NULL,
  `exception` LONGTEXT NOT NULL,
  `failed_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};

-- Zamanlanmış görevlerin son çalışması: yönetim ekranı cron durduysa sözcükle uyarır.
CREATE TABLE task_runs (
  `name` VARCHAR(100) NOT NULL PRIMARY KEY,
  `last_started_at` DATETIME(6) NULL,
  `last_finished_at` DATETIME(6) NULL,
  `last_ok_at` DATETIME(6) NULL,
  `last_error` TEXT NULL,
  `runs` BIGINT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE={{COLLATE}};
