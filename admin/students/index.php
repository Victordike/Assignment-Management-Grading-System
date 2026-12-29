<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/config/app.php';

$currentUser = require_role(ROLE_ADMIN);
$level = strtoupper(v_string($_GET['level'] ?? '', 5));
$q = v_string($_GET['q'] ?? '', 100);
$deptFilter = v_int($_GET['department_id'] ?? null, 1);
$page = max(1, (int) ($_GET['page'] ?? 1));

$where = [];
$params = [];
if (in_array($level, ALL_LEVELS, true)) {
    $where[] = 's.current_level = ?';
    $params[] = $level;
}
if ($q !== '') {
    $where[] = '(s.matric_number LIKE ? OR u.full_name LIKE ? OR u.email LIKE ?)';
    $like = '%' . $q . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
if ($deptFilter !== null) {
    $where[] = 's.department_id = ?';
    $params[] = $deptFilter;
}
$whereSql = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';

$cnt = db()->prepare("SELECT COUNT(*) FROM students s JOIN users u ON u.id = s.user_id {$whereSql}");
$cnt->execute($params);
$meta = paginate_meta((int) $cnt->fetchColumn(), $page, 20);

$stmt = db()->prepare(
    "SELECT s.*, u.full_name, u.email, d.name AS dept_name, p.code AS prog_code, ses.code AS session_code
     FROM students s
     JOIN users u ON u.id = s.user_id
     JOIN departments d ON d.id = s.department_id
     JOIN programmes p ON p.id = s.programme_id
     JOIN academic_sessions ses ON ses.id = s.academic_session_id
     {$whereSql}
     ORDER BY s.current_level ASC, s.matric_number ASC LIMIT ? OFFSET ?"
);
$i = 1;
foreach ($params as $p) {
    $stmt->bindValue($i++, $p);
}
$stmt->bindValue($i++, $meta['per_page'], PDO::PARAM_INT);
$stmt->bindValue($i, $meta['offset'], PDO::PARAM_INT);
$stmt->execute();
$students = $stmt->fetchAll();
$departments = db()->query('SELECT id, name FROM departments ORDER BY name')->fetchAll();

$pageTitle = 'Students (ND1 & ND2)';
$activeNav = 'students';
include APP_ROOT . '/includes/header.php';
?>
<div class="flex flex-wrap items-center justify-between gap-3 mb-5">
    <div class="flex gap-2">
        <a href="<?= e(url('admin/students/index.php')) ?>" class="<?= $level === '' ? 'btn-primary btn-sm' : 'btn-secondary btn-sm' ?>">All</a>
        <a href="<?= e(url('admin/students/index.php?level=ND1')) ?>" class="<?= $level === 'ND1' ? 'btn-primary btn-sm' : 'btn-secondary btn-sm' ?>">ND1 Only</a>
        <a href="<?= e(url('admin/students/index.php?level=ND2')) ?>" class="<?= $level === 'ND2' ? 'btn-primary btn-sm' : 'btn-secondary btn-sm' ?>">ND2 Only</a>
    </div>
    <div class="flex gap-2">
        <a href="<?= e(url('admin/bulk-import/students.php')) ?>" class="btn-secondary">Import CSV</a>
        <a href="<?= e(url('admin/students/create.php')) ?>" class="btn-primary">+ Register Student</a>
    </div>
</div>

<form method="get" class="card p-4 mb-5 flex flex-wrap gap-3 items-end">
    <input type="hidden" name="level" value="<?= e($level) ?>">
    <div class="flex-1 min-w-[200px]">
        <label class="form-label text-xs">Search Matric No, name, or email</label>
        <input name="q" value="<?= e($q) ?>" placeholder="Search students…" class="form-input py-2">
    </div>
    <div class="w-52">
        <label class="form-label text-xs">Department</label>
        <select name="department_id" class="form-input py-2">
            <option value="">All departments</option>
            <?php foreach ($departments as $d): ?>
                <option value="<?= (int) $d['id'] ?>" <?= $deptFilter === (int) $d['id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <button type="submit" class="btn-primary py-2">Filter</button>
</form>

<div class="card overflow-hidden">
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Matric No</th>
                    <th>Student</th>
                    <th>Level</th>
                    <th>Programme / Dept</th>
                    <th>Session</th>
                    <th>Status</th>
                    <th class="text-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($students === []): ?>
                    <tr><td colspan="7" class="text-center py-8 text-[#52627A] dark:text-[#B8C7DC]">No student records found.</td></tr>
                <?php else: ?>
                    <?php foreach ($students as $st): ?>
                        <tr>
                            <td class="font-mono font-semibold text-xs whitespace-nowrap"><?= e($st['matric_number']) ?></td>
                            <td>
                                <div class="font-semibold"><?= e($st['full_name']) ?></div>
                                <div class="text-xs text-[#52627A] dark:text-[#B8C7DC]"><?= e($st['email']) ?></div>
                            </td>
                            <td><span class="badge-primary"><?= e($st['current_level']) ?></span></td>
                            <td class="text-xs"><strong><?= e($st['prog_code']) ?></strong><br><span class="text-[#52627A] dark:text-[#B8C7DC]"><?= e($st['dept_name']) ?></span></td>
                            <td class="text-xs whitespace-nowrap"><?= e($st['session_code']) ?></td>
                            <td><span class="<?= status_badge_class((string) $st['status']) ?>"><?= e(status_label((string) $st['status'])) ?></span></td>
                            <td class="text-right whitespace-nowrap space-x-1">
                                <a href="<?= e(url('admin/students/view.php?id=' . (int) $st['id'])) ?>" class="btn-secondary btn-sm">View</a>
                                <a href="<?= e(url('admin/students/edit.php?id=' . (int) $st['id'])) ?>" class="btn-secondary btn-sm">Edit</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <div class="px-5 pb-4"><?= render_pagination($meta, 'admin/students/index.php', array_filter(['level' => $level, 'q' => $q, 'department_id' => $deptFilter])) ?></div>
</div>
<?php include APP_ROOT . '/includes/footer.php'; ?>
