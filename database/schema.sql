-- ============================================================================
-- Assignment Management and Grading System (AMGS)
-- Institution: Federal Polytechnic of Oil and Gas, Bonny
-- Schema: MySQL 8.0+ / MariaDB 10.6+ (InnoDB, utf8mb4_unicode_ci)
-- Timezone rule: ALL DATETIME columns store UTC timestamps.
--                Convert to system_settings.display_timezone (Africa/Lagos)
--                strictly at presentation time.
-- ============================================================================

SET NAMES utf8mb4;
SET time_zone = '+00:00';
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. Core Identity & Access
-- ----------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS users (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    role ENUM('admin', 'lecturer', 'student') NOT NULL,
    email VARCHAR(190) NOT NULL,
    password_hash VARCHAR(255) NULL,
    full_name VARCHAR(160) NOT NULL,
    phone VARCHAR(40) NULL,
    status ENUM('pending_activation', 'active', 'suspended') NOT NULL DEFAULT 'pending_activation',
    theme_preference ENUM('light', 'dark') NULL DEFAULT NULL,
    last_login_at DATETIME NULL,
    must_change_password TINYINT(1) NOT NULL DEFAULT 0,
    is_super_admin TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_users_email (email),
    KEY idx_users_role_status (role, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS password_tokens (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    token_hash CHAR(64) NOT NULL,
    purpose ENUM('activation', 'reset') NOT NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_password_tokens_hash (token_hash),
    KEY idx_password_tokens_user (user_id, purpose, expires_at),
    CONSTRAINT fk_password_tokens_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_password_tokens_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Academic Structure
-- ----------------------------------------------------------------------------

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

CREATE TABLE IF NOT EXISTS departments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    faculty_id BIGINT UNSIGNED NOT NULL,
    code VARCHAR(30) NOT NULL,
    name VARCHAR(160) NOT NULL,
    description TEXT NULL,
    status ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_departments_code (code),
    UNIQUE KEY uq_departments_name (name),
    KEY idx_departments_faculty (faculty_id),
    CONSTRAINT fk_departments_faculty FOREIGN KEY (faculty_id) REFERENCES faculties (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS programmes (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    department_id BIGINT UNSIGNED NOT NULL,
    code VARCHAR(30) NOT NULL,
    name VARCHAR(160) NOT NULL,
    award_type VARCHAR(40) NOT NULL DEFAULT 'ND',
    duration_years TINYINT UNSIGNED NOT NULL DEFAULT 2,
    accreditation_status ENUM('accredited', 'pending', 'not_accredited', 'expired') NOT NULL DEFAULT 'pending',
    accreditation_body VARCHAR(120) NULL,
    accreditation_ref VARCHAR(80) NULL,
    accredited_on DATE NULL,
    accreditation_expires_on DATE NULL,
    accreditation_notes TEXT NULL,
    status ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_programmes_code (code),
    KEY idx_programmes_department (department_id),
    CONSTRAINT fk_programmes_department FOREIGN KEY (department_id) REFERENCES departments (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS academic_sessions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(40) NOT NULL,
    name VARCHAR(100) NOT NULL,
    nd2_segment_code VARCHAR(40) NULL COMMENT 'Session-dependent identifier segment e.g. ND2025',
    nd1_segment_code VARCHAR(40) NULL COMMENT 'Configured only after official ND1 format is supplied',
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    status ENUM('planned', 'active', 'closed') NOT NULL DEFAULT 'planned',
    is_current TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_academic_sessions_code (code),
    KEY idx_academic_sessions_status (status, is_current)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS courses (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    department_id BIGINT UNSIGNED NOT NULL,
    programme_id BIGINT UNSIGNED NOT NULL,
    code VARCHAR(30) NOT NULL,
    title VARCHAR(180) NOT NULL,
    level ENUM('ND1', 'ND2') NOT NULL,
    semester ENUM('First', 'Second') NOT NULL,
    credit_units TINYINT UNSIGNED NOT NULL DEFAULT 2,
    description TEXT NULL,
    status ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_courses_code (code),
    KEY idx_courses_programme_level (programme_id, level, semester),
    CONSTRAINT fk_courses_department FOREIGN KEY (department_id) REFERENCES departments (id) ON DELETE RESTRICT,
    CONSTRAINT fk_courses_programme FOREIGN KEY (programme_id) REFERENCES programmes (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Configurable Identifier Formats (SRS Section 5)
-- ----------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS identifier_formats (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category ENUM('lecturer', 'nd1', 'nd2') NOT NULL,
    name VARCHAR(120) NOT NULL,
    template_preview VARCHAR(160) NOT NULL COMMENT 'Human-readable preview template e.g. FPOG/REG/PF/{SEQ:3}',
    regex_pattern VARCHAR(255) NOT NULL COMMENT 'Compiled from segments on save for server validation',
    `format_separator` VARCHAR(10) NOT NULL DEFAULT '/',
    academic_session_id BIGINT UNSIGNED NULL,
    sequence_width TINYINT UNSIGNED NOT NULL DEFAULT 3,
    sequence_start INT UNSIGNED NOT NULL DEFAULT 1,
    next_sequence INT UNSIGNED NOT NULL DEFAULT 1,
    auto_generate TINYINT(1) NOT NULL DEFAULT 1,
    effective_from DATE NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 0,
    notes TEXT NULL,
    created_by BIGINT UNSIGNED NULL,
    updated_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_id_formats_category_active (category, is_active, academic_session_id),
    CONSTRAINT fk_id_formats_session FOREIGN KEY (academic_session_id) REFERENCES academic_sessions (id) ON DELETE SET NULL,
    CONSTRAINT fk_id_formats_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_id_formats_updated_by FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS identifier_format_segments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    format_id BIGINT UNSIGNED NOT NULL,
    sort_order TINYINT UNSIGNED NOT NULL,
    segment_type ENUM('literal', 'session_code', 'constant', 'sequence') NOT NULL,
    segment_value VARCHAR(60) NULL COMMENT 'Value for literal/constant segments; null for sequence/session_code',
    session_field VARCHAR(40) NULL COMMENT 'nd2_segment_code, nd1_segment_code, or code',
    sequence_width TINYINT UNSIGNED NULL,
    `separator_after` VARCHAR(10) NOT NULL DEFAULT '/',
    KEY idx_format_segments_order (format_id, sort_order),
    CONSTRAINT fk_format_segments_format FOREIGN KEY (format_id) REFERENCES identifier_formats (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS identifier_format_history (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    format_id BIGINT UNSIGNED NOT NULL,
    action ENUM('created', 'updated', 'activated', 'deactivated', 'sequence_adjusted') NOT NULL,
    previous_value JSON NULL,
    new_value JSON NULL,
    reason VARCHAR(500) NOT NULL,
    changed_by BIGINT UNSIGNED NULL,
    changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_id_format_history_format (format_id, changed_at),
    CONSTRAINT fk_id_format_history_format FOREIGN KEY (format_id) REFERENCES identifier_formats (id) ON DELETE RESTRICT,
    CONSTRAINT fk_id_format_history_user FOREIGN KEY (changed_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. Lecturers, Students & Academic History
-- ----------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS lecturers (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    staff_id VARCHAR(80) NOT NULL,
    department_id BIGINT UNSIGNED NOT NULL,
    identifier_format_id BIGINT UNSIGNED NULL,
    title VARCHAR(40) NULL,
    qualification VARCHAR(120) NULL,
    status ENUM('active', 'inactive', 'on_leave') NOT NULL DEFAULT 'active',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_lecturers_user (user_id),
    UNIQUE KEY uq_lecturers_staff_id (staff_id),
    KEY idx_lecturers_department (department_id),
    CONSTRAINT fk_lecturers_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_lecturers_department FOREIGN KEY (department_id) REFERENCES departments (id) ON DELETE RESTRICT,
    CONSTRAINT fk_lecturers_format FOREIGN KEY (identifier_format_id) REFERENCES identifier_formats (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS students (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    matric_number VARCHAR(80) NOT NULL,
    department_id BIGINT UNSIGNED NOT NULL,
    programme_id BIGINT UNSIGNED NOT NULL,
    academic_session_id BIGINT UNSIGNED NOT NULL,
    identifier_format_id BIGINT UNSIGNED NULL,
    current_level ENUM('ND1', 'ND2') NOT NULL,
    status ENUM('active', 'graduated', 'deferred', 'withdrawn', 'suspended') NOT NULL DEFAULT 'active',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_students_user (user_id),
    UNIQUE KEY uq_students_matric (matric_number),
    KEY idx_students_filter (current_level, department_id, programme_id, academic_session_id, status),
    CONSTRAINT fk_students_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_students_department FOREIGN KEY (department_id) REFERENCES departments (id) ON DELETE RESTRICT,
    CONSTRAINT fk_students_programme FOREIGN KEY (programme_id) REFERENCES programmes (id) ON DELETE RESTRICT,
    CONSTRAINT fk_students_session FOREIGN KEY (academic_session_id) REFERENCES academic_sessions (id) ON DELETE RESTRICT,
    CONSTRAINT fk_students_format FOREIGN KEY (identifier_format_id) REFERENCES identifier_formats (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS student_level_history (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id BIGINT UNSIGNED NOT NULL,
    from_level ENUM('ND1', 'ND2') NULL,
    to_level ENUM('ND1', 'ND2') NOT NULL,
    academic_session_id BIGINT UNSIGNED NOT NULL,
    previous_matric_number VARCHAR(80) NULL,
    new_matric_number VARCHAR(80) NULL,
    notes VARCHAR(500) NULL,
    recorded_by BIGINT UNSIGNED NULL,
    recorded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_student_level_history (student_id, recorded_at),
    CONSTRAINT fk_slh_student FOREIGN KEY (student_id) REFERENCES students (id) ON DELETE CASCADE,
    CONSTRAINT fk_slh_session FOREIGN KEY (academic_session_id) REFERENCES academic_sessions (id) ON DELETE RESTRICT,
    CONSTRAINT fk_slh_user FOREIGN KEY (recorded_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lecturer_courses (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    lecturer_id BIGINT UNSIGNED NOT NULL,
    course_id BIGINT UNSIGNED NOT NULL,
    academic_session_id BIGINT UNSIGNED NOT NULL,
    semester ENUM('First', 'Second') NOT NULL,
    status ENUM('active', 'archived') NOT NULL DEFAULT 'active',
    assigned_by BIGINT UNSIGNED NULL,
    assigned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_lecturer_course_session (lecturer_id, course_id, academic_session_id, semester),
    KEY idx_lc_course_session (course_id, academic_session_id),
    CONSTRAINT fk_lc_lecturer FOREIGN KEY (lecturer_id) REFERENCES lecturers (id) ON DELETE CASCADE,
    CONSTRAINT fk_lc_course FOREIGN KEY (course_id) REFERENCES courses (id) ON DELETE RESTRICT,
    CONSTRAINT fk_lc_session FOREIGN KEY (academic_session_id) REFERENCES academic_sessions (id) ON DELETE RESTRICT,
    CONSTRAINT fk_lc_assigned_by FOREIGN KEY (assigned_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS course_enrollments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id BIGINT UNSIGNED NOT NULL,
    course_id BIGINT UNSIGNED NOT NULL,
    academic_session_id BIGINT UNSIGNED NOT NULL,
    semester ENUM('First', 'Second') NOT NULL,
    level_at_enrollment ENUM('ND1', 'ND2') NOT NULL,
    status ENUM('enrolled', 'dropped', 'completed') NOT NULL DEFAULT 'enrolled',
    enrolled_by BIGINT UNSIGNED NULL,
    enrolled_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_enrollment_unique (student_id, course_id, academic_session_id, semester),
    KEY idx_ce_course_session (course_id, academic_session_id, status),
    CONSTRAINT fk_ce_student FOREIGN KEY (student_id) REFERENCES students (id) ON DELETE CASCADE,
    CONSTRAINT fk_ce_course FOREIGN KEY (course_id) REFERENCES courses (id) ON DELETE RESTRICT,
    CONSTRAINT fk_ce_session FOREIGN KEY (academic_session_id) REFERENCES academic_sessions (id) ON DELETE RESTRICT,
    CONSTRAINT fk_ce_enrolled_by FOREIGN KEY (enrolled_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. Protected File Storage Metadata (SRS Section 19)
-- ----------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS uploaded_files (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    storage_area ENUM('assignment_attachments', 'submissions', 'imports', 'branding') NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    stored_name VARCHAR(120) NOT NULL,
    relative_path VARCHAR(255) NOT NULL,
    mime_type VARCHAR(120) NOT NULL,
    extension VARCHAR(20) NOT NULL,
    file_size BIGINT UNSIGNED NOT NULL,
    sha256_hash CHAR(64) NOT NULL,
    uploaded_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_uploaded_files_stored (stored_name),
    KEY idx_uploaded_files_area (storage_area, uploaded_by),
    CONSTRAINT fk_uploaded_files_user FOREIGN KEY (uploaded_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. Assignments, Questions, Answer Keys & Rubrics (SRS Section 8)
-- ----------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS assignments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    course_id BIGINT UNSIGNED NOT NULL,
    academic_session_id BIGINT UNSIGNED NOT NULL,
    lecturer_id BIGINT UNSIGNED NOT NULL,
    title VARCHAR(200) NOT NULL,
    instructions TEXT NOT NULL,
    response_type ENUM('structured', 'file_upload', 'mixed') NOT NULL DEFAULT 'mixed',
    total_marks DECIMAL(8,2) NOT NULL DEFAULT 0.00,
    opens_at DATETIME NOT NULL COMMENT 'UTC',
    deadline_at DATETIME NOT NULL COMMENT 'UTC authoritative deadline',
    allow_resubmission TINYINT(1) NOT NULL DEFAULT 0,
    status ENUM('draft', 'scheduled', 'open', 'closed') NOT NULL DEFAULT 'draft',
    results_published_at DATETIME NULL COMMENT 'UTC timestamp when lecturer published assignment results',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_assignments_course_session (course_id, academic_session_id, status),
    KEY idx_assignments_deadline (deadline_at, status),
    CONSTRAINT fk_assignments_course FOREIGN KEY (course_id) REFERENCES courses (id) ON DELETE RESTRICT,
    CONSTRAINT fk_assignments_session FOREIGN KEY (academic_session_id) REFERENCES academic_sessions (id) ON DELETE RESTRICT,
    CONSTRAINT fk_assignments_lecturer FOREIGN KEY (lecturer_id) REFERENCES lecturers (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS assignment_attachments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    assignment_id BIGINT UNSIGNED NOT NULL,
    file_id BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_assignment_file (assignment_id, file_id),
    CONSTRAINT fk_aa_assignment FOREIGN KEY (assignment_id) REFERENCES assignments (id) ON DELETE CASCADE,
    CONSTRAINT fk_aa_file FOREIGN KEY (file_id) REFERENCES uploaded_files (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS assignment_revisions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    assignment_id BIGINT UNSIGNED NOT NULL,
    changed_by BIGINT UNSIGNED NULL,
    change_summary VARCHAR(255) NOT NULL,
    before_snapshot JSON NULL,
    after_snapshot JSON NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_ar_assignment (assignment_id, created_at),
    CONSTRAINT fk_ar_assignment FOREIGN KEY (assignment_id) REFERENCES assignments (id) ON DELETE CASCADE,
    CONSTRAINT fk_ar_user FOREIGN KEY (changed_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Institutional deadline amendments only (never per-student overrides) - SRS Section 10.4
CREATE TABLE IF NOT EXISTS deadline_amendments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    assignment_id BIGINT UNSIGNED NOT NULL,
    original_deadline_at DATETIME NOT NULL COMMENT 'UTC',
    revised_deadline_at DATETIME NOT NULL COMMENT 'UTC',
    approved_by BIGINT UNSIGNED NOT NULL,
    reason TEXT NOT NULL,
    amended_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'UTC',
    KEY idx_da_assignment (assignment_id, amended_at),
    CONSTRAINT fk_da_assignment FOREIGN KEY (assignment_id) REFERENCES assignments (id) ON DELETE RESTRICT,
    CONSTRAINT fk_da_approver FOREIGN KEY (approved_by) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS questions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    assignment_id BIGINT UNSIGNED NOT NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 1,
    question_type ENUM('mcq', 'true_false', 'fill_blank', 'short_answer', 'essay', 'file_upload') NOT NULL,
    prompt TEXT NOT NULL,
    max_marks DECIMAL(8,2) NOT NULL,
    is_auto_gradable TINYINT(1) NOT NULL DEFAULT 0,
    is_required TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_questions_assignment (assignment_id, sort_order),
    CONSTRAINT fk_questions_assignment FOREIGN KEY (assignment_id) REFERENCES assignments (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS question_options (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    question_id BIGINT UNSIGNED NOT NULL,
    option_label VARCHAR(10) NOT NULL COMMENT 'A, B, C, D or True/False',
    option_text TEXT NOT NULL,
    sort_order TINYINT UNSIGNED NOT NULL DEFAULT 1,
    is_correct TINYINT(1) NOT NULL DEFAULT 0,
    KEY idx_qoptions_question (question_id, sort_order),
    CONSTRAINT fk_qoptions_question FOREIGN KEY (question_id) REFERENCES questions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS answer_keys (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    question_id BIGINT UNSIGNED NOT NULL,
    accepted_answer TEXT NOT NULL,
    match_mode ENUM('exact', 'normalized', 'keyword', 'numeric_tolerance') NOT NULL DEFAULT 'exact',
    numeric_tolerance DECIMAL(10,4) NULL,
    case_sensitive TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_answer_keys_question (question_id),
    CONSTRAINT fk_answer_keys_question FOREIGN KEY (question_id) REFERENCES questions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS marking_criteria (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    question_id BIGINT UNSIGNED NOT NULL,
    criterion_title VARCHAR(160) NOT NULL,
    description TEXT NULL,
    max_marks DECIMAL(8,2) NOT NULL,
    sort_order TINYINT UNSIGNED NOT NULL DEFAULT 1,
    KEY idx_mc_question (question_id, sort_order),
    CONSTRAINT fk_mc_question FOREIGN KEY (question_id) REFERENCES questions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. Submissions, Drafts & Student Answers (SRS Sections 9 & 10)
-- ----------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS submissions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    assignment_id BIGINT UNSIGNED NOT NULL,
    student_id BIGINT UNSIGNED NOT NULL,
    academic_session_id BIGINT UNSIGNED NOT NULL,
    submission_status ENUM(
        'draft',
        'awaiting_grading',
        'grading_in_progress',
        'awaiting_approval',
        'results_published'
    ) NOT NULL DEFAULT 'draft',
    version_number INT UNSIGNED NOT NULL DEFAULT 1,
    receipt_reference VARCHAR(64) NULL,
    draft_saved_at DATETIME NULL COMMENT 'UTC',
    submitted_at DATETIME NULL COMMENT 'UTC authoritative server submission timestamp',
    total_auto_score DECIMAL(8,2) NULL,
    total_final_score DECIMAL(8,2) NULL,
    approved_at DATETIME NULL,
    published_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_submissions_student_assignment (assignment_id, student_id),
    UNIQUE KEY uq_submissions_receipt (receipt_reference),
    KEY idx_submissions_status (assignment_id, submission_status),
    CONSTRAINT fk_submissions_assignment FOREIGN KEY (assignment_id) REFERENCES assignments (id) ON DELETE RESTRICT,
    CONSTRAINT fk_submissions_student FOREIGN KEY (student_id) REFERENCES students (id) ON DELETE RESTRICT,
    CONSTRAINT fk_submissions_session FOREIGN KEY (academic_session_id) REFERENCES academic_sessions (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS submission_versions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    submission_id BIGINT UNSIGNED NOT NULL,
    version_number INT UNSIGNED NOT NULL,
    receipt_reference VARCHAR(64) NOT NULL,
    submitted_at DATETIME NOT NULL COMMENT 'UTC',
    answers_snapshot JSON NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_sub_version (submission_id, version_number),
    CONSTRAINT fk_sv_submission FOREIGN KEY (submission_id) REFERENCES submissions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS student_answers (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    submission_id BIGINT UNSIGNED NOT NULL,
    question_id BIGINT UNSIGNED NOT NULL,
    selected_option_id BIGINT UNSIGNED NULL,
    answer_text LONGTEXT NULL,
    file_id BIGINT UNSIGNED NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_sa_submission_question (submission_id, question_id),
    KEY idx_sa_question (question_id),
    CONSTRAINT fk_sa_submission FOREIGN KEY (submission_id) REFERENCES submissions (id) ON DELETE CASCADE,
    CONSTRAINT fk_sa_question FOREIGN KEY (question_id) REFERENCES questions (id) ON DELETE RESTRICT,
    CONSTRAINT fk_sa_option FOREIGN KEY (selected_option_id) REFERENCES question_options (id) ON DELETE SET NULL,
    CONSTRAINT fk_sa_file FOREIGN KEY (file_id) REFERENCES uploaded_files (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. Hybrid Grading, Reviews, History & Feedback (SRS Sections 11 & 12)
-- ----------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS question_grades (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    submission_id BIGINT UNSIGNED NOT NULL,
    question_id BIGINT UNSIGNED NOT NULL,
    auto_score DECIMAL(8,2) NULL COMMENT 'Original rule-based automatic score retained for audit',
    final_score DECIMAL(8,2) NULL,
    max_marks DECIMAL(8,2) NOT NULL,
    grade_status ENUM('pending', 'requires_review', 'graded', 'approved') NOT NULL DEFAULT 'pending',
    auto_graded_at DATETIME NULL,
    graded_by BIGINT UNSIGNED NULL,
    graded_at DATETIME NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_qg_submission_question (submission_id, question_id),
    KEY idx_qg_status (grade_status),
    CONSTRAINT fk_qg_submission FOREIGN KEY (submission_id) REFERENCES submissions (id) ON DELETE CASCADE,
    CONSTRAINT fk_qg_question FOREIGN KEY (question_id) REFERENCES questions (id) ON DELETE RESTRICT,
    CONSTRAINT fk_qg_graded_by FOREIGN KEY (graded_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS grading_reviews (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    submission_id BIGINT UNSIGNED NOT NULL,
    reviewed_by BIGINT UNSIGNED NOT NULL,
    review_action ENUM('saved_progress', 'submitted_for_approval', 'approved', 'published', 'reopened') NOT NULL,
    notes TEXT NULL,
    reviewed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_gr_submission (submission_id, reviewed_at),
    CONSTRAINT fk_gr_submission FOREIGN KEY (submission_id) REFERENCES submissions (id) ON DELETE CASCADE,
    CONSTRAINT fk_gr_user FOREIGN KEY (reviewed_by) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS grading_history (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    question_grade_id BIGINT UNSIGNED NOT NULL,
    previous_score DECIMAL(8,2) NULL,
    new_score DECIMAL(8,2) NULL,
    previous_status VARCHAR(40) NULL,
    new_status VARCHAR(40) NOT NULL,
    reason VARCHAR(500) NULL,
    changed_by BIGINT UNSIGNED NULL,
    changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_gh_grade (question_grade_id, changed_at),
    CONSTRAINT fk_gh_grade FOREIGN KEY (question_grade_id) REFERENCES question_grades (id) ON DELETE CASCADE,
    CONSTRAINT fk_gh_user FOREIGN KEY (changed_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS grading_feedback (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    submission_id BIGINT UNSIGNED NOT NULL,
    question_id BIGINT UNSIGNED NULL COMMENT 'NULL = overall submission feedback',
    feedback_text TEXT NOT NULL,
    author_id BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_gf_submission (submission_id, question_id),
    CONSTRAINT fk_gf_submission FOREIGN KEY (submission_id) REFERENCES submissions (id) ON DELETE CASCADE,
    CONSTRAINT fk_gf_question FOREIGN KEY (question_id) REFERENCES questions (id) ON DELETE CASCADE,
    CONSTRAINT fk_gf_author FOREIGN KEY (author_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 9. Notifications, Bulk Imports, Audit Logs & System Settings
-- ----------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS notifications (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    category ENUM('assignment', 'deadline', 'submission', 'grading', 'result', 'system') NOT NULL DEFAULT 'system',
    title VARCHAR(160) NOT NULL,
    message TEXT NOT NULL,
    link_url VARCHAR(255) NULL,
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    read_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_notifications_user_read (user_id, is_read, created_at),
    CONSTRAINT fk_notifications_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_import_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    import_type ENUM('lecturer', 'student') NOT NULL,
    file_id BIGINT UNSIGNED NULL,
    original_filename VARCHAR(255) NOT NULL,
    total_rows INT UNSIGNED NOT NULL DEFAULT 0,
    success_count INT UNSIGNED NOT NULL DEFAULT 0,
    duplicate_count INT UNSIGNED NOT NULL DEFAULT 0,
    invalid_count INT UNSIGNED NOT NULL DEFAULT 0,
    failed_count INT UNSIGNED NOT NULL DEFAULT 0,
    status ENUM('previewed', 'completed', 'cancelled') NOT NULL DEFAULT 'previewed',
    imported_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    completed_at DATETIME NULL,
    KEY idx_uil_type_date (import_type, created_at),
    CONSTRAINT fk_uil_file FOREIGN KEY (file_id) REFERENCES uploaded_files (id) ON DELETE SET NULL,
    CONSTRAINT fk_uil_user FOREIGN KEY (imported_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_import_rows (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    import_log_id BIGINT UNSIGNED NOT NULL,
    row_number INT UNSIGNED NOT NULL,
    identifier_value VARCHAR(80) NULL,
    email_value VARCHAR(190) NULL,
    outcome ENUM('success', 'duplicate', 'invalid', 'failed') NOT NULL,
    reason VARCHAR(500) NULL,
    raw_data JSON NULL,
    KEY idx_uir_log (import_log_id, row_number),
    CONSTRAINT fk_uir_log FOREIGN KEY (import_log_id) REFERENCES user_import_logs (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS activity_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    actor_user_id BIGINT UNSIGNED NULL,
    action VARCHAR(100) NOT NULL,
    entity_type VARCHAR(80) NOT NULL,
    entity_id VARCHAR(80) NULL,
    description VARCHAR(500) NULL,
    before_values JSON NULL,
    after_values JSON NULL,
    ip_address VARCHAR(45) NULL,
    user_agent VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_activity_logs_date (created_at),
    KEY idx_activity_logs_entity (entity_type, entity_id),
    KEY idx_activity_logs_actor (actor_user_id),
    CONSTRAINT fk_activity_logs_actor FOREIGN KEY (actor_user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS system_settings (
    setting_key VARCHAR(100) PRIMARY KEY,
    setting_value TEXT NULL,
    value_type ENUM('string', 'integer', 'boolean', 'json') NOT NULL DEFAULT 'string',
    description VARCHAR(255) NULL,
    updated_by BIGINT UNSIGNED NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_settings_user FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 10. Deadline Reminders & Password Reset Requests (SRS Sections 10.5 & 4.3)
-- ----------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS deadline_reminders (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    assignment_id BIGINT UNSIGNED NOT NULL,
    student_id BIGINT UNSIGNED NOT NULL,
    window_hours SMALLINT UNSIGNED NOT NULL COMMENT 'Reminder window in hours before deadline (e.g. 48, 24, 1)',
    sent_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'UTC',
    UNIQUE KEY uq_deadline_reminder (assignment_id, student_id, window_hours),
    KEY idx_deadline_reminders_sent (sent_at),
    CONSTRAINT fk_dr_assignment FOREIGN KEY (assignment_id) REFERENCES assignments (id) ON DELETE CASCADE,
    CONSTRAINT fk_dr_student FOREIGN KEY (student_id) REFERENCES students (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS password_reset_requests (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    status ENUM('pending', 'handled', 'dismissed') NOT NULL DEFAULT 'pending',
    requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'UTC',
    handled_at DATETIME NULL COMMENT 'UTC',
    handled_by BIGINT UNSIGNED NULL,
    KEY idx_prr_user_status (user_id, status, requested_at),
    KEY idx_prr_status_date (status, requested_at),
    CONSTRAINT fk_prr_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_prr_handler FOREIGN KEY (handled_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 11. Continuous Assessment (CA) Components & Manual Activity Scores
-- Overall CA = 40 marks. Each lecturer allocates marks to the Assignments
-- component and to manual class activities (tests, class work, etc.).
-- ----------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS course_ca_components (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    lecturer_course_id BIGINT UNSIGNED NOT NULL,
    component_type ENUM('assignments', 'manual') NOT NULL,
    name VARCHAR(100) NOT NULL,
    weight DECIMAL(6,2) NOT NULL COMMENT 'Marks out of the 40-mark CA total',
    sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    created_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ca_component_name (lecturer_course_id, name),
    KEY idx_ca_component_order (lecturer_course_id, sort_order),
    CONSTRAINT fk_ca_comp_lc FOREIGN KEY (lecturer_course_id) REFERENCES lecturer_courses (id) ON DELETE CASCADE,
    CONSTRAINT fk_ca_comp_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS course_ca_manual_scores (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    component_id BIGINT UNSIGNED NOT NULL,
    student_id BIGINT UNSIGNED NOT NULL,
    score DECIMAL(8,2) NULL COMMENT 'Score out of the component weight; NULL = not yet recorded',
    recorded_by BIGINT UNSIGNED NULL,
    recorded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ca_manual_score (component_id, student_id),
    KEY idx_ca_manual_student (student_id),
    CONSTRAINT fk_ca_manual_component FOREIGN KEY (component_id) REFERENCES course_ca_components (id) ON DELETE CASCADE,
    CONSTRAINT fk_ca_manual_student FOREIGN KEY (student_id) REFERENCES students (id) ON DELETE CASCADE,
    CONSTRAINT fk_ca_manual_recorded_by FOREIGN KEY (recorded_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
