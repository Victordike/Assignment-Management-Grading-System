<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/config/app.php';

$currentUser = require_role(ROLE_ADMIN);
$courses = db()->query('SELECT id, code, title, level, semester, programme_id FROM courses WHERE status = "active" ORDER BY level, code')->fetchAll();
$sessions = db()->query('SELECT id, code, name FROM academic_sessions ORDER BY is_current DESC, start_date DESC')->fetchAll();
$students = db()->query('SELECT s.id, s.matric_number, s.current_level, u.full_name FROM students s JOIN users u ON u.id = s.user_id WHERE s.status = "active" ORDER BY s.matric_number')->fetchAll();
$programmes = db()->query('SELECT id, code, name FROM programmes WHERE status = "active" ORDER BY name')->fetchAll();

if (is_post()) {
    csrf_require();
    $action = (string) ($_POST['action'] ?? 'single');

    if ($action === 'single') {
        $studentId = v_int($_POST['student_id'] ?? null, 1);
        $courseId = v_int($_POST['course_id'] ?? null, 1);
        $sessionId = v_int($_POST['academic_session_id'] ?? null, 1);
        $semester = in_array($_POST['semester'] ?? 'First', ALL_SEMESTERS, true) ? (string) $_POST['semester'] : 'First';
        if ($studentId && $courseId && $sessionId) {
            $lvlStmt = db()->prepare('SELECT current_level FROM students WHERE id = ? LIMIT 1');
            $lvlStmt->execute([$studentId]);
            $lvl = (string) $lvlStmt->fetchColumn();
            db()->prepare(
                'INSERT INTO course_enrollments (student_id, course_id, academic_session_id, semester, level_at_enrollment, status, enrolled_by, enrolled_at)
                 VALUES (?, ?, ?, ?, ?, "enrolled", ?, ?)
                 ON DUPLICATE KEY UPDATE status = "enrolled"'
            )->execute([$studentId, $courseId, $sessionId, $semester, $lvl, (int) $currentUser['id'], utc_now()]);
            audit_log('student_enrolled', 'course_enrollment', $courseId, "Enrolled student #{$studentId} into course #{$courseId}.");
            flash_set('success', 'Student enrolled in course.');
        }
        redirect('admin/enrolments/index.php');
    } elseif ($action === 'bulk') {
        $courseId = v_int($_POST['course_id'] ?? null, 1);
        $progId = v_int($_POST['programme_id'] ?? null, 1);
        $level = strtoupper(v_string($_POST['level'] ?? '', 5));
        $sessionId = v_int($_POST['academic_session_id'] ?? null, 1);
        $semester = in_array($_POST['semester'] ?? 'First', ALL_SEMESTERS, true) ? (string) $_POST['semester'] : 'First';
        if ($courseId && $progId && in_array($level, ALL_LEVELS, true) && $sessionId) {
            $stStmt = db()->prepare('SELECT id FROM students WHERE programme_id = ? AND current_level = ? AND status = "active"');
            $stStmt->execute([$progId, $level]);
            $ins = db()->prepare(
                'INSERT INTO course_enrollments (student_id, course_id, academic_session_id, semester, level_at_enrollment, status, enrolled_by, enrolled_at)
                 VALUES (?, ?, ?, ?, ?, "enrolled", ?, ?)
                 ON DUPLICATE KEY UPDATE status = "enrolled"'
            );
            $count = 0;
            $now = utc_now();
            foreach ($stStmt->fetchAll(PDO::FETCH_COLUMN) as $sid) {
                $ins->execute([(int) $sid, $courseId, $sessionId, $semester, $level, (int) $currentUser['id'], $now]);
                $count++;
            }
            audit_log('bulk_enrollment', 'course', $courseId, "Bulk enrolled {$level} students of programme #{$progId} into course #{$courseId}.");
            flash_set('success', "Batch enrolment completed for {$count} student(s). Existing enrolments were reactivated.");
        }
        redirect('admin/enrolments/index.php');
    } elseif ($action === 'drop' || $action === 'restore') {
        $enrolmentId = v_int($_POST['enrolment_id'] ?? null, 1);
        if ($enrolmentId) {
            $newStatus = $action === 'drop' ? 'dropped' : 'enrolled';
            db()->prepare('UPDATE course_enrollments SET status = ? WHERE id = ?')->execute([$newStatus, $enrolmentId]);
            audit_log('enrollment_status_changed', 'course_enrollment', $enrolmentId, "Enrolment #{$enrolmentId} set to {$newStatus}.");
            flash_set($action === 'drop' ? 'warning' : 'success', $action === 'drop' ? 'Student removed from the course.' : 'Enrolment reactivated.');
        }
        redirect('admin/enrolments/index.php');
    }
}

$q = v_string($_GET['q'] ?? '', 100);
$courseFilter = v_int($_GET['course_id'] ?? null, 1);
$sessionFilter = v_int($_GET['session_id'] ?? null, 1);
$statusFilter = v_string($_GET['status'] ?? '', 20);
if (!in_array($statusFilter, ['enrolled', 'dropped', 'completed'], true)) {
    $statusFilter = '';
}
$page = max(1, (int) ($_GET['page'] ?? 1));

$where = [];
$params = [];
if ($q !== '') {
    $where[] = '(s.matric_number LIKE ? OR u.full_name LIKE ?)';
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
}
if ($courseFilter !== null) {
    $where[] = 'ce.course_id = ?';
    $params[] = $courseFilter;
}
if ($sessionFilter !== null) {
    $where[] = 'ce.academic_session_id = ?';
    $params[] = $sessionFilter;
}
if ($statusFilter !== '') {
    $where[] = 'ce.status = ?';
    $params[] = $statusFilter;
}
$whereSql = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';

$cnt = db()->prepare(
    "SELECT COUNT(*) FROM course_enrollments ce
     JOIN students s ON s.id = ce.student_id
     JOIN users u ON u.id = s.user_id
     JOIN courses c ON c.id = ce.course_id
     {$whereSql}"
);
$cnt->execute($params);
$total = (int) $cnt->fetchColumn();
$meta = paginate_meta($total, $page, 25);

$stmt = db()->prepare(
    "SELECT ce.*, s.matric_number, u.full_name AS student_name, c.code AS course_code, c.title AS course_title, ses.code AS session_code
     FROM course_enrollments ce
     JOIN students s ON s.id = ce.student_id
     JOIN users u ON u.id = s.user_id
     JOIN courses c ON c.id = ce.course_id
     JOIN academic_sessions ses ON ses.id = ce.academic_session_id
     {$whereSql}
     ORDER BY ce.enrolled_at DESC LIMIT ? OFFSET ?"
);
$i = 1;
foreach ($params as $p) {
    $stmt->bindValue($i++, $p);
}
$stmt->bindValue($i++, $meta['per_page'], PDO::PARAM_INT);
$stmt->bindValue($i, $meta['offset'], PDO::PARAM_INT);
$stmt->execute();
$enrolments = $stmt->fetchAll();

$stats = db()->query(
    "SELECT COALESCE(SUM(status = 'enrolled'), 0) AS active,
            COUNT(DISTINCT CASE WHEN status = 'enrolled' THEN course_id END) AS courses,
            COUNT(DISTINCT CASE WHEN status = 'enrolled' THEN student_id END) AS students
     FROM course_enrollments"
)->fetch();

$filterQuery = array_filter([
    'q' => $q,
    'course_id' => $courseFilter,
    'session_id' => $sessionFilter,
    'status' => $statusFilter,
], static fn ($v): bool => $v !== null && $v !== '');

$pageTitle = 'Course Enrolments';
$activeNav = 'enrolments';
include APP_ROOT . '/includes/header.php';
?>
<div class="flex flex-wrap items-end justify-between gap-3 mb-5">
    <div>
        <h1 class="text-xl font-bold">Course Enrolments</h1>
        <p class="text-xs text-[#52627A] dark:text-[#B8C7DC] mt-1">
            <strong><?= (int) $stats['active'] ?></strong> active enrolments · <strong><?= (int) $stats['courses'] ?></strong> courses · <strong><?= (int) $stats['students'] ?></strong> students
        </p>
    </div>
    <a href="#enrolments-list" class="btn-secondary btn-sm">View Enrolments</a>
</div>

<div class="card p-4 sm:p-5 mb-5" data-tab-group>
    <div class="inline-flex rounded-lg bg-slate-100 dark:bg-[#172743] p-1 gap-1 mb-4" role="tablist" aria-label="Enrolment mode">
        <button type="button" role="tab" data-tab-target="single" aria-selected="true" class="amgs-tab">Single Student</button>
        <button type="button" role="tab" data-tab-target="batch" aria-selected="false" class="amgs-tab">Batch by Programme &amp; Level</button>
    </div>

    <div data-tab-panel="single" role="tabpanel">
        <form method="post" class="flex flex-wrap items-end gap-3">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="single">
            <div class="flex-[2] min-w-[220px]">
                <label class="form-label text-xs">Student *</label>
                <select name="student_id" required class="form-input py-2">
                    <option value="">Select student…</option>
                    <?php foreach ($students as $st): ?><option value="<?= (int) $st['id'] ?>"><?= e($st['matric_number'] . ' — ' . $st['full_name']) ?> (<?= e($st['current_level']) ?>)</option><?php endforeach; ?>
                </select>
            </div>
            <div class="flex-[2] min-w-[220px]">
                <label class="form-label text-xs">Course *</label>
                <select name="course_id" required class="form-input py-2">
                    <?php foreach ($courses as $c): ?><option value="<?= (int) $c['id'] ?>"><?= e($c['code'] . ' — ' . $c['title']) ?> (<?= e($c['level']) ?>)</option><?php endforeach; ?>
                </select>
            </div>
            <div class="w-28">
                <label class="form-label text-xs">Session *</label>
                <select name="academic_session_id" class="form-input py-2"><?php foreach ($sessions as $s): ?><option value="<?= (int) $s['id'] ?>"><?= e($s['code']) ?></option><?php endforeach; ?></select>
            </div>
            <div class="w-28">
                <label class="form-label text-xs">Semester</label>
                <select name="semester" class="form-input py-2"><option value="First">First</option><option value="Second">Second</option></select>
            </div>
            <button type="submit" class="btn-primary">Enrol Student</button>
        </form>
    </div>

    <div data-tab-panel="batch" role="tabpanel" class="hidden">
        <form method="post" class="flex flex-wrap items-end gap-3">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="bulk">
            <div class="flex-[2] min-w-[200px]">
                <label class="form-label text-xs">Programme *</label>
                <select name="programme_id" class="form-input py-2"><?php foreach ($programmes as $p): ?><option value="<?= (int) $p['id'] ?>"><?= e($p['code'] . ' — ' . $p['name']) ?></option><?php endforeach; ?></select>
            </div>
            <div class="w-24">
                <label class="form-label text-xs">Level *</label>
                <select name="level" class="form-input py-2"><option value="ND1">ND1</option><option value="ND2">ND2</option></select>
            </div>
            <div class="flex-[2] min-w-[200px]">
                <label class="form-label text-xs">Course *</label>
                <select name="course_id" class="form-input py-2"><?php foreach ($courses as $c): ?><option value="<?= (int) $c['id'] ?>"><?= e($c['code'] . ' — ' . $c['title']) ?> (<?= e($c['level']) ?>)</option><?php endforeach; ?></select>
            </div>
            <div class="w-28">
                <label class="form-label text-xs">Session *</label>
                <select name="academic_session_id" class="form-input py-2"><?php foreach ($sessions as $s): ?><option value="<?= (int) $s['id'] ?>"><?= e($s['code']) ?></option><?php endforeach; ?></select>
            </div>
            <div class="w-28">
                <label class="form-label text-xs">Semester</label>
                <select name="semester" class="form-input py-2"><option value="First">First</option><option value="Second">Second</option></select>
            </div>
            <button type="submit" class="btn-primary">Batch Enrol Students</button>
        </form>
        <p class="form-help mt-2">Adds every active student of the selected programme and level to the course. Existing enrolments are reactivated.</p>
    </div>
</div>

<div id="enrolments-list" class="card overflow-hidden">
    <form method="get" class="px-4 sm:px-5 py-3 border-b border-slate-200 dark:border-[#34445D] flex flex-wrap items-end gap-2">
        <div class="flex-1 min-w-[180px]">
            <label class="form-label text-xs">Search matric number or name</label>
            <input name="q" value="<?= e($q) ?>" placeholder="Search students…" class="form-input py-2 text-sm">
        </div>
        <div class="w-44">
            <label class="form-label text-xs">Course</label>
            <select name="course_id" class="form-input py-2 text-sm">
                <option value="">All courses</option>
                <?php foreach ($courses as $c): ?><option value="<?= (int) $c['id'] ?>" <?= $courseFilter === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['code']) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="w-32">
            <label class="form-label text-xs">Session</label>
            <select name="session_id" class="form-input py-2 text-sm">
                <option value="">All sessions</option>
                <?php foreach ($sessions as $s): ?><option value="<?= (int) $s['id'] ?>" <?= $sessionFilter === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['code']) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="w-32">
            <label class="form-label text-xs">Status</label>
            <select name="status" class="form-input py-2 text-sm">
                <option value="">All statuses</option>
                <?php foreach (['enrolled', 'dropped', 'completed'] as $stt): ?><option value="<?= $stt ?>" <?= $statusFilter === $stt ? 'selected' : '' ?>><?= e(status_label($stt)) ?></option><?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="btn-primary btn-sm py-2">Filter</button>
        <?php if ($filterQuery !== []): ?><a href="<?= e(url('admin/enrolments/index.php')) ?>" class="btn-secondary btn-sm py-2">Reset</a><?php endif; ?>
    </form>
    <div class="table-wrap"><table class="data-table">
        <thead><tr><th>Student</th><th>Course</th><th>Session / Sem</th><th>Level</th><th>Status</th><th class="text-right">Action</th></tr></thead>
        <tbody>
            <?php if ($enrolments === []): ?>
                <tr><td colspan="6" class="text-center py-8 text-[#52627A] dark:text-[#B8C7DC]">No enrolments match these filters.</td></tr>
            <?php else: ?>
                <?php foreach ($enrolments as $en): ?>
                    <tr>
                        <td>
                            <div class="text-xs font-semibold"><?= e($en['student_name']) ?></div>
                            <div class="text-xs font-mono text-[#52627A] dark:text-[#B8C7DC]"><?= e($en['matric_number']) ?></div>
                        </td>
                        <td class="text-xs"><strong><?= e($en['course_code']) ?></strong> — <?= e($en['course_title']) ?></td>
                        <td class="text-xs whitespace-nowrap"><?= e($en['session_code']) ?> (<?= e($en['semester']) ?>)</td>
                        <td><span class="badge-primary"><?= e($en['level_at_enrollment']) ?></span></td>
                        <td><span class="<?= status_badge_class((string) $en['status']) ?>"><?= e(status_label((string) $en['status'])) ?></span></td>
                        <td class="text-right whitespace-nowrap">
                            <?php if ($en['status'] === 'enrolled'): ?>
                                <form method="post" class="inline" data-confirm="Remove this student from the course? The enrolment will be marked as dropped.">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="enrolment_id" value="<?= (int) $en['id'] ?>">
                                    <input type="hidden" name="action" value="drop">
                                    <button type="submit" class="btn-danger btn-sm">Drop</button>
                                </form>
                            <?php else: ?>
                                <form method="post" class="inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="enrolment_id" value="<?= (int) $en['id'] ?>">
                                    <input type="hidden" name="action" value="restore">
                                    <button type="submit" class="btn-secondary btn-sm">Restore</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table></div>
    <div class="px-5 pb-4"><?= render_pagination($meta, 'admin/enrolments/index.php', $filterQuery) ?></div>
</div>
<?php include APP_ROOT . '/includes/footer.php'; ?>
