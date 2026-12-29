<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/config/app.php';

$currentUser = require_role(ROLE_ADMIN);
$errors = [];

if (is_post()) {
    csrf_require();
    $action = (string) ($_POST['action'] ?? 'create');
    $code = strtoupper(v_string($_POST['code'] ?? '', 30));
    $name = v_string($_POST['name'] ?? '', 160);
    $desc = v_string($_POST['description'] ?? '', 1000);
    $status = in_array($_POST['status'] ?? 'active', ['active', 'inactive'], true) ? (string) $_POST['status'] : 'active';

    if ($code === '' || $name === '') {
        $errors[] = 'School code and name are required.';
    } else {
        try {
            if ($action === 'update') {
                $id = v_int($_POST['id'] ?? null, 1);
                db()->prepare('UPDATE faculties SET code = ?, name = ?, description = ?, status = ? WHERE id = ?')
                    ->execute([$code, $name, $desc ?: null, $status, $id]);
                audit_log('faculty_updated', 'faculty', $id, "Updated school {$code}.");
                flash_set('success', 'School updated.');
            } else {
                db()->prepare('INSERT INTO faculties (code, name, description, status) VALUES (?, ?, ?, ?)')
                    ->execute([$code, $name, $desc ?: null, $status]);
                $newId = (int) db()->lastInsertId();
                audit_log('faculty_created', 'faculty', $newId, "Created school {$code}.");
                flash_set('success', 'School created.');
            }
            redirect('admin/faculties/index.php');
        } catch (Throwable) {
            $errors[] = 'School code or name already exists.';
        }
    }
}

$faculties = db()->query(
    'SELECT f.*,
            (SELECT COUNT(*) FROM departments d WHERE d.faculty_id = f.id) AS dept_count,
            (SELECT COUNT(*) FROM programmes p JOIN departments d ON d.id = p.department_id WHERE d.faculty_id = f.id) AS prog_count,
            (SELECT COUNT(*) FROM courses c JOIN departments d ON d.id = c.department_id WHERE d.faculty_id = f.id) AS course_count
     FROM faculties f ORDER BY f.name ASC'
)->fetchAll();

$editRow = null;
if (isset($_GET['edit'])) {
    $eid = v_int($_GET['edit'], 1);
    foreach ($faculties as $f) {
        if ((int) $f['id'] === $eid) {
            $editRow = $f;
            break;
        }
    }
}

$pageTitle = 'Schools';
$activeNav = 'faculties';
include APP_ROOT . '/includes/header.php';
?>
<div class="grid lg:grid-cols-3 gap-6">
    <div class="card p-6 h-fit">
        <h2 class="font-bold text-base mb-1"><?= $editRow ? 'Edit School' : 'Add School' ?></h2>
        <p class="text-xs text-[#52627A] dark:text-[#B8C7DC] mb-4">A school holds departments. Departments hold programmes. Programmes hold courses.</p>
        <?php if ($errors !== []): ?><div class="alert-danger mb-4"><?php foreach ($errors as $err) echo '<div>' . e($err) . '</div>'; ?></div><?php endif; ?>
        <form method="post" class="space-y-4">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= $editRow ? 'update' : 'create' ?>">
            <?php if ($editRow): ?><input type="hidden" name="id" value="<?= (int) $editRow['id'] ?>"><?php endif; ?>
            <div><label class="form-label">Code *</label><input name="code" required value="<?= e($editRow['code'] ?? '') ?>" placeholder="SCIT" class="form-input"></div>
            <div><label class="form-label">Name *</label><input name="name" required value="<?= e($editRow['name'] ?? '') ?>" placeholder="School of Science and Technology" class="form-input"></div>
            <div><label class="form-label">Description</label><textarea name="description" rows="2" class="form-input"><?= e($editRow['description'] ?? '') ?></textarea></div>
            <div><label class="form-label">Status</label>
                <select name="status" class="form-input">
                    <option value="active" <?= ($editRow['status'] ?? 'active') === 'active' ? 'selected' : '' ?>>Active</option>
                    <option value="inactive" <?= ($editRow['status'] ?? '') === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                </select>
            </div>
            <div class="flex gap-2">
                <button type="submit" class="btn-primary flex-1"><?= $editRow ? 'Update' : 'Create' ?></button>
                <?php if ($editRow): ?><a href="<?= e(url('admin/faculties/index.php')) ?>" class="btn-secondary">Cancel</a><?php endif; ?>
            </div>
        </form>
    </div>

    <div class="lg:col-span-2 card overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-200 dark:border-[#34445D] flex items-center justify-between gap-3">
            <div class="font-bold text-base">All Schools</div>
            <a href="<?= e(url('admin/departments/index.php')) ?>" class="btn-secondary btn-sm">Manage Departments</a>
        </div>
        <div class="table-wrap"><table class="data-table">
            <thead><tr><th>Code</th><th>School</th><th>Depts / Progs / Courses</th><th>Status</th><th class="text-right">Action</th></tr></thead>
            <tbody>
                <?php if ($faculties === []): ?>
                    <tr><td colspan="5" class="text-center py-8 text-[#52627A] dark:text-[#B8C7DC]">No schools yet. Add one on the left.</td></tr>
                <?php else: ?>
                    <?php foreach ($faculties as $f): ?>
                        <tr>
                            <td class="font-mono font-semibold text-xs"><?= e($f['code']) ?></td>
                            <td><div class="font-semibold"><?= e($f['name']) ?></div><div class="text-xs text-[#52627A] dark:text-[#B8C7DC]"><?= e(str_preview((string) ($f['description'] ?? ''), 70)) ?></div></td>
                            <td class="text-xs"><?= (int) $f['dept_count'] ?> / <?= (int) $f['prog_count'] ?> / <?= (int) $f['course_count'] ?></td>
                            <td><span class="<?= status_badge_class((string) $f['status']) ?>"><?= e(ucfirst((string) $f['status'])) ?></span></td>
                            <td class="text-right"><a href="<?= e(url('admin/faculties/index.php?edit=' . (int) $f['id'])) ?>" class="btn-secondary btn-sm">Edit</a></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table></div>
    </div>
</div>
<?php include APP_ROOT . '/includes/footer.php'; ?>
