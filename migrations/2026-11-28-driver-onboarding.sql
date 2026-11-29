-- Quick driver sign-up: the account is created first, the profile is finished step by step.
-- 0 = onboarding finished (all existing drivers), 1..4 = next step still to do.
ALTER TABLE drivers ADD COLUMN onboarding_step TINYINT NOT NULL DEFAULT 0;

-- One row per visitor per step event, used for the sign-up funnel report.
CREATE TABLE IF NOT EXISTS onboarding_events (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  visitor_id CHAR(24) NOT NULL,
  driver_id INT NOT NULL DEFAULT 0,
  event VARCHAR(20) NOT NULL,
  step TINYINT NOT NULL DEFAULT 0,
  source VARCHAR(40) NOT NULL DEFAULT '',
  UNIQUE KEY uniq_visitor_event (visitor_id, event, step),
  KEY idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
