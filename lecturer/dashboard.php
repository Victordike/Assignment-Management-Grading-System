<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/app.php';

$currentUser = require_role(ROLE_LECTURER);
$lecturerId = (int) $currentUser['lecturer_id'];

$coursesStmt = db()->prepare(
    'SELECT c.id, lc.id AS lecturer_course_id, c.code, c.title, c.level, lc.semester, s.code AS session_code,
            (SELECT COUNT(*) FROM course_enrollments ce WHERE ce.course_id = c.id AND ce.academic_session_id = lc.academic_session_id AND ce.status = "enrolled") AS enrolled_count
     FROM lecturer_courses lc
     JOIN courses c ON c.id = lc.course_id
     JOIN academic_sessions s ON s.id = lc.academic_session_id
     WHERE lc.lecturer_id = ? AND lc.status = "active"
     ORDER BY s.start_date DESC, c.code ASC'
);
$coursesStmt->execute([$lecturerId]);
$myCourses = $coursesStmt->fetchAll();

$assignmentsStmt = db()->prepare(
    'SELECT a.*, c.code AS course_code,
            (SELECT COUNT(*) FROM submissions sub WHERE sub.assignment_id = a.id AND sub.submission_status != "draft") AS submitted_count,
            (SELECT COUNT(*) FROM submissions sub WHERE sub.assignment_id = a.id AND sub.submission_status IN ("awaiting_grading", "grading_in_progress")) AS pending_grading
     FROM assignments a
     JOIN courses c ON c.id = a.course_id
     WHERE a.lecturer_id = ?
     ORDER BY a.deadline_at DESC LIMIT 8'
);
$assignmentsStmt->execute([$lecturerId]);
$myAssignments = $assignmentsStmt->fetchAll();

$pendingTotal = 0;
$submittedTotal = 0;
foreach ($myAssignments as $a) {
    $pendingTotal += (int) $a['pending_grading'];
    $submittedTotal += (int) $a['submitted_count'];
}

$pageTitle = 'Lecturer Dashboard';
$activeNav = 'dashboard';
include APP_ROOT . '/includes/header.php';
?>
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <div class="card p-4"><p class="text-xs text-[#52627A] dark:text-[#B8C7DC]">Assigned Courses</p><p class="text-2xl font-bold mt-1"><?= count($myCourses) ?></p></div>
    <div class="card p-4"><p class="text-xs text-[#52627A] dark:text-[#B8C7DC]">Assignments</p><p class="text-2xl font-bold mt-1"><?= count($myAssignments) ?></p></div>
    <div class="card p-4"><p class="text-xs text-[#52627A] dark:text-[#B8C7DC]">Submissions Received</p><p class="text-2xl font-bold mt-1"><?= $submittedTotal ?></p></div>
    <div class="card p-4"><p class="text-xs text-[#52627A] dark:text-[#B8C7DC]">Pending Review</p><p class="text-2xl font-bold mt-1 text-[#D97706]"><?= $pendingTotal ?></p></div>
</div>

<div class="grid lg:grid-cols-3 gap-6">
    <div class="lg:col-span-2 card overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-200 dark:border-[#34445D] flex items-center justify-between">
            <h2 class="font-bold text-base">Recent Assignments</h2>
            <a href="<?= e(url('lecturer/assignments/create.php')) ?>" class="btn-primary btn-sm">+ New Assignment</a>
        </div>
        <div class="table-wrap"><table class="data-table">
            <thead><tr><th>Course &amp; Title</th><th>Deadline</th><th>Status</th><th>Submitted</th><th class="text-right">Action</th></tr></thead>
            <tbody>
                <?php if ($myAssignments === []): ?>
                    <tr><td colspan="5" class="text-center py-8 text-sm text-[#52627A] dark:text-[#B8C7DC]">You have not created any assignments yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($myAssignments as $a): ?>
                        <?php $eff = assignment_effective_status($a); ?>
                        <tr>
                            <td>
                                <div class="font-semibold"><?= e($a['title']) ?></div>
                                <div class="text-xs text-[#52627A] dark:text-[#B8C7DC]"><?= e($a['course_code']) ?> · <?= format_marks($a['total_marks']) ?> marks</div>
                            </td>
                            <td class="text-xs whitespace-nowrap"><?= e(format_dt((string) $a['deadline_at'], 'd M Y, H:i')) ?></td>
                            <td><span class="<?= status_badge_class($eff) ?>"><?= e(ucfirst($eff)) ?></span></td>
                            <td class="text-xs"><?= (int) $a['submitted_count'] ?> <?php if ((int) $a['pending_grading'] > 0): ?><span class="text-[#D97706]">(<?= (int) $a['pending_grading'] ?> due)</span><?php endif; ?></td>
                            <td class="text-right whitespace-nowrap">
                                <a href="<?= e(url('lecturer/assignments/questions.php?id=' . (int) $a['id'])) ?>" class="btn-secondary btn-sm">Manage</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table></div>
    </div>

    <div class="card p-6">
        <h2 class="font-bold text-base mb-4">My Assigned Courses</h2>
        <?php if ($myCourses === []): ?>
            <p class="text-sm text-[#52627A] dark:text-[#B8C7DC]">No courses are currently assigned to you. Contact the administrator.</p>
        <?php else: ?>
            <ul class="space-y-2.5">
                <?php foreach ($myCourses as $c): ?>
                    <li class="card-muted p-3.5">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-mono text-xs font-bold"><?= e($c['code']) ?></span>
                            <span class="badge-primary"><?= e($c['level']) ?></span>
                        </div>
                        <div class="text-sm font-semibold mt-1"><?= e($c['title']) ?></div>
                        <div class="text-xs text-[#52627A] dark:text-[#B8C7DC] mt-0.5"><?= e($c['session_code']) ?> · <?= e($c['semester']) ?> · <?= (int) $c['enrolled_count'] ?> student(s)</div>
                        <div class="mt-2">
                            <a href="<?= e(url('lecturer/ca/index.php?offering=' . (int) $c['lecturer_course_id'])) ?>" class="btn-secondary btn-sm">CA Gradebook</a>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
</div>
<?php include APP_ROOT . '/includes/footer.php'; ?>
