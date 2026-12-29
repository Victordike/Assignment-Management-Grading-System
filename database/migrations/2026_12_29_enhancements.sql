-- ============================================================================
-- AMGS Migration: Deadline Reminders & Password Reset Requests
-- Run this once on existing databases created from an earlier schema.sql.
-- Safe to re-run (CREATE TABLE IF NOT EXISTS / ON DUPLICATE KEY).
-- ============================================================================

SET NAMES utf8mb4;
SET time_zone = '+00:00';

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

INSERT INTO system_settings (setting_key, setting_value, value_type, description) VALUES
('deadline_reminders_enabled', '1', 'boolean', 'Enable in-application deadline reminders before assignment closure'),
('deadline_reminder_windows', '48,24,1', 'string', 'Comma-separated reminder windows in hours before the deadline')
ON DUPLICATE KEY UPDATE setting_key = setting_key;
