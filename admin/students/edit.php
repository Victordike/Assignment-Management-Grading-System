<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/config/app.php';

$currentUser = require_role(ROLE_ADMIN);
$id = v_int($_GET['id'] ?? $_POST['id'] ?? null, 1);
if ($id === null) {
    redirect('admin/students/index.php');
}

$stmt = db()->prepare('SELECT s.*, u.full_name, u.email, u.phone FROM students s JOIN users u ON u.id = s.user_id WHERE s.id = ? LIMIT 1');
$stmt->execute([$id]);
$student = $stmt->fetch();
if (!$student) {
    flash_set('error', 'Student not found.');
    redirect('admin/students/index.php');
}

$departments = db()->query('SELECT id, name FROM departments ORDER BY name')->fetchAll();
$programmes = db()->query('SELECT id, code, name FROM programmes ORDER BY name')->fetchAll();
$errors = [];

if (is_post()) {
    csrf_require();
    $fullName = v_string($_POST['full_name'] ?? '', 160);
    $phone = v_string($_POST['phone'] ?? '', 40);
    $deptId = v_int($_POST['department_id'] ?? null, 1);
    $progId = v_int($_POST['programme_id'] ?? null, 1);
    $status = v_string($_POST['status'] ?? 'active', 20);

    if ($fullName === '' || $deptId === null || $progId === null) {
        $errors[] = 'Full name, department, and programme are required.';
    }
    if (!in_array($status, ['active', 'graduated', 'deferred', 'withdrawn', 'suspended'], true)) {
        $status = 'active';
    }
    if ($errors === []) {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $pdo->prepare('UPDATE users SET full_name = ?, phone = ? WHERE id = ?')->execute([$fullName, $phone ?: null, (int) $student['user_id']]);
            $pdo->prepare('UPDATE students SET department_id = ?, programme_id = ?, status = ? WHERE id = ?')
                ->execute([$deptId, $progId, $status, $id]);
            $pdo->commit();
            audit_log('student_updated', 'student', $id, 'Updated student profile ' . $student['matric_number']);
            flash_set('success', 'Student record updated. Historical matriculation number preserved.');
            redirect('admin/students/view.php?id=' . $id);
        } catch (Throwable) {
            $pdo->rollBack();
            $errors[] = 'Failed to update student record.';
        }
    }
}

$pageTitle = 'Edit Student';
$activeNav = 'students';
include APP_ROOT . '/includes/header.php';
?>
<div class="max-w-2xl">
    <a href="<?= e(url('admin/students/view.php?id=' . $id)) ?>" class="text-sm text-[#263B60] dark:text-[#D2DCEC] hover:underline mb-4 inline-block">&larr; Back to Student Profile</a>
    <?php if ($errors !== []): ?><div class="alert-danger mb-5"><?php foreach ($errors as $err) echo '<div>' . e($err) . '</div>'; ?></div><?php endif; ?>
    <form method="post" class="card p-6 sm:p-8 space-y-4">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= $id ?>">
        <div class="card-muted p-3 text-sm">
            Matriculation No (preserved): <code class="font-bold"><?= e($student['matric_number']) ?></code> · Level: <strong><?= e($student['current_level']) ?></strong>
        </div>
        <div class="grid sm:grid-cols-2 gap-4">
            <div><label class="form-label">Full Name *</label><input name="full_name" required value="<?= e($student['full_name']) ?>" class="form-input"></div>
            <div><label class="form-label">Phone</label><input name="phone" value="<?= e($student['phone'] ?? '') ?>" class="form-input"></div>
            <div><label class="form-label">Department *</label>
                <select name="department_id" required class="form-input">
                    <?php foreach ($departments as $d): ?><option value="<?= (int) $d['id'] ?>" <?= (int) $student['department_id'] === (int) $d['id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div><label class="form-label">Programme *</label>
                <select name="programme_id" required class="form-input">
                    <?php foreach ($programmes as $p): ?><option value="<?= (int) $p['id'] ?>" <?= (int) $student['programme_id'] === (int) $p['id'] ? 'selected' : '' ?>><?= e($p['code'] . ' — ' . $p['name']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="sm:col-span-2"><label class="form-label">Academic Status</label>
                <select name="status" class="form-input">
                    <?php foreach (['active', 'deferred', 'graduated', 'withdrawn', 'suspended'] as $st): ?>
                        <option value="<?= $st ?>" <?= $student['status'] === $st ? 'selected' : '' ?>><?= e(status_label($st)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="flex justify-end gap-3 pt-2">
            <a href="<?= e(url('admin/students/view.php?id=' . $id)) ?>" class="btn-secondary">Cancel</a>
            <button type="submit" class="btn-primary">Save Changes</button>
        </div>
    </form>
</div>
<?php include APP_ROOT . '/includes/footer.php'; ?>
