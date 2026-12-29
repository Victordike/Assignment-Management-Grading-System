<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/config/app.php';
require_once APP_ROOT . '/includes/ca_service.php';

$currentUser = require_role(ROLE_LECTURER);
$lecturerId = (int) $currentUser['lecturer_id'];
$offerings = ca_offerings_for_lecturer($lecturerId);

$pageTitle = 'My Courses';
$activeNav = 'courses';
include APP_ROOT . '/includes/header.php';
?>
<div class="card overflow-hidden">
    <div class="px-6 py-4 border-b border-slate-200 dark:border-[#34445D]">
        <h2 class="font-bold text-base">Courses Assigned to Me</h2>
        <p class="text-xs text-[#52627A] dark:text-[#B8C7DC] mt-0.5">Every course you handle, the students offering it, and its CA allocation.</p>
    </div>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Course</th>
                    <th>Level</th>
                    <th>Session / Semester</th>
                    <th>Units</th>
                    <th>Students</th>
                    <th>CA Allocated</th>
                    <th class="text-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($offerings === []): ?>
                    <tr><td colspan="7" class="text-center py-8 text-sm text-[#52627A] dark:text-[#B8C7DC]">No courses are assigned to you yet. Contact the administrator.</td></tr>
                <?php else: ?>
                    <?php foreach ($offerings as $o): ?>
                        <?php $alloc = (float) $o['allocated_marks']; ?>
                        <tr>
                            <td>
                                <div class="font-mono text-xs font-semibold"><?= e($o['course_code']) ?></div>
                                <div class="text-xs text-[#52627A] dark:text-[#B8C7DC]"><?= e($o['course_title']) ?></div>
                            </td>
                            <td><span class="badge-primary"><?= e($o['course_level']) ?></span></td>
                            <td class="text-xs whitespace-nowrap"><?= e($o['session_code']) ?> · <?= e($o['semester']) ?></td>
                            <td class="text-xs"><?= (int) $o['credit_units'] ?></td>
                            <td class="text-xs font-semibold"><?= (int) $o['student_count'] ?></td>
                            <td class="text-xs whitespace-nowrap">
                                <?php if ((int) $o['component_count'] === 0): ?>
                                    <span class="badge-warning">Not set</span>
                                <?php else: ?>
                                    <span class="font-semibold"><?= format_marks($alloc) ?> / <?= format_marks(CA_TOTAL_MARKS) ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-right whitespace-nowrap">
                                <a href="<?= e(url('lecturer/students/index.php?offering=' . (int) $o['id'])) ?>" class="btn-secondary btn-sm">Students</a>
                                <a href="<?= e(url('lecturer/ca/index.php?offering=' . (int) $o['id'])) ?>" class="btn-primary btn-sm">CA Gradebook</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php include APP_ROOT . '/includes/footer.php'; ?>
