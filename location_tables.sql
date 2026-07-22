-- =============================================================================
-- SpringHire - Location Tables (Country > State > LGA > City)
-- Production-ready, cPanel/phpMyAdmin-compatible SQL script
-- =============================================================================
--
-- PURPOSE:
--   Creates the cascading location dropdown tables with proper foreign keys.
--   This script is designed to be imported INDEPENDENTLY before the main
--   database.sql to avoid MySQL errno 150 "Foreign key constraint is
--   incorrectly formed" errors.
--
-- WHY THIS EXISTS:
--   phpMyAdmin's import process may chunk SQL statements and not preserve
--   SET FOREIGN_KEY_CHECKS=0 across chunks. If other tables in your database
--   have foreign keys referencing these location tables, the CREATE TABLE
--   will fail with errno 150. This script handles cleanup aggressively.
--
-- HOW TO USE:
--   1. In phpMyAdmin, select your database
--   2. Go to the SQL tab and run the cleanup commands below FIRST
--   3. Then import this file via the Import tab
--   4. Finally, import the main database.sql file
--
-- MANUAL FALLBACK (if automated cleanup fails):
--   If you still get errno 150, run this in phpMyAdmin SQL tab first:
--   ---------------------------------------------------------------
--   SET FOREIGN_KEY_CHECKS = 0;
--   DROP TABLE IF EXISTS cities, lgas, states, countries;
--   SET FOREIGN_KEY_CHECKS = 1;
--   ---------------------------------------------------------------
--   Then re-import this file and database.sql
--
-- =============================================================================

-- =============================================================================
-- STEP 1: Disable foreign key checks (multiple times for phpMyAdmin reliability)
-- =============================================================================
SET FOREIGN_KEY_CHECKS = 0;
SET FOREIGN_KEY_CHECKS = 0;
SET FOREIGN_KEY_CHECKS = 0;

-- =============================================================================
-- STEP 2: Drop existing tables in reverse dependency order
--   (children first, then parents) to avoid foreign key blocking
-- =============================================================================
DROP TABLE IF EXISTS cities;
DROP TABLE IF EXISTS lgas;
DROP TABLE IF EXISTS states;
DROP TABLE IF EXISTS countries;

-- =============================================================================
-- STEP 3: Re-enable foreign key checks
-- =============================================================================
SET FOREIGN_KEY_CHECKS = 1;

-- =============================================================================
-- STEP 4: Create location tables with inline foreign keys
--   All tables use InnoDB engine with utf8mb4_unicode_ci for full Unicode support
-- =============================================================================

-- Countries table (top-level, no foreign keys)
CREATE TABLE countries (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL UNIQUE,
    code VARCHAR(10) DEFAULT '',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- States table (references countries)
CREATE TABLE states (
    id INT AUTO_INCREMENT PRIMARY KEY,
    country_id INT NOT NULL,
    name VARCHAR(100) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_state (country_id, name),
    INDEX idx_country (country_id),
    CONSTRAINT fk_state_country FOREIGN KEY (country_id) REFERENCES countries(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- LGAs table (references states)
CREATE TABLE lgas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    state_id INT NOT NULL,
    name VARCHAR(100) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_lga (state_id, name),
    INDEX idx_state (state_id),
    CONSTRAINT fk_lga_state FOREIGN KEY (state_id) REFERENCES states(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cities table (references lgas)
CREATE TABLE cities (
    id INT AUTO_INCREMENT PRIMARY KEY,
    lga_id INT NOT NULL,
    name VARCHAR(100) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_city (lga_id, name),
    INDEX idx_lga (lga_id),
    CONSTRAINT fk_city_lga FOREIGN KEY (lga_id) REFERENCES lgas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================================================
-- STEP 5: Seed Nigeria and common states/lgas/cities
-- =============================================================================

-- Seed Nigeria
INSERT INTO countries (name, code) VALUES ('Nigeria', 'NG') ON DUPLICATE KEY UPDATE name=name;

SET @nigeria_id = (SELECT id FROM countries WHERE code='NG' LIMIT 1);

-- Seed Nigerian states
INSERT INTO states (country_id, name) VALUES
(@nigeria_id, 'Abia'), (@nigeria_id, 'Adamawa'), (@nigeria_id, 'Akwa Ibom'), (@nigeria_id, 'Anambra'),
(@nigeria_id, 'Bauchi'), (@nigeria_id, 'Bayelsa'), (@nigeria_id, 'Benue'), (@nigeria_id, 'Borno'),
(@nigeria_id, 'Cross River'), (@nigeria_id, 'Delta'), (@nigeria_id, 'Ebonyi'), (@nigeria_id, 'Edo'),
(@nigeria_id, 'Ekiti'), (@nigeria_id, 'Enugu'), (@nigeria_id, 'FCT'), (@nigeria_id, 'Gombe'),
(@nigeria_id, 'Imo'), (@nigeria_id, 'Jigawa'), (@nigeria_id, 'Kaduna'), (@nigeria_id, 'Kano'),
(@nigeria_id, 'Katsina'), (@nigeria_id, 'Kebbi'), (@nigeria_id, 'Kogi'), (@nigeria_id, 'Kwara'),
(@nigeria_id, 'Lagos'), (@nigeria_id, 'Nasarawa'), (@nigeria_id, 'Niger'), (@nigeria_id, 'Ogun'),
(@nigeria_id, 'Ondo'), (@nigeria_id, 'Osun'), (@nigeria_id, 'Oyo'), (@nigeria_id, 'Plateau'),
(@nigeria_id, 'Rivers'), (@nigeria_id, 'Sokoto'), (@nigeria_id, 'Taraba'), (@nigeria_id, 'Yobe'),
(@nigeria_id, 'Zamfara')
ON DUPLICATE KEY UPDATE name=name;

-- Seed sample LGAs for key states
SET @lagos_id = (SELECT id FROM states WHERE name='Lagos' LIMIT 1);
SET @abuja_id = (SELECT id FROM states WHERE name='FCT' LIMIT 1);
SET @kano_id = (SELECT id FROM states WHERE name='Kano' LIMIT 1);
SET @kaduna_id = (SELECT id FROM states WHERE name='Kaduna' LIMIT 1);
SET @rivers_id = (SELECT id FROM states WHERE name='Rivers' LIMIT 1);
SET @ogun_id = (SELECT id FROM states WHERE name='Ogun' LIMIT 1);

INSERT INTO lgas (state_id, name) VALUES
(@lagos_id, 'Ikeja'), (@lagos_id, 'Eti-Osa'), (@lagos_id, 'Surulere'), (@lagos_id, 'Lagos Island'), (@lagos_id, 'Alimosho'),
(@abuja_id, 'Municipal Area Council'), (@abuja_id, 'Abaji'), (@abuja_id, 'Bwari'), (@abuja_id, 'Gwagwalada'),
(@kano_id, 'Nassarawa'), (@kano_id, 'Dala'), (@kano_id, 'Fagge'), (@kano_id, 'Gwale'),
(@kaduna_id, 'Kaduna North'), (@kaduna_id, 'Kaduna South'), (@kaduna_id, 'Chikun'), (@kaduna_id, 'Zaria'),
(@rivers_id, 'Port Harcourt'), (@rivers_id, 'Obio-Akpor'), (@rivers_id, 'Eleme'), (@rivers_id, 'Ikwerre'),
(@ogun_id, 'Abeokuta South'), (@ogun_id, 'Abeokuta North'), (@ogun_id, 'Ifo'), (@ogun_id, 'Sagamu')
ON DUPLICATE KEY UPDATE name=name;

-- Seed sample cities for key LGAs
SET @ikeja_id = (SELECT id FROM lgas WHERE name='Ikeja' LIMIT 1);
SET @etiosa_id = (SELECT id FROM lgas WHERE name='Eti-Osa' LIMIT 1);
SET @abuja_mac_id = (SELECT id FROM lgas WHERE name='Municipal Area Council' LIMIT 1);

INSERT INTO cities (lga_id, name) VALUES
(@ikeja_id, 'Ikeja'), (@ikeja_id, 'Anifowoshe'),
(@etiosa_id, 'Victoria Island'), (@etiosa_id, 'Lekki'), (@etiosa_id, 'Ikoyi'),
(@abuja_mac_id, 'Garki'), (@abuja_mac_id, 'Wuse'), (@abuja_mac_id, 'Maitama')
ON DUPLICATE KEY UPDATE name=name;

-- =============================================================================
-- END OF SCRIPT
-- =============================================================================
-- Next steps:
--   1. Import this file successfully
--   2. Import the main database.sql file
--   3. Your location tables are now ready for cascading dropdowns
-- =============================================================================
