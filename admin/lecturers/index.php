<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/config/app.php';

$currentUser = require_role(ROLE_ADMIN);
$q = v_string($_GET['q'] ?? '', 100);
$deptFilter = v_int($_GET['department_id'] ?? null, 1);
$page = max(1, (int) ($_GET['page'] ?? 1));

$where = [];
$params = [];
if ($q !== '') {
    $where[] = '(l.staff_id LIKE ? OR u.full_name LIKE ? OR u.email LIKE ?)';
    $like = '%' . $q . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
if ($deptFilter !== null) {
    $where[] = 'l.department_id = ?';
    $params[] = $deptFilter;
}
$whereSql = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';

$cnt = db()->prepare("SELECT COUNT(*) FROM lecturers l JOIN users u ON u.id = l.user_id {$whereSql}");
$cnt->execute($params);
$meta = paginate_meta((int) $cnt->fetchColumn(), $page, 20);

$stmt = db()->prepare(
    "SELECT l.*, u.full_name, u.email, u.phone, u.status AS user_status, d.code AS dept_code, d.name AS dept_name,
            (SELECT COUNT(*) FROM lecturer_courses lc WHERE lc.lecturer_id = l.id AND lc.status = 'active') AS assigned_courses
     FROM lecturers l
     JOIN users u ON u.id = l.user_id
     JOIN departments d ON d.id = l.department_id
     {$whereSql}
     ORDER BY l.staff_id ASC LIMIT ? OFFSET ?"
);
$i = 1;
foreach ($params as $p) {
    $stmt->bindValue($i++, $p);
}
$stmt->bindValue($i++, $meta['per_page'], PDO::PARAM_INT);
$stmt->bindValue($i, $meta['offset'], PDO::PARAM_INT);
$stmt->execute();
$lecturers = $stmt->fetchAll();

$departments = db()->query('SELECT id, code, name FROM departments ORDER BY name')->fetchAll();
$pageTitle = 'Lecturers';
$activeNav = 'lecturers';
include APP_ROOT . '/includes/header.php';
?>
<div class="flex flex-wrap items-center justify-between gap-3 mb-5">
    <p class="text-sm text-[#52627A] dark:text-[#B8C7DC]">Manage lecturer records and staff identifiers validated against the active format.</p>
    <div class="flex gap-2">
        <a href="<?= e(url('admin/bulk-import/lecturers.php')) ?>" class="btn-secondary">Import CSV</a>
        <a href="<?= e(url('admin/lecturers/create.php')) ?>" class="btn-primary">+ Register Lecturer</a>
    </div>
</div>

<form method="get" class="card p-4 mb-5 flex flex-wrap gap-3 items-end">
    <div class="flex-1 min-w-[200px]">
        <label class="form-label text-xs">Search Staff ID, name, or email</label>
        <input name="q" value="<?= e($q) ?>" class="form-input py-2" placeholder="Search lecturers…">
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
                    <th>Staff ID</th>
                    <th>Lecturer</th>
                    <th>Department</th>
                    <th>Courses</th>
                    <th>Account</th>
                    <th class="text-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($lecturers === []): ?>
                    <tr><td colspan="6" class="text-center py-8 text-[#52627A] dark:text-[#B8C7DC]">No lecturers registered yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($lecturers as $l): ?>
                        <tr>
                            <td class="font-mono font-semibold text-xs whitespace-nowrap"><?= e($l['staff_id']) ?></td>
                            <td>
                                <div class="font-semibold"><?= e(($l['title'] ? $l['title'] . ' ' : '') . $l['full_name']) ?></div>
                                <div class="text-xs text-[#52627A] dark:text-[#B8C7DC]"><?= e($l['email']) ?></div>
                            </td>
                            <td class="text-xs"><?= e($l['dept_name']) ?></td>
                            <td class="text-xs font-semibold"><?= (int) $l['assigned_courses'] ?></td>
                            <td><span class="<?= status_badge_class((string) $l['user_status']) ?>"><?= e(status_label((string) $l['user_status'])) ?></span></td>
                            <td class="text-right">
                                <a href="<?= e(url('admin/lecturers/edit.php?id=' . (int) $l['id'])) ?>" class="btn-secondary btn-sm">Edit</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <div class="px-5 pb-4"><?= render_pagination($meta, 'admin/lecturers/index.php', array_filter(['q' => $q, 'department_id' => $deptFilter])) ?></div>
</div>
<?php include APP_ROOT . '/includes/footer.php'; ?>
