<?php
declare(strict_types=1);

/**
 * Require an authenticated session; otherwise redirect to login (or 401 JSON).
 * @return array<string, mixed>
 */
function require_auth(bool $json = false): array
{
    $user = current_user();
    if ($user === null) {
        if ($json) {
            json_response(['ok' => false, 'error' => 'Authentication required.'], 401);
        }
        flash_set('warning', 'Please sign in to access that page.');
        redirect('login.php');
    }
    return $user;
}

/**
 * Require one of the allowed roles; otherwise respond 403.
 * @param string|array<int, string> $roles
 * @return array<string, mixed>
 */
function require_role(string|array $roles, bool $json = false): array
{
    $user = require_auth($json);
    $allowed = is_array($roles) ? $roles : [$roles];
    if (!in_array((string) $user['role'], $allowed, true)) {
        audit_log('unauthorized_access', 'route', $_SERVER['REQUEST_URI'] ?? '', 'Denied access for role ' . $user['role']);
        if ($json) {
            json_response(['ok' => false, 'error' => 'Access denied.'], 403);
        }
        http_response_code(403);
        render_forbidden_page($user);
        exit;
    }
    return $user;
}

/**
 * Render a clean, accessible 403 Forbidden page without leaking sensitive details.
 * @param array<string, mixed> $user
 */
function render_forbidden_page(array $user): void
{
    $dash = url(role_dashboard_path((string) $user['role']));
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
       . '<title>403 Access Denied — AMGS</title>'
       . '<script src="' . e(url('assets/js/theme.js')) . '"></script>'
       . '<link rel="stylesheet" href="' . e(url('assets/css/app.css')) . '"></head>'
       . '<body class="min-h-screen flex items-center justify-center bg-[#F5F7FB] dark:bg-[#0B1425] text-[#101D35] dark:text-white p-6">'
       . '<div class="max-w-md w-full card p-8 text-center">'
       . '<div class="mx-auto mb-4 w-12 h-12 rounded-full bg-red-100 dark:bg-red-900/30 text-[#DC2626] flex items-center justify-center font-bold text-lg">403</div>'
       . '<h1 class="text-xl font-bold mb-2">Access Restricted</h1>'
       . '<p class="text-sm text-[#52627A] dark:text-[#B8C7DC] mb-6">You do not have permission to view this page or record.</p>'
       . '<a href="' . e($dash) . '" class="btn-primary inline-flex">Return to Dashboard</a>'
       . '</div></body></html>';
}

/**
 * Check if a lecturer is assigned to a given course (optionally in a specific session).
 */
function lecturer_assigned_to_course(int $lecturerId, int $courseId, ?int $sessionId = null): bool
{
    $sql = 'SELECT 1 FROM lecturer_courses WHERE lecturer_id = ? AND course_id = ? AND status = ?';
    $params = [$lecturerId, $courseId, 'active'];
    if ($sessionId !== null) {
        $sql .= ' AND academic_session_id = ?';
        $params[] = $sessionId;
    }
    $sql .= ' LIMIT 1';
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return (bool) $stmt->fetchColumn();
}

/**
 * Check if a lecturer owns or teaches the course for an assignment.
 * @return array<string, mixed>|null
 */
function lecturer_get_assignment(int $lecturerId, int $assignmentId): ?array
{
    $stmt = db()->prepare(
        'SELECT a.*, c.code AS course_code, c.title AS course_title, c.level AS course_level,
                s.code AS session_code, s.name AS session_name
         FROM assignments a
         JOIN courses c ON c.id = a.course_id
         JOIN academic_sessions s ON s.id = a.academic_session_id
         WHERE a.id = ? AND (a.lecturer_id = ? OR EXISTS (
             SELECT 1 FROM lecturer_courses lc
             WHERE lc.lecturer_id = ? AND lc.course_id = a.course_id
               AND lc.academic_session_id = a.academic_session_id AND lc.status = "active"
         ))
         LIMIT 1'
    );
    $stmt->execute([$assignmentId, $lecturerId, $lecturerId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * Check if a student is actively enrolled in a course for a specific academic session.
 */
function student_enrolled_in_course(int $studentId, int $courseId, int $sessionId): bool
{
    $stmt = db()->prepare(
        'SELECT 1 FROM course_enrollments
         WHERE student_id = ? AND course_id = ? AND academic_session_id = ?
           AND status IN ("enrolled", "completed")
         LIMIT 1'
    );
    $stmt->execute([$studentId, $courseId, $sessionId]);
    return (bool) $stmt->fetchColumn();
}

/**
 * Fetch an assignment visible to an enrolled student (never returns draft assignments).
 * @return array<string, mixed>|null
 */
function student_get_assignment(int $studentId, int $assignmentId): ?array
{
    $stmt = db()->prepare(
        'SELECT a.*, c.code AS course_code, c.title AS course_title, c.level AS course_level,
                s.code AS session_code, s.name AS session_name,
                u.full_name AS lecturer_name, l.staff_id AS lecturer_staff_id
         FROM assignments a
         JOIN courses c ON c.id = a.course_id
         JOIN academic_sessions s ON s.id = a.academic_session_id
         JOIN lecturers l ON l.id = a.lecturer_id
         JOIN users u ON u.id = l.user_id
         JOIN course_enrollments ce ON ce.course_id = a.course_id
             AND ce.academic_session_id = a.academic_session_id
             AND ce.student_id = ?
             AND ce.status IN ("enrolled", "completed")
         WHERE a.id = ? AND a.status != "draft"
         LIMIT 1'
    );
    $stmt->execute([$studentId, $assignmentId]);
    $row = $stmt->fetch();
    return $row ?: null;
}
