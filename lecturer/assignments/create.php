<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/config/app.php';
require_once APP_ROOT . '/includes/upload_service.php';

$currentUser = require_role(ROLE_LECTURER);
$lecturerId = (int) $currentUser['lecturer_id'];

$coursesStmt = db()->prepare(
    'SELECT lc.course_id, lc.academic_session_id, c.code, c.title, s.code AS session_code
     FROM lecturer_courses lc
     JOIN courses c ON c.id = lc.course_id
     JOIN academic_sessions s ON s.id = lc.academic_session_id
     WHERE lc.lecturer_id = ? AND lc.status = "active"
     ORDER BY s.start_date DESC, c.code ASC'
);
$coursesStmt->execute([$lecturerId]);
$myCourses = $coursesStmt->fetchAll();

$errors = [];

if (is_post()) {
    csrf_require();
    $pair = explode(':', (string) ($_POST['course_session'] ?? ''));
    $courseId = v_int($pair[0] ?? null, 1);
    $sessionId = v_int($pair[1] ?? null, 1);
    $title = v_string($_POST['title'] ?? '', 200);
    $instructions = trim((string) ($_POST['instructions'] ?? ''));
    $responseType = v_string($_POST['response_type'] ?? 'mixed', 20);
    $totalMarks = v_float($_POST['total_marks'] ?? null, 0.5, 1000);
    $opensUtc = local_input_to_utc((string) ($_POST['opens_at'] ?? ''));
    $deadlineUtc = local_input_to_utc((string) ($_POST['deadline_at'] ?? ''));
    $allowResub = isset($_POST['allow_resubmission']) ? 1 : 0;

    if (!$courseId || !$sessionId || !lecturer_assigned_to_course($lecturerId, $courseId, $sessionId)) {
        $errors[] = 'You may only create assignments for courses assigned to you.';
    }
    if ($title === '' || $instructions === '' || $totalMarks === null) {
        $errors[] = 'Title, instructions, and positive total marks are required.';
    }
    if ($opensUtc === null || $deadlineUtc === null || $deadlineUtc <= $opensUtc) {
        $errors[] = 'Valid opening and closing times are required (deadline must be after opening).';
    }
    if (!in_array($responseType, ['structured', 'file_upload', 'mixed'], true)) {
        $responseType = 'mixed';
    }

    if ($errors === []) {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $now = utc_now();
            $pdo->prepare(
                'INSERT INTO assignments
                 (course_id, academic_session_id, lecturer_id, title, instructions, response_type, total_marks, opens_at, deadline_at, allow_resubmission, status, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, "draft", ?, ?)'
            )->execute([$courseId, $sessionId, $lecturerId, $title, $instructions, $responseType, $totalMarks, $opensUtc, $deadlineUtc, $allowResub, $now, $now]);
            $assignmentId = (int) $pdo->lastInsertId();

            if (!empty($_FILES['attachment']) && (int) ($_FILES['attachment']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
                $up = handle_secure_upload($_FILES['attachment'], 'assignment_attachments', (int) $currentUser['id']);
                if (!$up['ok']) {
                    throw new RuntimeException($up['error'] ?? 'Attachment upload failed.');
                }
                $pdo->prepare('INSERT INTO assignment_attachments (assignment_id, file_id, created_at) VALUES (?, ?, ?)')
                    ->execute([$assignmentId, (int) $up['file_id'], $now]);
            }

            $pdo->commit();
            audit_log('assignment_created', 'assignment', $assignmentId, "Created draft assignment: {$title}");
            flash_set('success', 'Draft assignment created. Add questions matching the total marks before publishing.');
            redirect('lecturer/assignments/questions.php?id=' . $assignmentId);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = $e->getMessage();
        }
    }
}

$pageTitle = 'Create Assignment';
$activeNav = 'assignments';
include APP_ROOT . '/includes/header.php';
?>
<div class="max-w-3xl">
    <a href="<?= e(url('lecturer/assignments/index.php')) ?>" class="text-sm text-[#263B60] dark:text-[#D2DCEC] hover:underline mb-4 inline-block">&larr; Back to Assignments</a>

    <?php if ($myCourses === []): ?>
        <div class="alert-warning">You have no assigned courses yet. Ask an administrator to assign you to a course before creating assignments.</div>
    <?php else: ?>
        <?php if ($errors !== []): ?><div class="alert-danger mb-5 space-y-1"><?php foreach ($errors as $err) echo '<div>' . e($err) . '</div>'; ?></div><?php endif; ?>
        <form method="post" enctype="multipart/form-data" class="card p-6 sm:p-8 space-y-5">
            <?= csrf_field() ?>
            <div class="grid sm:grid-cols-2 gap-4">
                <div class="sm:col-span-2">
                    <label class="form-label">Course &amp; Session *</label>
                    <select name="course_session" required class="form-input">
                        <?php foreach ($myCourses as $c): ?>
                            <option value="<?= (int) $c['course_id'] . ':' . (int) $c['academic_session_id'] ?>"><?= e($c['code'] . ' — ' . $c['title'] . ' (' . $c['session_code'] . ')') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="sm:col-span-2">
                    <label class="form-label">Assignment Title *</label>
                    <input name="title" type="text" required placeholder="e.g. CA Test 1: Relational Modelling" class="form-input">
                </div>
                <div class="sm:col-span-2">
                    <label class="form-label">Instructions *</label>
                    <textarea name="instructions" rows="4" required placeholder="Provide clear instructions, formatting rules, and submission expectations." class="form-input"></textarea>
                </div>
                <div>
                    <label class="form-label">Total Marks *</label>
                    <input name="total_marks" type="number" step="0.5" min="1" value="20" required class="form-input">
                </div>
                <div>
                    <label class="form-label">Permitted Response Type</label>
                    <select name="response_type" class="form-input">
                        <option value="mixed">Mixed (Structured + File Upload)</option>
                        <option value="structured">Structured Questions Only</option>
                        <option value="file_upload">Document Upload Only</option>
                    </select>
                </div>
                <div>
                    <label class="form-label">Opens At (<?= e(setting('display_timezone', 'Africa/Lagos')) ?>) *</label>
                    <input name="opens_at" type="datetime-local" required class="form-input">
                </div>
                <div>
                    <label class="form-label">Strict Deadline (<?= e(setting('display_timezone', 'Africa/Lagos')) ?>) *</label>
                    <input name="deadline_at" type="datetime-local" required class="form-input">
                </div>
                <div class="sm:col-span-2">
                    <label class="form-label">Optional Attachment (PDF/DOCX/Image)</label>
                    <input name="attachment" type="file" class="form-input">
                </div>
                <div class="sm:col-span-2">
                    <label class="inline-flex items-center gap-2 text-sm">
                        <input type="checkbox" name="allow_resubmission" value="1" class="rounded border-slate-300">
                        Allow students to replace previous submissions <strong>before</strong> the deadline (preserves history)
                    </label>
                </div>
            </div>
            <div class="flex justify-end gap-3 pt-2">
                <a href="<?= e(url('lecturer/assignments/index.php')) ?>" class="btn-secondary">Cancel</a>
                <button type="submit" class="btn-primary">Create Draft &amp; Add Questions</button>
            </div>
        </form>
    <?php endif; ?>
</div>
<?php include APP_ROOT . '/includes/footer.php'; ?>
