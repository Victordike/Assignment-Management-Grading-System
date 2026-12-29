<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/config/app.php';
require_once APP_ROOT . '/includes/identifier_service.php';

$currentUser = require_role(ROLE_ADMIN);
$departments = db()->query("SELECT id, code, name FROM departments WHERE status = 'active' ORDER BY name")->fetchAll();
$activeFmt = id_get_active_format(ID_CATEGORY_LECTURER);
$errors = [];
$activationUrl = null;

if (is_post()) {
    csrf_require();
    $mode = (string) ($_POST['id_mode'] ?? 'auto');
    $manualId = strtoupper(v_string($_POST['staff_id'] ?? '', 80));
    $fullName = v_string($_POST['full_name'] ?? '', 160);
    $email = strtolower(v_string($_POST['email'] ?? '', 190));
    $phone = v_string($_POST['phone'] ?? '', 40);
    $deptId = v_int($_POST['department_id'] ?? null, 1);
    $title = v_string($_POST['title'] ?? '', 40);
    $qual = v_string($_POST['qualification'] ?? '', 120);

    if ($fullName === '' || !v_email($email) || $deptId === null) {
        $errors[] = 'Full name, valid email address, and department are required.';
    }
    if (!v_phone($phone)) {
        $errors[] = 'Invalid phone number format.';
    }
    if ($mode === 'manual' && $manualId === '') {
        $errors[] = 'Enter a staff ID or switch to automatic generation.';
    }

    if ($errors === []) {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $dupEmail = $pdo->prepare('SELECT 1 FROM users WHERE LOWER(email) = ? LIMIT 1');
            $dupEmail->execute([$email]);
            if ($dupEmail->fetchColumn()) {
                throw new RuntimeException('That email address is already registered.');
            }

            if ($mode === 'auto') {
                $gen = id_generate_next(ID_CATEGORY_LECTURER);
                if (!$gen['ok']) {
                    throw new RuntimeException($gen['error'] ?? 'Could not auto-generate staff ID.');
                }
                $staffId = (string) $gen['identifier'];
                $formatId = (int) $gen['format_id'];
            } else {
                $val = id_validate_manual(ID_CATEGORY_LECTURER, $manualId);
                if (!$val['ok']) {
                    throw new RuntimeException($val['error'] ?? 'Invalid staff ID.');
                }
                $staffId = (string) $val['normalized'];
                $formatId = (int) $val['format_id'];
                $dupId = $pdo->prepare('SELECT 1 FROM lecturers WHERE UPPER(staff_id) = ? LIMIT 1');
                $dupId->execute([$staffId]);
                if ($dupId->fetchColumn()) {
                    throw new RuntimeException("Staff ID {$staffId} is already assigned.");
                }
            }

            $now = utc_now();
            $pdo->prepare(
                'INSERT INTO users (role, email, full_name, phone, status, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            )->execute([ROLE_LECTURER, $email, $fullName, $phone ?: null, USER_PENDING, $now, $now]);
            $userId = (int) $pdo->lastInsertId();

            $pdo->prepare(
                'INSERT INTO lecturers (user_id, staff_id, department_id, identifier_format_id, title, qualification, status, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, "active", ?, ?)'
            )->execute([$userId, $staffId, $deptId, $formatId, $title ?: null, $qual ?: null, $now, $now]);
            $lecturerId = (int) $pdo->lastInsertId();

            $rawToken = create_password_token($userId, 'activation', (int) $currentUser['id']);
            $pdo->commit();

            audit_log('lecturer_created', 'lecturer', $lecturerId, "Registered lecturer {$staffId} ({$email}).");
            $activationUrl = absolute_url('activate.php?token=' . urlencode($rawToken));
            flash_set('success', "Lecturer {$staffId} registered. Share the one-time activation link below so they can set their password.");
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = $e->getMessage();
        }
    }
}

$pageTitle = 'Register Lecturer';
$activeNav = 'lecturers';
include APP_ROOT . '/includes/header.php';
?>
<div class="max-w-2xl">
    <a href="<?= e(url('admin/lecturers/index.php')) ?>" class="text-sm text-[#263B60] dark:text-[#D2DCEC] hover:underline mb-4 inline-block">&larr; Back to Lecturers</a>

    <?php if ($activationUrl): ?>
        <div class="alert-success mb-5 space-y-2">
            <div class="font-semibold">One-time activation link:</div>
            <div class="flex gap-2">
                <input id="lec-act-link" type="text" readonly value="<?= e($activationUrl) ?>" class="form-input py-1.5 text-xs flex-1">
                <button type="button" data-copy-target="#lec-act-link" class="btn-primary btn-sm">Copy</button>
            </div>
        </div>
    <?php endif; ?>

    <?php if (!$activeFmt): ?>
        <div class="alert-danger mb-5">No active lecturer staff ID format is configured. <a href="<?= e(url('admin/identifier-formats/index.php')) ?>" class="underline font-semibold">Configure it first.</a></div>
    <?php endif; ?>

    <?php if ($errors !== []): ?>
        <div class="alert-danger mb-5 space-y-1">
            <?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="post" class="card p-6 sm:p-8 space-y-5">
        <?= csrf_field() ?>
        <div class="alert-info text-xs">
            Active format: <code><?= e($activeFmt['template_preview'] ?? 'Unconfigured') ?></code>
            <?php if ($activeFmt): ?> — Next sample: <strong><?= e(id_preview_sample((int) $activeFmt['id'], null, max((int) $activeFmt['sequence_start'], (int) $activeFmt['next_sequence']))) ?></strong><?php endif; ?>
        </div>

        <div class="space-y-2">
            <span class="form-label">Staff ID Assignment</span>
            <div class="flex flex-wrap gap-4 text-sm">
                <label class="inline-flex items-center gap-2"><input type="radio" name="id_mode" value="auto" checked> Auto-generate (concurrency-safe)</label>
                <label class="inline-flex items-center gap-2"><input type="radio" name="id_mode" value="manual"> Enter manually (validated)</label>
            </div>
            <input name="staff_id" type="text" placeholder="Enter manually if selected above" class="form-input">
        </div>

        <div class="grid sm:grid-cols-2 gap-4">
            <div>
                <label class="form-label">Title</label>
                <input name="title" type="text" placeholder="e.g. Dr., Engr., Mr." class="form-input">
            </div>
            <div>
                <label class="form-label">Full Name *</label>
                <input name="full_name" type="text" required class="form-input">
            </div>
            <div>
                <label class="form-label">Email Address *</label>
                <input name="email" type="email" required class="form-input">
            </div>
            <div>
                <label class="form-label">Phone Number</label>
                <input name="phone" type="text" class="form-input">
            </div>
            <div>
                <label class="form-label">Department *</label>
                <select name="department_id" required class="form-input">
                    <option value="">Select department…</option>
                    <?php foreach ($departments as $d): ?>
                        <option value="<?= (int) $d['id'] ?>"><?= e($d['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="form-label">Qualification</label>
                <input name="qualification" type="text" placeholder="e.g. M.Sc. Computer Science" class="form-input">
            </div>
        </div>

        <div class="flex justify-end gap-3 pt-2">
            <a href="<?= e(url('admin/lecturers/index.php')) ?>" class="btn-secondary">Cancel</a>
            <button type="submit" class="btn-primary">Register Lecturer</button>
        </div>
    </form>
</div>
<?php include APP_ROOT . '/includes/footer.php'; ?>
