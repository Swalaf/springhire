-- SpringHire - Nigeria's Trusted Driver Verification & Hiring Platform
-- Powered by Spring Dispatch
-- Upload and import in phpMyAdmin (cPanel)
-- 
-- IMPORTANT: On cPanel, you must create the database first:
-- 1. cPanel → MySQL Databases → Create database (e.g., yourusername_springhire)
-- 2. Create a database user and add it to the database with ALL PRIVILEGES
-- 3. phpMyAdmin → select your database → Import this file
-- 4. Edit includes/config.php with your cPanel DB credentials

-- Fresh deploy: drop existing tables first so a partial/older schema cannot
-- cause "Unknown column" errors during the data seeding phase.
-- Disable FK checks twice to ensure it sticks across phpMyAdmin import chunks
SET FOREIGN_KEY_CHECKS = 0;
SET FOREIGN_KEY_CHECKS = 0;
-- Drop tables in reverse dependency order (children before parents)
DROP TABLE IF EXISTS audit_log;
DROP TABLE IF EXISTS notifications;
DROP TABLE IF EXISTS system_settings;
DROP TABLE IF EXISTS saved_drivers;
DROP TABLE IF EXISTS contact_unlocks;
DROP TABLE IF EXISTS employer_payments;
DROP TABLE IF EXISTS incidents;
DROP TABLE IF EXISTS reviews;
DROP TABLE IF EXISTS cities;
DROP TABLE IF EXISTS lgas;
DROP TABLE IF EXISTS states;
DROP TABLE IF EXISTS countries;
DROP TABLE IF EXISTS drivers;
DROP TABLE IF EXISTS employers;
DROP TABLE IF EXISTS contact_messages;
DROP TABLE IF EXISTS site_stats;
DROP TABLE IF EXISTS admins;
SET FOREIGN_KEY_CHECKS = 0;
SET FOREIGN_KEY_CHECKS = 1;

-- Location tables (must exist before the seeding phase below)
-- These were previously in a separate file, but are now included inline
-- so the main dump can be imported on its own in cPanel/phpMyAdmin.
CREATE TABLE IF NOT EXISTS countries (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL UNIQUE,
    code VARCHAR(10) DEFAULT '',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS states (
    id INT AUTO_INCREMENT PRIMARY KEY,
    country_id INT NOT NULL,
    name VARCHAR(100) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_state (country_id, name),
    INDEX idx_country (country_id),
    CONSTRAINT fk_state_country FOREIGN KEY (country_id) REFERENCES countries(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lgas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    state_id INT NOT NULL,
    name VARCHAR(100) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_lga (state_id, name),
    INDEX idx_state (state_id),
    CONSTRAINT fk_lga_state FOREIGN KEY (state_id) REFERENCES states(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cities (
    id INT AUTO_INCREMENT PRIMARY KEY,
    lga_id INT NOT NULL,
    name VARCHAR(100) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_city (lga_id, name),
    INDEX idx_lga (lga_id),
    CONSTRAINT fk_city_lga FOREIGN KEY (lga_id) REFERENCES lgas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Admins
CREATE TABLE IF NOT EXISTS admins (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Drivers (80%+ completion visible in marketplace)
CREATE TABLE IF NOT EXISTS drivers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(255) NOT NULL,
    email VARCHAR(255) NOT NULL,
    phone VARCHAR(20) NOT NULL,
    password VARCHAR(255) DEFAULT NULL,
    dob DATE,
    gender ENUM('Male','Female','Other') DEFAULT 'Male',
    driver_type VARCHAR(100) NOT NULL DEFAULT 'Dispatch Rider',
    state VARCHAR(100) NOT NULL,
    lga VARCHAR(100) NOT NULL,
    country_id INT DEFAULT NULL,
    state_id INT DEFAULT NULL,
    lga_id INT DEFAULT NULL,
    preferred_work_state VARCHAR(100),
    preferred_work_lga VARCHAR(100),
    preferred_work_country_id INT DEFAULT NULL,
    preferred_work_state_id INT DEFAULT NULL,
    preferred_work_lga_id INT DEFAULT NULL,
    willing_to_relocate TINYINT(1) DEFAULT 0,
    years_experience INT DEFAULT 0,
    salary_expectation DECIMAL(12,2) DEFAULT 0,
    employment_preference ENUM('Salary','Remittance','Either') DEFAULT 'Either',
    can_ride_manual TINYINT(1) DEFAULT 0,
    can_ride_automatic TINYINT(1) DEFAULT 0,
    license_class VARCHAR(50) DEFAULT '',
    nin VARCHAR(50) DEFAULT '',
    emergency_contact VARCHAR(255) DEFAULT '',
    available_immediately TINYINT(1) DEFAULT 1,
    passport_photo VARCHAR(255),
    drivers_licence VARCHAR(255),
    utility_bill VARCHAR(255),
    selfie VARCHAR(255),
    assessment_answers TEXT,
    overall_score INT DEFAULT 0,
    integrity_score INT DEFAULT 0,
    reliability_score INT DEFAULT 0,
    professionalism_score INT DEFAULT 0,
    customer_care_score INT DEFAULT 0,
    financial_score INT DEFAULT 0,
    responsibility_score INT DEFAULT 0,
    experience_score INT DEFAULT 0,
    risk_level ENUM('LOW','MEDIUM','HIGH') DEFAULT 'MEDIUM',
    recommendation ENUM('Highly Recommended','Recommended','Needs Interview','Not Recommended') DEFAULT 'Needs Interview',
    status ENUM('pending','approved','rejected','suspended') DEFAULT 'pending',
    verified_plus TINYINT(1) DEFAULT 0,
    featured TINYINT(1) DEFAULT 0,
    featured_expires DATE DEFAULT NULL,
    profile_completion INT DEFAULT 0,
    incident_status ENUM('No Incident','Pending Review','Verified Incident','Suspended') DEFAULT 'No Incident',
    incident_notes TEXT,
    avg_rating DECIMAL(3,2) DEFAULT 0,
    review_count INT DEFAULT 0,
    profile_views INT DEFAULT 0,
    unlock_count INT DEFAULT 0,
    whatsapp VARCHAR(20) DEFAULT NULL,
    email_verified TINYINT(1) DEFAULT 0,
    email_verify_token VARCHAR(100) DEFAULT NULL,
    email_verify_expires DATETIME DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_status (status),
    INDEX idx_driver_type (driver_type),
    INDEX idx_state (state),
    INDEX idx_score (overall_score),
    INDEX idx_featured (featured)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Employers (extended fields for marketplace)
CREATE TABLE IF NOT EXISTS employers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    company_name VARCHAR(255) NOT NULL,
    contact_person VARCHAR(255) NOT NULL,
    email VARCHAR(255) NOT NULL UNIQUE,
    phone VARCHAR(20) NOT NULL,
    password VARCHAR(255) NOT NULL,
    state VARCHAR(100),
    lga VARCHAR(100),
    country_id INT DEFAULT NULL,
    state_id INT DEFAULT NULL,
    lga_id INT DEFAULT NULL,
    company_type VARCHAR(100) DEFAULT '',
    company_logo VARCHAR(255) DEFAULT NULL,
    cac_number VARCHAR(100) DEFAULT '',
    company_website VARCHAR(255) DEFAULT '',
    company_address VARCHAR(255) DEFAULT '',
    company_description TEXT,
    plan ENUM('free','pay_as_you_go','unlimited','enterprise') DEFAULT 'free',
    free_unlocks_used INT DEFAULT 0,
    verified_employer TINYINT(1) DEFAULT 0,
    status ENUM('active','suspended') DEFAULT 'active',
    email_verified TINYINT(1) DEFAULT 0,
    email_verify_token VARCHAR(100) DEFAULT NULL,
    email_verify_expires DATETIME DEFAULT NULL,
    reset_token VARCHAR(100) DEFAULT NULL,
    reset_expires DATETIME DEFAULT NULL,
    remember_token VARCHAR(100) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Saved drivers (favorites) — employer can save many drivers
CREATE TABLE IF NOT EXISTS saved_drivers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    employer_id INT NOT NULL,
    driver_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_save (employer_id, driver_id),
    INDEX idx_employer (employer_id),
    INDEX idx_driver (driver_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Employer plan payments — Paystack ready, no integration yet
CREATE TABLE IF NOT EXISTS employer_payments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    employer_id INT NOT NULL,
    plan VARCHAR(50) NOT NULL,
    amount DECIMAL(10,2) DEFAULT 0,
    payment_status ENUM('pending','paid','failed','cancelled','unlocked') DEFAULT 'pending',
    payment_ref VARCHAR(100),
    paystack_ref VARCHAR(100) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_employer (employer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Contact unlocks — Pay As You Go + free unlocks + unlimited uses this table
CREATE TABLE IF NOT EXISTS contact_unlocks (
    id INT AUTO_INCREMENT PRIMARY KEY,
    driver_id INT NOT NULL,
    employer_id INT DEFAULT NULL,
    employer_name VARCHAR(255),
    employer_email VARCHAR(255),
    employer_phone VARCHAR(20),
    amount DECIMAL(10,2) DEFAULT 999.00,
    payment_type ENUM('unlock','verified_plus') DEFAULT 'unlock',
    payment_status ENUM('pending','paid','failed','cancelled','unlocked') DEFAULT 'pending',
    payment_ref VARCHAR(100),
    paystack_ref VARCHAR(100) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_driver (driver_id),
    INDEX idx_employer (employer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Verified Incident Register — admin only, never auto-deducts
CREATE TABLE IF NOT EXISTS incidents (
    id INT AUTO_INCREMENT PRIMARY KEY,
    driver_id INT NOT NULL,
    title VARCHAR(255) NOT NULL,
    description TEXT,
    status ENUM('No Incident','Pending Review','Verified Incident','Suspended') DEFAULT 'Pending Review',
    reported_by VARCHAR(255) DEFAULT 'Admin',
    admin_notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_driver (driver_id),
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Reviews
CREATE TABLE IF NOT EXISTS reviews (
    id INT AUTO_INCREMENT PRIMARY KEY,
    driver_id INT NOT NULL,
    employer_id INT DEFAULT NULL,
    employer_name VARCHAR(255),
    professionalism INT DEFAULT 5,
    communication INT DEFAULT 5,
    attendance INT DEFAULT 5,
    vehicle_care INT DEFAULT 5,
    reliability INT DEFAULT 5,
    would_hire_again TINYINT(1) DEFAULT 1,
    comment TEXT,
    status ENUM('pending','approved','rejected') DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_driver (driver_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Contact messages
CREATE TABLE IF NOT EXISTS contact_messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    email VARCHAR(255) NOT NULL,
    phone VARCHAR(20),
    subject VARCHAR(255),
    message TEXT NOT NULL,
    status ENUM('new','read','replied') DEFAULT 'new',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS site_stats (
    id INT AUTO_INCREMENT PRIMARY KEY,
    stat_key VARCHAR(50) UNIQUE,
    stat_value INT DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================================================
-- NOTE: Location tables (countries, states, lgas, cities) are now created
-- inline above, so you can import this single file directly in phpMyAdmin.
-- The separate location_tables.sql file is kept for reference/legacy use.
-- =============================================================================

-- Safe add-column helper for MySQL 8 / cPanel (no IF NOT EXISTS support on ALTER TABLE)
DELIMITER $$
CREATE PROCEDURE IF NOT EXISTS add_col_if_not_exists(IN tname VARCHAR(64), IN cname VARCHAR(64), IN ctype VARCHAR(255))
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = DATABASE()
        AND table_name = tname
        AND column_name = cname
    ) THEN
        SET @sql = CONCAT('ALTER TABLE ', tname, ' ADD COLUMN ', cname, ' ', ctype);
        PREPARE stmt FROM @sql;
        EXECUTE stmt;
        DEALLOCATE PREPARE stmt;
    END IF;
END$$

-- Safe add-index helper (MySQL 8 has no CREATE INDEX IF NOT EXISTS)
CREATE PROCEDURE IF NOT EXISTS add_index_if_not_exists(IN tname VARCHAR(64), IN iname VARCHAR(64), IN idef VARCHAR(255))
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.statistics
        WHERE table_schema = DATABASE()
        AND table_name = tname
        AND index_name = iname
    ) THEN
        SET @sql = CONCAT('CREATE INDEX ', iname, ' ON ', tname, ' ', idef);
        PREPARE stmt FROM @sql;
        EXECUTE stmt;
        DEALLOCATE PREPARE stmt;
    END IF;
END$$

-- Safe add-foreign-key helper (MySQL 8 has no ADD CONSTRAINT IF NOT EXISTS)
CREATE PROCEDURE IF NOT EXISTS add_fk_if_not_exists(IN tname VARCHAR(64), IN cname VARCHAR(64), IN fkdef VARCHAR(500))
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.table_constraints
        WHERE table_schema = DATABASE()
        AND table_name = tname
        AND constraint_name = cname
        AND constraint_type = 'FOREIGN KEY'
    ) THEN
        SET @sql = CONCAT('ALTER TABLE ', tname, ' ADD CONSTRAINT ', cname, ' ', fkdef);
        PREPARE stmt FROM @sql;
        EXECUTE stmt;
        DEALLOCATE PREPARE stmt;
    END IF;
END$$
DELIMITER ;

CALL add_col_if_not_exists('drivers', 'country_id', 'INT DEFAULT NULL');
CALL add_col_if_not_exists('drivers', 'state_id', 'INT DEFAULT NULL');
CALL add_col_if_not_exists('drivers', 'lga_id', 'INT DEFAULT NULL');
CALL add_col_if_not_exists('drivers', 'preferred_work_country_id', 'INT DEFAULT NULL');
CALL add_col_if_not_exists('drivers', 'preferred_work_state_id', 'INT DEFAULT NULL');
CALL add_col_if_not_exists('drivers', 'preferred_work_lga_id', 'INT DEFAULT NULL');
CALL add_col_if_not_exists('employers', 'country_id', 'INT DEFAULT NULL');
CALL add_col_if_not_exists('employers', 'state_id', 'INT DEFAULT NULL');
CALL add_col_if_not_exists('employers', 'lga_id', 'INT DEFAULT NULL');

-- Subscription tracking for Unlimited Monthly workflow
CALL add_col_if_not_exists('employers', 'subscription_status', "ENUM('ACTIVE','EXPIRED','CANCELLED') DEFAULT 'EXPIRED'");
CALL add_col_if_not_exists('employers', 'subscription_type', "ENUM('UNLIMITED_MONTHLY','PAY_AS_YOU_GO','ENTERPRISE','FREE') DEFAULT 'FREE'");
CALL add_col_if_not_exists('employers', 'expiry_date', 'DATETIME DEFAULT NULL');

-- Unlock method tracking for contact_unlocks (payment, free, unlimited_monthly, enterprise)
CALL add_col_if_not_exists('contact_unlocks', 'unlock_method', "VARCHAR(30) DEFAULT 'payment'");

-- Seed Nigeria and common states
INSERT INTO countries (name, code) VALUES ('Nigeria', 'NG') ON DUPLICATE KEY UPDATE name=name;

SET @nigeria_id = (SELECT id FROM countries WHERE code='NG' LIMIT 1);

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

-- Seed sample LGAs for Lagos, Abuja, Kano, Kaduna, Rivers, Ogun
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

-- Foreign key relationships (optional, but recommended for data integrity)
-- Location FKs are defined in location_tables.sql
CALL add_fk_if_not_exists('saved_drivers', 'fk_saved_employer', 'FOREIGN KEY (employer_id) REFERENCES employers(id) ON DELETE CASCADE');
CALL add_fk_if_not_exists('saved_drivers', 'fk_saved_driver', 'FOREIGN KEY (driver_id) REFERENCES drivers(id) ON DELETE CASCADE');
CALL add_fk_if_not_exists('contact_unlocks', 'fk_unlock_driver', 'FOREIGN KEY (driver_id) REFERENCES drivers(id) ON DELETE CASCADE');
CALL add_fk_if_not_exists('contact_unlocks', 'fk_unlock_employer', 'FOREIGN KEY (employer_id) REFERENCES employers(id) ON DELETE SET NULL');
CALL add_fk_if_not_exists('employer_payments', 'fk_payment_employer', 'FOREIGN KEY (employer_id) REFERENCES employers(id) ON DELETE CASCADE');
CALL add_fk_if_not_exists('incidents', 'fk_incident_driver', 'FOREIGN KEY (driver_id) REFERENCES drivers(id) ON DELETE CASCADE');
CALL add_fk_if_not_exists('reviews', 'fk_review_driver', 'FOREIGN KEY (driver_id) REFERENCES drivers(id) ON DELETE CASCADE');

-- Seed all LGAs for all Nigerian states
SET @ikeja_id = (SELECT id FROM lgas WHERE name='Ikeja' LIMIT 1);
SET @etiosa_id = (SELECT id FROM lgas WHERE name='Eti-Osa' LIMIT 1);
SET @surulere_id = (SELECT id FROM lgas WHERE name='Surulere' LIMIT 1);
-- Seed all LGAs for all Nigerian states
SET @abia_id = (SELECT id FROM states WHERE name='Abia' LIMIT 1);
SET @adamawa_id = (SELECT id FROM states WHERE name='Adamawa' LIMIT 1);
SET @akwa_ibom_id = (SELECT id FROM states WHERE name='Akwa Ibom' LIMIT 1);
SET @anambra_id = (SELECT id FROM states WHERE name='Anambra' LIMIT 1);
SET @bauchi_id = (SELECT id FROM states WHERE name='Bauchi' LIMIT 1);
SET @bayelsa_id = (SELECT id FROM states WHERE name='Bayelsa' LIMIT 1);
SET @benue_id = (SELECT id FROM states WHERE name='Benue' LIMIT 1);
SET @borno_id = (SELECT id FROM states WHERE name='Borno' LIMIT 1);
SET @cross_river_id = (SELECT id FROM states WHERE name='Cross River' LIMIT 1);
SET @delta_id = (SELECT id FROM states WHERE name='Delta' LIMIT 1);
SET @ebonyi_id = (SELECT id FROM states WHERE name='Ebonyi' LIMIT 1);
SET @edo_id = (SELECT id FROM states WHERE name='Edo' LIMIT 1);
SET @ekiti_id = (SELECT id FROM states WHERE name='Ekiti' LIMIT 1);
SET @enugu_id = (SELECT id FROM states WHERE name='Enugu' LIMIT 1);
SET @fct_id = (SELECT id FROM states WHERE name='FCT' LIMIT 1);
SET @gombe_id = (SELECT id FROM states WHERE name='Gombe' LIMIT 1);
SET @imo_id = (SELECT id FROM states WHERE name='Imo' LIMIT 1);
SET @jigawa_id = (SELECT id FROM states WHERE name='Jigawa' LIMIT 1);
SET @kaduna_id = (SELECT id FROM states WHERE name='Kaduna' LIMIT 1);
SET @kano_id = (SELECT id FROM states WHERE name='Kano' LIMIT 1);
SET @katsina_id = (SELECT id FROM states WHERE name='Katsina' LIMIT 1);
SET @kebbi_id = (SELECT id FROM states WHERE name='Kebbi' LIMIT 1);
SET @kogi_id = (SELECT id FROM states WHERE name='Kogi' LIMIT 1);
SET @kwara_id = (SELECT id FROM states WHERE name='Kwara' LIMIT 1);
SET @lagos_id = (SELECT id FROM states WHERE name='Lagos' LIMIT 1);
SET @nasarawa_id = (SELECT id FROM states WHERE name='Nasarawa' LIMIT 1);
SET @niger_id = (SELECT id FROM states WHERE name='Niger' LIMIT 1);
SET @ogun_id = (SELECT id FROM states WHERE name='Ogun' LIMIT 1);
SET @ondo_id = (SELECT id FROM states WHERE name='Ondo' LIMIT 1);
SET @osun_id = (SELECT id FROM states WHERE name='Osun' LIMIT 1);
SET @oyo_id = (SELECT id FROM states WHERE name='Oyo' LIMIT 1);
SET @plateau_id = (SELECT id FROM states WHERE name='Plateau' LIMIT 1);
SET @rivers_id = (SELECT id FROM states WHERE name='Rivers' LIMIT 1);
SET @sokoto_id = (SELECT id FROM states WHERE name='Sokoto' LIMIT 1);
SET @taraba_id = (SELECT id FROM states WHERE name='Taraba' LIMIT 1);
SET @yobe_id = (SELECT id FROM states WHERE name='Yobe' LIMIT 1);
SET @zamfara_id = (SELECT id FROM states WHERE name='Zamfara' LIMIT 1);

INSERT INTO lgas (state_id, name) VALUES
-- Abia State (17 LGAs)
(@abia_id, 'Aba North'), (@abia_id, 'Aba South'), (@abia_id, 'Arochukwu'), (@abia_id, 'Bende'),
(@abia_id, 'Ikwuano'), (@abia_id, 'Isiala Ngwa North'), (@abia_id, 'Isiala Ngwa South'),
(@abia_id, 'Isuikwuato'), (@abia_id, 'Obi Ngwa'), (@abia_id, 'Ohafia'),
(@abia_id, 'Osisioma Ngwa'), (@abia_id, 'Ugwunagbo'), (@abia_id, 'Ukwa East'),
(@abia_id, 'Ukwa West'), (@abia_id, 'Umuahia North'), (@abia_id, 'Umuahia South'),
(@abia_id, 'Umu Nneochi'),
-- Adamawa State (21 LGAs)
(@adamawa_id, 'Demsa'), (@adamawa_id, 'Fufore'), (@adamawa_id, 'Ganye'), (@adamawa_id, 'Girei'),
(@adamawa_id, 'Gombi'), (@adamawa_id, 'Guyuk'), (@adamawa_id, 'Hong'), (@adamawa_id, 'Jada'),
(@adamawa_id, 'Lamurde'), (@adamawa_id, 'Madagali'), (@adamawa_id, 'Maiha'),
(@adamawa_id, 'Mayo-Belwa'), (@adamawa_id, 'Michika'), (@adamawa_id, 'Mubi North'),
(@adamawa_id, 'Mubi South'), (@adamawa_id, 'Numan'), (@adamawa_id, 'Shelleng'),
(@adamawa_id, 'Song'), (@adamawa_id, 'Toungo'), (@adamawa_id, 'Yola North'),
(@adamawa_id, 'Yola South'),
-- Anambra State (21 LGAs)
(@anambra_id, 'Aguata'), (@anambra_id, 'Awka North'), (@anambra_id, 'Awka South'),
(@anambra_id, 'Anambra East'), (@anambra_id, 'Anambra West'), (@anambra_id, 'Anaocha'),
(@anambra_id, 'Ayamelum'), (@anambra_id, 'Dunukofia'), (@anambra_id, 'Ekwusigo'),
(@anambra_id, 'Idemili North'), (@anambra_id, 'Idemili South'), (@anambra_id, 'Ihiala'),
(@anambra_id, 'Njikoka'), (@anambra_id, 'Nnewi North'), (@anambra_id, 'Nnewi South'),
(@anambra_id, 'Ogbaru'), (@anambra_id, 'Onitsha North'), (@anambra_id, 'Onitsha South'),
(@anambra_id, 'Orumba North'), (@anambra_id, 'Orumba South'), (@anambra_id, 'Oyi'),
-- Akwa Ibom State (31 LGAs)
(@akwa_ibom_id, 'Abak'), (@akwa_ibom_id, 'Eastern Obolo'), (@akwa_ibom_id, 'Eket'),
(@akwa_ibom_id, 'Esit-Eket'), (@akwa_ibom_id, 'Essien Udim'), (@akwa_ibom_id, 'Etim-Ekpo'),
(@akwa_ibom_id, 'Etinan'), (@akwa_ibom_id, 'Ibeno'), (@akwa_ibom_id, 'Ibesikpo-Asutan'),
(@akwa_ibom_id, 'Ibiono-Ibom'), (@akwa_ibom_id, 'Ika'), (@akwa_ibom_id, 'Ikono'),
(@akwa_ibom_id, 'Ikot Abasi'), (@akwa_ibom_id, 'Ikot Ekpene'), (@akwa_ibom_id, 'Ini'),
(@akwa_ibom_id, 'Itu'), (@akwa_ibom_id, 'Mbo'), (@akwa_ibom_id, 'Mkpat-Enin'),
(@akwa_ibom_id, 'Nsit-Atai'), (@akwa_ibom_id, 'Nsit-Ibom'), (@akwa_ibom_id, 'Nsit-Ubium'),
(@akwa_ibom_id, 'Obot-Akara'), (@akwa_ibom_id, 'Okobo'), (@akwa_ibom_id, 'Onna'),
(@akwa_ibom_id, 'Oron'), (@akwa_ibom_id, 'Oruk Anam'), (@akwa_ibom_id, 'Ukanafun'),
(@akwa_ibom_id, 'Udung-Uko'), (@akwa_ibom_id, 'Uruan'), (@akwa_ibom_id, 'Urue-Offong/Oruko'),
(@akwa_ibom_id, 'Uyo'),
-- Bauchi State (20 LGAs)
(@bauchi_id, 'Bauchi'), (@bauchi_id, 'Tafawa Balewa'), (@bauchi_id, 'Dass'),
(@bauchi_id, 'Toro'), (@bauchi_id, 'Bogoro'), (@bauchi_id, 'Ningi'), (@bauchi_id, 'Warji'),
(@bauchi_id, 'Ganjuwa'), (@bauchi_id, 'Kirfi'), (@bauchi_id, 'Alkaleri'), (@bauchi_id, 'Darazo'),
(@bauchi_id, 'Misau'), (@bauchi_id, 'Giade'), (@bauchi_id, 'Shira'), (@bauchi_id, 'Jama\'are'),
(@bauchi_id, 'Katagum'), (@bauchi_id, 'Itas/Gadau'), (@bauchi_id, 'Zaki'),
(@bauchi_id, 'Gamawa'), (@bauchi_id, 'Damban'),
-- Bayelsa State (9 LGAs)
(@bayelsa_id, 'Brass'), (@bayelsa_id, 'Ekeremor'), (@bayelsa_id, 'Kolokuma/Opokuma'),
(@bayelsa_id, 'Nembe'), (@bayelsa_id, 'Ogbia'), (@bayelsa_id, 'Sagbama'),
(@bayelsa_id, 'Southern Ijaw'), (@bayelsa_id, 'Yenagoa'),
-- Benue State (22 LGAs)
(@benue_id, 'Ado'), (@benue_id, 'Agatu'), (@benue_id, 'Apa'), (@benue_id, 'Buruku'),
(@benue_id, 'Gboko'), (@benue_id, 'Guma'), (@benue_id, 'Gwer East'), (@benue_id, 'Gwer West'),
(@benue_id, 'Katsina-Ala'), (@benue_id, 'Konshisha'), (@benue_id, 'Kwande'), (@benue_id, 'Logo'),
(@benue_id, 'Makurdi'), (@benue_id, 'Obi'), (@benue_id, 'Ogbadibo'), (@benue_id, 'Ohimini'),
(@benue_id, 'Oju'), (@benue_id, 'Okpokwu'), (@benue_id, 'Otukpo'), (@benue_id, 'Tarka'),
(@benue_id, 'Ukum'), (@benue_id, 'Ushongo'), (@benue_id, 'Vandeikya'),
-- Borno State (27 LGAs)
(@borno_id, 'Abadan'), (@borno_id, 'Askira/Uba'), (@borno_id, 'Bama'), (@borno_id, 'Bayo'),
(@borno_id, 'Biu'), (@borno_id, 'Chibok'), (@borno_id, 'Damboa'), (@borno_id, 'Dikwagubio'),
(@borno_id, 'Guzamala'), (@borno_id, 'Gwoza'), (@borno_id, 'Hawul'), (@borno_id, 'Jere'),
(@borno_id, 'Kaga'), (@borno_id, 'Kalka/Balge'), (@borno_id, 'Konduga'), (@borno_id, 'Kukawa'),
(@borno_id, 'Kwaya-Ku'), (@borno_id, 'Mafa'), (@borno_id, 'Magumeri'), (@borno_id, 'Maiduguri'),
(@borno_id, 'Marte'), (@borno_id, 'Mobbar'), (@borno_id, 'Monguno'), (@borno_id, 'Ngala'),
(@borno_id, 'Nganzai'), (@borno_id, 'Shani'),
-- Cross River State (18 LGAs)
(@cross_river_id, 'Abi'), (@cross_river_id, 'Akamkpa'), (@cross_river_id, 'Akpabuyo'),
(@cross_river_id, 'Bakassi'), (@cross_river_id, 'Bekwarra'), (@cross_river_id, 'Biase'),
(@cross_river_id, 'Boki'), (@cross_river_id, 'Calabar Municipal'), (@cross_river_id, 'Calabar South'),
(@cross_river_id, 'Etung'), (@cross_river_id, 'Ikom'), (@cross_river_id, 'Obanliku'),
(@cross_river_id, 'Obubra'), (@cross_river_id, 'Obudu'), (@cross_river_id, 'Odukpani'),
(@cross_river_id, 'Ogoja'), (@cross_river_id, 'Yakuur'), (@cross_river_id, 'Yala'),
-- Delta State (25 LGAs)
(@delta_id, 'Aniocha South'), (@delta_id, 'Anioha'), (@delta_id, 'Bomadi'), (@delta_id, 'Burutu'),
(@delta_id, 'Ethiope West'), (@delta_id, 'Ethiope East'), (@delta_id, 'Ika South'),
(@delta_id, 'Ika North East'), (@delta_id, 'Isoko South'), (@delta_id, 'Isoko North'),
(@delta_id, 'Ndokwa East'), (@delta_id, 'Ndokwa West'), (@delta_id, 'Okpe'),
(@delta_id, 'Oshimili North'), (@delta_id, 'Oshimili South'), (@delta_id, 'Patani'),
(@delta_id, 'Sapele'), (@delta_id, 'Udu'), (@delta_id, 'Ughelli South'),
(@delta_id, 'Ughelli North'), (@delta_id, 'Ukwuani'), (@delta_id, 'Uviwie'),
(@delta_id, 'Warri Central'), (@delta_id, 'Warri North'), (@delta_id, 'Warri South'),
-- Ebonyi State (13 LGAs)
(@ebonyi_id, 'Abakaliki'), (@ebonyi_id, 'Afikpo North'), (@ebonyi_id, 'Afikpo South (Edda)'),
(@ebonyi_id, 'Ebonyi'), (@ebonyi_id, 'Ezza North'), (@ebonyi_id, 'Ezza South'),
(@ebonyi_id, 'Ikwo'), (@ebonyi_id, 'Ishielu'), (@ebonyi_id, 'Ivo'), (@ebonyi_id, 'Izzi'),
(@ebonyi_id, 'Ohaozara'), (@ebonyi_id, 'Ohaukwu'), (@ebonyi_id, 'Onicha'),
-- Edo State (19 LGAs)
(@edo_id, 'Akoko-Edo'), (@edo_id, 'Egor'), (@edo_id, 'Esan Central'), (@edo_id, 'Esan North-East'),
(@edo_id, 'Esan South-East'), (@edo_id, 'Esan West'), (@edo_id, 'Etsako Central'),
(@edo_id, 'Etsako East'), (@edo_id, 'Etsako West'), (@edo_id, 'Igueben'),
(@edo_id, 'Ikpoba-Okha'), (@edo_id, 'Oredo'), (@edo_id, 'Orhionmwon'),
(@edo_id, 'Ovia North-East'), (@edo_id, 'Ovia South-West'), (@edo_id, 'Owan East'),
(@edo_id, 'Owan West'), (@edo_id, 'Uhunmwonde'),
-- Ekiti State (16 LGAs)
(@ekiti_id, 'Ado-Ekiti'), (@ekiti_id, 'Ikere'), (@ekiti_id, 'Oye'), (@ekiti_id, 'Aiyekire (Gbonyin)'),
(@ekiti_id, 'Efon'), (@ekiti_id, 'Ekiti East'), (@ekiti_id, 'Ekiti South-West'),
(@ekiti_id, 'Ekiti West'), (@ekiti_id, 'Emure'), (@ekiti_id, 'Ido-Osi'),
(@ekiti_id, 'Ijero'), (@ekiti_id, 'Ikole'), (@ekiti_id, 'Ilejemeje'),
(@ekiti_id, 'Irepodun/Ifelodun'), (@ekiti_id, 'Ise/Orun'), (@ekiti_id, 'Moba'),
-- Enugu State (17 LGAs)
(@enugu_id, 'Aninri'), (@enugu_id, 'Awgu'), (@enugu_id, 'Enugu East'), (@enugu_id, 'Enugu North'),
(@enugu_id, 'Enugu South'), (@enugu_id, 'Ezeagu'), (@enugu_id, 'Igbo Etiti'),
(@enugu_id, 'Igbo Eze North'), (@enugu_id, 'Igbo Eze South'), (@enugu_id, 'Isi Uzo'),
(@enugu_id, 'Nkanu East'), (@enugu_id, 'Nkanu West'), (@enugu_id, 'Nsukka'),
(@enugu_id, 'Oji River'), (@enugu_id, 'Udenu'), (@enugu_id, 'Udi'), (@enugu_id, 'Uzo-Uwani'),
-- FCT (6 LGAs)
(@fct_id, 'Municipal Area Council'), (@fct_id, 'Abaji'), (@fct_id, 'Bwari'),
(@fct_id, 'Gwagwalada'), (@fct_id, 'Kuje'), (@fct_id, 'Kwali'),
-- Gombe State (11 LGAs)
(@gombe_id, 'Akko'), (@gombe_id, 'Balanga'), (@gombe_id, 'Billiri'), (@gombe_id, 'Dukku'),
(@gombe_id, 'Dunakaye'), (@gombe_id, 'Gombe'), (@gombe_id, 'Kaltungo'), (@gombe_id, 'Kwami'),
(@gombe_id, 'Nafada/Bajoga'), (@gombe_id, 'Shomgom'), (@gombe_id, 'Yamaltu/Deba'),
-- Imo State (27 LGAs)
(@imo_id, 'Aboh Mbaise'), (@imo_id, 'Ahiazu Mbaise'), (@imo_id, 'Ehime Mbano'),
(@imo_id, 'Ezinihitte Mbaise'), (@imo_id, 'Ideato North'), (@imo_id, 'Ideato South'),
(@imo_id, 'Ihitte/Uboma'), (@imo_id, 'Ikeduru'), (@imo_id, 'Isiala Mbano'), (@imo_id, 'Isu'),
(@imo_id, 'Mbaitoli'), (@imo_id, 'Ngor Okpala'), (@imo_id, 'Njaba'), (@imo_id, 'Nkwerre'),
(@imo_id, 'Nwangele'), (@imo_id, 'Obowo'), (@imo_id, 'Oguta'), (@imo_id, 'Ohaji/Egbema'),
(@imo_id, 'Okigwe'), (@imo_id, 'Onuimo'), (@imo_id, 'Orlu'), (@imo_id, 'Orsu'),
(@imo_id, 'Oru East'), (@imo_id, 'Oru West'), (@imo_id, 'Owerri Municipal'),
(@imo_id, 'Owerri North'), (@imo_id, 'Owerri West'),
-- Jigawa State (27 LGAs)
(@jigawa_id, 'Auyo'), (@jigawa_id, 'Babura'), (@jigawa_id, 'Biriniwa'), (@jigawa_id, 'Birnin Kudu'),
(@jigawa_id, 'Buji'), (@jigawa_id, 'Dutse'), (@jigawa_id, 'Gagarawa'), (@jigawa_id, 'Garki'),
(@jigawa_id, 'Gumel'), (@jigawa_id, 'Guri'), (@jigawa_id, 'Gwaram'), (@jigawa_id, 'Gwiwa'),
(@jigawa_id, 'Hadejia'), (@jigawa_id, 'Jahun'), (@jigawa_id, 'Kafin Hausa'), (@jigawa_id, 'Kaugama'),
(@jigawa_id, 'Kazaure'), (@jigawa_id, 'Kiri Kasama'), (@jigawa_id, 'Kiyawa'),
(@jigawa_id, 'Maigatari'), (@jigawa_id, 'Malam Madori'), (@jigawa_id, 'Miga'),
(@jigawa_id, 'Ringim'), (@jigawa_id, 'Roni'), (@jigawa_id, 'Sule Tankarkar'),
(@jigawa_id, 'Taura'), (@jigawa_id, 'Yankwashi'),
-- Kaduna State (23 LGAs)
(@kaduna_id, 'Birnin Gwari'), (@kaduna_id, 'Chikun'), (@kaduna_id, 'Giwa'), (@kaduna_id, 'Igabi'),
(@kaduna_id, 'Ikara'), (@kaduna_id, 'Jaba'), (@kaduna_id, 'Jema\'a'), (@kaduna_id, 'Kachia'),
(@kaduna_id, 'Kaduna North'), (@kaduna_id, 'Kaduna South'), (@kaduna_id, 'Kagarko'),
(@kaduna_id, 'Kajuru'), (@kaduna_id, 'Kaura'), (@kaduna_id, 'Kauru'), (@kaduna_id, 'Kubau'),
(@kaduna_id, 'Kudan'), (@kaduna_id, 'Lere'), (@kaduna_id, 'Makarfi'), (@kaduna_id, 'Sabon Gari'),
(@kaduna_id, 'Sanga'), (@kaduna_id, 'Soba'), (@kaduna_id, 'Zangon Kataf'), (@kaduna_id, 'Zaria'),
-- Kano State (44 LGAs)
(@kano_id, 'Ajingi'), (@kano_id, 'Albasu'), (@kano_id, 'Bagwai'), (@kano_id, 'Bebeji'),
(@kano_id, 'Bichi'), (@kano_id, 'Bunkure'), (@kano_id, 'Dala'), (@kano_id, 'Dambatta'),
(@kano_id, 'Dawakin Kudu'), (@kano_id, 'Dawakin Tofa'), (@kano_id, 'Doguwa'),
(@kano_id, 'Fagge'), (@kano_id, 'Gabasawa'), (@kano_id, 'Garko'), (@kano_id, 'Garun Mallam'),
(@kano_id, 'Gaya'), (@kano_id, 'Gezawa'), (@kano_id, 'Gwale'), (@kano_id, 'Gwarzo'),
(@kano_id, 'Kabo'), (@kano_id, 'Kano Municipal'), (@kano_id, 'Karaye'), (@kano_id, 'Kibiya'),
(@kano_id, 'Kiru'), (@kano_id, 'Kumbtso'), (@kano_id, 'Kunchi'), (@kano_id, 'Kura'),
(@kano_id, 'Madobi'), (@kano_id, 'Makoda'), (@kano_id, 'Minjibir'), (@kano_id, 'Nassarawa'),
(@kano_id, 'Rano'), (@kano_id, 'Rimin Gado'), (@kano_id, 'Rogo'), (@kano_id, 'Shanono'),
(@kano_id, 'Sumaila'), (@kano_id, 'Takai'), (@kano_id, 'Tarauni'), (@kano_id, 'Tofa'),
(@kano_id, 'Tsanyawa'), (@kano_id, 'Tudun Wada'), (@kano_id, 'Ungogo'),
(@kano_id, 'Warawa'), (@kano_id, 'Wudil'),
-- Katsina State (34 LGAs)
(@katsina_id, 'Bakori'), (@katsina_id, 'Batagarawa'), (@katsina_id, 'Batsari'), (@katsina_id, 'Baure'),
(@katsina_id, 'Bindawa'), (@katsina_id, 'Charanchi'), (@katsina_id, 'Dan Musa'),
(@katsina_id, 'Dandume'), (@katsina_id, 'Danja'), (@katsina_id, 'Daura'), (@katsina_id, 'Dutsi'),
(@katsina_id, 'Dutsin-Ma'), (@katsina_id, 'Faskari'), (@katsina_id, 'Funtua'),
(@katsina_id, 'Ingawa'), (@katsina_id, 'Jibia'), (@katsina_id, 'Kafur'), (@katsina_id, 'Kaita'),
(@katsina_id, 'Kankara'), (@katsina_id, 'Kankia'), (@katsina_id, 'Katsina'),
(@katsina_id, 'Kurfi'), (@katsina_id, 'Kusada'), (@katsina_id, 'Mai\'Adua'),
(@katsina_id, 'Malumfashi'), (@katsina_id, 'Mani'), (@katsina_id, 'Mashi'),
(@katsina_id, 'Matazu'), (@katsina_id, 'Musawa'), (@katsina_id, 'Rimi'), (@katsina_id, 'Sabuwa'),
(@katsina_id, 'Safana'), (@katsina_id, 'Sandamu'), (@katsina_id, 'Zango'),
-- Kebbi State (21 LGAs)
(@kebbi_id, 'Aleiro'), (@kebbi_id, 'Arewa Dandi'), (@kebbi_id, 'Argungu'), (@kebbi_id, 'Augie'),
(@kebbi_id, 'Bagudo'), (@kebbi_id, 'Birnin Kebbi'), (@kebbi_id, 'Bunza'), (@kebbi_id, 'Dandi'),
(@kebbi_id, 'Fakai'), (@kebbi_id, 'Gwandu'), (@kebbi_id, 'Jega'), (@kebbi_id, 'Kalgo'),
(@kebbi_id, 'Koko/Besse'), (@kebbi_id, 'Maiyama'), (@kebbi_id, 'Ngaski'), (@kebbi_id, 'Sakaba'),
(@kebbi_id, 'Shanga'), (@kebbi_id, 'Suru'), (@kebbi_id, 'Danko/Wasagu'), (@kebbi_id, 'Yauri'),
(@kebbi_id, 'Zuru'),
-- Kogi State (21 LGAs)
(@kogi_id, 'Adavi'), (@kogi_id, 'Ajaokuta'), (@kogi_id, 'Ankpa'), (@kogi_id, 'Bassa'),
(@kogi_id, 'Dekina'), (@kogi_id, 'Ibaji'), (@kogi_id, 'Idah'), (@kogi_id, 'Igalamela-Odolu'),
(@kogi_id, 'Ijumu'), (@kogi_id, 'Kabba/Bunu'), (@kogi_id, 'Koton Karfe'), (@kogi_id, 'Lokoja'),
(@kogi_id, 'Mopa-Muro'), (@kogi_id, 'Ofu'), (@kogi_id, 'Ogori/Magongo'),
(@kogi_id, 'Okehi'), (@kogi_id, 'Okene'), (@kogi_id, 'Olamaboro'), (@kogi_id, 'Omala'),
(@kogi_id, 'Yagba East'), (@kogi_id, 'Yagba West'),
-- Kwara State (16 LGAs)
(@kwara_id, 'Asa'), (@kwara_id, 'Baruten'), (@kwara_id, 'Edu'), (@kwara_id, 'Ekiti'),
(@kwara_id, 'Ifelodun'), (@kwara_id, 'Ilorin East'), (@kwara_id, 'Ilorin South'),
(@kwara_id, 'Ilorin West'), (@kwara_id, 'Irepodun'), (@kwara_id, 'Isin'), (@kwara_id, 'Kaiama'),
(@kwara_id, 'Moro'), (@kwara_id, 'Offa'), (@kwara_id, 'Oke Ero'), (@kwara_id, 'Oyun'),
(@kwara_id, 'Pategi'),
-- Lagos State (20 LGAs)
(@lagos_id, 'Agege'), (@lagos_id, 'Alimosho Ifelodun'), (@lagos_id, 'Alimosho'),
(@lagos_id, 'Amuwo-Odofin'), (@lagos_id, 'Apapa'), (@lagos_id, 'Badagry'), (@lagos_id, 'Epe'),
(@lagos_id, 'Eti-Osa'), (@lagos_id, 'Ibeju-Lekki'), (@lagos_id, 'Ifako/Ijaye'),
(@lagos_id, 'Ikeja'), (@lagos_id, 'Ikorodu'), (@lagos_id, 'Kosofe'), (@lagos_id, 'Lagos Island'),
(@lagos_id, 'Lagos Mainland'), (@lagos_id, 'Mushin'), (@lagos_id, 'Ojo'),
(@lagos_id, 'Oshodi-Isolo'), (@lagos_id, 'Shomolu'), (@lagos_id, 'Surulere'),
-- Nasarawa State (13 LGAs)
(@nasarawa_id, 'Akwanga'), (@nasarawa_id, 'Awe'), (@nasarawa_id, 'Doma'), (@nasarawa_id, 'Karu'),
(@nasarawa_id, 'Keana'), (@nasarawa_id, 'Keffi'), (@nasarawa_id, 'Kokona'), (@nasarawa_id, 'Lafia'),
(@nasarawa_id, 'Nasarawa'), (@nasarawa_id, 'Nasarawa/Eggon'), (@nasarawa_id, 'Obi'),
(@nasarawa_id, 'Toto'), (@nasarawa_id, 'Wamba'),
-- Niger State (25 LGAs)
(@niger_id, 'Agaie'), (@niger_id, 'Agwara'), (@niger_id, 'Bida'), (@niger_id, 'Borgu'),
(@niger_id, 'Bosso'), (@niger_id, 'Chanchaga'), (@niger_id, 'Edati'), (@niger_id, 'Gbako'),
(@niger_id, 'Gurara'), (@niger_id, 'Katcha'), (@niger_id, 'Kontagora'), (@niger_id, 'Lapai'),
(@niger_id, 'Lavun'), (@niger_id, 'Magama'), (@niger_id, 'Mariga'), (@niger_id, 'Mashegu'),
(@niger_id, 'Mokwa'), (@niger_id, 'Munya'), (@niger_id, 'Paikoro'), (@niger_id, 'Rafi'),
(@niger_id, 'Rijau'), (@niger_id, 'Shiroro'), (@niger_id, 'Suleja'), (@niger_id, 'Tafa'),
(@niger_id, 'Wushishi'),
-- Ogun State (20 LGAs)
(@ogun_id, 'Abeokuta North'), (@ogun_id, 'Abeokuta South'), (@ogun_id, 'Ado-Odo/Ota'),
(@ogun_id, 'Ewekoro'), (@ogun_id, 'Ifo'), (@ogun_id, 'Ijebu East'), (@ogun_id, 'Ijebu North'),
(@ogun_id, 'Ijebu North East'), (@ogun_id, 'Ijebu Ode'), (@ogun_id, 'Ikenne'),
(@ogun_id, 'Imeko Afon'), (@ogun_id, 'Ipokia'), (@ogun_id, 'Obafemi Owode'),
(@ogun_id, 'Odogbolu'), (@ogun_id, 'Odeda'), (@ogun_id, 'Ogun Waterside'),
(@ogun_id, 'Remo North'), (@ogun_id, 'Sagamu'), (@ogun_id, 'Yewa North'), (@ogun_id, 'Yewa South'),
-- Ondo State (18 LGAs)
(@ondo_id, 'Akoko North'), (@ondo_id, 'Akoko North East'), (@ondo_id, 'Akoko South East'),
(@ondo_id, 'Akoko South'), (@ondo_id, 'Akure North'), (@ondo_id, 'Akure'),
(@ondo_id, 'Idanre'), (@ondo_id, 'Ifedore'), (@ondo_id, 'Ese Odo'), (@ondo_id, 'Ilaje'),
(@ondo_id, 'Ile Oluji/Okeigbo'), (@ondo_id, 'Irele'), (@ondo_id, 'Odigbo'),
(@ondo_id, 'Okitipupa'), (@ondo_id, 'Ondo'), (@ondo_id, 'Ondo East'), (@ondo_id, 'Ose'),
(@ondo_id, 'Owo'),
-- Osun State (30 LGAs)
(@osun_id, 'Atakumosa West'), (@osun_id, 'Atakumosa East'), (@osun_id, 'Ayedaade'),
(@osun_id, 'Ayedire'), (@osun_id, 'Boluwaduro'), (@osun_id, 'Boripe'),
(@osun_id, 'Ede'), (@osun_id, 'Ede North'), (@osun_id, 'Egbedore'), (@osun_id, 'Ejigbo'),
(@osun_id, 'Ife North'), (@osun_id, 'Ife Central'), (@osun_id, 'Ife South'),
(@osun_id, 'Ife East'), (@osun_id, 'Ifedayo'), (@osun_id, 'Ifelodun'),
(@osun_id, 'Ilesha West'), (@osun_id, 'Ila-Orangun'), (@osun_id, 'Ilesha East'),
(@osun_id, 'Irepodun'), (@osun_id, 'Irewole'), (@osun_id, 'Isokan'), (@osun_id, 'Iwo'),
(@osun_id, 'Obokun'), (@osun_id, 'Odo-Otin'), (@osun_id, 'Ola-Oluwa'),
(@osun_id, 'Olorunda'), (@osun_id, 'Oriade'), (@osun_id, 'Orolu'), (@osun_id, 'Osogbo'),
-- Oyo State (33 LGAs)
(@oyo_id, 'Akinyele'), (@oyo_id, 'Afijio'), (@oyo_id, 'Egbeda'), (@oyo_id, 'Ibadan North'),
(@oyo_id, 'Ibadan North-East'), (@oyo_id, 'Ibadan North-West'), (@oyo_id, 'Ibadan South-West'),
(@oyo_id, 'Ibadan South-East'), (@oyo_id, 'Ibarapa Central'), (@oyo_id, 'Ibarapa East'),
(@oyo_id, 'Ido'), (@oyo_id, 'Irepo'), (@oyo_id, 'Iseyin'), (@oyo_id, 'Kajola'),
(@oyo_id, 'Lagelu'), (@oyo_id, 'Ogbomosho North'), (@oyo_id, 'Ogbomosho South'),
(@oyo_id, 'Oyo West'), (@oyo_id, 'Atiba'), (@oyo_id, 'Atisbo'), (@oyo_id, 'Saki West'),
(@oyo_id, 'Saki East'), (@oyo_id, 'Itesiwaju'), (@oyo_id, 'Iwajowa'),
(@oyo_id, 'Ibarapa North'), (@oyo_id, 'Olorunsogo'), (@oyo_id, 'Oluyole'),
(@oyo_id, 'Ogo Oluwa'), (@oyo_id, 'Surulere'), (@oyo_id, 'Orelope'),
(@oyo_id, 'Ori Ire'), (@oyo_id, 'Oyo East'), (@oyo_id, 'Ona Ara'),
-- Plateau State (17 LGAs)
(@plateau_id, 'Barkin Ladi'), (@plateau_id, 'Bassa'), (@plateau_id, 'Bokkos'),
(@plateau_id, 'Jos East'), (@plateau_id, 'Jos North'), (@plateau_id, 'Jos South'),
(@plateau_id, 'Kanam'), (@plateau_id, 'Kanke'), (@plateau_id, 'Langtang North'),
(@plateau_id, 'Langtang South'), (@plateau_id, 'Mangu'), (@plateau_id, 'Mikang'),
(@plateau_id, 'Pankshin'), (@plateau_id, 'Qua\'an Pan'), (@plateau_id, 'Riyom'),
(@plateau_id, 'Shendam'), (@plateau_id, 'Wase'),
-- Rivers State (23 LGAs)
(@rivers_id, 'Abua-Odual'), (@rivers_id, 'Ahoada East'), (@rivers_id, 'Ahoada West'),
(@rivers_id, 'Akuku-Toru'), (@rivers_id, 'Andoni'), (@rivers_id, 'Asari-Toru'),
(@rivers_id, 'Bonny'), (@rivers_id, 'Degema'), (@rivers_id, 'Eleme'), (@rivers_id, 'Emohua'),
(@rivers_id, 'Etche'), (@rivers_id, 'Gokana'), (@rivers_id, 'Ikwerre'), (@rivers_id, 'Oyigbo'),
(@rivers_id, 'Khana'), (@rivers_id, 'Obio-Akpor'), (@rivers_id, 'Ogba-Egbema-Ndoni'),
(@rivers_id, 'Ogu-Bolo'), (@rivers_id, 'Okrika'), (@rivers_id, 'Omumma'),
(@rivers_id, 'Opobo-Nkoro'), (@rivers_id, 'Port Harcourt'), (@rivers_id, 'Tai'),
-- Sokoto State (23 LGAs)
(@sokoto_id, 'Binji'), (@sokoto_id, 'Bodinga'), (@sokoto_id, 'Dange Shuni'), (@sokoto_id, 'Gada'),
(@sokoto_id, 'Goronyo'), (@sokoto_id, 'Gudu'), (@sokoto_id, 'Gwadabawa'), (@sokoto_id, 'Illela'),
(@sokoto_id, 'Isa'), (@sokoto_id, 'Kebbe'), (@sokoto_id, 'Kware'), (@sokoto_id, 'Rabah'),
(@sokoto_id, 'Sabon Birni'), (@sokoto_id, 'Shagari'), (@sokoto_id, 'Silame'),
(@sokoto_id, 'Sokoto North'), (@sokoto_id, 'Sokoto South'), (@sokoto_id, 'Tambuwal'),
(@sokoto_id, 'Tangaza'), (@sokoto_id, 'Tureta'), (@sokoto_id, 'Wamako'),
(@sokoto_id, 'Wurno'), (@sokoto_id, 'Yabo'),
-- Taraba State (16 LGAs)
(@taraba_id, 'Ardo Kola'), (@taraba_id, 'Bali'), (@taraba_id, 'Donga'), (@taraba_id, 'Gashaka'),
(@taraba_id, 'Gassol'), (@taraba_id, 'Ibi'), (@taraba_id, 'Jalingo'), (@taraba_id, 'Karim Lamido'),
(@taraba_id, 'Kurmi'), (@taraba_id, 'Lau'), (@taraba_id, 'Sardauna'), (@taraba_id, 'Takum'),
(@taraba_id, 'Ussa'), (@taraba_id, 'Wukari'), (@taraba_id, 'Yorro'), (@taraba_id, 'Zing'),
-- Yobe State (17 LGAs)
(@yobe_id, 'Bade'), (@yobe_id, 'Bursari'), (@yobe_id, 'Damaturu'), (@yobe_id, 'Geidam'),
(@yobe_id, 'Gujba'), (@yobe_id, 'Gulani'), (@yobe_id, 'Fika'), (@yobe_id, 'Fune'),
(@yobe_id, 'Jakusko'), (@yobe_id, 'Karasuwa'), (@yobe_id, 'Machina'), (@yobe_id, 'Nangere'),
(@yobe_id, 'Nguru'), (@yobe_id, 'Potiskum'), (@yobe_id, 'Tarmuwa'), (@yobe_id, 'Yunusari'),
(@yobe_id, 'Yusufari'),
-- Zamfara State (14 LGAs)
(@zamfara_id, 'Anka'), (@zamfara_id, 'Bakura'), (@zamfara_id, 'Birnin Magaji/Kiyaw'),
(@zamfara_id, 'Bukkuyum'), (@zamfara_id, 'Bungudu'), (@zamfara_id, 'Tsafe'),
(@zamfara_id, 'Gummi'), (@zamfara_id, 'Gusau'), (@zamfara_id, 'Kaura Namoda'),
(@zamfara_id, 'Maradun'), (@zamfara_id, 'Maru'), (@zamfara_id, 'Shinkafi'),
(@zamfara_id, 'Talata Mafara'), (@zamfara_id, 'Zurmi')
ON DUPLICATE KEY UPDATE name=name;

-- Primary administrator only
-- Default credentials: admin / ChangeMe@2026!
-- CHANGE THIS PASSWORD IMMEDIATELY after first login
INSERT INTO admins (username, password) VALUES
('admin', '$2y$12$uhR4DpzEnzGamapWOTK3Ce.KWc8masegdBiKZD6ZYPt5se4xDVcRS')
ON DUPLICATE KEY UPDATE username=username;

INSERT INTO site_stats (stat_key, stat_value) VALUES
('verified_drivers', 0),
('employers', 0),
('connections', 0)
ON DUPLICATE KEY UPDATE stat_key=stat_key;

-- PRODUCTION: No demo drivers, employers, reviews, payments, or unlocks.
-- The platform starts completely clean. Real users register via the website.

-- Production-readiness tables (audit log, notifications, system settings)
CREATE TABLE IF NOT EXISTS audit_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id VARCHAR(100) DEFAULT NULL,
    user_type VARCHAR(30) DEFAULT 'guest',
    action VARCHAR(100) NOT NULL,
    description TEXT,
    ip VARCHAR(45) DEFAULT NULL,
    browser VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_user (user_id, user_type),
    INDEX idx_action (action),
    INDEX idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    user_type VARCHAR(20) NOT NULL,
    type VARCHAR(50) DEFAULT 'info',
    title VARCHAR(255) NOT NULL,
    body TEXT,
    link VARCHAR(255) DEFAULT '',
    is_read TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_user (user_id, user_type),
    INDEX idx_unread (is_read, user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS system_settings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    setting_key VARCHAR(100) NOT NULL UNIQUE,
    setting_value TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Search-optimized indexes (MySQL 8 has no CREATE INDEX IF NOT EXISTS)
CALL add_index_if_not_exists('drivers', 'idx_drivers_state_driver_type', '(state, driver_type)');
CALL add_index_if_not_exists('drivers', 'idx_drivers_score_status', '(overall_score, status)');
CALL add_index_if_not_exists('drivers', 'idx_drivers_profile_comp', '(profile_completion)');
CALL add_index_if_not_exists('contact_unlocks', 'idx_cu_employer_status', '(employer_id, payment_status)');
CALL add_index_if_not_exists('contact_unlocks', 'idx_cu_driver_status', '(driver_id, payment_status)');
CALL add_index_if_not_exists('contact_unlocks', 'idx_cu_ref', '(payment_ref)');
CALL add_index_if_not_exists('employer_payments', 'idx_ep_employer_status', '(employer_id, payment_status)');
CALL add_index_if_not_exists('employer_payments', 'idx_ep_ref', '(payment_ref)');
CALL add_index_if_not_exists('employers', 'idx_em_status', '(status)');
CALL add_index_if_not_exists('saved_drivers', 'idx_sd_employer_created', '(employer_id, created_at)');
