<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/config/app.php';
require_once APP_ROOT . '/includes/identifier_service.php';

$currentUser = require_role(ROLE_ADMIN);
$departments = db()->query("SELECT id, code, name FROM departments WHERE status = 'active' ORDER BY name")->fetchAll();
$programmes = db()->query("SELECT id, department_id, code, name FROM programmes WHERE status = 'active' ORDER BY name")->fetchAll();
$sessions = db()->query('SELECT id, code, name, is_current FROM academic_sessions ORDER BY is_current DESC, start_date DESC')->fetchAll();

$errors = [];
$activationUrl = null;

if (is_post()) {
    csrf_require();
    $level = strtoupper(v_string($_POST['current_level'] ?? '', 5));
    $mode = (string) ($_POST['id_mode'] ?? 'auto');
    $manualMatric = strtoupper(v_string($_POST['matric_number'] ?? '', 80));
    $fullName = v_string($_POST['full_name'] ?? '', 160);
    $email = strtolower(v_string($_POST['email'] ?? '', 190));
    $phone = v_string($_POST['phone'] ?? '', 40);
    $deptId = v_int($_POST['department_id'] ?? null, 1);
    $progId = v_int($_POST['programme_id'] ?? null, 1);
    $sessionId = v_int($_POST['academic_session_id'] ?? null, 1);

    if (!in_array($level, ALL_LEVELS, true)) {
        $errors[] = 'Student level must be ND1 or ND2.';
    }
    if ($fullName === '' || !v_email($email) || $deptId === null || $progId === null || $sessionId === null) {
        $errors[] = 'Full name, email, department, programme, and academic session are required.';
    }
    if ($mode === 'manual' && $manualMatric === '') {
        $errors[] = 'Enter a matriculation number or choose automatic generation.';
    }

    if ($errors === []) {
        $category = $level === LEVEL_ND1 ? ID_CATEGORY_ND1 : ID_CATEGORY_ND2;
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $dupEmail = $pdo->prepare('SELECT 1 FROM users WHERE LOWER(email) = ? LIMIT 1');
            $dupEmail->execute([$email]);
            if ($dupEmail->fetchColumn()) {
                throw new RuntimeException('Email address is already registered.');
            }

            if ($mode === 'auto') {
                $gen = id_generate_next($category, $sessionId);
                if (!$gen['ok']) {
                    throw new RuntimeException($gen['error'] ?? 'Could not generate matriculation number.');
                }
                $matric = (string) $gen['identifier'];
                $formatId = (int) $gen['format_id'];
            } else {
                $val = id_validate_manual($category, $manualMatric, $sessionId);
                if (!$val['ok']) {
                    throw new RuntimeException($val['error'] ?? 'Invalid matriculation number.');
                }
                $matric = (string) $val['normalized'];
                $formatId = (int) $val['format_id'];
                $dupM = $pdo->prepare('SELECT 1 FROM students WHERE UPPER(matric_number) = ? LIMIT 1');
                $dupM->execute([$matric]);
                if ($dupM->fetchColumn()) {
                    throw new RuntimeException("Matriculation number {$matric} already exists.");
                }
            }

            $now = utc_now();
            $pdo->prepare(
                'INSERT INTO users (role, email, full_name, phone, status, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            )->execute([ROLE_STUDENT, $email, $fullName, $phone ?: null, USER_PENDING, $now, $now]);
            $userId = (int) $pdo->lastInsertId();

            $pdo->prepare(
                'INSERT INTO students (user_id, matric_number, department_id, programme_id, academic_session_id, identifier_format_id, current_level, status, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, "active", ?, ?)'
            )->execute([$userId, $matric, $deptId, $progId, $sessionId, $formatId, $level, $now, $now]);
            $studentId = (int) $pdo->lastInsertId();

            $pdo->prepare(
                'INSERT INTO student_level_history (student_id, from_level, to_level, academic_session_id, new_matric_number, notes, recorded_by, recorded_at)
                 VALUES (?, NULL, ?, ?, ?, "Initial student registration.", ?, ?)'
            )->execute([$studentId, $level, $sessionId, $matric, (int) $currentUser['id'], $now]);

            $rawToken = create_password_token($userId, 'activation', (int) $currentUser['id']);
            $pdo->commit();

            audit_log('student_created', 'student', $studentId, "Registered {$level} student {$matric}.");
            $activationUrl = absolute_url('activate.php?token=' . urlencode($rawToken));
            flash_set('success', "Student {$matric} ({$level}) registered.");
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = $e->getMessage();
        }
    }
}

$curSessId = $sessions ? (int) $sessions[0]['id'] : null;
$nd2Fmt = id_get_active_format(ID_CATEGORY_ND2, $curSessId);
$nd1Fmt = id_get_active_format(ID_CATEGORY_ND1, $curSessId);

$pageTitle = 'Register Student';
$activeNav = 'students';
include APP_ROOT . '/includes/header.php';
?>
<div class="max-w-2xl">
    <a href="<?= e(url('admin/students/index.php')) ?>" class="text-sm text-[#263B60] dark:text-[#D2DCEC] hover:underline mb-4 inline-block">&larr; Back to Students</a>

    <?php if ($activationUrl): ?>
        <div class="alert-success mb-5 space-y-2">
            <div class="font-semibold">One-time activation link:</div>
            <div class="flex gap-2">
                <input id="stu-act-link" type="text" readonly value="<?= e($activationUrl) ?>" class="form-input py-1.5 text-xs flex-1">
                <button type="button" data-copy-target="#stu-act-link" class="btn-primary btn-sm">Copy</button>
            </div>
        </div>
    <?php endif; ?>

    <?php if (!$nd1Fmt): ?>
        <div class="alert-warning mb-5 text-xs">
            <strong>ND1 format not yet configured:</strong> ND2 students can be registered immediately using <code><?= e($nd2Fmt['template_preview'] ?? 'ND2') ?></code>. To register ND1 students, please <a href="<?= e(url('admin/identifier-formats/create.php?category=nd1')) ?>" class="underline font-semibold">define the official ND1 format</a> first (no assumed pattern is used).
        </div>
    <?php endif; ?>

    <?php if ($errors !== []): ?>
        <div class="alert-danger mb-5 space-y-1"><?php foreach ($errors as $err) echo '<div>' . e($err) . '</div>'; ?></div>
    <?php endif; ?>

    <form method="post" class="card p-6 sm:p-8 space-y-5">
        <?= csrf_field() ?>
        <div class="grid sm:grid-cols-2 gap-4">
            <div>
                <label class="form-label">Level *</label>
                <select name="current_level" required class="form-input">
                    <option value="ND2">ND2 (<?= $nd2Fmt ? e($nd2Fmt['template_preview']) : 'Unset' ?>)</option>
                    <option value="ND1">ND1 (<?= $nd1Fmt ? e($nd1Fmt['template_preview']) : 'Format Not Configured' ?>)</option>
                </select>
            </div>
            <div>
                <label class="form-label">Academic Session *</label>
                <select name="academic_session_id" required class="form-input">
                    <?php foreach ($sessions as $s): ?>
                        <option value="<?= (int) $s['id'] ?>"><?= e($s['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="space-y-2">
            <span class="form-label">Matriculation Number Assignment</span>
            <div class="flex flex-wrap gap-4 text-sm">
                <label class="inline-flex items-center gap-2"><input type="radio" name="id_mode" value="auto" checked> Auto-generate</label>
                <label class="inline-flex items-center gap-2"><input type="radio" name="id_mode" value="manual"> Enter manually</label>
            </div>
            <input name="matric_number" type="text" placeholder="Enter manually if selected above" class="form-input">
        </div>

        <div class="grid sm:grid-cols-2 gap-4">
            <div><label class="form-label">Full Name *</label><input name="full_name" required class="form-input"></div>
            <div><label class="form-label">Email Address *</label><input name="email" type="email" required class="form-input"></div>
            <div><label class="form-label">Phone Number</label><input name="phone" class="form-input"></div>
            <div><label class="form-label">Department *</label>
                <select name="department_id" required class="form-input">
                    <option value="">Select…</option>
                    <?php foreach ($departments as $d): ?><option value="<?= (int) $d['id'] ?>"><?= e($d['name']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="sm:col-span-2"><label class="form-label">Programme *</label>
                <select name="programme_id" required class="form-input">
                    <option value="">Select…</option>
                    <?php foreach ($programmes as $p): ?><option value="<?= (int) $p['id'] ?>"><?= e($p['code'] . ' — ' . $p['name']) ?></option><?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="flex justify-end gap-3 pt-2">
            <a href="<?= e(url('admin/students/index.php')) ?>" class="btn-secondary">Cancel</a>
            <button type="submit" class="btn-primary">Register Student</button>
        </div>
    </form>
</div>
<?php include APP_ROOT . '/includes/footer.php'; ?>
