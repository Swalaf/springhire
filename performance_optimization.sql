-- Performance Optimization: Add missing indexes
-- Run this SQL to add indexes that will significantly improve query performance

-- Index for email lookups (used in email_exists() during registration)
CREATE INDEX IF NOT EXISTS idx_drivers_email ON drivers(email);

-- Index for phone lookups (used in phone_exists() during registration)
CREATE INDEX IF NOT EXISTS idx_drivers_phone ON drivers(phone);

-- Index for employer phone lookups
CREATE INDEX IF NOT EXISTS idx_employers_phone ON employers(phone);

-- Index for driver verification status queries
CREATE INDEX IF NOT EXISTS idx_drivers_verification ON drivers(verification_status, status);

-- Index for driver subscription queries
CREATE INDEX IF NOT EXISTS idx_drivers_subscription ON drivers(subscription_status, subscription_expires);

-- Index for payment lookups by driver
CREATE INDEX IF NOT EXISTS idx_payments_driver ON payments(driver_id, created_at);

-- Index for payment lookups by employer
CREATE INDEX IF NOT EXISTS idx_payments_employer ON payments(employer_id, created_at);

-- Index for review lookups
CREATE INDEX IF NOT EXISTS idx_reviews_driver ON reviews(driver_id, created_at);

-- Index for unlock lookups
CREATE INDEX IF NOT EXISTS idx_unlocks_driver ON unlocks(driver_id, created_at);

-- Index for notification lookups
CREATE INDEX IF NOT EXISTS idx_notifications_driver ON notifications(driver_id, is_read, created_at);

-- Index for employer unlock lookups
CREATE INDEX IF NOT EXISTS idx_employer_unlocks ON employer_unlocks(employer_id, created_at);

-- Index for saved drivers lookups
CREATE INDEX IF NOT EXISTS idx_saved_drivers_employer ON saved_drivers(employer_id, created_at);

-- Index for profile views
CREATE INDEX IF NOT EXISTS idx_profile_views_driver ON profile_views(driver_id, view_date);

-- Index for search appearances
CREATE INDEX IF NOT EXISTS idx_search_appearances_driver ON search_appearances(driver_id, search_date);
