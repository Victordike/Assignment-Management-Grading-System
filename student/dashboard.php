<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/app.php';

$currentUser = require_role(ROLE_STUDENT);
$studentId = (int) $currentUser['student_id'];

$stmt = db()->prepare(
    'SELECT a.*, c.code AS course_code, c.title AS course_title,
            sub.id AS submission_id, sub.submission_status, sub.draft_saved_at, sub.submitted_at,
            sub.receipt_reference, sub.total_final_score, sub.published_at
     FROM course_enrollments ce
     JOIN assignments a ON a.course_id = ce.course_id AND a.academic_session_id = ce.academic_session_id
     JOIN courses c ON c.id = a.course_id
     LEFT JOIN submissions sub ON sub.assignment_id = a.id AND sub.student_id = ?
     WHERE ce.student_id = ? AND ce.status IN ("enrolled", "completed") AND a.status != "draft"
     ORDER BY a.deadline_at ASC'
);
$stmt->execute([$studentId, $studentId]);
$all = $stmt->fetchAll();

$openCount = 0; $draftCount = 0; $submittedCount = 0; $publishedCount = 0;
foreach ($all as $a) {
    $eff = assignment_effective_status($a);
    $st = $a['submission_status'] ?? null;
    if ($st === null && $eff === ASSIGNMENT_OPEN) $openCount++;
    if ($st === SUB_DRAFT) $draftCount++;
    if ($st !== null && $st !== SUB_DRAFT) $submittedCount++;
    if ($st === SUB_RESULTS_PUBLISHED) $publishedCount++;
}

$pageTitle = 'Student Dashboard';
$activeNav = 'dashboard';
include APP_ROOT . '/includes/header.php';
?>
<div class="card p-5 mb-6 flex flex-wrap items-center justify-between gap-3">
    <div>
        <div class="text-xs text-[#52627A] dark:text-[#B8C7DC]">Matriculation Number</div>
        <div class="font-mono font-bold text-base"><?= e($currentUser['matric_number']) ?></div>
    </div>
    <div class="flex gap-2">
        <span class="badge-primary"><?= e($currentUser['current_level']) ?></span>
        <a href="<?= e(url('student/courses/index.php')) ?>" class="btn-secondary btn-sm">My Courses</a>
        <a href="<?= e(url('student/assignments/index.php')) ?>" class="btn-primary btn-sm">View All Assignments</a>
    </div>
</div>

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <div class="card p-4"><p class="text-xs text-[#52627A] dark:text-[#B8C7DC]">Open to Start</p><p class="text-2xl font-bold mt-1"><?= $openCount ?></p></div>
    <div class="card p-4"><p class="text-xs text-[#52627A] dark:text-[#B8C7DC]">Saved Drafts</p><p class="text-2xl font-bold mt-1 text-[#D97706]"><?= $draftCount ?></p></div>
    <div class="card p-4"><p class="text-xs text-[#52627A] dark:text-[#B8C7DC]">Submitted</p><p class="text-2xl font-bold mt-1"><?= $submittedCount ?></p></div>
    <div class="card p-4"><p class="text-xs text-[#52627A] dark:text-[#B8C7DC]">Results Published</p><p class="text-2xl font-bold mt-1 text-[#16A34A]"><?= $publishedCount ?></p></div>
</div>

<div class="card overflow-hidden">
    <div class="px-6 py-4 border-b border-slate-200 dark:border-[#34445D] font-bold text-base">Upcoming &amp; Recent Course Assignments</div>
    <div class="table-wrap"><table class="data-table">
        <thead><tr><th>Course &amp; Assignment</th><th>Deadline (Server)</th><th>My Status</th><th class="text-right">Action</th></tr></thead>
        <tbody>
            <?php if ($all === []): ?>
                <tr><td colspan="4" class="text-center py-8 text-sm text-[#52627A] dark:text-[#B8C7DC]">No assignments available for your enrolled courses yet.</td></tr>
            <?php else: ?>
                <?php foreach (array_slice($all, 0, 10) as $a): ?>
                    <?php
                    $eff = assignment_effective_status($a);
                    $subSt = $a['submission_status'] ?? 'not_started';
                    ?>
                    <tr>
                        <td>
                            <div class="font-semibold"><?= e($a['title']) ?></div>
                            <div class="text-xs text-[#52627A] dark:text-[#B8C7DC]"><?= e($a['course_code']) ?> · <?= format_marks($a['total_marks']) ?> marks</div>
                        </td>
                        <td class="text-xs whitespace-nowrap">
                            <div><?= e(format_dt((string) $a['deadline_at'])) ?></div>
                            <?php if ($eff === ASSIGNMENT_OPEN): ?>
                                <div class="text-[11px] font-semibold text-[#263B60] dark:text-[#D2DCEC]" data-countdown-utc="<?= e($a['deadline_at']) ?>" data-server-utc="<?= e(utc_now()) ?>"></div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($subSt === 'not_started'): ?>
                                <span class="<?= status_badge_class($eff) ?>"><?= $eff === ASSIGNMENT_OPEN ? 'Not Started' : e(ucfirst($eff)) ?></span>
                            <?php else: ?>
                                <span class="<?= status_badge_class((string) $subSt) ?>"><?= e(status_label((string) $subSt)) ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="text-right whitespace-nowrap">
                            <?php if ($subSt === SUB_RESULTS_PUBLISHED): ?>
                                <a href="<?= e(url('student/feedback/view.php?id=' . (int) $a['submission_id'])) ?>" class="btn-success btn-sm">View Result</a>
                            <?php elseif ($subSt !== 'not_started' && $subSt !== SUB_DRAFT): ?>
                                <a href="<?= e(url('student/submissions/receipt.php?id=' . (int) $a['submission_id'])) ?>" class="btn-secondary btn-sm">Receipt</a>
                            <?php else: ?>
                                <a href="<?= e(url('student/assignments/view.php?id=' . (int) $a['id'])) ?>" class="btn-primary btn-sm"><?= $eff === ASSIGNMENT_OPEN ? ($subSt === SUB_DRAFT ? 'Continue Draft' : 'Open') : 'View' ?></a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table></div>
</div>
<?php include APP_ROOT . '/includes/footer.php'; ?>
