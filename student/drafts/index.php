<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/config/app.php';

$currentUser = require_role(ROLE_STUDENT);
$studentId = (int) $currentUser['student_id'];

$stmt = db()->prepare(
    'SELECT sub.*, a.title, a.deadline_at, a.opens_at, a.status AS assignment_status, c.code AS course_code
     FROM submissions sub
     JOIN assignments a ON a.id = sub.assignment_id
     JOIN courses c ON c.id = a.course_id
     WHERE sub.student_id = ? AND sub.submission_status = "draft"
     ORDER BY sub.draft_saved_at DESC'
);
$stmt->execute([$studentId]);
$drafts = $stmt->fetchAll();

$pageTitle = 'Saved Drafts';
$activeNav = 'drafts';
include APP_ROOT . '/includes/header.php';
?>
<div class="alert-info mb-5 text-xs">
    A saved draft is <strong>not</strong> a final submission. At or after the assignment deadline, unsubmitted drafts become read-only automatically.
</div>
<div class="card overflow-hidden">
    <div class="table-wrap"><table class="data-table">
        <thead><tr><th>Course &amp; Assignment</th><th>Last Saved</th><th>Deadline</th><th>State</th><th class="text-right">Action</th></tr></thead>
        <tbody>
            <?php if ($drafts === []): ?>
                <tr><td colspan="5" class="text-center py-8 text-sm text-[#52627A] dark:text-[#B8C7DC]">No unsubmitted drafts.</td></tr>
            <?php else: ?>
                <?php foreach ($drafts as $d): ?>
                    <?php $expired = utc_now() >= (string) $d['deadline_at'] || $d['assignment_status'] === ASSIGNMENT_CLOSED; ?>
                    <tr>
                        <td><strong><?= e($d['course_code']) ?></strong><br><span class="text-xs"><?= e($d['title']) ?></span></td>
                        <td class="text-xs whitespace-nowrap"><?= e(format_dt($d['draft_saved_at'])) ?></td>
                        <td class="text-xs whitespace-nowrap"><?= e(format_dt((string) $d['deadline_at'])) ?></td>
                        <td><span class="<?= $expired ? 'badge-danger' : 'badge-warning' ?>"><?= $expired ? 'Expired (Read-Only)' : 'Editable Draft' ?></span></td>
                        <td class="text-right"><a href="<?= e(url('student/assignments/view.php?id=' . (int) $d['assignment_id'])) ?>" class="btn-primary btn-sm"><?= $expired ? 'View Read-Only' : 'Continue Draft' ?></a></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table></div>
</div>
<?php include APP_ROOT . '/includes/footer.php'; ?>
