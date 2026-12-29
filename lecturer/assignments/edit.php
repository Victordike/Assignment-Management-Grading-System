<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/config/app.php';
require_once APP_ROOT . '/includes/notification_service.php';

$currentUser = require_role(ROLE_LECTURER);
$lecturerId = (int) $currentUser['lecturer_id'];
$id = v_int($_GET['id'] ?? $_POST['id'] ?? null, 1);
if ($id === null) {
    redirect('lecturer/assignments/index.php');
}

$assignment = lecturer_get_assignment($lecturerId, $id);
if (!$assignment) {
    flash_set('error', 'Assignment not found or access denied.');
    redirect('lecturer/assignments/index.php');
}

$subCountStmt = db()->prepare('SELECT COUNT(*) FROM submissions WHERE assignment_id = ?');
$subCountStmt->execute([$id]);
$hasStudentWork = ((int) $subCountStmt->fetchColumn()) > 0;
$errors = [];

if (is_post()) {
    csrf_require();
    $title = v_string($_POST['title'] ?? '', 200);
    $instructions = trim((string) ($_POST['instructions'] ?? ''));
    $totalMarks = v_float($_POST['total_marks'] ?? null, 0.5, 1000);
    $opensUtc = local_input_to_utc((string) ($_POST['opens_at'] ?? ''));
    $allowResub = isset($_POST['allow_resubmission']) ? 1 : 0;
    $status = v_string($_POST['status'] ?? $assignment['status'], 20);
    $changeNote = v_string($_POST['change_note'] ?? 'Updated assignment details.', 255);

    if (!in_array($status, [ASSIGNMENT_DRAFT, ASSIGNMENT_SCHEDULED, ASSIGNMENT_OPEN, ASSIGNMENT_CLOSED], true)) {
        $status = (string) $assignment['status'];
    }
    if ($title === '' || $instructions === '' || $totalMarks === null || $opensUtc === null) {
        $errors[] = 'Title, instructions, marks, and opening time are required.';
    }

    // Check question marks sum when opening/scheduling
    if (in_array($status, [ASSIGNMENT_SCHEDULED, ASSIGNMENT_OPEN], true)) {
        $sumStmt = db()->prepare('SELECT COALESCE(SUM(max_marks), 0) FROM questions WHERE assignment_id = ?');
        $sumStmt->execute([$id]);
        $qSum = (float) $sumStmt->fetchColumn();
        if ($qSum <= 0 || abs($qSum - (float) $totalMarks) >= 0.01) {
            $errors[] = "Sum of question marks ({$qSum}) must equal assignment total marks ({$totalMarks}) before publishing.";
        }
    }

    if ($errors === []) {
        $before = [
            'title' => $assignment['title'],
            'instructions' => $assignment['instructions'],
            'total_marks' => (float) $assignment['total_marks'],
            'opens_at' => $assignment['opens_at'],
            'deadline_at' => $assignment['deadline_at'],
            'allow_resubmission' => (int) $assignment['allow_resubmission'],
            'status' => $assignment['status'],
        ];
        // Note: Once published, deadline changes MUST go through Institutional Deadline Amendments (SRS §10.4)
        $deadlineUtc = $assignment['status'] === ASSIGNMENT_DRAFT
            ? (local_input_to_utc((string) ($_POST['deadline_at'] ?? '')) ?? $assignment['deadline_at'])
            : $assignment['deadline_at'];

        if ($deadlineUtc <= $opensUtc) {
            $errors[] = 'Deadline must be after opening time.';
        } else {
            db()->prepare(
                'UPDATE assignments SET title = ?, instructions = ?, total_marks = ?, opens_at = ?, deadline_at = ?, allow_resubmission = ?, status = ?, updated_at = ?
                 WHERE id = ?'
            )->execute([$title, $instructions, $totalMarks, $opensUtc, $deadlineUtc, $allowResub, $status, utc_now(), $id]);

            $after = [
                'title' => $title,
                'instructions' => $instructions,
                'total_marks' => $totalMarks,
                'opens_at' => $opensUtc,
                'deadline_at' => $deadlineUtc,
                'allow_resubmission' => $allowResub,
                'status' => $status,
            ];
            if ($hasStudentWork) {
                db()->prepare(
                    'INSERT INTO assignment_revisions (assignment_id, changed_by, change_summary, before_snapshot, after_snapshot, created_at)
                     VALUES (?, ?, ?, ?, ?, ?)'
                )->execute([$id, (int) $currentUser['id'], $changeNote, json_encode($before), json_encode($after), utc_now()]);
            }

            if ($assignment['status'] === ASSIGNMENT_DRAFT && in_array($status, [ASSIGNMENT_SCHEDULED, ASSIGNMENT_OPEN], true)) {
                notify_enrolled_students(
                    (int) $assignment['course_id'],
                    (int) $assignment['academic_session_id'],
                    'assignment',
                    'New assignment: ' . $title,
                    "An assignment for {$assignment['course_code']} is now available. Due " . format_dt($deadlineUtc) . '.',
                    'student/assignments/view.php?id=' . $id
                );
            }

            audit_log('assignment_updated', 'assignment', $id, $changeNote, $before, $after);
            flash_set('success', 'Assignment updated.');
            redirect('lecturer/assignments/index.php');
        }
    }
}

$pageTitle = 'Edit Assignment';
$activeNav = 'assignments';
include APP_ROOT . '/includes/header.php';
?>
<div class="max-w-3xl space-y-5">
    <a href="<?= e(url('lecturer/assignments/index.php')) ?>" class="text-sm text-[#263B60] dark:text-[#D2DCEC] hover:underline">&larr; Back to Assignments</a>

    <?php if ($hasStudentWork): ?>
        <div class="alert-warning text-xs">
            <strong>Controlled editing active (SRS §8.5):</strong> Students have already started or submitted work. All changes will be recorded in <code>assignment_revisions</code> and audit logs.
        </div>
    <?php endif; ?>

    <?php if ($errors !== []): ?><div class="alert-danger"><?php foreach ($errors as $err) echo '<div>' . e($err) . '</div>'; ?></div><?php endif; ?>

    <form method="post" class="card p-6 sm:p-8 space-y-4">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= $id ?>">
        <div><label class="form-label">Title *</label><input name="title" required value="<?= e($assignment['title']) ?>" class="form-input"></div>
        <div><label class="form-label">Instructions *</label><textarea name="instructions" rows="4" required class="form-input"><?= e($assignment['instructions']) ?></textarea></div>
        <div class="grid sm:grid-cols-2 gap-4">
            <div><label class="form-label">Total Marks *</label><input name="total_marks" type="number" step="0.5" min="1" required value="<?= e($assignment['total_marks']) ?>" class="form-input"></div>
            <div><label class="form-label">Status</label>
                <select name="status" class="form-input">
                    <?php foreach ([ASSIGNMENT_DRAFT, ASSIGNMENT_SCHEDULED, ASSIGNMENT_OPEN, ASSIGNMENT_CLOSED] as $st): ?>
                        <option value="<?= $st ?>" <?= $assignment['status'] === $st ? 'selected' : '' ?>><?= ucfirst($st) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div><label class="form-label">Opens At (<?= e(setting('display_timezone', 'Africa/Lagos')) ?>)</label><input name="opens_at" type="datetime-local" required value="<?= e(utc_to_local_input((string) $assignment['opens_at'])) ?>" class="form-input"></div>
            <div>
                <label class="form-label">Deadline (<?= e(setting('display_timezone', 'Africa/Lagos')) ?>)</label>
                <?php if ($assignment['status'] === ASSIGNMENT_DRAFT): ?>
                    <input name="deadline_at" type="datetime-local" required value="<?= e(utc_to_local_input((string) $assignment['deadline_at'])) ?>" class="form-input">
                <?php else: ?>
                    <input type="text" readonly value="<?= e(format_dt((string) $assignment['deadline_at'])) ?>" class="form-input opacity-75">
                    <p class="form-help">Published deadlines can only be amended institutionally by an authorized administrator (SRS §10.4).</p>
                <?php endif; ?>
            </div>
        </div>
        <label class="inline-flex items-center gap-2 text-sm">
            <input type="checkbox" name="allow_resubmission" value="1" <?= (int) $assignment['allow_resubmission'] === 1 ? 'checked' : '' ?> class="rounded border-slate-300">
            Allow student resubmissions before deadline
        </label>
        <div><label class="form-label">Change Note (Audit Trail)</label><input name="change_note" type="text" placeholder="Summary of edits" class="form-input"></div>
        <div class="flex justify-end gap-3">
            <a href="<?= e(url('lecturer/assignments/questions.php?id=' . $id)) ?>" class="btn-secondary">Manage Questions</a>
            <button type="submit" class="btn-primary">Save Changes</button>
        </div>
    </form>
</div>
<?php include APP_ROOT . '/includes/footer.php'; ?>
