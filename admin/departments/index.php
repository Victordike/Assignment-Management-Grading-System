<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/config/app.php';

$currentUser = require_role(ROLE_ADMIN);
$errors = [];
$faculties = db()->query('SELECT id, code, name, status FROM faculties ORDER BY name')->fetchAll();
$facultyIds = array_map(static fn (array $f): int => (int) $f['id'], $faculties);

if (is_post()) {
    csrf_require();
    $action = (string) ($_POST['action'] ?? 'create');
    $facultyId = v_int($_POST['faculty_id'] ?? null, 1);
    $code = strtoupper(v_string($_POST['code'] ?? '', 30));
    $name = v_string($_POST['name'] ?? '', 160);
    $desc = v_string($_POST['description'] ?? '', 1000);
    $status = in_array($_POST['status'] ?? 'active', ['active', 'inactive'], true) ? (string) $_POST['status'] : 'active';

    if ($facultyId === null || !in_array($facultyId, $facultyIds, true)) {
        $errors[] = 'Select a school. Add a school first if the list is empty.';
    } elseif ($code === '' || $name === '') {
        $errors[] = 'Department code and name are required.';
    } else {
        try {
            if ($action === 'update') {
                $id = v_int($_POST['id'] ?? null, 1);
                db()->prepare('UPDATE departments SET faculty_id = ?, code = ?, name = ?, description = ?, status = ? WHERE id = ?')
                    ->execute([$facultyId, $code, $name, $desc ?: null, $status, $id]);
                audit_log('department_updated', 'department', $id, "Updated department {$code}.");
                flash_set('success', 'Department updated.');
            } else {
                db()->prepare('INSERT INTO departments (faculty_id, code, name, description, status) VALUES (?, ?, ?, ?, ?)')
                    ->execute([$facultyId, $code, $name, $desc ?: null, $status]);
                $newId = (int) db()->lastInsertId();
                audit_log('department_created', 'department', $newId, "Created department {$code}.");
                flash_set('success', 'Department created.');
            }
            redirect('admin/departments/index.php');
        } catch (Throwable) {
            $errors[] = 'Department code or name already exists.';
        }
    }
}

$facultyFilter = v_int($_GET['faculty_id'] ?? null, 1);
if ($facultyFilter !== null && !in_array($facultyFilter, $facultyIds, true)) {
    $facultyFilter = null;
}

$sql = 'SELECT d.*, f.code AS faculty_code, f.name AS faculty_name,
            (SELECT COUNT(*) FROM programmes p WHERE p.department_id = d.id) AS prog_count,
            (SELECT COUNT(*) FROM lecturers l WHERE l.department_id = d.id) AS lec_count,
            (SELECT COUNT(*) FROM students s WHERE s.department_id = d.id) AS stu_count
     FROM departments d JOIN faculties f ON f.id = d.faculty_id';
$params = [];
if ($facultyFilter !== null) {
    $sql .= ' WHERE d.faculty_id = ?';
    $params[] = $facultyFilter;
}
$sql .= ' ORDER BY f.name ASC, d.name ASC';
$stmt = db()->prepare($sql);
$stmt->execute($params);
$departments = $stmt->fetchAll();

$editRow = null;
if (isset($_GET['edit'])) {
    $eid = v_int($_GET['edit'], 1);
    foreach ($departments as $d) {
        if ((int) $d['id'] === $eid) {
            $editRow = $d;
            break;
        }
    }
    if ($editRow === null) {
        $eStmt = db()->prepare('SELECT * FROM departments WHERE id = ? LIMIT 1');
        $eStmt->execute([$eid]);
        $editRow = $eStmt->fetch() ?: null;
    }
}

$pageTitle = 'Departments';
$activeNav = 'departments';
include APP_ROOT . '/includes/header.php';
?>
<div class="grid lg:grid-cols-3 gap-6">
    <div class="card p-6 h-fit">
        <h2 class="font-bold text-base mb-4"><?= $editRow ? 'Edit Department' : 'Add Department' ?></h2>
        <?php if ($errors !== []): ?><div class="alert-danger mb-4"><?php foreach ($errors as $err) echo '<div>' . e($err) . '</div>'; ?></div><?php endif; ?>
        <?php if ($faculties === []): ?>
            <div class="alert-warning mb-4 text-xs">No school exists yet. <a href="<?= e(url('admin/faculties/index.php')) ?>" class="font-semibold underline">Add a school first</a>.</div>
        <?php endif; ?>
        <form method="post" class="space-y-4">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= $editRow ? 'update' : 'create' ?>">
            <?php if ($editRow): ?><input type="hidden" name="id" value="<?= (int) $editRow['id'] ?>"><?php endif; ?>
            <div><label class="form-label">School *</label>
                <select name="faculty_id" required class="form-input">
                    <option value="">Select school…</option>
                    <?php foreach ($faculties as $f): ?><option value="<?= (int) $f['id'] ?>" <?= (int) ($editRow['faculty_id'] ?? 0) === (int) $f['id'] ? 'selected' : '' ?>><?= e($f['code'] . ' — ' . $f['name']) ?><?= $f['status'] !== 'active' ? ' (inactive)' : '' ?></option><?php endforeach; ?>
                </select>
            </div>
            <div><label class="form-label">Code *</label><input name="code" required value="<?= e($editRow['code'] ?? '') ?>" placeholder="CSC" class="form-input"></div>
            <div><label class="form-label">Name *</label><input name="name" required value="<?= e($editRow['name'] ?? '') ?>" placeholder="Computer Science" class="form-input"></div>
            <div><label class="form-label">Description</label><textarea name="description" rows="2" class="form-input"><?= e($editRow['description'] ?? '') ?></textarea></div>
            <div><label class="form-label">Status</label>
                <select name="status" class="form-input">
                    <option value="active" <?= ($editRow['status'] ?? 'active') === 'active' ? 'selected' : '' ?>>Active</option>
                    <option value="inactive" <?= ($editRow['status'] ?? '') === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                </select>
            </div>
            <div class="flex gap-2">
                <button type="submit" class="btn-primary flex-1" <?= $faculties === [] ? 'disabled' : '' ?>><?= $editRow ? 'Update' : 'Create' ?></button>
                <?php if ($editRow): ?><a href="<?= e(url('admin/departments/index.php')) ?>" class="btn-secondary">Cancel</a><?php endif; ?>
            </div>
        </form>
    </div>

    <div class="lg:col-span-2 card overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-200 dark:border-[#34445D] flex flex-wrap items-center justify-between gap-3">
            <div class="font-bold text-base">All Departments</div>
            <form method="get" class="flex items-end gap-2">
                <div>
                    <label class="form-label text-xs">School</label>
                    <select name="faculty_id" class="form-input py-1.5 text-xs" onchange="this.form.submit()">
                        <option value="">All schools</option>
                        <?php foreach ($faculties as $f): ?><option value="<?= (int) $f['id'] ?>" <?= $facultyFilter === (int) $f['id'] ? 'selected' : '' ?>><?= e($f['code']) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <?php if ($facultyFilter !== null): ?><a href="<?= e(url('admin/departments/index.php')) ?>" class="btn-secondary btn-sm py-1.5">Reset</a><?php endif; ?>
            </form>
        </div>
        <div class="table-wrap"><table class="data-table">
            <thead><tr><th>Code</th><th>Department</th><th>School</th><th>Progs</th><th>Staff / Students</th><th>Status</th><th class="text-right">Action</th></tr></thead>
            <tbody>
                <?php if ($departments === []): ?>
                    <tr><td colspan="7" class="text-center py-8 text-[#52627A] dark:text-[#B8C7DC]">No departments found.</td></tr>
                <?php else: ?>
                    <?php foreach ($departments as $d): ?>
                        <tr>
                            <td class="font-mono font-semibold text-xs"><?= e($d['code']) ?></td>
                            <td><div class="font-semibold"><?= e($d['name']) ?></div><div class="text-xs text-[#52627A] dark:text-[#B8C7DC]"><?= e(str_preview((string) ($d['description'] ?? ''), 70)) ?></div></td>
                            <td class="text-xs"><span class="badge-info"><?= e($d['faculty_code']) ?></span><div class="mt-1 text-[#52627A] dark:text-[#B8C7DC]"><?= e($d['faculty_name']) ?></div></td>
                            <td class="text-xs"><?= (int) $d['prog_count'] ?></td>
                            <td class="text-xs"><?= (int) $d['lec_count'] ?> / <?= (int) $d['stu_count'] ?></td>
                            <td><span class="<?= status_badge_class((string) $d['status']) ?>"><?= e(ucfirst((string) $d['status'])) ?></span></td>
                            <td class="text-right"><a href="<?= e(url('admin/departments/index.php?edit=' . (int) $d['id'])) ?>" class="btn-secondary btn-sm">Edit</a></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table></div>
    </div>
</div>
<?php include APP_ROOT . '/includes/footer.php'; ?>
