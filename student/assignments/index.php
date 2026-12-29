<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/config/app.php';

$currentUser = require_role(ROLE_STUDENT);
$studentId = (int) $currentUser['student_id'];

$stmt = db()->prepare(
    'SELECT a.*, c.code AS course_code, c.title AS course_title, ses.code AS session_code,
            sub.id AS submission_id, sub.submission_status, sub.draft_saved_at, sub.submitted_at
     FROM course_enrollments ce
     JOIN assignments a ON a.course_id = ce.course_id AND a.academic_session_id = ce.academic_session_id
     JOIN courses c ON c.id = a.course_id
     JOIN academic_sessions ses ON ses.id = a.academic_session_id
     LEFT JOIN submissions sub ON sub.assignment_id = a.id AND sub.student_id = ?
     WHERE ce.student_id = ? AND ce.status IN ("enrolled", "completed") AND a.status != "draft"
     ORDER BY a.deadline_at DESC'
);
$stmt->execute([$studentId, $studentId]);
$assignments = $stmt->fetchAll();

$pageTitle = 'My Assignments';
$activeNav = 'assignments';
include APP_ROOT . '/includes/header.php';
?>
<div class="card overflow-hidden">
    <div class="table-wrap"><table class="data-table">
        <thead><tr><th>Course &amp; Title</th><th>Opens</th><th>Strict Deadline</th><th>Marks</th><th>Status</th><th class="text-right">Action</th></tr></thead>
        <tbody>
            <?php if ($assignments === []): ?>
                <tr><td colspan="6" class="text-center py-8 text-sm text-[#52627A] dark:text-[#B8C7DC]">You have no assignments in enrolled courses.</td></tr>
            <?php else: ?>
                <?php foreach ($assignments as $a): ?>
                    <?php $eff = assignment_effective_status($a); $subSt = $a['submission_status'] ?? null; ?>
                    <tr>
                        <td>
                            <div class="font-semibold"><?= e($a['title']) ?></div>
                            <div class="text-xs text-[#52627A] dark:text-[#B8C7DC]"><?= e($a['course_code']) ?> — <?= e($a['course_title']) ?> (<?= e($a['session_code']) ?>)</div>
                        </td>
                        <td class="text-xs whitespace-nowrap"><?= e(format_dt((string) $a['opens_at'], 'd M Y, H:i')) ?></td>
                        <td class="text-xs whitespace-nowrap font-semibold"><?= e(format_dt((string) $a['deadline_at'], 'd M Y, H:i')) ?></td>
                        <td class="text-xs font-semibold"><?= format_marks($a['total_marks']) ?></td>
                        <td>
                            <?php if ($subSt): ?>
                                <span class="<?= status_badge_class((string) $subSt) ?>"><?= e(status_label((string) $subSt)) ?></span>
                            <?php else: ?>
                                <span class="<?= status_badge_class($eff) ?>"><?= e(ucfirst($eff)) ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="text-right whitespace-nowrap">
                            <a href="<?= e(url('student/assignments/view.php?id=' . (int) $a['id'])) ?>" class="btn-primary btn-sm">Open Workspace</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table></div>
</div>
<?php include APP_ROOT . '/includes/footer.php'; ?>
