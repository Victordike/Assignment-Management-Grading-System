<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/config/app.php';
require_once APP_ROOT . '/includes/notification_service.php';

$currentUser = require_role(ROLE_LECTURER);
$lecturerId = (int) $currentUser['lecturer_id'];
$assignmentId = v_int($_GET['assignment_id'] ?? null, 1);

// Optional bulk publish results for an assignment (SRS §11.6)
if (is_post() && ($_POST['action'] ?? '') === 'publish_all_results') {
    csrf_require();
    $aid = v_int($_POST['assignment_id'] ?? null, 1);
    $assignment = $aid ? lecturer_get_assignment($lecturerId, $aid) : null;
    if ($assignment) {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $now = utc_now();
            $ready = $pdo->prepare(
                'SELECT sub.id, s.user_id FROM submissions sub
                 JOIN students s ON s.id = sub.student_id
                 WHERE sub.assignment_id = ? AND sub.submission_status = "awaiting_approval"'
            );
            $ready->execute([$aid]);
            $rows = $ready->fetchAll();

            $updSub = $pdo->prepare('UPDATE submissions SET submission_status = "results_published", approved_at = ?, published_at = ? WHERE id = ?');
            $updQg = $pdo->prepare('UPDATE question_grades SET grade_status = "approved" WHERE submission_id = ?');
            $insRev = $pdo->prepare('INSERT INTO grading_reviews (submission_id, reviewed_by, review_action, notes, reviewed_at) VALUES (?, ?, "published", "Bulk approved & published by lecturer.", ?)');

            foreach ($rows as $r) {
                $updSub->execute([$now, $now, (int) $r['id']]);
                $updQg->execute([(int) $r['id']]);
                $insRev->execute([(int) $r['id'], (int) $currentUser['id'], $now]);
                notify_user(
                    (int) $r['user_id'],
                    'result',
                    'Results published: ' . $assignment['title'],
                    "Your graded result and feedback for {$assignment['course_code']} are now available.",
                    'student/feedback/view.php?id=' . (int) $r['id']
                );
            }
            if ($rows !== []) {
                $pdo->prepare('UPDATE assignments SET results_published_at = ? WHERE id = ?')->execute([$now, $aid]);
            }
            $pdo->commit();
            audit_log('results_published', 'assignment', $aid, 'Published ' . count($rows) . ' approved result(s).');
            flash_set('success', count($rows) . ' approved submission result(s) published to students.');
        } catch (Throwable) {
            $pdo->rollBack();
            flash_set('error', 'Failed to publish results.');
        }
        redirect('lecturer/submissions/index.php?assignment_id=' . $aid);
    }
}

$params = [$lecturerId];
$where = 'a.lecturer_id = ? AND sub.submission_status != "draft"';
if ($assignmentId !== null) {
    $where .= ' AND a.id = ?';
    $params[] = $assignmentId;
}

$stmt = db()->prepare(
    "SELECT sub.*, a.title, a.total_marks, c.code AS course_code,
            s.matric_number, s.current_level, u.full_name AS student_name
     FROM submissions sub
     JOIN assignments a ON a.id = sub.assignment_id
     JOIN courses c ON c.id = a.course_id
     JOIN students s ON s.id = sub.student_id
     JOIN users u ON u.id = s.user_id
     WHERE {$where}
     ORDER BY sub.submitted_at DESC"
);
$stmt->execute($params);
$submissions = $stmt->fetchAll();

$myAssignments = db()->prepare('SELECT id, title FROM assignments WHERE lecturer_id = ? ORDER BY created_at DESC');
$myAssignments->execute([$lecturerId]);
$myAssignments = $myAssignments->fetchAll();

$pageTitle = 'Student Submissions';
$activeNav = 'submissions';
include APP_ROOT . '/includes/header.php';
?>
<div class="flex flex-wrap items-center justify-between gap-3 mb-5">
    <form method="get" class="flex flex-wrap items-center gap-2">
        <select name="assignment_id" class="form-input py-2 text-sm w-64" onchange="this.form.submit()">
            <option value="">All My Assignments</option>
            <?php foreach ($myAssignments as $a): ?>
                <option value="<?= (int) $a['id'] ?>" <?= $assignmentId === (int) $a['id'] ? 'selected' : '' ?>><?= e($a['title']) ?></option>
            <?php endforeach; ?>
        </select>
    </form>
    <?php if ($assignmentId !== null): ?>
        <form method="post" data-confirm="Approve and publish all submissions awaiting approval for this assignment?">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="publish_all_results">
            <input type="hidden" name="assignment_id" value="<?= $assignmentId ?>">
            <button type="submit" class="btn-success btn-sm">Approve &amp; Publish Ready Results</button>
        </form>
    <?php endif; ?>
</div>

<div class="card overflow-hidden">
    <div class="table-wrap"><table class="data-table">
        <thead><tr><th>Student</th><th>Assignment</th><th>Receipt / Submitted</th><th>Auto / Final</th><th>Status</th><th class="text-right">Action</th></tr></thead>
        <tbody>
            <?php if ($submissions === []): ?>
                <tr><td colspan="6" class="text-center py-8 text-sm text-[#52627A] dark:text-[#B8C7DC]">No finalized student submissions yet.</td></tr>
            <?php else: ?>
                <?php foreach ($submissions as $sub): ?>
                    <tr>
                        <td>
                            <div class="font-semibold text-sm"><?= e($sub['student_name']) ?></div>
                            <div class="text-xs font-mono text-[#52627A] dark:text-[#B8C7DC]"><?= e($sub['matric_number']) ?> · <?= e($sub['current_level']) ?></div>
                        </td>
                        <td class="text-xs"><strong><?= e($sub['course_code']) ?></strong><br><?= e($sub['title']) ?></td>
                        <td class="text-xs whitespace-nowrap">
                            <code class="text-[11px]"><?= e($sub['receipt_reference']) ?></code><br>
                            <?= e(format_dt($sub['submitted_at'], 'd M Y, H:i')) ?>
                        </td>
                        <td class="text-xs whitespace-nowrap">
                            Auto: <?= format_marks($sub['total_auto_score']) ?><br>
                            <strong>Final: <?= format_marks($sub['total_final_score']) ?> / <?= format_marks($sub['total_marks']) ?></strong>
                        </td>
                        <td><span class="<?= status_badge_class((string) $sub['submission_status']) ?>"><?= e(status_label((string) $sub['submission_status'])) ?></span></td>
                        <td class="text-right">
                            <a href="<?= e(url('lecturer/grading/grade.php?id=' . (int) $sub['id'])) ?>" class="btn-primary btn-sm">Review &amp; Grade</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table></div>
</div>
<?php include APP_ROOT . '/includes/footer.php'; ?>
