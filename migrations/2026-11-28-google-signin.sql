-- Google sign-in: remember which Google account each driver/employer signed in with.
ALTER TABLE drivers   ADD COLUMN google_id VARCHAR(64) NULL DEFAULT NULL, ADD UNIQUE KEY uniq_drivers_google_id (google_id);
ALTER TABLE employers ADD COLUMN google_id VARCHAR(64) NULL DEFAULT NULL, ADD UNIQUE KEY uniq_employers_google_id (google_id);
