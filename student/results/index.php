<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/config/app.php';

$currentUser = require_role(ROLE_STUDENT);
$studentId = (int) $currentUser['student_id'];

// Strictly show ONLY published results (SRS Section 11.6 & 12.1)
$stmt = db()->prepare(
    'SELECT sub.id, sub.total_final_score, sub.published_at, sub.receipt_reference,
            a.title, a.total_marks, c.code AS course_code, c.title AS course_title, ses.code AS session_code
     FROM submissions sub
     JOIN assignments a ON a.id = sub.assignment_id
     JOIN courses c ON c.id = a.course_id
     JOIN academic_sessions ses ON ses.id = sub.academic_session_id
     WHERE sub.student_id = ? AND sub.submission_status = "results_published"
     ORDER BY sub.published_at DESC'
);
$stmt->execute([$studentId]);
$results = $stmt->fetchAll();

$pageTitle = 'Published Results & Feedback';
$activeNav = 'results';
include APP_ROOT . '/includes/header.php';
?>
<div class="card overflow-hidden">
    <div class="table-wrap"><table class="data-table">
        <thead><tr><th>Course &amp; Assignment</th><th>Session</th><th>Score</th><th>Published At</th><th class="text-right">Action</th></tr></thead>
        <tbody>
            <?php if ($results === []): ?>
                <tr><td colspan="5" class="text-center py-8 text-sm text-[#52627A] dark:text-[#B8C7DC]">No published results yet. Marks appear here only after lecturer approval and publication.</td></tr>
            <?php else: ?>
                <?php foreach ($results as $r): ?>
                    <tr>
                        <td><strong><?= e($r['course_code']) ?></strong> — <?= e($r['title']) ?><br><span class="text-xs text-[#52627A] dark:text-[#B8C7DC]"><?= e($r['course_title']) ?></span></td>
                        <td class="text-xs whitespace-nowrap"><?= e($r['session_code']) ?></td>
                        <td class="font-bold text-sm"><?= format_marks($r['total_final_score']) ?> / <?= format_marks($r['total_marks']) ?></td>
                        <td class="text-xs whitespace-nowrap"><?= e(format_dt($r['published_at'])) ?></td>
                        <td class="text-right"><a href="<?= e(url('student/feedback/view.php?id=' . (int) $r['id'])) ?>" class="btn-primary btn-sm">View Feedback</a></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table></div>
</div>
<?php include APP_ROOT . '/includes/footer.php'; ?>
