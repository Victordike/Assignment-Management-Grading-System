<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/config/app.php';

$currentUser = require_role(ROLE_STUDENT);
$id = v_int($_GET['id'] ?? null, 1);
if ($id === null) {
    redirect('student/submissions/index.php');
}

$stmt = db()->prepare(
    'SELECT sub.*, a.title, a.total_marks, c.code AS course_code, c.title AS course_title,
            ses.name AS session_name, s.matric_number, u.full_name AS student_name
     FROM submissions sub
     JOIN assignments a ON a.id = sub.assignment_id
     JOIN courses c ON c.id = a.course_id
     JOIN academic_sessions ses ON ses.id = sub.academic_session_id
     JOIN students s ON s.id = sub.student_id
     JOIN users u ON u.id = s.user_id
     WHERE sub.id = ? AND sub.student_id = ? AND sub.submission_status != "draft"
     LIMIT 1'
);
$stmt->execute([$id, (int) $currentUser['student_id']]);
$rec = $stmt->fetch();
if (!$rec) {
    http_response_code(404);
    flash_set('error', 'Submission receipt not found.');
    redirect('student/submissions/index.php');
}

$vers = db()->prepare('SELECT version_number, receipt_reference, submitted_at FROM submission_versions WHERE submission_id = ? ORDER BY version_number DESC');
$vers->execute([$id]);
$versions = $vers->fetchAll();

$pageTitle = 'Submission Receipt';
$activeNav = 'submissions';
include APP_ROOT . '/includes/header.php';
?>
<div class="max-w-2xl space-y-5">
    <div class="no-print flex justify-between items-center">
        <a href="<?= e(url('student/submissions/index.php')) ?>" class="text-sm text-[#263B60] dark:text-[#D2DCEC] hover:underline">&larr; Back to History</a>
        <button type="button" onclick="window.print()" class="btn-primary btn-sm">Print Receipt</button>
    </div>

    <div class="card p-8 space-y-6">
        <div class="border-b border-slate-200 dark:border-[#34445D] pb-4 flex justify-between items-start gap-4">
            <div>
                <p class="text-xs uppercase tracking-widest text-[#52627A] dark:text-[#B8C7DC]"><?= e(setting('institution_name')) ?></p>
                <h2 class="text-xl font-bold mt-1">Official Submission Receipt</h2>
            </div>
            <span class="badge-success">Recorded</span>
        </div>

        <dl class="grid sm:grid-cols-2 gap-4 text-sm">
            <div><dt class="text-xs text-[#52627A] dark:text-[#B8C7DC]">Unique Receipt Reference</dt><dd class="font-mono font-bold"><?= e($rec['receipt_reference']) ?></dd></div>
            <div><dt class="text-xs text-[#52627A] dark:text-[#B8C7DC]">Server Timestamp (<?= e(setting('display_timezone', 'Africa/Lagos')) ?>)</dt><dd class="font-semibold"><?= e(format_dt((string) $rec['submitted_at'])) ?></dd></div>
            <div><dt class="text-xs text-[#52627A] dark:text-[#B8C7DC]">Student Name</dt><dd class="font-semibold"><?= e($rec['student_name']) ?></dd></div>
            <div><dt class="text-xs text-[#52627A] dark:text-[#B8C7DC]">Matriculation Number</dt><dd class="font-mono font-semibold"><?= e($rec['matric_number']) ?></dd></div>
            <div><dt class="text-xs text-[#52627A] dark:text-[#B8C7DC]">Course</dt><dd class="font-semibold"><?= e($rec['course_code'] . ' — ' . $rec['course_title']) ?></dd></div>
            <div><dt class="text-xs text-[#52627A] dark:text-[#B8C7DC]">Academic Session</dt><dd><?= e($rec['session_name']) ?></dd></div>
            <div class="sm:col-span-2"><dt class="text-xs text-[#52627A] dark:text-[#B8C7DC]">Assignment</dt><dd class="font-semibold"><?= e($rec['title']) ?></dd></div>
            <div><dt class="text-xs text-[#52627A] dark:text-[#B8C7DC]">Submission Status</dt><dd><span class="<?= status_badge_class((string) $rec['submission_status']) ?>"><?= e(status_label((string) $rec['submission_status'])) ?></span></dd></div>
            <div><dt class="text-xs text-[#52627A] dark:text-[#B8C7DC]">Version</dt><dd>v<?= (int) $rec['version_number'] ?></dd></div>
        </dl>

        <?php if ($versions !== []): ?>
            <div class="pt-4 border-t border-slate-200 dark:border-[#34445D]">
                <h3 class="text-xs font-semibold uppercase tracking-wider text-[#52627A] dark:text-[#B8C7DC] mb-2">Previous Submission Versions</h3>
                <ul class="space-y-1 text-xs">
                    <?php foreach ($versions as $v): ?>
                        <li>v<?= (int) $v['version_number'] ?> — <code><?= e($v['receipt_reference']) ?></code> (<?= e(format_dt((string) $v['submitted_at'])) ?>)</li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php include APP_ROOT . '/includes/footer.php'; ?>
