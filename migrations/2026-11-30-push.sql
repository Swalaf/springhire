-- Web push subscriptions (drivers, employers, or visitors who asked for job alerts).
CREATE TABLE IF NOT EXISTS push_subscriptions (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_type ENUM('driver','employer','visitor') NOT NULL DEFAULT 'visitor',
  user_id INT NOT NULL DEFAULT 0,
  endpoint TEXT NOT NULL,
  endpoint_hash CHAR(64) NOT NULL,
  p256dh VARCHAR(200) NOT NULL,
  auth VARCHAR(100) NOT NULL,
  content_encoding VARCHAR(20) NOT NULL DEFAULT 'aes128gcm',
  driver_types VARCHAR(400) NOT NULL DEFAULT '',
  states VARCHAR(400) NOT NULL DEFAULT '',
  job_alerts TINYINT(1) NOT NULL DEFAULT 1,
  sent_day DATE NULL,
  sent_today TINYINT UNSIGNED NOT NULL DEFAULT 0,
  last_sent_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_endpoint (endpoint_hash),
  KEY idx_user (user_type, user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
