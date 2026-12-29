<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/config/app.php';

$currentUser = require_role(ROLE_LECTURER);
$lecturerId = (int) $currentUser['lecturer_id'];

$stmt = db()->prepare(
    'SELECT sub.*, a.title, a.total_marks, c.code AS course_code,
            s.matric_number, u.full_name AS student_name
     FROM submissions sub
     JOIN assignments a ON a.id = sub.assignment_id
     JOIN courses c ON c.id = a.course_id
     JOIN students s ON s.id = sub.student_id
     JOIN users u ON u.id = s.user_id
     WHERE a.lecturer_id = ? AND sub.submission_status IN ("awaiting_grading", "grading_in_progress", "awaiting_approval")
     ORDER BY sub.submitted_at ASC'
);
$stmt->execute([$lecturerId]);
$queue = $stmt->fetchAll();

$pageTitle = 'Grading Queue';
$activeNav = 'grading';
include APP_ROOT . '/includes/header.php';
?>
<div class="card overflow-hidden">
    <div class="px-6 py-4 border-b border-slate-200 dark:border-[#34445D] text-sm text-[#52627A] dark:text-[#B8C7DC]">
        Submissions awaiting manual review, mark adjustment, or lecturer approval before publication.
    </div>
    <div class="table-wrap"><table class="data-table">
        <thead><tr><th>Student</th><th>Assignment</th><th>Submitted</th><th>Current Score</th><th>Status</th><th class="text-right">Action</th></tr></thead>
        <tbody>
            <?php if ($queue === []): ?>
                <tr><td colspan="6" class="text-center py-8 text-sm text-[#52627A] dark:text-[#B8C7DC]">All caught up! No submissions are pending review.</td></tr>
            <?php else: ?>
                <?php foreach ($queue as $q): ?>
                    <tr>
                        <td><strong><?= e($q['student_name']) ?></strong><br><span class="text-xs font-mono text-[#52627A] dark:text-[#B8C7DC]"><?= e($q['matric_number']) ?></span></td>
                        <td class="text-xs"><strong><?= e($q['course_code']) ?></strong> — <?= e($q['title']) ?></td>
                        <td class="text-xs whitespace-nowrap"><?= e(format_dt($q['submitted_at'], 'd M Y, H:i')) ?></td>
                        <td class="text-xs font-semibold"><?= format_marks($q['total_final_score']) ?> / <?= format_marks($q['total_marks']) ?></td>
                        <td><span class="<?= status_badge_class((string) $q['submission_status']) ?>"><?= e(status_label((string) $q['submission_status'])) ?></span></td>
                        <td class="text-right"><a href="<?= e(url('lecturer/grading/grade.php?id=' . (int) $q['id'])) ?>" class="btn-primary btn-sm">Grade Now</a></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table></div>
</div>
<?php include APP_ROOT . '/includes/footer.php'; ?>
