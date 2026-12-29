<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/config/app.php';

$currentUser = require_role(ROLE_ADMIN);
$report = v_string($_GET['report'] ?? 'students', 40);
$level = strtoupper(v_string($_GET['level'] ?? '', 5));
$deptFilter = v_int($_GET['department_id'] ?? null, 1);
$progFilter = v_int($_GET['programme_id'] ?? null, 1);
$sessionFilter = v_int($_GET['academic_session_id'] ?? null, 1);
$statusFilter = v_string($_GET['status'] ?? '', 20);
$export = (($_GET['export'] ?? '') === 'csv');

$rows = [];
$headers = [];
$title = 'Students Report';

$studentStatuses = ['active', 'graduated', 'deferred', 'withdrawn', 'suspended'];

if ($report === 'lecturers') {
    $title = 'Lecturers Report';
    $headers = ['Staff ID', 'Full Name', 'Email', 'Department', 'Status'];
    $rows = db()->query(
        'SELECT l.staff_id, u.full_name, u.email, d.name, l.status
         FROM lecturers l JOIN users u ON u.id = l.user_id JOIN departments d ON d.id = l.department_id
         ORDER BY l.staff_id'
    )->fetchAll(PDO::FETCH_NUM);
} elseif ($report === 'enrolments') {
    $title = 'Course Enrolments Report';
    $headers = ['Matric No', 'Student', 'Course Code', 'Course Title', 'Session', 'Semester', 'Level', 'Status'];
    $rows = db()->query(
        'SELECT s.matric_number, u.full_name, c.code, c.title, ses.code, ce.semester, ce.level_at_enrollment, ce.status
         FROM course_enrollments ce
         JOIN students s ON s.id = ce.student_id
         JOIN users u ON u.id = s.user_id
         JOIN courses c ON c.id = ce.course_id
         JOIN academic_sessions ses ON ses.id = ce.academic_session_id
         ORDER BY ses.start_date DESC, c.code, s.matric_number'
    )->fetchAll(PDO::FETCH_NUM);
} elseif ($report === 'assignments') {
    $title = 'Assignments & Results Overview';
    $headers = ['Course', 'Assignment', 'Lecturer', 'Session', 'Opens (UTC)', 'Deadline (UTC)', 'Total Marks', 'Status', 'Enrolled', 'Submitted', 'Published', 'Average Score'];
    $rows = db()->query(
        'SELECT c.code, a.title, u.full_name, ses.code, a.opens_at, a.deadline_at, a.total_marks, a.status,
                (SELECT COUNT(*) FROM course_enrollments ce WHERE ce.course_id = a.course_id AND ce.academic_session_id = a.academic_session_id AND ce.status = "enrolled") AS enrolled,
                (SELECT COUNT(*) FROM submissions sub WHERE sub.assignment_id = a.id AND sub.submission_status != "draft") AS submitted,
                (SELECT COUNT(*) FROM submissions sub WHERE sub.assignment_id = a.id AND sub.submission_status = "results_published") AS published,
                (SELECT ROUND(AVG(sub.total_final_score), 2) FROM submissions sub WHERE sub.assignment_id = a.id AND sub.submission_status = "results_published") AS avg_score
         FROM assignments a
         JOIN courses c ON c.id = a.course_id
         JOIN lecturers l ON l.id = a.lecturer_id
         JOIN users u ON u.id = l.user_id
         JOIN academic_sessions ses ON ses.id = a.academic_session_id
         ORDER BY a.deadline_at DESC'
    )->fetchAll(PDO::FETCH_NUM);
} elseif ($report === 'activity') {
    $title = 'System Activity Summary';
    $headers = ['Action', 'Total Events', 'Last Occurred (UTC)'];
    $rows = db()->query(
        'SELECT action, COUNT(*) AS total_events, MAX(created_at) AS last_at
         FROM activity_logs
         GROUP BY action
         ORDER BY total_events DESC, action ASC'
    )->fetchAll(PDO::FETCH_NUM);
} elseif ($report === 'imports') {
    $title = 'CSV Import Summary Report';
    $headers = ['Type', 'Filename', 'Total', 'Success', 'Duplicates', 'Invalid', 'Failed', 'Status', 'Date (UTC)'];
    $rows = db()->query(
        'SELECT import_type, original_filename, total_rows, success_count, duplicate_count, invalid_count, failed_count, status, created_at
         FROM user_import_logs ORDER BY created_at DESC'
    )->fetchAll(PDO::FETCH_NUM);
} else {
    $report = 'students';
    $title = 'Students Report';
    $headers = ['Matric No', 'Full Name', 'Email', 'Level', 'Department', 'Programme', 'Session', 'Status'];
    $sql = 'SELECT s.matric_number, u.full_name, u.email, s.current_level, d.name, p.code, ses.code, s.status
            FROM students s
            JOIN users u ON u.id = s.user_id
            JOIN departments d ON d.id = s.department_id
            JOIN programmes p ON p.id = s.programme_id
            JOIN academic_sessions ses ON ses.id = s.academic_session_id';
    $where = [];
    $params = [];
    if (in_array($level, ALL_LEVELS, true)) {
        $where[] = 's.current_level = ?';
        $params[] = $level;
    }
    if ($deptFilter !== null) {
        $where[] = 's.department_id = ?';
        $params[] = $deptFilter;
    }
    if ($progFilter !== null) {
        $where[] = 's.programme_id = ?';
        $params[] = $progFilter;
    }
    if ($sessionFilter !== null) {
        $where[] = 's.academic_session_id = ?';
        $params[] = $sessionFilter;
    }
    if (in_array($statusFilter, $studentStatuses, true)) {
        $where[] = 's.status = ?';
        $params[] = $statusFilter;
    }
    if ($where !== []) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY s.current_level, s.matric_number';
    $st = db()->prepare($sql);
    $st->execute($params);
    $rows = $st->fetchAll(PDO::FETCH_NUM);
}

$filterParams = array_filter([
    'report'              => $report,
    'level'               => $report === 'students' ? $level : '',
    'department_id'       => $report === 'students' ? $deptFilter : null,
    'programme_id'        => $report === 'students' ? $progFilter : null,
    'academic_session_id' => $report === 'students' ? $sessionFilter : null,
    'status'              => $report === 'students' ? $statusFilter : '',
], static fn ($v) => $v !== null && $v !== '');

if ($export) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="amgs_' . $report . '_' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'wb');
    fputcsv($out, $headers);
    foreach ($rows as $row) {
        fputcsv($out, array_map('csv_safe', $row));
    }
    fclose($out);
    audit_log('report_exported', 'report', $report, "Exported CSV report: {$report}.");
    exit;
}

$departments = db()->query('SELECT id, name FROM departments ORDER BY name')->fetchAll();
$programmes = db()->query('SELECT p.id, p.code, p.name, d.code AS dept_code FROM programmes p JOIN departments d ON d.id = p.department_id ORDER BY p.name')->fetchAll();
$sessions = db()->query('SELECT id, code, name FROM academic_sessions ORDER BY is_current DESC, start_date DESC')->fetchAll();

$pageTitle = 'Reports & Analytics';
$activeNav = 'reports';
include APP_ROOT . '/includes/header.php';
?>
<div class="no-print flex flex-wrap items-center justify-between gap-3 mb-5">
    <div class="flex flex-wrap gap-2">
        <?php foreach ([
            'students' => 'Students',
            'lecturers' => 'Lecturers',
            'enrolments' => 'Enrolments',
            'assignments' => 'Assignments & Results',
            'activity' => 'System Activity',
            'imports' => 'CSV Imports',
        ] as $k => $lbl): ?>
            <a href="<?= e(url('admin/reports/index.php?report=' . $k)) ?>" class="<?= $report === $k ? 'btn-primary btn-sm' : 'btn-secondary btn-sm' ?>"><?= e($lbl) ?></a>
        <?php endforeach; ?>
        <?php if ($report === 'students'): ?>
            <a href="<?= e(url('admin/reports/index.php?report=students&level=ND1')) ?>" class="<?= $level === 'ND1' ? 'btn-primary btn-sm' : 'btn-secondary btn-sm' ?>">ND1</a>
            <a href="<?= e(url('admin/reports/index.php?report=students&level=ND2')) ?>" class="<?= $level === 'ND2' ? 'btn-primary btn-sm' : 'btn-secondary btn-sm' ?>">ND2</a>
        <?php endif; ?>
    </div>
    <div class="flex gap-2">
        <a href="<?= e(url('admin/reports/index.php?' . http_build_query(array_merge($filterParams, ['export' => 'csv'])))) ?>" class="btn-secondary btn-sm">Export CSV</a>
        <button type="button" onclick="window.print()" class="btn-primary btn-sm">Print Report</button>
    </div>
</div>

<?php if ($report === 'students'): ?>
    <form method="get" class="no-print card p-4 mb-5 flex flex-wrap gap-3 items-end">
        <input type="hidden" name="report" value="students">
        <div class="w-32">
            <label class="form-label text-xs">Level</label>
            <select name="level" class="form-input py-2">
                <option value="">All levels</option>
                <?php foreach (ALL_LEVELS as $lv): ?>
                    <option value="<?= e($lv) ?>" <?= $level === $lv ? 'selected' : '' ?>><?= e($lv) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="w-48">
            <label class="form-label text-xs">Department</label>
            <select name="department_id" class="form-input py-2">
                <option value="">All departments</option>
                <?php foreach ($departments as $d): ?>
                    <option value="<?= (int) $d['id'] ?>" <?= $deptFilter === (int) $d['id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="w-48">
            <label class="form-label text-xs">Programme</label>
            <select name="programme_id" class="form-input py-2">
                <option value="">All programmes</option>
                <?php foreach ($programmes as $p): ?>
                    <option value="<?= (int) $p['id'] ?>" <?= $progFilter === (int) $p['id'] ? 'selected' : '' ?>><?= e($p['dept_code'] . ' · ' . $p['code']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="w-40">
            <label class="form-label text-xs">Session</label>
            <select name="academic_session_id" class="form-input py-2">
                <option value="">All sessions</option>
                <?php foreach ($sessions as $s): ?>
                    <option value="<?= (int) $s['id'] ?>" <?= $sessionFilter === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['code']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="w-36">
            <label class="form-label text-xs">Status</label>
            <select name="status" class="form-input py-2">
                <option value="">All statuses</option>
                <?php foreach ($studentStatuses as $st): ?>
                    <option value="<?= e($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= e(ucfirst($st)) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="btn-primary py-2">Apply Filters</button>
        <a href="<?= e(url('admin/reports/index.php?report=students')) ?>" class="btn-secondary py-2">Reset</a>
    </form>
<?php endif; ?>

<div class="card overflow-hidden">
    <div class="px-6 py-4 border-b border-slate-200 dark:border-[#34445D] flex justify-between items-center gap-3">
        <h2 class="font-bold text-base">
            <?= e($title) ?><?= $level && $report === 'students' ? ' (' . e($level) . ')' : '' ?>
        </h2>
        <span class="text-xs text-[#52627A] dark:text-[#B8C7DC]"><?= count($rows) ?> row(s)</span>
    </div>
    <div class="table-wrap"><table class="data-table">
        <thead><tr><?php foreach ($headers as $h): ?><th><?= e($h) ?></th><?php endforeach; ?></tr></thead>
        <tbody>
            <?php if ($rows === []): ?>
                <tr><td colspan="<?= count($headers) ?>" class="text-center py-8 text-[#52627A] dark:text-[#B8C7DC]">No records to display.</td></tr>
            <?php else: ?>
                <?php foreach ($rows as $row): ?>
                    <tr><?php foreach ($row as $cell): ?><td class="text-xs"><?= e($cell) ?></td><?php endforeach; ?></tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table></div>
</div>
<?php include APP_ROOT . '/includes/footer.php'; ?>
