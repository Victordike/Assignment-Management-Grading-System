<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/config/app.php';

$currentUser = require_role(ROLE_STUDENT);
$studentId = (int) $currentUser['student_id'];

$stmt = db()->prepare(
    'SELECT sub.*, a.title, a.total_marks, c.code AS course_code, ses.code AS session_code
     FROM submissions sub
     JOIN assignments a ON a.id = sub.assignment_id
     JOIN courses c ON c.id = a.course_id
     JOIN academic_sessions ses ON ses.id = sub.academic_session_id
     WHERE sub.student_id = ? AND sub.submission_status != "draft"
     ORDER BY sub.submitted_at DESC'
);
$stmt->execute([$studentId]);
$submissions = $stmt->fetchAll();

$pageTitle = 'Submission History';
$activeNav = 'submissions';
include APP_ROOT . '/includes/header.php';
?>
<div class="card overflow-hidden">
    <div class="table-wrap"><table class="data-table">
        <thead><tr><th>Receipt Ref</th><th>Course &amp; Assignment</th><th>Submitted At (Server)</th><th>Ver.</th><th>Status</th><th class="text-right">Action</th></tr></thead>
        <tbody>
            <?php if ($submissions === []): ?>
                <tr><td colspan="6" class="text-center py-8 text-sm text-[#52627A] dark:text-[#B8C7DC]">You have not submitted any assignments yet.</td></tr>
            <?php else: ?>
                <?php foreach ($submissions as $s): ?>
                    <tr>
                        <td class="font-mono text-xs font-semibold"><?= e($s['receipt_reference']) ?></td>
                        <td><strong><?= e($s['course_code']) ?></strong> — <?= e($s['title']) ?><br><span class="text-xs text-[#52627A] dark:text-[#B8C7DC]"><?= e($s['session_code']) ?></span></td>
                        <td class="text-xs whitespace-nowrap"><?= e(format_dt($s['submitted_at'])) ?></td>
                        <td class="text-xs">v<?= (int) $s['version_number'] ?></td>
                        <td><span class="<?= status_badge_class((string) $s['submission_status']) ?>"><?= e(status_label((string) $s['submission_status'])) ?></span></td>
                        <td class="text-right whitespace-nowrap space-x-1">
                            <a href="<?= e(url('student/submissions/receipt.php?id=' . (int) $s['id'])) ?>" class="btn-secondary btn-sm">Receipt</a>
                            <?php if ($s['submission_status'] === SUB_RESULTS_PUBLISHED): ?>
                                <a href="<?= e(url('student/feedback/view.php?id=' . (int) $s['id'])) ?>" class="btn-success btn-sm">Results</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table></div>
</div>
<?php include APP_ROOT . '/includes/footer.php'; ?>
