-- Jobs board for driver and rider jobs: posted by SpringHire employers or imported from other sites.
CREATE TABLE IF NOT EXISTS jobs (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  origin ENUM('native','imported') NOT NULL DEFAULT 'native',
  employer_id INT NULL,
  title VARCHAR(160) NOT NULL,
  slug VARCHAR(190) NOT NULL DEFAULT '',
  company VARCHAR(160) NOT NULL DEFAULT '',
  driver_type VARCHAR(60) NOT NULL DEFAULT '',
  state VARCHAR(60) NOT NULL DEFAULT '',
  city VARCHAR(100) NOT NULL DEFAULT '',
  employment_type VARCHAR(30) NOT NULL DEFAULT 'Full-time',
  pay_min INT UNSIGNED NULL,
  pay_max INT UNSIGNED NULL,
  pay_period VARCHAR(10) NOT NULL DEFAULT 'month',
  description TEXT NULL,
  requirements TEXT NULL,
  contact_email VARCHAR(190) NOT NULL DEFAULT '',
  contact_phone VARCHAR(40) NOT NULL DEFAULT '',
  contact_whatsapp VARCHAR(40) NOT NULL DEFAULT '',
  apply_url VARCHAR(500) NOT NULL DEFAULT '',
  source_name VARCHAR(60) NOT NULL DEFAULT '',
  source_url VARCHAR(500) NOT NULL DEFAULT '',
  source_reference VARCHAR(190) NULL,
  fingerprint CHAR(64) NOT NULL DEFAULT '',
  status ENUM('active','paused','closed','expired','hidden') NOT NULL DEFAULT 'active',
  published_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at DATETIME NULL,
  checked_at DATETIME NULL,
  alerted_at DATETIME NULL,
  views INT UNSIGNED NOT NULL DEFAULT 0,
  applications_count INT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_source (source_name, source_reference),
  KEY idx_feed (status, published_at),
  KEY idx_match (driver_type, state),
  KEY idx_employer (employer_id),
  KEY idx_fingerprint (fingerprint)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS job_applications (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  job_id INT UNSIGNED NOT NULL,
  driver_id INT NOT NULL,
  note VARCHAR(600) NOT NULL DEFAULT '',
  status ENUM('new','shortlisted','hired','rejected') NOT NULL DEFAULT 'new',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_apply (job_id, driver_id),
  KEY idx_driver (driver_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS saved_jobs (
  driver_id INT NOT NULL,
  job_id INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (driver_id, job_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS job_import_runs (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  source VARCHAR(60) NOT NULL,
  started_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  finished_at DATETIME NULL,
  fetched INT NOT NULL DEFAULT 0,
  added INT NOT NULL DEFAULT 0,
  updated INT NOT NULL DEFAULT 0,
  skipped INT NOT NULL DEFAULT 0,
  error VARCHAR(500) NOT NULL DEFAULT '',
  KEY idx_source (source, started_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
