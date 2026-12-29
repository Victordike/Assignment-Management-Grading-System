-- ============================================================================
-- AMGS Development Seed Data (SAFE / SYNTHETIC ONLY)
-- No real student/staff data and NO plaintext passwords are stored here.
-- To create the initial Administrator account securely, run:
--   php setup.php
-- from the command line inside the project root.
-- ============================================================================

SET NAMES utf8mb4;
SET time_zone = '+00:00';

-- System Settings & Configurable Branding (SRS Section 15.2)
INSERT INTO system_settings (setting_key, setting_value, value_type, description) VALUES
('institution_name', 'Federal Polytechnic of Oil and Gas, Bonny', 'string', 'Full institution name displayed across public and authenticated pages'),
('institution_short_name', 'FPOG Bonny', 'string', 'Compact institution name for narrow headers and mobile views'),
('app_name', 'Assignment Management and Grading System', 'string', 'Application title'),
('app_acronym', 'AMGS', 'string', 'Application acronym'),
('institution_logo_file_id', '', 'string', 'Optional uploaded_files.id for institutional logo'),
('contact_email', 'amgs-support@fpogbonny.edu.ng', 'string', 'Support email displayed on home page footer'),
('contact_phone', '+234 (0) 800 000 0000', 'string', 'Support telephone displayed on home page'),
('contact_address', 'Bonny Island, Rivers State, Nigeria', 'string', 'Campus address displayed on home page'),
('footer_text', 'Official Assignment Management and Grading System — Federal Polytechnic of Oil and Gas, Bonny.', 'string', 'Configurable footer message'),
('display_timezone', 'Africa/Lagos', 'string', 'IANA timezone used for displaying UTC timestamps'),
('autosave_interval_seconds', '30', 'integer', 'Interval in seconds for automatic student draft saving'),
('max_upload_size_bytes', '10485760', 'integer', 'Maximum upload file size in bytes (10 MB default)'),
('allowed_upload_extensions', 'pdf,doc,docx,txt,rtf,odt,png,jpg,jpeg', 'string', 'Comma-separated allowlist for uploaded files'),
('login_allow_identifier', '1', 'boolean', 'Allow login with Staff ID or Matriculation Number in addition to email'),
('deadline_reminders_enabled', '1', 'boolean', 'Enable in-application deadline reminders before assignment closure'),
('deadline_reminder_windows', '48,24,1', 'string', 'Comma-separated reminder windows in hours before the deadline')
ON DUPLICATE KEY UPDATE setting_key = setting_key;

-- Academic Departments (synthetic starter structure)
-- Schools (stored in the faculties table)
INSERT INTO faculties (code, name, description, status) VALUES
('SCIT', 'School of Science and Technology', 'School for science and technology programmes.', 'active'),
('SENG', 'School of Engineering Technology', 'School for engineering technology programmes.', 'active')
ON DUPLICATE KEY UPDATE name = VALUES(name);

-- Departments
INSERT INTO departments (faculty_id, code, name, description, status)
SELECT f.id, 'CSC', 'Computer Science', 'Department of Computer Science — National Diploma programme.', 'active'
FROM faculties f WHERE f.code = 'SCIT'
ON DUPLICATE KEY UPDATE name = VALUES(name);

INSERT INTO departments (faculty_id, code, name, description, status)
SELECT f.id, 'PET', 'Petroleum Engineering Technology', 'Department of Petroleum Engineering Technology.', 'active'
FROM faculties f WHERE f.code = 'SENG'
ON DUPLICATE KEY UPDATE name = VALUES(name);

-- Programmes
INSERT INTO programmes (department_id, code, name, award_type, duration_years, accreditation_status, accreditation_body, accreditation_ref, accredited_on, accreditation_expires_on, status)
SELECT d.id, 'ND-CSC', 'ND Computer Science', 'ND', 2, 'accredited', 'NBTE', 'NBTE/ND/CSC/001', '2024-09-01', '2027-08-31', 'active'
FROM departments d WHERE d.code = 'CSC'
ON DUPLICATE KEY UPDATE name = VALUES(name);

INSERT INTO programmes (department_id, code, name, award_type, duration_years, accreditation_status, accreditation_body, accreditation_ref, accredited_on, accreditation_expires_on, status)
SELECT d.id, 'ND-PET', 'ND Petroleum Engineering Technology', 'ND', 2, 'accredited', 'NBTE', 'NBTE/ND/PET/001', '2024-09-01', '2027-08-31', 'active'
FROM departments d WHERE d.code = 'PET'
ON DUPLICATE KEY UPDATE name = VALUES(name);

-- Current Academic Session (ND2 segment configured; ND1 intentionally left NULL until officially supplied)
INSERT INTO academic_sessions (code, name, nd2_segment_code, nd1_segment_code, start_date, end_date, status, is_current)
VALUES ('2025/2026', '2025/2026 Academic Session', 'ND2025', NULL, '2025-10-01', '2026-09-30', 'active', 1)
ON DUPLICATE KEY UPDATE name = VALUES(name);

-- Sample Courses (ND1 & ND2)
INSERT INTO courses (department_id, programme_id, code, title, level, semester, credit_units, description, status)
SELECT d.id, p.id, 'COM 111', 'Introduction to Computing', 'ND1', 'First', 3, 'Core computing concepts, hardware, software, and digital literacy.', 'active'
FROM departments d JOIN programmes p ON p.department_id = d.id WHERE d.code = 'CSC' AND p.code = 'ND-CSC'
ON DUPLICATE KEY UPDATE title = VALUES(title);

INSERT INTO courses (department_id, programme_id, code, title, level, semester, credit_units, description, status)
SELECT d.id, p.id, 'COM 112', 'Introduction to Digital Electronics', 'ND1', 'First', 3, 'Number systems, logic gates, and Boolean algebra fundamentals.', 'active'
FROM departments d JOIN programmes p ON p.department_id = d.id WHERE d.code = 'CSC' AND p.code = 'ND-CSC'
ON DUPLICATE KEY UPDATE title = VALUES(title);

INSERT INTO courses (department_id, programme_id, code, title, level, semester, credit_units, description, status)
SELECT d.id, p.id, 'COM 211', 'Programming Using Java', 'ND2', 'First', 3, 'Object-oriented programming fundamentals and application design.', 'active'
FROM departments d JOIN programmes p ON p.department_id = d.id WHERE d.code = 'CSC' AND p.code = 'ND-CSC'
ON DUPLICATE KEY UPDATE title = VALUES(title);

INSERT INTO courses (department_id, programme_id, code, title, level, semester, credit_units, description, status)
SELECT d.id, p.id, 'COM 215', 'Database Design I', 'ND2', 'First', 3, 'Relational modelling, SQL queries, normalisation, and integrity rules.', 'active'
FROM departments d JOIN programmes p ON p.department_id = d.id WHERE d.code = 'CSC' AND p.code = 'ND-CSC'
ON DUPLICATE KEY UPDATE title = VALUES(title);

-- ============================================================================
-- Configurable Identifier Formats (SRS Sections 5.2, 5.4, 5.5)
-- IMPORTANT:
--   - Lecturer format: FPOG/REG/PF/XXX  (ACTIVE)
--   - ND2 format:      ND2025/1010/XXX  (ACTIVE, session-dependent first segment)
--   - ND1 format:      INTENTIONALLY NOT SEEDED — no assumed ND1 pattern!
-- ============================================================================

INSERT INTO identifier_formats (
    category, name, template_preview, regex_pattern, `format_separator`,
    academic_session_id, sequence_width, sequence_start, next_sequence,
    auto_generate, effective_from, is_active, notes
)
SELECT
    'lecturer',
    'Official Lecturer Staff ID',
    'FPOG/REG/PF/{SEQ:3}',
    '^FPOG/REG/PF/[0-9]{3}$',
    '/',
    NULL,
    3,
    1,
    1,
    1,
    '2025-10-01',
    1,
    'SRS v1.1 Section 5.2 — FPOG/REG/PF/XXX sequential staff identifier.'
WHERE NOT EXISTS (
    SELECT 1 FROM identifier_formats WHERE category = 'lecturer' AND name = 'Official Lecturer Staff ID'
);

INSERT INTO identifier_format_segments (format_id, sort_order, segment_type, segment_value, session_field, sequence_width, `separator_after`)
SELECT f.id, 1, 'literal', 'FPOG', NULL, NULL, '/'
FROM identifier_formats f WHERE f.category = 'lecturer' AND f.name = 'Official Lecturer Staff ID'
AND NOT EXISTS (SELECT 1 FROM identifier_format_segments s WHERE s.format_id = f.id);

INSERT INTO identifier_format_segments (format_id, sort_order, segment_type, segment_value, session_field, sequence_width, `separator_after`)
SELECT f.id, 2, 'literal', 'REG', NULL, NULL, '/'
FROM identifier_formats f WHERE f.category = 'lecturer' AND f.name = 'Official Lecturer Staff ID'
AND (SELECT COUNT(*) FROM identifier_format_segments s WHERE s.format_id = f.id) = 1;

INSERT INTO identifier_format_segments (format_id, sort_order, segment_type, segment_value, session_field, sequence_width, `separator_after`)
SELECT f.id, 3, 'literal', 'PF', NULL, NULL, '/'
FROM identifier_formats f WHERE f.category = 'lecturer' AND f.name = 'Official Lecturer Staff ID'
AND (SELECT COUNT(*) FROM identifier_format_segments s WHERE s.format_id = f.id) = 2;

INSERT INTO identifier_format_segments (format_id, sort_order, segment_type, segment_value, session_field, sequence_width, `separator_after`)
SELECT f.id, 4, 'sequence', NULL, NULL, 3, ''
FROM identifier_formats f WHERE f.category = 'lecturer' AND f.name = 'Official Lecturer Staff ID'
AND (SELECT COUNT(*) FROM identifier_format_segments s WHERE s.format_id = f.id) = 3;

INSERT INTO identifier_formats (
    category, name, template_preview, regex_pattern, `format_separator`,
    academic_session_id, sequence_width, sequence_start, next_sequence,
    auto_generate, effective_from, is_active, notes
)
SELECT
    'nd2',
    'Official ND2 Matriculation Format (2025/2026)',
    'ND2025/1010/{SEQ:3}',
    '^ND2025/1010/[0-9]{3}$',
    '/',
    s.id,
    3,
    1,
    1,
    1,
    '2025-10-01',
    1,
    'SRS v1.1 Section 5.4 — Session-dependent ND2025 segment, configurable constant 1010, and 3-digit sequence.'
FROM academic_sessions s
WHERE s.code = '2025/2026'
AND NOT EXISTS (
    SELECT 1 FROM identifier_formats WHERE category = 'nd2' AND name = 'Official ND2 Matriculation Format (2025/2026)'
);

INSERT INTO identifier_format_segments (format_id, sort_order, segment_type, segment_value, session_field, sequence_width, `separator_after`)
SELECT f.id, 1, 'session_code', 'ND2025', 'nd2_segment_code', NULL, '/'
FROM identifier_formats f WHERE f.category = 'nd2' AND f.name = 'Official ND2 Matriculation Format (2025/2026)'
AND NOT EXISTS (SELECT 1 FROM identifier_format_segments s WHERE s.format_id = f.id);

INSERT INTO identifier_format_segments (format_id, sort_order, segment_type, segment_value, session_field, sequence_width, `separator_after`)
SELECT f.id, 2, 'constant', '1010', NULL, NULL, '/'
FROM identifier_formats f WHERE f.category = 'nd2' AND f.name = 'Official ND2 Matriculation Format (2025/2026)'
AND (SELECT COUNT(*) FROM identifier_format_segments s WHERE s.format_id = f.id) = 1;

INSERT INTO identifier_format_segments (format_id, sort_order, segment_type, segment_value, session_field, sequence_width, `separator_after`)
SELECT f.id, 3, 'sequence', NULL, NULL, 3, ''
FROM identifier_formats f WHERE f.category = 'nd2' AND f.name = 'Official ND2 Matriculation Format (2025/2026)'
AND (SELECT COUNT(*) FROM identifier_format_segments s WHERE s.format_id = f.id) = 2;

INSERT INTO identifier_format_history (format_id, action, previous_value, new_value, reason)
SELECT f.id, 'created', NULL,
       JSON_OBJECT('template', f.template_preview, 'regex', f.regex_pattern, 'is_active', f.is_active),
       'Initial system seed from SRS v1.1 specification.'
FROM identifier_formats f
WHERE NOT EXISTS (SELECT 1 FROM identifier_format_history h WHERE h.format_id = f.id);
