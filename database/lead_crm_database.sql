-- Lead CRM schema (MySQL 5.7+ / MariaDB 10.3+, utf8mb4)
-- Sales leads table removed: lead type (SQL/MQL/JUNK/UNKNOWN) now lives on call and WhatsApp enquiries.
-- Column sizes match the validation limits in api/helpers/validate.php (person name 50, organisation/course 100,
-- email 100, notes 1000 in TEXT, phone 10 digits stored as text). The upgrader only ADDS tables and columns;
-- it never shrinks an existing column, so older data that is longer than today's limits is kept as it is.
-- Run this file through install/ (web) or install/cli.php; both are safe to run again.

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(50) NOT NULL,
  email VARCHAR(100) NOT NULL UNIQUE,
  phone VARCHAR(10) NULL,
  password_hash VARCHAR(255) NOT NULL,
  role VARCHAR(20) NOT NULL DEFAULT 'telecaller',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_tokens (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL UNIQUE,
  expires_at DATETIME NOT NULL,
  created_at DATETIME NOT NULL,
  INDEX (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS login_attempts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ip VARCHAR(64) NOT NULL,
  attempted_at DATETIME NOT NULL,
  INDEX (ip, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS courses   (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100) NOT NULL UNIQUE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS places    (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(60) NOT NULL UNIQUE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS editors   (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(50) NOT NULL UNIQUE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS platforms (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(50) NOT NULL UNIQUE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- CTA choices for ad campaigns, managed in Settings. Turned-off options stay so old campaigns keep their value.
CREATE TABLE IF NOT EXISTS cta_options (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(60) NOT NULL UNIQUE,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0,
  created_at DATETIME NULL,
  INDEX (is_active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ad_campaigns (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(100) NOT NULL,
  place_id INT UNSIGNED NULL,
  platform_id INT UNSIGNED NULL,
  editor_id INT UNSIGNED NULL,
  course_id INT UNSIGNED NULL,
  cta VARCHAR(60) NULL,
  start_date DATE NULL,
  end_date DATE NULL,
  amount DECIMAL(12,2) NOT NULL DEFAULT 0,
  views INT UNSIGNED NOT NULL DEFAULT 0,
  clicks INT UNSIGNED NOT NULL DEFAULT 0,
  leads INT UNSIGNED NOT NULL DEFAULT 0,
  sql_count INT UNSIGNED NOT NULL DEFAULT 0,
  mql_count INT UNSIGNED NOT NULL DEFAULT 0,
  junk_count INT UNSIGNED NOT NULL DEFAULT 0,
  image_path VARCHAR(255) NULL,
  notes TEXT NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  INDEX (start_date), INDEX (end_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A campaign can run on several platforms at once. ad_campaigns.platform_id keeps the first one for older reports.
CREATE TABLE IF NOT EXISTS ad_campaign_platforms (
  ad_campaign_id INT UNSIGNED NOT NULL,
  platform_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (ad_campaign_id, platform_id),
  INDEX (platform_id),
  FOREIGN KEY (ad_campaign_id) REFERENCES ad_campaigns(id) ON DELETE CASCADE,
  FOREIGN KEY (platform_id) REFERENCES platforms(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS call_enquiries (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  enquiry_date DATE NULL,
  name VARCHAR(50) NULL,
  phone VARCHAR(10) NOT NULL,
  alt_phone VARCHAR(10) NULL,
  course_id INT UNSIGNED NULL,
  place_id INT UNSIGNED NULL,
  source VARCHAR(60) NULL,
  lead_type VARCHAR(10) NOT NULL DEFAULT 'UNKNOWN',
  lead_status VARCHAR(20) NOT NULL DEFAULT 'NEW',
  assigned_to INT UNSIGNED NULL,
  next_call_date DATE NULL,
  remarks TEXT NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  INDEX (phone), INDEX (next_call_date), INDEX (assigned_to), INDEX (lead_type), INDEX (lead_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS whatsapp_enquiries (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  enquiry_date DATE NULL,
  name VARCHAR(50) NULL,
  phone VARCHAR(10) NOT NULL,
  course_id INT UNSIGNED NULL,
  place_id INT UNSIGNED NULL,
  ad_campaign_id INT UNSIGNED NULL,
  lead_type VARCHAR(10) NOT NULL DEFAULT 'UNKNOWN',
  lead_status VARCHAR(20) NOT NULL DEFAULT 'NEW',
  assigned_to INT UNSIGNED NULL,
  next_call_date DATE NULL,
  date_of_call DATE NULL,
  call_response VARCHAR(255) NULL,
  remarks TEXT NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  INDEX (phone), INDEX (next_call_date), INDEX (assigned_to), INDEX (ad_campaign_id), INDEX (lead_type), INDEX (lead_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS whatsapp_screenshots (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  enquiry_id INT UNSIGNED NOT NULL,
  file_path VARCHAR(255) NOT NULL,
  width INT UNSIGNED NULL,
  height INT UNSIGNED NULL,
  uploaded_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  INDEX (enquiry_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Every call made to a lead (call or WhatsApp enquiry)
CREATE TABLE IF NOT EXISTS call_records (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  lead_source VARCHAR(10) NOT NULL,
  lead_id INT UNSIGNED NOT NULL,
  called_at DATETIME NOT NULL,
  caller_name VARCHAR(50) NOT NULL,
  caller_user_id INT UNSIGNED NULL,
  outcome VARCHAR(30) NULL,
  duration_sec INT UNSIGNED NULL,
  notes TEXT NULL,
  recording_path VARCHAR(255) NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  INDEX (lead_source, lead_id), INDEX (called_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Any number of members can review a call record, one review each
CREATE TABLE IF NOT EXISTS call_reviews (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  call_record_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NULL,
  reviewer_name VARCHAR(120) NOT NULL,
  score TINYINT UNSIGNED NOT NULL,
  review TEXT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  INDEX (call_record_id), INDEX (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS office_visits (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  lead_source VARCHAR(10) NOT NULL,
  lead_id INT UNSIGNED NOT NULL,
  visit_date DATE NOT NULL,
  visit_time VARCHAR(5) NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'SCHEDULED',
  notes TEXT NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  INDEX (visit_date), INDEX (lead_source, lead_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Lead CRM: starter rows. Run this AFTER schema.sql, on the same database.
-- No sample data: there are no places, platforms, courses, editors, CTA options, campaigns or leads.
-- Add your own from Settings after you sign in.
-- Only the first sign-in account is created, because without it nobody can log in.

-- First sign-in: admin@vebbox.in / admin123
-- Importing this again resets that account's password to admin123.
-- CHANGE THIS PASSWORD the moment you sign in (menu > Change password).
INSERT INTO users (name, email, phone, password_hash, role, is_active, created_at) VALUES
  ('Super admin', 'admin@vebbox.in', NULL, '$2y$10$MHuswPvb3iE87rKiH56TG.F/zzLLdajsirUCd69FnpNs5Itx4GPZy', 'super_admin', 1, NOW())
ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash), role = 'super_admin', is_active = 1;
-- Clear any sign-in lock left from earlier wrong tries
DELETE FROM login_attempts;
