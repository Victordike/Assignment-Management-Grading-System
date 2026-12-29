-- AMGS migration: Schools (stored in the faculties table), department school link, programme accreditation records.
-- Run this once on an existing database, after the earlier migrations.

CREATE TABLE IF NOT EXISTS faculties (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(30) NOT NULL,
    name VARCHAR(160) NOT NULL,
    description TEXT NULL,
    status ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_faculties_code (code),
    UNIQUE KEY uq_faculties_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Give every existing department a school to start with.
INSERT INTO faculties (code, name, description, status)
SELECT 'GEN', 'General Studies', 'Default school created by the migration. Rename it or move departments to new schools.', 'active'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM faculties WHERE code = 'GEN');

ALTER TABLE departments
    ADD COLUMN faculty_id BIGINT UNSIGNED NULL AFTER id;

UPDATE departments
SET faculty_id = (SELECT id FROM faculties WHERE code = 'GEN' LIMIT 1)
WHERE faculty_id IS NULL;

ALTER TABLE departments
    MODIFY COLUMN faculty_id BIGINT UNSIGNED NOT NULL,
    ADD KEY idx_departments_faculty (faculty_id),
    ADD CONSTRAINT fk_departments_faculty FOREIGN KEY (faculty_id) REFERENCES faculties (id) ON DELETE RESTRICT;

ALTER TABLE programmes
    ADD COLUMN accreditation_status ENUM('accredited', 'pending', 'not_accredited', 'expired') NOT NULL DEFAULT 'pending' AFTER duration_years,
    ADD COLUMN accreditation_body VARCHAR(120) NULL AFTER accreditation_status,
    ADD COLUMN accreditation_ref VARCHAR(80) NULL AFTER accreditation_body,
    ADD COLUMN accredited_on DATE NULL AFTER accreditation_ref,
    ADD COLUMN accreditation_expires_on DATE NULL AFTER accredited_on,
    ADD COLUMN accreditation_notes TEXT NULL AFTER accreditation_expires_on;
