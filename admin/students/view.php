<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/config/app.php';
require_once APP_ROOT . '/includes/identifier_service.php';

$currentUser = require_role(ROLE_ADMIN);
$id = v_int($_GET['id'] ?? $_POST['id'] ?? null, 1);
if ($id === null) {
    redirect('admin/students/index.php');
}

$stmt = db()->prepare(
    'SELECT s.*, u.full_name, u.email, u.phone, u.status AS user_status,
            d.name AS dept_name, p.name AS prog_name, ses.name AS session_name
     FROM students s
     JOIN users u ON u.id = s.user_id
     JOIN departments d ON d.id = s.department_id
     JOIN programmes p ON p.id = s.programme_id
     JOIN academic_sessions ses ON ses.id = s.academic_session_id
     WHERE s.id = ? LIMIT 1'
);
$stmt->execute([$id]);
$student = $stmt->fetch();
if (!$student) {
    flash_set('error', 'Student not found.');
    redirect('admin/students/index.php');
}

// Handle ND1 -> ND2 Progression preserving all history (SRS Section 5.3)
if (is_post() && ($_POST['action'] ?? '') === 'promote_nd2') {
    csrf_require();
    $newSessionId = v_int($_POST['new_session_id'] ?? null, 1);
    $notes = v_string($_POST['notes'] ?? 'Progressed from ND1 to ND2.', 500);
    if ($student['current_level'] !== LEVEL_ND1 || $newSessionId === null) {
        flash_set('error', 'Only ND1 students can be promoted to ND2 with a target session.');
        redirect('admin/students/view.php?id=' . $id);
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $oldMatric = (string) $student['matric_number'];
        $pdo->prepare('UPDATE students SET current_level = ?, academic_session_id = ?, updated_at = ? WHERE id = ?')
            ->execute([LEVEL_ND2, $newSessionId, utc_now(), $id]);
        $pdo->prepare(
            'INSERT INTO student_level_history (student_id, from_level, to_level, academic_session_id, previous_matric_number, new_matric_number, notes, recorded_by, recorded_at)
             VALUES (?, "ND1", "ND2", ?, ?, ?, ?, ?, ?)'
        )->execute([$id, $newSessionId, $oldMatric, $oldMatric, $notes, (int) $currentUser['id'], utc_now()]);
        $pdo->commit();
        audit_log('student_promoted_nd2', 'student', $id, "Promoted student {$oldMatric} from ND1 to ND2 while preserving all records.");
        flash_set('success', 'Student progressed from ND1 to ND2. Prior enrolments, submissions, grades, and matriculation record are preserved.');
    } catch (Throwable) {
        $pdo->rollBack();
        flash_set('error', 'Could not complete promotion.');
    }
    redirect('admin/students/view.php?id=' . $id);
}

$levelHistory = db()->prepare(
    'SELECT h.*, ses.code AS session_code, u.full_name AS actor_name
     FROM student_level_history h
     JOIN academic_sessions ses ON ses.id = h.academic_session_id
     LEFT JOIN users u ON u.id = h.recorded_by
     WHERE h.student_id = ? ORDER BY h.recorded_at DESC'
);
$levelHistory->execute([$id]);
$levelHistory = $levelHistory->fetchAll();

$enrolments = db()->prepare(
    'SELECT ce.*, c.code AS course_code, c.title AS course_title, ses.code AS session_code
     FROM course_enrollments ce
     JOIN courses c ON c.id = ce.course_id
     JOIN academic_sessions ses ON ses.id = ce.academic_session_id
     WHERE ce.student_id = ? ORDER BY ses.start_date DESC, c.code ASC'
);
$enrolments->execute([$id]);
$enrolments = $enrolments->fetchAll();

$sessions = db()->query('SELECT id, code, name FROM academic_sessions ORDER BY is_current DESC, start_date DESC')->fetchAll();

$pageTitle = 'Student Profile';
$activeNav = 'students';
include APP_ROOT . '/includes/header.php';
?>
<div class="mb-4 flex flex-wrap justify-between gap-2">
    <a href="<?= e(url('admin/students/index.php')) ?>" class="text-sm text-[#263B60] dark:text-[#D2DCEC] hover:underline">&larr; Back to Students</a>
    <a href="<?= e(url('admin/students/edit.php?id=' . $id)) ?>" class="btn-secondary btn-sm">Edit Record</a>
</div>

<div class="grid lg:grid-cols-3 gap-6 mb-6">
    <div class="lg:col-span-2 card p-6 space-y-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 class="text-xl font-bold"><?= e($student['full_name']) ?></h2>
                <p class="text-sm text-[#52627A] dark:text-[#B8C7DC]"><?= e($student['email']) ?></p>
            </div>
            <div class="flex gap-2">
                <span class="badge-primary"><?= e($student['current_level']) ?></span>
                <span class="<?= status_badge_class((string) $student['status']) ?>"><?= e(status_label((string) $student['status'])) ?></span>
            </div>
        </div>
        <dl class="grid sm:grid-cols-2 gap-3 text-sm pt-2 border-t border-slate-100 dark:border-[#34445D]">
            <div><dt class="text-[#52627A] dark:text-[#B8C7DC] text-xs">Matriculation Number</dt><dd class="font-mono font-semibold"><?= e($student['matric_number']) ?></dd></div>
            <div><dt class="text-[#52627A] dark:text-[#B8C7DC] text-xs">Current Session</dt><dd class="font-medium"><?= e($student['session_name']) ?></dd></div>
            <div><dt class="text-[#52627A] dark:text-[#B8C7DC] text-xs">Department</dt><dd class="font-medium"><?= e($student['dept_name']) ?></dd></div>
            <div><dt class="text-[#52627A] dark:text-[#B8C7DC] text-xs">Programme</dt><dd class="font-medium"><?= e($student['prog_name']) ?></dd></div>
        </dl>
    </div>

    <div class="card p-6">
        <h3 class="font-bold text-sm mb-3">Level Progression</h3>
        <?php if ($student['current_level'] === LEVEL_ND1): ?>
            <p class="text-xs text-[#52627A] dark:text-[#B8C7DC] mb-3">Progress this student from ND1 to ND2. All previous submissions, grades, and enrolment history are preserved.</p>
            <form method="post" class="space-y-3" data-confirm="Promote this student from ND1 to ND2?">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="promote_nd2">
                <input type="hidden" name="id" value="<?= $id ?>">
                <select name="new_session_id" required class="form-input py-2 text-xs">
                    <?php foreach ($sessions as $ses): ?><option value="<?= (int) $ses['id'] ?>"><?= e($ses['name']) ?></option><?php endforeach; ?>
                </select>
                <input name="notes" type="text" placeholder="Progression note" class="form-input py-2 text-xs">
                <button type="submit" class="btn-primary btn-sm w-full">Promote to ND2</button>
            </form>
        <?php else: ?>
            <p class="text-xs text-[#52627A] dark:text-[#B8C7DC]">This student is currently in <strong>ND2</strong>.</p>
        <?php endif; ?>
    </div>
</div>

<div class="grid lg:grid-cols-2 gap-6">
    <div class="card overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-200 dark:border-[#34445D] font-bold text-sm">Level History</div>
        <div class="table-wrap"><table class="data-table">
            <thead><tr><th>Transition</th><th>Session</th><th>Notes</th><th>Date</th></tr></thead>
            <tbody>
                <?php foreach ($levelHistory as $h): ?>
                    <tr>
                        <td class="text-xs whitespace-nowrap font-semibold"><?= e($h['from_level'] ?: 'New') ?> &rarr; <?= e($h['to_level']) ?></td>
                        <td class="text-xs"><?= e($h['session_code']) ?></td>
                        <td class="text-xs"><?= e($h['notes'] ?: '—') ?></td>
                        <td class="text-xs whitespace-nowrap"><?= e(format_dt((string) $h['recorded_at'], 'd M Y')) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table></div>
    </div>

    <div class="card overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-200 dark:border-[#34445D] font-bold text-sm">Course Enrolment History</div>
        <div class="table-wrap"><table class="data-table">
            <thead><tr><th>Course</th><th>Session</th><th>Level</th><th>Status</th></tr></thead>
            <tbody>
                <?php if ($enrolments === []): ?>
                    <tr><td colspan="4" class="text-center py-6 text-xs text-[#52627A] dark:text-[#B8C7DC]">No course enrolments recorded yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($enrolments as $en): ?>
                        <tr>
                            <td class="text-xs"><strong><?= e($en['course_code']) ?></strong> — <?= e($en['course_title']) ?></td>
                            <td class="text-xs whitespace-nowrap"><?= e($en['session_code']) ?> (<?= e($en['semester']) ?>)</td>
                            <td class="text-xs"><?= e($en['level_at_enrollment']) ?></td>
                            <td><span class="<?= status_badge_class((string) $en['status']) ?>"><?= e(status_label((string) $en['status'])) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table></div>
    </div>
</div>
<?php include APP_ROOT . '/includes/footer.php'; ?>
