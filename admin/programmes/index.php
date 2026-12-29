<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/config/app.php';

$currentUser = require_role(ROLE_ADMIN);
$faculties = db()->query('SELECT id, code, name FROM faculties ORDER BY name')->fetchAll();
$departments = db()->query("SELECT d.id, d.faculty_id, d.code, d.name, d.status FROM departments d ORDER BY d.name")->fetchAll();
$deptIds = array_map(static fn (array $d): int => (int) $d['id'], $departments);
$errors = [];

$accStatuses = ['accredited' => 'Accredited', 'pending' => 'Pending', 'not_accredited' => 'Not Accredited', 'expired' => 'Expired'];
$awards = ['ND', 'HND', 'NCE', 'BSc', 'MSc'];

$cleanDate = static function (mixed $raw): ?string {
    $raw = trim((string) $raw);
    if ($raw === '') {
        return null;
    }
    $d = DateTimeImmutable::createFromFormat('Y-m-d', $raw);
    return ($d !== false && $d->format('Y-m-d') === $raw) ? $raw : null;
};

if (is_post()) {
    csrf_require();
    $action = (string) ($_POST['action'] ?? 'create');
    $deptId = v_int($_POST['department_id'] ?? null, 1);
    $code = strtoupper(v_string($_POST['code'] ?? '', 30));
    $name = v_string($_POST['name'] ?? '', 160);
    $award = v_string($_POST['award_type'] ?? 'ND', 40) ?: 'ND';
    $duration = v_int($_POST['duration_years'] ?? 2, 1, 8) ?? 2;
    $accStatus = (string) ($_POST['accreditation_status'] ?? 'pending');
    $accBody = v_string($_POST['accreditation_body'] ?? '', 120);
    $accRef = v_string($_POST['accreditation_ref'] ?? '', 80);
    $accNotes = v_string($_POST['accreditation_notes'] ?? '', 2000);
    $status = in_array($_POST['status'] ?? 'active', ['active', 'inactive'], true) ? (string) $_POST['status'] : 'active';

    $accOnRaw = trim((string) ($_POST['accredited_on'] ?? ''));
    $accExpRaw = trim((string) ($_POST['accreditation_expires_on'] ?? ''));
    $accOn = $cleanDate($accOnRaw);
    $accExp = $cleanDate($accExpRaw);

    if (!isset($accStatuses[$accStatus])) {
        $accStatus = 'pending';
    }
    if ($deptId === null || !in_array($deptId, $deptIds, true)) {
        $errors[] = 'Select a valid department.';
    }
    if ($code === '' || $name === '') {
        $errors[] = 'Department, code, and programme name are required.';
    }
    if ($accOnRaw !== '' && $accOn === null) {
        $errors[] = 'Accreditation date is not valid. Use the date field.';
    }
    if ($accExpRaw !== '' && $accExp === null) {
        $errors[] = 'Accreditation expiry date is not valid. Use the date field.';
    }
    if ($accOn !== null && $accExp !== null && $accExp < $accOn) {
        $errors[] = 'Accreditation expiry date cannot be before the accreditation date.';
    }

    if ($errors === []) {
        try {
            if ($action === 'update') {
                $id = v_int($_POST['id'] ?? null, 1);
                db()->prepare(
                    'UPDATE programmes
                     SET department_id = ?, code = ?, name = ?, award_type = ?, duration_years = ?,
                         accreditation_status = ?, accreditation_body = ?, accreditation_ref = ?,
                         accredited_on = ?, accreditation_expires_on = ?, accreditation_notes = ?, status = ?
                     WHERE id = ?'
                )->execute([
                    $deptId, $code, $name, $award, $duration,
                    $accStatus, $accBody ?: null, $accRef ?: null,
                    $accOn, $accExp, $accNotes ?: null, $status, $id,
                ]);
                audit_log('programme_updated', 'programme', $id, "Updated programme {$code}.");
                flash_set('success', 'Programme updated.');
            } else {
                db()->prepare(
                    'INSERT INTO programmes
                     (department_id, code, name, award_type, duration_years, accreditation_status, accreditation_body, accreditation_ref, accredited_on, accreditation_expires_on, accreditation_notes, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                )->execute([
                    $deptId, $code, $name, $award, $duration,
                    $accStatus, $accBody ?: null, $accRef ?: null,
                    $accOn, $accExp, $accNotes ?: null, $status,
                ]);
                $newId = (int) db()->lastInsertId();
                audit_log('programme_created', 'programme', $newId, "Created programme {$code}.");
                flash_set('success', 'Programme created.');
            }
            redirect('admin/programmes/index.php');
        } catch (Throwable) {
            $errors[] = 'Programme code already exists.';
        }
    }
}

$facultyFilter = v_int($_GET['faculty_id'] ?? null, 1);
$deptFilter = v_int($_GET['department_id'] ?? null, 1);
$accFilter = (string) ($_GET['accreditation'] ?? '');
if (!isset($accStatuses[$accFilter])) {
    $accFilter = '';
}

$where = [];
$params = [];
if ($facultyFilter !== null) {
    $where[] = 'd.faculty_id = ?';
    $params[] = $facultyFilter;
}
if ($deptFilter !== null) {
    $where[] = 'p.department_id = ?';
    $params[] = $deptFilter;
}
if ($accFilter !== '') {
    $where[] = 'p.accreditation_status = ?';
    $params[] = $accFilter;
}
$whereSql = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = db()->prepare(
    "SELECT p.*, d.name AS dept_name, f.name AS faculty_name, f.code AS faculty_code,
            (SELECT COUNT(*) FROM courses c WHERE c.programme_id = p.id) AS course_count,
            (SELECT COUNT(*) FROM students s WHERE s.programme_id = p.id) AS stu_count
     FROM programmes p
     JOIN departments d ON d.id = p.department_id
     JOIN faculties f ON f.id = d.faculty_id
     {$whereSql}
     ORDER BY f.name, d.name, p.name"
);
$stmt->execute($params);
$programmes = $stmt->fetchAll();

$editRow = null;
if (isset($_GET['edit'])) {
    $eid = v_int($_GET['edit'], 1);
    foreach ($programmes as $p) {
        if ((int) $p['id'] === $eid) {
            $editRow = $p;
            break;
        }
    }
    if ($editRow === null) {
        $eStmt = db()->prepare('SELECT * FROM programmes WHERE id = ? LIMIT 1');
        $eStmt->execute([$eid]);
        $editRow = $eStmt->fetch() ?: null;
    }
}

$editFacultyId = 0;
if ($editRow !== null) {
    foreach ($departments as $d) {
        if ((int) $d['id'] === (int) $editRow['department_id']) {
            $editFacultyId = (int) $d['faculty_id'];
            break;
        }
    }
}

// Accreditation records that expired or will expire within 90 days.
$reviewLimit = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('+90 days')->format('Y-m-d');
$today = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d');
$expStmt = db()->prepare(
    "SELECT id, code, name, accreditation_expires_on
     FROM programmes
     WHERE status = 'active' AND accreditation_expires_on IS NOT NULL AND accreditation_expires_on <= ?
     ORDER BY accreditation_expires_on ASC"
);
$expStmt->execute([$reviewLimit]);
$expiring = $expStmt->fetchAll();

$accBadge = static fn (string $s): string => match ($s) {
    'accredited' => 'badge-success',
    'pending' => 'badge-warning',
    'not_accredited', 'expired' => 'badge-danger',
    default => 'badge-info',
};

$filterQuery = array_filter([
    'faculty_id' => $facultyFilter,
    'department_id' => $deptFilter,
    'accreditation' => $accFilter,
], static fn ($v): bool => $v !== null && $v !== '');

$pageTitle = 'Programmes';
$activeNav = 'programmes';
include APP_ROOT . '/includes/header.php';
?>
<?php if ($expiring !== []): ?>
    <div class="alert-warning mb-5">
        <div class="font-semibold mb-1">Accreditation Review Needed (<?= count($expiring) ?>)</div>
        <ul class="text-xs space-y-0.5">
            <?php foreach ($expiring as $ex): ?>
                <li>
                    <a href="<?= e(url('admin/programmes/index.php?edit=' . (int) $ex['id'])) ?>" class="underline font-semibold"><?= e($ex['code'] . ' — ' . $ex['name']) ?></a>
                    — <?= $ex['accreditation_expires_on'] < $today ? 'expired on' : 'expires on' ?> <?= e(date('d M Y', strtotime((string) $ex['accreditation_expires_on']) ?: time())) ?>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="grid lg:grid-cols-3 gap-6">
    <div class="card p-6 h-fit">
        <h2 class="font-bold text-base mb-4"><?= $editRow ? 'Edit Programme' : 'Add Programme' ?></h2>
        <?php if ($errors !== []): ?><div class="alert-danger mb-4"><?php foreach ($errors as $err) echo '<div>' . e($err) . '</div>'; ?></div><?php endif; ?>
        <form method="post" class="space-y-4">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= $editRow ? 'update' : 'create' ?>">
            <?php if ($editRow): ?><input type="hidden" name="id" value="<?= (int) $editRow['id'] ?>"><?php endif; ?>
            <div><label class="form-label">School</label>
                <select id="prog-faculty" class="form-input">
                    <option value="">All schools</option>
                    <?php foreach ($faculties as $f): ?><option value="<?= (int) $f['id'] ?>" <?= $editFacultyId === (int) $f['id'] ? 'selected' : '' ?>><?= e($f['code'] . ' — ' . $f['name']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div><label class="form-label">Department *</label>
                <select name="department_id" required class="form-input" data-parent-select="#prog-faculty">
                    <option value="">Select…</option>
                    <?php foreach ($departments as $d): ?><option value="<?= (int) $d['id'] ?>" data-parent="<?= (int) $d['faculty_id'] ?>" <?= (int) ($editRow['department_id'] ?? 0) === (int) $d['id'] ? 'selected' : '' ?>><?= e($d['name']) ?><?= $d['status'] !== 'active' ? ' (inactive)' : '' ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div><label class="form-label">Code *</label><input name="code" required value="<?= e($editRow['code'] ?? '') ?>" placeholder="ND-CSC" class="form-input"></div>
                <div><label class="form-label">Award Type</label>
                    <select name="award_type" class="form-input">
                        <?php $curAward = (string) ($editRow['award_type'] ?? 'ND'); ?>
                        <?php foreach (array_unique(array_merge($awards, [$curAward])) as $aw): ?><option value="<?= e($aw) ?>" <?= $curAward === $aw ? 'selected' : '' ?>><?= e($aw) ?></option><?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div><label class="form-label">Programme Name *</label><input name="name" required value="<?= e($editRow['name'] ?? '') ?>" placeholder="ND Computer Science" class="form-input"></div>
            <div class="grid grid-cols-2 gap-3">
                <div><label class="form-label">Duration (years)</label><input name="duration_years" type="number" min="1" max="8" value="<?= (int) ($editRow['duration_years'] ?? 2) ?>" class="form-input"></div>
                <div><label class="form-label">Status</label>
                    <select name="status" class="form-input">
                        <option value="active" <?= ($editRow['status'] ?? 'active') === 'active' ? 'selected' : '' ?>>Active</option>
                        <option value="inactive" <?= ($editRow['status'] ?? '') === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                    </select>
                </div>
            </div>

            <div class="pt-3 border-t border-slate-200 dark:border-[#34445D]">
                <h3 class="text-sm font-semibold mb-3">Accreditation Record</h3>
                <div class="space-y-3">
                    <div><label class="form-label">Accreditation Status</label>
                        <select name="accreditation_status" class="form-input">
                            <?php $curAcc = (string) ($editRow['accreditation_status'] ?? 'pending'); ?>
                            <?php foreach ($accStatuses as $key => $label): ?><option value="<?= $key ?>" <?= $curAcc === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div><label class="form-label">Accrediting Body</label><input name="accreditation_body" value="<?= e($editRow['accreditation_body'] ?? '') ?>" placeholder="NBTE" class="form-input"></div>
                    <div><label class="form-label">Accreditation Reference</label><input name="accreditation_ref" value="<?= e($editRow['accreditation_ref'] ?? '') ?>" placeholder="Certificate or letter number" class="form-input"></div>
                    <div class="grid grid-cols-2 gap-3">
                        <div><label class="form-label">Accredited On</label><input name="accredited_on" type="date" value="<?= e($editRow['accredited_on'] ?? '') ?>" class="form-input"></div>
                        <div><label class="form-label">Expires / Review Due</label><input name="accreditation_expires_on" type="date" value="<?= e($editRow['accreditation_expires_on'] ?? '') ?>" class="form-input"></div>
                    </div>
                    <div><label class="form-label">Notes</label><textarea name="accreditation_notes" rows="2" class="form-input" placeholder="Visitation notes, conditions, panel comments…"><?= e($editRow['accreditation_notes'] ?? '') ?></textarea></div>
                </div>
            </div>

            <div class="flex gap-2">
                <button type="submit" class="btn-primary flex-1"><?= $editRow ? 'Update' : 'Create' ?></button>
                <?php if ($editRow): ?><a href="<?= e(url('admin/programmes/index.php')) ?>" class="btn-secondary">Cancel</a><?php endif; ?>
            </div>
        </form>
    </div>

    <div class="lg:col-span-2 card overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-200 dark:border-[#34445D] flex flex-wrap items-center justify-between gap-3">
            <div class="font-bold text-base">All Programmes</div>
            <form method="get" class="flex flex-wrap items-end gap-2">
                <div>
                    <label class="form-label text-xs">School</label>
                    <select id="filter-faculty" name="faculty_id" class="form-input py-1.5 text-xs">
                        <option value="">All</option>
                        <?php foreach ($faculties as $f): ?><option value="<?= (int) $f['id'] ?>" <?= $facultyFilter === (int) $f['id'] ? 'selected' : '' ?>><?= e($f['code']) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="form-label text-xs">Department</label>
                    <select name="department_id" class="form-input py-1.5 text-xs" data-parent-select="#filter-faculty">
                        <option value="">All</option>
                        <?php foreach ($departments as $d): ?><option value="<?= (int) $d['id'] ?>" data-parent="<?= (int) $d['faculty_id'] ?>" <?= $deptFilter === (int) $d['id'] ? 'selected' : '' ?>><?= e($d['code']) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="form-label text-xs">Accreditation</label>
                    <select name="accreditation" class="form-input py-1.5 text-xs">
                        <option value="">All</option>
                        <?php foreach ($accStatuses as $key => $label): ?><option value="<?= $key ?>" <?= $accFilter === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="btn-primary btn-sm py-1.5">Filter</button>
                <?php if ($filterQuery !== []): ?><a href="<?= e(url('admin/programmes/index.php')) ?>" class="btn-secondary btn-sm py-1.5">Reset</a><?php endif; ?>
            </form>
        </div>
        <div class="table-wrap"><table class="data-table">
            <thead><tr><th>Code</th><th>Programme</th><th>School / Department</th><th>Accreditation</th><th>Courses / Students</th><th>Status</th><th class="text-right">Action</th></tr></thead>
            <tbody>
                <?php if ($programmes === []): ?>
                    <tr><td colspan="7" class="text-center py-8 text-[#52627A] dark:text-[#B8C7DC]">No programmes match these filters.</td></tr>
                <?php else: ?>
                    <?php foreach ($programmes as $p): ?>
                        <tr>
                            <td class="font-mono font-semibold text-xs"><?= e($p['code']) ?></td>
                            <td><div class="font-semibold"><?= e($p['name']) ?></div><span class="text-xs text-[#52627A] dark:text-[#B8C7DC]"><?= e($p['award_type']) ?> · <?= (int) $p['duration_years'] ?> years</span></td>
                            <td class="text-xs"><div class="font-semibold"><?= e($p['faculty_name']) ?></div><div class="text-[#52627A] dark:text-[#B8C7DC]"><?= e($p['dept_name']) ?></div></td>
                            <td class="text-xs">
                                <span class="<?= $accBadge((string) $p['accreditation_status']) ?>"><?= e($accStatuses[$p['accreditation_status']] ?? ucfirst((string) $p['accreditation_status'])) ?></span>
                                <?php if (!empty($p['accreditation_body'])): ?><div class="mt-1 text-[#52627A] dark:text-[#B8C7DC]"><?= e($p['accreditation_body']) ?><?= !empty($p['accreditation_ref']) ? ' · ' . e($p['accreditation_ref']) : '' ?></div><?php endif; ?>
                                <?php if (!empty($p['accreditation_expires_on'])): ?><div class="mt-1 <?= $p['accreditation_expires_on'] < $today ? 'text-[#DC2626] font-semibold' : 'text-[#52627A] dark:text-[#B8C7DC]' ?>"><?= $p['accreditation_expires_on'] < $today ? 'Expired' : 'Expires' ?>: <?= e(date('d M Y', strtotime((string) $p['accreditation_expires_on']) ?: time())) ?></div><?php endif; ?>
                            </td>
                            <td class="text-xs"><?= (int) $p['course_count'] ?> / <?= (int) $p['stu_count'] ?></td>
                            <td><span class="<?= status_badge_class((string) $p['status']) ?>"><?= e(ucfirst((string) $p['status'])) ?></span></td>
                            <td class="text-right"><a href="<?= e(url('admin/programmes/index.php?edit=' . (int) $p['id'])) ?>" class="btn-secondary btn-sm">Edit</a></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table></div>
    </div>
</div>
<?php include APP_ROOT . '/includes/footer.php'; ?>
