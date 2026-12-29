<?php
declare(strict_types=1);
require_once __DIR__ . '/config/app.php';

/**
 * Controlled protected file download endpoint (SRS Section 19.2).
 * Prevents direct access to uploads/ and enforces role/ownership/enrolment checks.
 */
$fileId = v_int($_GET['file_id'] ?? null, 1);
$inline = (($_GET['inline'] ?? '') === '1');

if ($fileId === null) {
    http_response_code(400);
    exit('Invalid file reference.');
}

$stmt = db()->prepare('SELECT * FROM uploaded_files WHERE id = ? LIMIT 1');
$stmt->execute([$fileId]);
$file = $stmt->fetch();

if (!$file) {
    http_response_code(404);
    exit('File not found.');
}

$area = (string) $file['storage_area'];
$allowed = false;

// Public institutional branding logo is viewable on login/landing pages
if ($area === 'branding') {
    $configuredLogoId = (int) setting('institution_logo_file_id', '0');
    $allowed = ($configuredLogoId === $fileId) || (current_user() !== null && current_user()['role'] === ROLE_ADMIN);
} else {
    $user = require_auth();
    $role = (string) $user['role'];

    if ($role === ROLE_ADMIN) {
        $allowed = true;
    } elseif ($area === 'assignment_attachments') {
        $aStmt = db()->prepare('SELECT assignment_id FROM assignment_attachments WHERE file_id = ? LIMIT 1');
        $aStmt->execute([$fileId]);
        $assignmentId = (int) $aStmt->fetchColumn();
        if ($assignmentId > 0) {
            if ($role === ROLE_LECTURER) {
                $allowed = lecturer_get_assignment((int) $user['lecturer_id'], $assignmentId) !== null;
            } elseif ($role === ROLE_STUDENT) {
                $allowed = student_get_assignment((int) $user['student_id'], $assignmentId) !== null;
            }
        }
    } elseif ($area === 'submissions') {
        $sStmt = db()->prepare(
            'SELECT sa.submission_id, sub.student_id, sub.assignment_id
             FROM student_answers sa
             JOIN submissions sub ON sub.id = sa.submission_id
             WHERE sa.file_id = ? LIMIT 1'
        );
        $sStmt->execute([$fileId]);
        $row = $sStmt->fetch();
        if ($row) {
            if ($role === ROLE_STUDENT && (int) $row['student_id'] === (int) $user['student_id']) {
                $allowed = true;
            } elseif ($role === ROLE_LECTURER) {
                $allowed = lecturer_get_assignment((int) $user['lecturer_id'], (int) $row['assignment_id']) !== null;
            }
        }
    }
}

if (!$allowed) {
    http_response_code(403);
    exit('Access denied.');
}

$absPath = realpath(APP_ROOT . '/' . ltrim((string) $file['relative_path'], '/'));
$uploadsRoot = realpath(APP_ROOT . '/uploads');

if ($absPath === false || $uploadsRoot === false || !str_starts_with($absPath, $uploadsRoot) || !is_file($absPath)) {
    http_response_code(404);
    exit('File unavailable on disk.');
}

$disposition = ($inline && in_array($file['extension'], ['png', 'jpg', 'jpeg', 'webp'], true)) ? 'inline' : 'attachment';
$safeName = preg_replace('/[^A-Za-z0-9._\- ]/', '_', (string) $file['original_name']) ?: 'download';

header('Content-Type: ' . $file['mime_type']);
header('Content-Length: ' . filesize($absPath));
header('Content-Disposition: ' . $disposition . '; filename="' . $safeName . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=300');
readfile($absPath);
exit;
