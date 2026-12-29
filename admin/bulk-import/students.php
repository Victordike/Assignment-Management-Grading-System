<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/config/app.php';
require_once APP_ROOT . '/includes/upload_service.php';
require_once APP_ROOT . '/includes/csv_import_service.php';

$currentUser = require_role(ROLE_ADMIN);

if (isset($_GET['template'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="amgs_students_template.csv"');
    $out = fopen('php://output', 'wb');
    fputcsv($out, ['matric_number', 'full_name', 'email', 'phone', 'department_code', 'programme_code', 'level', 'academic_session', 'status']);
    fputcsv($out, ['ND2025/1010/001', 'Sample Student Name', 'student.sample@fpogbonny.edu.ng', '08000000002', 'CSC', 'ND-CSC', 'ND2', '2025/2026', 'active']);
    fclose($out);
    exit;
}

$preview = null;
$importReport = null;
$errors = [];

if (is_post()) {
    csrf_require();
    $action = (string) ($_POST['action'] ?? 'preview');

    if ($action === 'preview' && !empty($_FILES['csv_file'])) {
        $up = handle_secure_upload($_FILES['csv_file'], 'imports', (int) $currentUser['id'], ['csv'], 5242880);
        if (!$up['ok']) {
            $errors[] = $up['error'] ?? 'CSV upload failed.';
        } else {
            $fStmt = db()->prepare('SELECT * FROM uploaded_files WHERE id = ? LIMIT 1');
            $fStmt->execute([(int) $up['file_id']]);
            $fRow = $fStmt->fetch();
            $parsed = csv_parse_file(APP_ROOT . '/' . $fRow['relative_path'], ['matric_number', 'full_name', 'email', 'department_code', 'programme_code', 'level', 'academic_session']);
            if (!$parsed['ok']) {
                $errors[] = $parsed['error'] ?? 'Invalid CSV file.';
            } else {
                $validated = csv_validate_students($parsed['rows']);
                $logStmt = db()->prepare(
                    'INSERT INTO user_import_logs (import_type, file_id, original_filename, total_rows, duplicate_count, invalid_count, status, imported_by, created_at)
                     VALUES ("student", ?, ?, ?, ?, ?, "previewed", ?, ?)'
                );
                $logStmt->execute([
                    (int) $up['file_id'],
                    $fRow['original_name'],
                    count($validated['rows']),
                    $validated['counts']['duplicate'],
                    $validated['counts']['invalid'],
                    (int) $currentUser['id'],
                    utc_now(),
                ]);
                $logId = (int) db()->lastInsertId();
                $_SESSION['csv_preview_student_' . $logId] = $validated['rows'];
                $preview = ['log_id' => $logId, 'rows' => $validated['rows'], 'counts' => $validated['counts'], 'filename' => $fRow['original_name']];
            }
        }
    } elseif ($action === 'confirm') {
        $logId = v_int($_POST['log_id'] ?? null, 1);
        $sessionKey = 'csv_preview_student_' . $logId;
        $rows = $_SESSION[$sessionKey] ?? null;
        if (!$logId || !is_array($rows)) {
            $errors[] = 'Preview session expired. Please upload the CSV file again.';
        } else {
            $pdo = db();
            $success = 0; $dup = 0; $inv = 0; $fail = 0;
            $links = [];
            $insRowLog = $pdo->prepare(
                'INSERT INTO user_import_rows (import_log_id, row_number, identifier_value, email_value, outcome, reason, raw_data)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );

            foreach ($rows as $r) {
                if ($r['outcome'] === 'duplicate') {
                    $dup++;
                    $insRowLog->execute([$logId, $r['row_number'], $r['identifier'], $r['email'], 'duplicate', $r['reason'], json_encode($r)]);
                    continue;
                }
                if ($r['outcome'] !== 'valid') {
                    $inv++;
                    $insRowLog->execute([$logId, $r['row_number'], $r['identifier'], $r['email'], 'invalid', $r['reason'], json_encode($r)]);
                    continue;
                }
                $pdo->beginTransaction();
                try {
                    $chk = $pdo->prepare('SELECT 1 FROM users WHERE LOWER(email) = ? UNION SELECT 1 FROM students WHERE UPPER(matric_number) = ? LIMIT 1');
                    $chk->execute([$r['email'], $r['identifier']]);
                    if ($chk->fetchColumn()) {
                        $pdo->rollBack();
                        $dup++;
                        $insRowLog->execute([$logId, $r['row_number'], $r['identifier'], $r['email'], 'duplicate', 'Already exists at import time.', json_encode($r)]);
                        continue;
                    }
                    $now = utc_now();
                    $pdo->prepare('INSERT INTO users (role, email, full_name, phone, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
                        ->execute([ROLE_STUDENT, $r['email'], $r['full_name'], $r['phone'] ?: null, USER_PENDING, $now, $now]);
                    $uid = (int) $pdo->lastInsertId();
                    $pdo->prepare(
                        'INSERT INTO students (user_id, matric_number, department_id, programme_id, academic_session_id, identifier_format_id, current_level, status, created_at, updated_at)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                    )->execute([$uid, $r['identifier'], (int) $r['dept_id'], (int) $r['prog_id'], (int) $r['session_id'], $r['format_id'], $r['level'], $r['status'], $now, $now]);
                    $studentId = (int) $pdo->lastInsertId();
                    $pdo->prepare(
                        'INSERT INTO student_level_history (student_id, from_level, to_level, academic_session_id, new_matric_number, notes, recorded_by, recorded_at)
                         VALUES (?, NULL, ?, ?, ?, "Imported via CSV.", ?, ?)'
                    )->execute([$studentId, $r['level'], (int) $r['session_id'], $r['identifier'], (int) $currentUser['id'], $now]);
                    $tok = create_password_token($uid, 'activation', (int) $currentUser['id']);
                    $pdo->commit();
                    $success++;
                    $links[] = ['id' => $r['identifier'], 'email' => $r['email'], 'url' => absolute_url('activate.php?token=' . urlencode($tok))];
                    $insRowLog->execute([$logId, $r['row_number'], $r['identifier'], $r['email'], 'success', 'Imported successfully.', json_encode($r)]);
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $fail++;
                    $insRowLog->execute([$logId, $r['row_number'], $r['identifier'], $r['email'], 'failed', $e->getMessage(), json_encode($r)]);
                }
            }

            $pdo->prepare(
                'UPDATE user_import_logs SET success_count = ?, duplicate_count = ?, invalid_count = ?, failed_count = ?, status = "completed", completed_at = ?
                 WHERE id = ?'
            )->execute([$success, $dup, $inv, $fail, utc_now(), $logId]);
            unset($_SESSION[$sessionKey]);
            audit_log('csv_import_students', 'user_import_log', $logId, "Imported {$success} students ({$dup} duplicates, {$inv} invalid, {$fail} failed).");
            $importReport = ['success' => $success, 'duplicate' => $dup, 'invalid' => $inv, 'failed' => $fail, 'links' => $links];
        }
    }
}

$history = db()->query('SELECT * FROM user_import_logs WHERE import_type = "student" ORDER BY created_at DESC LIMIT 10')->fetchAll();
$pageTitle = 'Bulk Import Students (CSV)';
$activeNav = 'import_students';
include APP_ROOT . '/includes/header.php';
?>
<div class="space-y-6">
    <div class="alert-info flex flex-wrap items-center justify-between gap-3">
        <div class="text-xs">Columns: <code>matric_number, full_name, email, phone, department_code, programme_code, level, academic_session, status</code>. No passwords allowed.</div>
        <a href="<?= e(url('admin/bulk-import/students.php?template=1')) ?>" class="btn-secondary btn-sm">Download Template CSV</a>
    </div>

    <?php if ($errors !== []): ?><div class="alert-danger"><?php foreach ($errors as $err) echo '<div>' . e($err) . '</div>'; ?></div><?php endif; ?>

    <?php if ($importReport): ?>
        <div class="card p-6 space-y-4">
            <h2 class="font-bold text-base">Import Summary</h2>
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-center">
                <div class="alert-success"><div class="text-2xl font-bold"><?= $importReport['success'] ?></div><div class="text-xs">Imported</div></div>
                <div class="alert-warning"><div class="text-2xl font-bold"><?= $importReport['duplicate'] ?></div><div class="text-xs">Duplicates Skipped</div></div>
                <div class="alert-danger"><div class="text-2xl font-bold"><?= $importReport['invalid'] ?></div><div class="text-xs">Invalid Rejected</div></div>
                <div class="alert-info"><div class="text-2xl font-bold"><?= $importReport['failed'] ?></div><div class="text-xs">Failed</div></div>
            </div>
            <?php if ($importReport['links'] !== []): ?>
                <div class="pt-3 border-t border-slate-200 dark:border-[#34445D]">
                    <h3 class="text-sm font-semibold mb-2">One-Time Activation Links</h3>
                    <div class="max-h-60 overflow-y-auto space-y-1.5 text-xs">
                        <?php foreach ($importReport['links'] as $lk): ?>
                            <div class="card-muted p-2 flex flex-wrap justify-between gap-2">
                                <span><strong><?= e($lk['id']) ?></strong> (<?= e($lk['email']) ?>)</span>
                                <code class="break-all"><?= e($lk['url']) ?></code>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    <?php elseif ($preview): ?>
        <div class="card overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-200 dark:border-[#34445D] flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="font-bold text-base">Validation Preview — <?= e($preview['filename']) ?></h2>
                    <p class="text-xs text-[#52627A] dark:text-[#B8C7DC]">Valid: <strong><?= $preview['counts']['valid'] ?></strong> · Duplicate: <strong><?= $preview['counts']['duplicate'] ?></strong> · Invalid: <strong><?= $preview['counts']['invalid'] ?></strong></p>
                </div>
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="confirm">
                    <input type="hidden" name="log_id" value="<?= (int) $preview['log_id'] ?>">
                    <button type="submit" class="btn-primary" <?= $preview['counts']['valid'] === 0 ? 'disabled' : '' ?>>Confirm &amp; Import <?= $preview['counts']['valid'] ?> Valid Rows</button>
                </form>
            </div>
            <div class="table-wrap"><table class="data-table">
                <thead><tr><th>Row</th><th>Matric No</th><th>Name / Email</th><th>Level / Prog</th><th>Outcome</th><th>Reason</th></tr></thead>
                <tbody>
                    <?php foreach ($preview['rows'] as $r): ?>
                        <tr>
                            <td class="text-xs"><?= (int) $r['row_number'] ?></td>
                            <td class="font-mono text-xs"><?= e($r['identifier']) ?></td>
                            <td class="text-xs"><strong><?= e($r['full_name']) ?></strong><br><?= e($r['email']) ?></td>
                            <td class="text-xs"><?= e($r['level']) ?> · <?= e($r['prog_code']) ?></td>
                            <td><span class="<?= status_badge_class($r['outcome'] === 'valid' ? 'success' : $r['outcome']) ?>"><?= e(ucfirst($r['outcome'])) ?></span></td>
                            <td class="text-xs text-[#52627A] dark:text-[#B8C7DC]"><?= e($r['reason'] ?: 'Ready to import') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table></div>
        </div>
    <?php else: ?>
        <form method="post" enctype="multipart/form-data" class="card p-6 sm:p-8 max-w-xl space-y-4">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="preview">
            <div>
                <label class="form-label">Select Students CSV File *</label>
                <input type="file" name="csv_file" accept=".csv,text/csv" required class="form-input">
            </div>
            <button type="submit" class="btn-primary">Upload &amp; Preview Validation</button>
        </form>
    <?php endif; ?>

    <div class="card overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-200 dark:border-[#34445D] font-bold text-sm">Recent Student Imports</div>
        <div class="table-wrap"><table class="data-table">
            <thead><tr><th>Date</th><th>File</th><th>Total</th><th>Imported</th><th>Duplicates</th><th>Invalid</th><th>Status</th></tr></thead>
            <tbody>
                <?php if ($history === []): ?>
                    <tr><td colspan="7" class="text-center py-6 text-xs text-[#52627A] dark:text-[#B8C7DC]">No import batches yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($history as $h): ?>
                        <tr>
                            <td class="text-xs whitespace-nowrap"><?= e(format_dt((string) $h['created_at'])) ?></td>
                            <td class="text-xs"><?= e($h['original_filename']) ?></td>
                            <td class="text-xs"><?= (int) $h['total_rows'] ?></td>
                            <td class="text-xs text-[#16A34A] font-semibold"><?= (int) $h['success_count'] ?></td>
                            <td class="text-xs"><?= (int) $h['duplicate_count'] ?></td>
                            <td class="text-xs text-[#DC2626]"><?= (int) $h['invalid_count'] ?></td>
                            <td><span class="<?= status_badge_class((string) $h['status']) ?>"><?= e(ucfirst((string) $h['status'])) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table></div>
    </div>
</div>
<?php include APP_ROOT . '/includes/footer.php'; ?>
