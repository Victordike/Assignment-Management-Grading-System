-- ============================================================================
-- AMGS Migration: Continuous Assessment (CA) Components & Manual Scores
-- Run this once on existing databases created from an earlier schema.sql.
-- Safe to re-run (CREATE TABLE IF NOT EXISTS).
-- ============================================================================

SET NAMES utf8mb4;
SET time_zone = '+00:00';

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
