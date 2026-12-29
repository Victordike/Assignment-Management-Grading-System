<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/config/app.php';
require_once APP_ROOT . '/includes/ca_service.php';

$currentUser = require_role(ROLE_LECTURER);
$lecturerId = (int) $currentUser['lecturer_id'];
$offerings = ca_offerings_for_lecturer($lecturerId);
$offeringId = v_int($_GET['offering'] ?? null, 1);
if ($offeringId === null && $offerings !== []) {
    $offeringId = (int) $offerings[0]['id'];
}
$offering = $offeringId !== null ? ca_offering_get($lecturerId, $offeringId) : null;
$students = $offering !== null ? ca_offering_students((int) $offering['course_id'], (int) $offering['academic_session_id'], (string) $offering['semester']) : [];

$pageTitle = 'My Students';
$activeNav = 'students';
include APP_ROOT . '/includes/header.php';
?>
<?php if ($offerings === []): ?>
    <div class="card p-8 text-center text-sm text-[#52627A] dark:text-[#B8C7DC]">No courses are assigned to you yet. Contact the administrator.</div>
<?php else: ?>
    <div class="card p-5 mb-6 flex flex-wrap items-end justify-between gap-3">
        <form method="get" class="flex flex-wrap items-end gap-3">
            <div>
                <label for="offering" class="form-label text-xs">Course</label>
                <select id="offering" name="offering" class="form-input py-2" onchange="this.form.submit()">
                    <?php foreach ($offerings as $o): ?>
                        <option value="<?= (int) $o['id'] ?>" <?= $offeringId === (int) $o['id'] ? 'selected' : '' ?>>
                            <?= e($o['course_code'] . ' — ' . $o['course_title'] . ' (' . $o['session_code'] . ', ' . $o['semester'] . ')') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <noscript><button type="submit" class="btn-secondary btn-sm">Open</button></noscript>
        </form>
        <?php if ($offering !== null): ?>
            <div class="flex flex-wrap gap-2">
                <a href="<?= e(url('lecturer/ca/index.php?offering=' . $offeringId)) ?>" class="btn-primary btn-sm">Open CA Gradebook</a>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($offering !== null): ?>
        <div class="grid lg:grid-cols-3 gap-6 mb-6">
            <div class="card p-6">
                <h2 class="font-bold text-base"><?= e($offering['course_code']) ?> — <?= e($offering['course_title']) ?></h2>
                <div class="text-xs text-[#52627A] dark:text-[#B8C7DC] mt-1">
                    <?= e($offering['session_code']) ?> · <?= e($offering['semester']) ?> Semester · <?= e($offering['course_level']) ?> · <?= (int) $offering['credit_units'] ?> unit(s)
                </div>
                <div class="mt-3 text-sm font-semibold"><?= count($students) ?> student(s) offering this course</div>
            </div>
        </div>

        <div class="card overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-200 dark:border-[#34445D] font-bold text-base">Students Offering This Course</div>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Matric No</th>
                            <th>Student Name</th>
                            <th>Level</th>
                            <th>Enrolment Status</th>
                            <th class="text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($students === []): ?>
                            <tr><td colspan="6" class="text-center py-8 text-sm text-[#52627A] dark:text-[#B8C7DC]">No students are enrolled in this course yet. Enrolments are managed by the administrator.</td></tr>
                        <?php else: ?>
                            <?php foreach ($students as $i => $s): ?>
                                <tr>
                                    <td class="text-xs"><?= $i + 1 ?></td>
                                    <td class="text-xs font-mono"><?= e($s['matric_number']) ?></td>
                                    <td class="text-xs font-semibold"><?= e($s['full_name']) ?></td>
                                    <td><span class="badge-primary"><?= e($s['current_level']) ?></span></td>
                                    <td><span class="<?= status_badge_class((string) $s['enrollment_status']) ?>"><?= e(status_label((string) $s['enrollment_status'])) ?></span></td>
                                    <td class="text-right"><a href="<?= e(url('lecturer/ca/index.php?offering=' . $offeringId)) ?>" class="btn-secondary btn-sm">View in CA Gradebook</a></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
<?php endif; ?>
<?php include APP_ROOT . '/includes/footer.php'; ?>
