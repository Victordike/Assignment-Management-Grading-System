<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/config/app.php';

$currentUser = require_role(ROLE_ADMIN);
$id = v_int($_GET['id'] ?? $_POST['id'] ?? null, 1);
if ($id === null) {
    redirect('admin/lecturers/index.php');
}

$stmt = db()->prepare(
    'SELECT l.*, u.full_name, u.email, u.phone FROM lecturers l JOIN users u ON u.id = l.user_id WHERE l.id = ? LIMIT 1'
);
$stmt->execute([$id]);
$lecturer = $stmt->fetch();
if (!$lecturer) {
    flash_set('error', 'Lecturer not found.');
    redirect('admin/lecturers/index.php');
}

$departments = db()->query('SELECT id, name FROM departments ORDER BY name')->fetchAll();
$errors = [];

if (is_post()) {
    csrf_require();
    $fullName = v_string($_POST['full_name'] ?? '', 160);
    $phone = v_string($_POST['phone'] ?? '', 40);
    $deptId = v_int($_POST['department_id'] ?? null, 1);
    $title = v_string($_POST['title'] ?? '', 40);
    $qual = v_string($_POST['qualification'] ?? '', 120);
    $status = v_string($_POST['status'] ?? 'active', 20);

    if ($fullName === '' || $deptId === null) {
        $errors[] = 'Full name and department are required.';
    }
    if (!in_array($status, ['active', 'inactive', 'on_leave'], true)) {
        $status = 'active';
    }
    if ($errors === []) {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $pdo->prepare('UPDATE users SET full_name = ?, phone = ? WHERE id = ?')->execute([$fullName, $phone ?: null, (int) $lecturer['user_id']]);
            $pdo->prepare('UPDATE lecturers SET department_id = ?, title = ?, qualification = ?, status = ? WHERE id = ?')
                ->execute([$deptId, $title ?: null, $qual ?: null, $status, $id]);
            $pdo->commit();
            audit_log('lecturer_updated', 'lecturer', $id, 'Updated lecturer profile ' . $lecturer['staff_id']);
            flash_set('success', 'Lecturer profile updated.');
            redirect('admin/lecturers/index.php');
        } catch (Throwable) {
            $pdo->rollBack();
            $errors[] = 'Failed to update lecturer profile.';
        }
    }
}

$pageTitle = 'Edit Lecturer';
$activeNav = 'lecturers';
include APP_ROOT . '/includes/header.php';
?>
<div class="max-w-2xl">
    <a href="<?= e(url('admin/lecturers/index.php')) ?>" class="text-sm text-[#263B60] dark:text-[#D2DCEC] hover:underline mb-4 inline-block">&larr; Back to Lecturers</a>
    <?php if ($errors !== []): ?>
        <div class="alert-danger mb-5"><?php foreach ($errors as $err) echo '<div>' . e($err) . '</div>'; ?></div>
    <?php endif; ?>
    <form method="post" class="card p-6 sm:p-8 space-y-4">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int) $lecturer['id'] ?>">
        <div class="card-muted p-3 text-sm">
            Staff ID (preserved): <code class="font-bold"><?= e($lecturer['staff_id']) ?></code> · Email: <strong><?= e($lecturer['email']) ?></strong>
        </div>
        <div class="grid sm:grid-cols-2 gap-4">
            <div><label class="form-label">Title</label><input name="title" value="<?= e($lecturer['title'] ?? '') ?>" class="form-input"></div>
            <div><label class="form-label">Full Name *</label><input name="full_name" required value="<?= e($lecturer['full_name']) ?>" class="form-input"></div>
            <div><label class="form-label">Phone</label><input name="phone" value="<?= e($lecturer['phone'] ?? '') ?>" class="form-input"></div>
            <div><label class="form-label">Department *</label>
                <select name="department_id" required class="form-input">
                    <?php foreach ($departments as $d): ?>
                        <option value="<?= (int) $d['id'] ?>" <?= (int) $lecturer['department_id'] === (int) $d['id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div><label class="form-label">Qualification</label><input name="qualification" value="<?= e($lecturer['qualification'] ?? '') ?>" class="form-input"></div>
            <div><label class="form-label">Employment Status</label>
                <select name="status" class="form-input">
                    <?php foreach (['active', 'on_leave', 'inactive'] as $st): ?>
                        <option value="<?= $st ?>" <?= $lecturer['status'] === $st ? 'selected' : '' ?>><?= e(status_label($st)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="flex justify-end gap-3 pt-2">
            <a href="<?= e(url('admin/lecturers/index.php')) ?>" class="btn-secondary">Cancel</a>
            <button type="submit" class="btn-primary">Save Changes</button>
        </div>
    </form>
</div>
<?php include APP_ROOT . '/includes/footer.php'; ?>
