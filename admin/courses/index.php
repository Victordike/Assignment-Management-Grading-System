<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/config/app.php';

$currentUser = require_role(ROLE_ADMIN);
$departments = db()->query("SELECT id, name FROM departments WHERE status = 'active' ORDER BY name")->fetchAll();
$programmes = db()->query("SELECT id, department_id, code, name FROM programmes WHERE status = 'active' ORDER BY name")->fetchAll();
$lecturers = db()->query('SELECT l.id, l.staff_id, u.full_name FROM lecturers l JOIN users u ON u.id = l.user_id ORDER BY l.staff_id')->fetchAll();
$sessions = db()->query('SELECT id, code, name FROM academic_sessions ORDER BY is_current DESC, start_date DESC')->fetchAll();
$errors = [];

if (is_post()) {
    csrf_require();
    $action = (string) ($_POST['action'] ?? 'create_course');

    if ($action === 'assign_lecturer') {
        $courseId = v_int($_POST['course_id'] ?? null, 1);
        $lecturerId = v_int($_POST['lecturer_id'] ?? null, 1);
        $sessionId = v_int($_POST['academic_session_id'] ?? null, 1);
        $semester = in_array($_POST['semester'] ?? 'First', ALL_SEMESTERS, true) ? (string) $_POST['semester'] : 'First';
        if ($courseId && $lecturerId && $sessionId) {
            try {
                db()->prepare(
                    'INSERT INTO lecturer_courses (lecturer_id, course_id, academic_session_id, semester, status, assigned_by, assigned_at)
                     VALUES (?, ?, ?, ?, "active", ?, ?)
                     ON DUPLICATE KEY UPDATE status = "active"'
                )->execute([$lecturerId, $courseId, $sessionId, $semester, (int) $currentUser['id'], utc_now()]);
                audit_log('lecturer_course_assigned', 'course', $courseId, "Assigned lecturer #{$lecturerId} to course #{$courseId} ({$semester}).");
                flash_set('success', 'Lecturer assigned to course.');
            } catch (Throwable) {
                $errors[] = 'Could not assign lecturer to course.';
            }
        }
        redirect('admin/courses/index.php');
    } elseif ($action === 'remove_assignment') {
        $lcId = v_int($_POST['lc_id'] ?? null, 1);
        if ($lcId) {
            db()->prepare('UPDATE lecturer_courses SET status = "archived" WHERE id = ?')->execute([$lcId]);
            audit_log('lecturer_course_archived', 'lecturer_course', $lcId, 'Archived lecturer-course assignment.');
            flash_set('info', 'Lecturer assignment archived.');
        }
        redirect('admin/courses/index.php');
    } elseif ($action === 'toggle_course_status') {
        $courseId = v_int($_POST['course_id'] ?? null, 1);
        if ($courseId) {
            $cStmt = db()->prepare('SELECT code, status FROM courses WHERE id = ? LIMIT 1');
            $cStmt->execute([$courseId]);
            $courseRow = $cStmt->fetch();
            if ($courseRow) {
                $newStatus = $courseRow['status'] === 'active' ? 'inactive' : 'active';
                db()->prepare('UPDATE courses SET status = ? WHERE id = ?')->execute([$newStatus, $courseId]);
                audit_log('course_status_changed', 'course', $courseId, "Course {$courseRow['code']} set to {$newStatus}.");
                flash_set($newStatus === 'active' ? 'success' : 'warning', "Course {$courseRow['code']} is now {$newStatus}.");
            }
        }
        redirect('admin/courses/index.php');
    } else {
        $courseId = $action === 'update_course' ? v_int($_POST['id'] ?? null, 1) : null;
        $deptId = v_int($_POST['department_id'] ?? null, 1);
        $progId = v_int($_POST['programme_id'] ?? null, 1);
        $code = strtoupper(v_string($_POST['code'] ?? '', 30));
        $title = v_string($_POST['title'] ?? '', 180);
        $level = strtoupper(v_string($_POST['level'] ?? 'ND1', 5));
        $semester = in_array($_POST['semester'] ?? 'First', ALL_SEMESTERS, true) ? (string) $_POST['semester'] : 'First';
        $units = v_int($_POST['credit_units'] ?? 2, 1, 12) ?? 2;
        $desc = v_string($_POST['description'] ?? '', 2000);

        if (!$deptId || !$progId || $code === '' || $title === '' || !in_array($level, ALL_LEVELS, true)) {
            $errors[] = 'All required course fields must be provided.';
        } else {
            try {
                if ($action === 'update_course' && $courseId) {
                    db()->prepare(
                        'UPDATE courses SET department_id = ?, programme_id = ?, code = ?, title = ?, level = ?, semester = ?, credit_units = ?, description = ? WHERE id = ?'
                    )->execute([$deptId, $progId, $code, $title, $level, $semester, $units, $desc ?: null, $courseId]);
                    audit_log('course_updated', 'course', $courseId, "Updated course {$code} — {$title}.");
                    flash_set('success', "Course {$code} updated.");
                } else {
                    db()->prepare(
                        'INSERT INTO courses (department_id, programme_id, code, title, level, semester, credit_units, description, status)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, "active")'
                    )->execute([$deptId, $progId, $code, $title, $level, $semester, $units, $desc ?: null]);
                    $newId = (int) db()->lastInsertId();
                    audit_log('course_created', 'course', $newId, "Created course {$code} — {$title}.");
                    flash_set('success', "Course {$code} created.");
                }
                redirect('admin/courses/index.php');
            } catch (Throwable) {
                $errors[] = 'Course code already exists.';
            }
        }
    }
}

$courses = db()->query(
    'SELECT c.*, d.name AS dept_name, p.code AS prog_code
     FROM courses c JOIN departments d ON d.id = c.department_id JOIN programmes p ON p.id = c.programme_id
     ORDER BY c.level ASC, c.semester ASC, c.code ASC'
)->fetchAll();

$editCourse = null;
if (isset($_GET['edit'])) {
    $eid = v_int($_GET['edit'], 1);
    foreach ($courses as $c) {
        if ((int) $c['id'] === $eid) {
            $editCourse = $c;
            break;
        }
    }
}

$assignments = db()->query(
    'SELECT lc.id, lc.course_id, lc.semester, s.code AS session_code, l.staff_id, u.full_name AS lecturer_name
     FROM lecturer_courses lc
     JOIN academic_sessions s ON s.id = lc.academic_session_id
     JOIN lecturers l ON l.id = lc.lecturer_id
     JOIN users u ON u.id = l.user_id
     WHERE lc.status = "active"
     ORDER BY lc.assigned_at DESC'
)->fetchAll();

$assignByCourse = [];
foreach ($assignments as $a) {
    $assignByCourse[(int) $a['course_id']][] = $a;
}

$pageTitle = 'Courses & Lecturer Assignments';
$activeNav = 'courses';
include APP_ROOT . '/includes/header.php';
?>
<?php if ($errors !== []): ?><div class="alert-danger mb-5"><?php foreach ($errors as $err) echo '<div>' . e($err) . '</div>'; ?></div><?php endif; ?>

<div class="grid lg:grid-cols-2 gap-6 mb-6">
    <!-- Add / Edit Course -->
    <div class="card p-6">
        <h2 class="font-bold text-base mb-4"><?= $editCourse ? 'Edit Course' : 'Add New Course' ?></h2>
        <form method="post" class="space-y-3">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= $editCourse ? 'update_course' : 'create_course' ?>">
            <?php if ($editCourse): ?><input type="hidden" name="id" value="<?= (int) $editCourse['id'] ?>"><?php endif; ?>
            <div class="grid sm:grid-cols-2 gap-3">
                <div><label class="form-label text-xs">Course Code *</label><input name="code" required placeholder="COM 212" value="<?= e($editCourse['code'] ?? '') ?>" class="form-input py-2"></div>
                <div><label class="form-label text-xs">Credit Units</label><input name="credit_units" type="number" min="1" max="12" value="<?= (int) ($editCourse['credit_units'] ?? 3) ?>" class="form-input py-2"></div>
                <div class="sm:col-span-2"><label class="form-label text-xs">Course Title *</label><input name="title" required placeholder="Systems Analysis & Design" value="<?= e($editCourse['title'] ?? '') ?>" class="form-input py-2"></div>
                <div><label class="form-label text-xs">Department *</label>
                    <select name="department_id" required class="form-input py-2">
                        <?php foreach ($departments as $d): ?><option value="<?= (int) $d['id'] ?>" <?= (int) ($editCourse['department_id'] ?? 0) === (int) $d['id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div><label class="form-label text-xs">Programme *</label>
                    <select name="programme_id" required class="form-input py-2">
                        <?php foreach ($programmes as $p): ?><option value="<?= (int) $p['id'] ?>" <?= (int) ($editCourse['programme_id'] ?? 0) === (int) $p['id'] ? 'selected' : '' ?>><?= e($p['code'] . ' — ' . $p['name']) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div><label class="form-label text-xs">Level</label>
                    <select name="level" class="form-input py-2"><?php $curLevel = (string) ($editCourse['level'] ?? 'ND1'); foreach (ALL_LEVELS as $lv): ?><option value="<?= e($lv) ?>" <?= $curLevel === $lv ? 'selected' : '' ?>><?= e($lv) ?></option><?php endforeach; ?></select>
                </div>
                <div><label class="form-label text-xs">Semester</label>
                    <select name="semester" class="form-input py-2"><?php $curSem = (string) ($editCourse['semester'] ?? 'First'); foreach (ALL_SEMESTERS as $sm): ?><option value="<?= e($sm) ?>" <?= $curSem === $sm ? 'selected' : '' ?>><?= e($sm) ?></option><?php endforeach; ?></select>
                </div>
                <div class="sm:col-span-2"><label class="form-label text-xs">Description</label><textarea name="description" rows="2" class="form-input py-2" placeholder="Optional course description for accreditation files"><?= e($editCourse['description'] ?? '') ?></textarea></div>
            </div>
            <div class="flex gap-2">
                <button type="submit" class="btn-primary flex-1"><?= $editCourse ? 'Update Course' : 'Create Course' ?></button>
                <?php if ($editCourse): ?><a href="<?= e(url('admin/courses/index.php')) ?>" class="btn-secondary">Cancel</a><?php endif; ?>
            </div>
        </form>
    </div>

    <!-- Assign Lecturer -->
    <div class="card p-6">
        <h2 class="font-bold text-base mb-4">Assign Lecturer to Course</h2>
        <p class="text-xs text-[#52627A] dark:text-[#B8C7DC] mb-3">Lecturers may create and grade assignments <strong>only</strong> for courses assigned here (SRS §7.2).</p>
        <form method="post" class="space-y-3">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="assign_lecturer">
            <div><label class="form-label text-xs">Course *</label>
                <select name="course_id" required class="form-input py-2">
                    <option value="">Select course…</option>
                    <?php foreach ($courses as $c): ?><option value="<?= (int) $c['id'] ?>"><?= e($c['code'] . ' — ' . $c['title']) ?> (<?= e($c['level']) ?>)<?= $c['status'] !== 'active' ? ' [inactive]' : '' ?></option><?php endforeach; ?>
                </select>
            </div>
            <div><label class="form-label text-xs">Lecturer *</label>
                <select name="lecturer_id" required class="form-input py-2">
                    <option value="">Select lecturer…</option>
                    <?php foreach ($lecturers as $l): ?><option value="<?= (int) $l['id'] ?>"><?= e($l['staff_id'] . ' — ' . $l['full_name']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div><label class="form-label text-xs">Academic Session *</label>
                    <select name="academic_session_id" required class="form-input py-2">
                        <?php foreach ($sessions as $s): ?><option value="<?= (int) $s['id'] ?>"><?= e($s['code']) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div><label class="form-label text-xs">Semester</label>
                    <select name="semester" class="form-input py-2"><option value="First">First</option><option value="Second">Second</option></select>
                </div>
            </div>
            <button type="submit" class="btn-primary w-full">Assign Lecturer</button>
        </form>
    </div>
</div>

<div class="card overflow-hidden">
    <div class="px-6 py-4 border-b border-slate-200 dark:border-[#34445D] font-bold text-base">Course Catalogue &amp; Assigned Lecturers</div>
    <div class="table-wrap"><table class="data-table">
        <thead><tr><th>Code</th><th>Course Title</th><th>Level / Sem</th><th>Units</th><th>Assigned Lecturers</th><th>Status</th><th class="text-right">Action</th></tr></thead>
        <tbody>
            <?php if ($courses === []): ?>
                <tr><td colspan="7" class="text-center py-8 text-[#52627A] dark:text-[#B8C7DC]">No courses yet. Add one above.</td></tr>
            <?php endif; ?>
            <?php foreach ($courses as $c): ?>
                <tr>
                    <td class="font-mono font-semibold text-xs whitespace-nowrap"><?= e($c['code']) ?></td>
                    <td><div class="font-semibold"><?= e($c['title']) ?></div><div class="text-xs text-[#52627A] dark:text-[#B8C7DC]"><?= e($c['prog_code']) ?> · <?= e($c['dept_name']) ?></div></td>
                    <td class="text-xs whitespace-nowrap"><span class="badge-primary"><?= e($c['level']) ?></span> <?= e($c['semester']) ?></td>
                    <td class="text-xs"><?= (int) $c['credit_units'] ?></td>
                    <td class="text-xs space-y-1">
                        <?php $list = $assignByCourse[(int) $c['id']] ?? []; ?>
                        <?php if ($list === []): ?>
                            <span class="text-[#52627A] dark:text-[#B8C7DC]">None assigned</span>
                        <?php else: ?>
                            <?php foreach ($list as $a): ?>
                                <div class="flex items-center justify-between gap-2 card-muted px-2 py-1">
                                    <span><strong><?= e($a['lecturer_name']) ?></strong> (<?= e($a['session_code']) ?>, <?= e($a['semester']) ?>)</span>
                                    <form method="post" class="inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="remove_assignment">
                                        <input type="hidden" name="lc_id" value="<?= (int) $a['id'] ?>">
                                        <button type="submit" class="text-[#DC2626] hover:underline text-[11px]">Archive</button>
                                    </form>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </td>
                    <td><span class="<?= status_badge_class((string) $c['status']) ?>"><?= e(ucfirst((string) $c['status'])) ?></span></td>
                    <td class="text-right whitespace-nowrap space-x-1">
                        <a href="<?= e(url('admin/courses/index.php?edit=' . (int) $c['id'])) ?>" class="btn-secondary btn-sm">Edit</a>
                        <?php if ($c['status'] === 'active'): ?>
                            <form method="post" class="inline" data-confirm="Deactivate this course? It will no longer be offered for new assignments or enrolments.">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="toggle_course_status">
                                <input type="hidden" name="course_id" value="<?= (int) $c['id'] ?>">
                                <button type="submit" class="btn-secondary btn-sm">Deactivate</button>
                            </form>
                        <?php else: ?>
                            <form method="post" class="inline">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="toggle_course_status">
                                <input type="hidden" name="course_id" value="<?= (int) $c['id'] ?>">
                                <button type="submit" class="btn-success btn-sm">Activate</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table></div>
</div>
<?php include APP_ROOT . '/includes/footer.php'; ?>
