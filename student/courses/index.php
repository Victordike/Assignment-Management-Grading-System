<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/config/app.php';

$currentUser = require_role(ROLE_STUDENT);
$studentId = (int) $currentUser['student_id'];

$stmt = db()->prepare(
    'SELECT ce.course_id, ce.academic_session_id, ce.semester, ce.level_at_enrollment, ce.status AS enrollment_status, ce.enrolled_at,
            c.code AS course_code, c.title AS course_title, c.level AS course_level, c.credit_units,
            ses.code AS session_code, ses.name AS session_name, d.name AS department_name
     FROM course_enrollments ce
     JOIN courses c ON c.id = ce.course_id
     JOIN academic_sessions ses ON ses.id = ce.academic_session_id
     JOIN departments d ON d.id = c.department_id
     WHERE ce.student_id = ? AND ce.status IN ("enrolled", "completed")
     ORDER BY ses.start_date DESC, c.level ASC, c.code ASC'
);
$stmt->execute([$studentId]);
$enrolments = $stmt->fetchAll();

$lecturersByOffering = [];
$componentsByOffering = [];
if ($enrolments !== []) {
    $courseIds = array_values(array_unique(array_map(static fn (array $r): int => (int) $r['course_id'], $enrolments)));
    $in = implode(',', array_fill(0, count($courseIds), '?'));

    $lecStmt = db()->prepare(
        "SELECT lc.id AS lecturer_course_id, lc.course_id, lc.academic_session_id, lc.semester,
                l.title AS lecturer_title, u.full_name AS lecturer_name, l.staff_id
         FROM lecturer_courses lc
         JOIN lecturers l ON l.id = lc.lecturer_id
         JOIN users u ON u.id = l.user_id
         WHERE lc.status = 'active' AND lc.course_id IN ({$in})
         ORDER BY u.full_name ASC"
    );
    $lecStmt->execute($courseIds);
    $lcIds = [];
    foreach ($lecStmt->fetchAll() as $row) {
        $key = (int) $row['course_id'] . '|' . (int) $row['academic_session_id'] . '|' . $row['semester'];
        $lecturersByOffering[$key][] = $row;
        $lcIds[] = (int) $row['lecturer_course_id'];
    }

    if ($lcIds !== []) {
        $lcIds = array_values(array_unique($lcIds));
        $inLc = implode(',', array_fill(0, count($lcIds), '?'));
        $compStmt = db()->prepare(
            "SELECT comp.lecturer_course_id, comp.name, comp.weight, comp.component_type
             FROM course_ca_components comp
             WHERE comp.lecturer_course_id IN ({$inLc})
             ORDER BY (comp.component_type = 'assignments') DESC, comp.sort_order ASC, comp.id ASC"
        );
        $compStmt->execute($lcIds);
        foreach ($compStmt->fetchAll() as $comp) {
            $componentsByOffering[(int) $comp['lecturer_course_id']][] = $comp;
        }
    }
}

$pageTitle = 'My Courses';
$activeNav = 'courses';
include APP_ROOT . '/includes/header.php';
?>
<div class="card overflow-hidden">
    <div class="px-6 py-4 border-b border-slate-200 dark:border-[#34445D]">
        <h2 class="font-bold text-base">My Allocated Courses</h2>
        <p class="text-xs text-[#52627A] dark:text-[#B8C7DC] mt-0.5">Courses you are enrolled in and the lecturers assigned to each course.</p>
    </div>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Course</th>
                    <th>Level</th>
                    <th>Session / Semester</th>
                    <th>Units</th>
                    <th>Lecturer(s)</th>
                    <th>CA Structure (<?= format_marks(CA_TOTAL_MARKS) ?> marks)</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($enrolments === []): ?>
                    <tr><td colspan="7" class="text-center py-8 text-sm text-[#52627A] dark:text-[#B8C7DC]">You are not enrolled in any course yet. Contact the administrator.</td></tr>
                <?php else: ?>
                    <?php foreach ($enrolments as $en): ?>
                        <?php
                        $key = (int) $en['course_id'] . '|' . (int) $en['academic_session_id'] . '|' . $en['semester'];
                        $lecturers = $lecturersByOffering[$key] ?? [];
                        $seenLc = [];
                        $caParts = [];
                        foreach ($lecturers as $lec) {
                            $lcId = (int) $lec['lecturer_course_id'];
                            if (isset($seenLc[$lcId])) {
                                continue;
                            }
                            $seenLc[$lcId] = true;
                            foreach ($componentsByOffering[$lcId] ?? [] as $comp) {
                                $caParts[$comp['name']] = $comp['name'] . ' (' . format_marks($comp['weight']) . ')';
                            }
                        }
                        ?>
                        <tr>
                            <td>
                                <div class="font-mono text-xs font-semibold"><?= e($en['course_code']) ?></div>
                                <div class="text-xs text-[#52627A] dark:text-[#B8C7DC]"><?= e($en['course_title']) ?></div>
                            </td>
                            <td><span class="badge-primary"><?= e($en['course_level']) ?></span></td>
                            <td class="text-xs whitespace-nowrap"><?= e($en['session_code']) ?> · <?= e($en['semester']) ?></td>
                            <td class="text-xs"><?= (int) $en['credit_units'] ?></td>
                            <td class="text-xs">
                                <?php if ($lecturers === []): ?>
                                    <span class="text-[#52627A] dark:text-[#B8C7DC]">Not assigned yet</span>
                                <?php else: ?>
                                    <?php $shown = []; foreach ($lecturers as $lec): ?>
                                        <?php $lcId = (int) $lec['lecturer_course_id']; if (isset($shown[$lcId])) { continue; } $shown[$lcId] = true; ?>
                                        <div class="font-semibold"><?= e(($lec['lecturer_title'] ? $lec['lecturer_title'] . ' ' : '') . $lec['lecturer_name']) ?></div>
                                        <div class="text-[#52627A] dark:text-[#B8C7DC] font-mono"><?= e($lec['staff_id']) ?></div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </td>
                            <td class="text-xs">
                                <?php if ($caParts === []): ?>
                                    <span class="text-[#52627A] dark:text-[#B8C7DC]">Not set yet</span>
                                <?php else: ?>
                                    <?= e(implode(' · ', array_values($caParts))) ?>
                                <?php endif; ?>
                            </td>
                            <td><span class="<?= status_badge_class((string) $en['enrollment_status']) ?>"><?= e(status_label((string) $en['enrollment_status'])) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php include APP_ROOT . '/includes/footer.php'; ?>
