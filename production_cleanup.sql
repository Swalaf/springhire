-- SpringHire Production Cleanup
-- Run ONCE in phpMyAdmin if the database already contains demo/sample data.
-- Safe to re-run. Preserves: primary admin, system_settings, location tables, site_stats.

SET FOREIGN_KEY_CHECKS = 0;

-- Demo transactional data
TRUNCATE TABLE contact_unlocks;
TRUNCATE TABLE employer_payments;
TRUNCATE TABLE saved_drivers;
TRUNCATE TABLE reviews;
TRUNCATE TABLE incidents;
TRUNCATE TABLE contact_messages;
TRUNCATE TABLE notifications;
TRUNCATE TABLE audit_log;

-- Optional driver payments table (created by runtime migration)
SET @has_dp = (SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'driver_payments');
SET @sql_dp = IF(@has_dp > 0, 'TRUNCATE TABLE driver_payments', 'SELECT 1');
PREPARE stmt_dp FROM @sql_dp;
EXECUTE stmt_dp;
DEALLOCATE PREPARE stmt_dp;

-- Remove all drivers and employers (demo + any test accounts)
TRUNCATE TABLE drivers;
TRUNCATE TABLE employers;

-- Keep only primary admin named 'admin'; delete any other admin rows
DELETE FROM admins WHERE username <> 'admin';

-- Ensure primary admin exists with production default password: ChangeMe@2026!
-- (bcrypt hash generated with password_hash)
INSERT INTO admins (username, password)
VALUES ('admin', '$2y$12$uhR4DpzEnzGamapWOTK3Ce.KWc8masegdBiKZD6ZYPt5se4xDVcRS')
ON DUPLICATE KEY UPDATE password = VALUES(password);

-- Reset marketplace counters
INSERT INTO site_stats (stat_key, stat_value) VALUES
('verified_drivers', 0),
('employers', 0),
('connections', 0)
ON DUPLICATE KEY UPDATE stat_value = 0;

-- Reset AUTO_INCREMENT for clean IDs
ALTER TABLE drivers AUTO_INCREMENT = 1;
ALTER TABLE employers AUTO_INCREMENT = 1;
ALTER TABLE contact_unlocks AUTO_INCREMENT = 1;
ALTER TABLE employer_payments AUTO_INCREMENT = 1;
ALTER TABLE saved_drivers AUTO_INCREMENT = 1;
ALTER TABLE reviews AUTO_INCREMENT = 1;
ALTER TABLE incidents AUTO_INCREMENT = 1;
ALTER TABLE contact_messages AUTO_INCREMENT = 1;
ALTER TABLE notifications AUTO_INCREMENT = 1;
ALTER TABLE audit_log AUTO_INCREMENT = 1;

-- Optimize core tables
OPTIMIZE TABLE drivers, employers, contact_unlocks, employer_payments, saved_drivers,
    reviews, incidents, contact_messages, notifications, audit_log, admins, site_stats,
    countries, states, lgas, cities, system_settings;

SET FOREIGN_KEY_CHECKS = 1;

-- Done. Change admin password immediately after first login.
