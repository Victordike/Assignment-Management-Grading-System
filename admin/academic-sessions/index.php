<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/config/app.php';

$currentUser = require_role(ROLE_ADMIN);
$errors = [];

if (is_post()) {
    csrf_require();
    $action = (string) ($_POST['action'] ?? 'create');
    $code = v_string($_POST['code'] ?? '', 40);
    $name = v_string($_POST['name'] ?? '', 100);
    $nd2Seg = strtoupper(v_string($_POST['nd2_segment_code'] ?? '', 40)) ?: null;
    $nd1Seg = strtoupper(v_string($_POST['nd1_segment_code'] ?? '', 40)) ?: null;
    $start = v_string($_POST['start_date'] ?? '', 10);
    $end = v_string($_POST['end_date'] ?? '', 10);
    $status = v_string($_POST['status'] ?? 'planned', 20);
    $isCurrent = isset($_POST['is_current']) ? 1 : 0;

    if ($action === 'set_current') {
        $sid = v_int($_POST['id'] ?? null, 1);
        if ($sid !== null) {
            db()->exec('UPDATE academic_sessions SET is_current = 0');
            db()->prepare('UPDATE academic_sessions SET is_current = 1, status = "active" WHERE id = ?')->execute([$sid]);
            audit_log('session_set_current', 'academic_session', $sid, 'Set as current active academic session.');
            flash_set('success', 'Current academic session updated.');
        }
        redirect('admin/academic-sessions/index.php');
    }

    if ($code === '' || $name === '' || $start === '' || $end === '') {
        $errors[] = 'Code, name, start date, and end date are required.';
    } elseif ($end <= $start) {
        $errors[] = 'End date must be after start date.';
    }
    if (!in_array($status, ['planned', 'active', 'closed'], true)) {
        $status = 'planned';
    }

    if ($errors === []) {
        try {
            $pdo = db();
            $pdo->beginTransaction();
            if ($isCurrent === 1) {
                $pdo->exec('UPDATE academic_sessions SET is_current = 0');
                $status = 'active';
            }
            if ($action === 'update') {
                $sid = v_int($_POST['id'] ?? null, 1);
                $pdo->prepare(
                    'UPDATE academic_sessions SET code = ?, name = ?, nd2_segment_code = ?, nd1_segment_code = ?, start_date = ?, end_date = ?, status = ?, is_current = ?
                     WHERE id = ?'
                )->execute([$code, $name, $nd2Seg, $nd1Seg, $start, $end, $status, $isCurrent, $sid]);
                audit_log('session_updated', 'academic_session', $sid, "Updated academic session {$code}");
                flash_set('success', 'Academic session updated.');
            } else {
                $pdo->prepare(
                    'INSERT INTO academic_sessions (code, name, nd2_segment_code, nd1_segment_code, start_date, end_date, status, is_current)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                )->execute([$code, $name, $nd2Seg, $nd1Seg, $start, $end, $status, $isCurrent]);
                $newId = (int) $pdo->lastInsertId();
                audit_log('session_created', 'academic_session', $newId, "Created academic session {$code}");
                flash_set('success', 'Academic session created.');
            }
            $pdo->commit();
            redirect('admin/academic-sessions/index.php');
        } catch (Throwable $e) {
            if (db()->inTransaction()) {
                db()->rollBack();
            }
            $errors[] = 'Could not save session (code may already exist).';
        }
    }
}

$sessions = db()->query('SELECT * FROM academic_sessions ORDER BY is_current DESC, start_date DESC')->fetchAll();
$editRow = null;
if (isset($_GET['edit'])) {
    $eid = v_int($_GET['edit'], 1);
    foreach ($sessions as $s) {
        if ((int) $s['id'] === $eid) {
            $editRow = $s;
            break;
        }
    }
}

$pageTitle = 'Academic Sessions';
$activeNav = 'sessions';
include APP_ROOT . '/includes/header.php';
?>
<div class="grid lg:grid-cols-3 gap-6">
    <div class="card p-6 h-fit">
        <h2 class="font-bold text-base mb-4"><?= $editRow ? 'Edit Academic Session' : 'Add Academic Session' ?></h2>
        <?php if ($errors !== []): ?>
            <div class="alert-danger mb-4 space-y-1">
                <?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach; ?>
            </div>
        <?php endif; ?>
        <form method="post" class="space-y-4">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= $editRow ? 'update' : 'create' ?>">
            <?php if ($editRow): ?><input type="hidden" name="id" value="<?= (int) $editRow['id'] ?>"><?php endif; ?>
            <div>
                <label class="form-label">Session Code *</label>
                <input name="code" type="text" required value="<?= e($editRow['code'] ?? '') ?>" placeholder="2026/2027" class="form-input">
            </div>
            <div>
                <label class="form-label">Display Name *</label>
                <input name="name" type="text" required value="<?= e($editRow['name'] ?? '') ?>" placeholder="2026/2027 Academic Session" class="form-input">
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="form-label">ND2 ID Segment</label>
                    <input name="nd2_segment_code" type="text" value="<?= e($editRow['nd2_segment_code'] ?? '') ?>" placeholder="ND2026" class="form-input">
                </div>
                <div>
                    <label class="form-label">ND1 ID Segment</label>
                    <input name="nd1_segment_code" type="text" value="<?= e($editRow['nd1_segment_code'] ?? '') ?>" placeholder="(leave blank if unset)" class="form-input">
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="form-label">Start Date *</label>
                    <input name="start_date" type="date" required value="<?= e($editRow['start_date'] ?? '') ?>" class="form-input">
                </div>
                <div>
                    <label class="form-label">End Date *</label>
                    <input name="end_date" type="date" required value="<?= e($editRow['end_date'] ?? '') ?>" class="form-input">
                </div>
            </div>
            <div>
                <label class="form-label">Status</label>
                <select name="status" class="form-input">
                    <?php foreach (['planned', 'active', 'closed'] as $st): ?>
                        <option value="<?= $st ?>" <?= ($editRow['status'] ?? 'planned') === $st ? 'selected' : '' ?>><?= ucfirst($st) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <label class="inline-flex items-center gap-2 text-sm">
                <input type="checkbox" name="is_current" value="1" <?= !empty($editRow['is_current']) ? 'checked' : '' ?> class="rounded border-slate-300">
                Set as current active session
            </label>
            <div class="flex gap-2 pt-1">
                <button type="submit" class="btn-primary flex-1"><?= $editRow ? 'Update Session' : 'Create Session' ?></button>
                <?php if ($editRow): ?><a href="<?= e(url('admin/academic-sessions/index.php')) ?>" class="btn-secondary">Cancel</a><?php endif; ?>
            </div>
        </form>
    </div>

    <div class="lg:col-span-2 card overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-200 dark:border-[#34445D]">
            <h2 class="font-bold text-base">Academic Sessions</h2>
        </div>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Code &amp; Name</th>
                        <th>Dates</th>
                        <th>ID Segments</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($sessions as $s): ?>
                        <tr>
                            <td>
                                <div class="font-semibold"><?= e($s['code']) ?> <?php if ((int) $s['is_current'] === 1): ?><span class="badge-success ml-1">Current</span><?php endif; ?></div>
                                <div class="text-xs text-[#52627A] dark:text-[#B8C7DC]"><?= e($s['name']) ?></div>
                            </td>
                            <td class="text-xs whitespace-nowrap"><?= e($s['start_date']) ?> → <?= e($s['end_date']) ?></td>
                            <td class="text-xs">
                                ND2: <code><?= e($s['nd2_segment_code'] ?: '—') ?></code><br>
                                ND1: <code><?= e($s['nd1_segment_code'] ?: 'Unset') ?></code>
                            </td>
                            <td><span class="<?= status_badge_class((string) $s['status']) ?>"><?= e(ucfirst((string) $s['status'])) ?></span></td>
                            <td class="text-right whitespace-nowrap space-x-1">
                                <a href="<?= e(url('admin/academic-sessions/index.php?edit=' . (int) $s['id'])) ?>" class="btn-secondary btn-sm">Edit</a>
                                <?php if ((int) $s['is_current'] !== 1): ?>
                                    <form method="post" class="inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="set_current">
                                        <input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
                                        <button type="submit" class="btn-secondary btn-sm">Set Current</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php include APP_ROOT . '/includes/footer.php'; ?>
