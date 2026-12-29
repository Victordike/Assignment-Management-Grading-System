<?php
declare(strict_types=1);

/**
 * Supplementary in-application notification service (SRS Section 13).
 * Failures are logged silently and NEVER disrupt authoritative deadlines or submissions.
 */

function notify_user(
    int $userId,
    string $category,
    string $title,
    string $message,
    ?string $linkUrl = null
): void {
    try {
        db()->prepare(
            'INSERT INTO notifications (user_id, category, title, message, link_url, is_read, created_at)
             VALUES (?, ?, ?, ?, ?, 0, ?)'
        )->execute([
            $userId,
            $category,
            mb_substr($title, 0, 160),
            $message,
            $linkUrl !== null ? mb_substr($linkUrl, 0, 255) : null,
            utc_now(),
        ]);
    } catch (Throwable $e) {
        error_log('[AMGS Notification Error] ' . $e->getMessage());
    }
}

/**
 * Notify all enrolled students of a course/session (e.g., new assignment published).
 */
function notify_enrolled_students(
    int $courseId,
    int $academicSessionId,
    string $category,
    string $title,
    string $message,
    ?string $linkUrl = null
): void {
    try {
        $stmt = db()->prepare(
            'SELECT DISTINCT s.user_id
             FROM course_enrollments ce
             JOIN students s ON s.id = ce.student_id
             WHERE ce.course_id = ? AND ce.academic_session_id = ? AND ce.status = "enrolled"'
        );
        $stmt->execute([$courseId, $academicSessionId]);
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $uid) {
            notify_user((int) $uid, $category, $title, $message, $linkUrl);
        }
    } catch (Throwable $e) {
        error_log('[AMGS Broadcast Notification Error] ' . $e->getMessage());
    }
}
