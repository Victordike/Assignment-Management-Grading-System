<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/app.php';
require_once APP_ROOT . '/includes/identifier_service.php';

$currentUser = require_role(ROLE_ADMIN);

$stats = [
    'students_nd1' => (int) db()->query("SELECT COUNT(*) FROM students WHERE current_level = 'ND1'")->fetchColumn(),
    'students_nd2' => (int) db()->query("SELECT COUNT(*) FROM students WHERE current_level = 'ND2'")->fetchColumn(),
    'lecturers'    => (int) db()->query("SELECT COUNT(*) FROM lecturers")->fetchColumn(),
    'courses'      => (int) db()->query("SELECT COUNT(*) FROM courses")->fetchColumn(),
    'assignments'  => (int) db()->query("SELECT COUNT(*) FROM assignments")->fetchColumn(),
    'submissions'  => (int) db()->query("SELECT COUNT(*) FROM submissions WHERE submission_status != 'draft'")->fetchColumn(),
];

$currentSession = db()->query("SELECT * FROM academic_sessions WHERE is_current = 1 LIMIT 1")->fetch();
$lecFormat = id_get_active_format(ID_CATEGORY_LECTURER);
$nd2Format = id_get_active_format(ID_CATEGORY_ND2, $currentSession ? (int) $currentSession['id'] : null);
$nd1Format = id_get_active_format(ID_CATEGORY_ND1, $currentSession ? (int) $currentSession['id'] : null);

$recentLogs = db()->query(
    'SELECT al.*, u.full_name AS actor_name
     FROM activity_logs al
     LEFT JOIN users u ON u.id = al.actor_user_id
     ORDER BY al.created_at DESC LIMIT 8'
)->fetchAll();

$pageTitle = 'Administrator Dashboard';
$activeNav = 'dashboard';
include APP_ROOT . '/includes/header.php';
?>

<?php if (!$nd1Format): ?>
    <div class="alert-warning mb-6 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <strong>ND1 Matriculation Format Pending Configuration:</strong> No ND1 identifier pattern has been assumed or activated (per SRS §5.5). Configure it once the official institutional format is confirmed.
        </div>
        <a href="<?= e(url('admin/identifier-formats/create.php?category=nd1')) ?>" class="btn-secondary btn-sm shrink-0">Configure ND1 Format</a>
    </div>
<?php endif; ?>

<!-- KPI Summary -->
<div class="grid grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-4 mb-6">
    <?php
    $cards = [
        ['ND1 Students', $stats['students_nd1'], 'admin/students/index.php?level=ND1'],
        ['ND2 Students', $stats['students_nd2'], 'admin/students/index.php?level=ND2'],
        ['Lecturers', $stats['lecturers'], 'admin/lecturers/index.php'],
        ['Courses', $stats['courses'], 'admin/courses/index.php'],
        ['Assignments', $stats['assignments'], 'admin/deadline-amendments/index.php'],
        ['Submissions', $stats['submissions'], 'admin/reports/index.php'],
    ];
    foreach ($cards as [$label, $val, $href]):
    ?>
        <a href="<?= e(url($href)) ?>" class="card p-4 hover:border-[#263B60] dark:hover:border-[#D2DCEC] transition-colors">
            <p class="text-xs font-medium text-[#52627A] dark:text-[#B8C7DC]"><?= e($label) ?></p>
            <p class="text-2xl font-bold mt-1"><?= number_format($val) ?></p>
        </a>
    <?php endforeach; ?>
</div>

<div class="grid lg:grid-cols-3 gap-6 mb-6">
    <!-- Active Session & ID Format Status -->
    <div class="lg:col-span-2 card p-6">
        <div class="flex items-center justify-between mb-4">
            <h2 class="font-bold text-base">Active Identifier Formats &amp; Session</h2>
            <a href="<?= e(url('admin/identifier-formats/index.php')) ?>" class="text-xs font-semibold text-[#263B60] dark:text-[#D2DCEC] hover:underline">Manage Formats &rarr;</a>
        </div>
        <div class="mb-4 text-sm text-[#52627A] dark:text-[#B8C7DC]">
            Current Academic Session:
            <?php if ($currentSession): ?>
                <strong class="text-[#101D35] dark:text-white"><?= e($currentSession['name']) ?></strong>
                (ND2 Segment: <code class="px-1.5 py-0.5 rounded bg-slate-100 dark:bg-[#172743] text-xs"><?= e($currentSession['nd2_segment_code'] ?? 'Not set') ?></code>)
            <?php else: ?>
                <span class="text-[#D97706] font-medium">No active session configured.</span>
            <?php endif; ?>
        </div>
        <div class="grid sm:grid-cols-3 gap-3">
            <?php
            $fmtItems = [
                ['Lecturer Staff ID', $lecFormat, 'lecturer'],
                ['ND2 Matriculation', $nd2Format, 'nd2'],
                ['ND1 Matriculation', $nd1Format, 'nd1'],
            ];
            foreach ($fmtItems as [$title, $fmt, $cat]):
            ?>
                <div class="card-muted p-4">
                    <div class="flex items-center justify-between gap-2 mb-1">
                        <span class="text-xs font-semibold"><?= e($title) ?></span>
                        <span class="<?= $fmt ? 'badge-success' : 'badge-warning' ?>"><?= $fmt ? 'Active' : 'Unset' ?></span>
                    </div>
                    <?php if ($fmt): ?>
                        <code class="text-xs block break-all text-[#101D35] dark:text-[#D2DCEC] mt-1"><?= e($fmt['template_preview']) ?></code>
                        <p class="text-[11px] text-[#52627A] dark:text-[#B8C7DC] mt-1">Next seq: <?= (int) $fmt['next_sequence'] ?></p>
                    <?php else: ?>
                        <p class="text-xs text-[#52627A] dark:text-[#B8C7DC] mt-1">Awaiting official pattern.</p>
                        <a href="<?= e(url('admin/identifier-formats/create.php?category=' . $cat)) ?>" class="text-xs font-semibold text-[#263B60] dark:text-[#D2DCEC] hover:underline mt-1 inline-block">Define now</a>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Quick Actions -->
    <div class="card p-6">
        <h2 class="font-bold text-base mb-4">Quick Actions</h2>
        <div class="space-y-2.5">
            <a href="<?= e(url('admin/students/create.php')) ?>" class="btn-primary w-full justify-start">+ Register Student</a>
            <a href="<?= e(url('admin/lecturers/create.php')) ?>" class="btn-secondary w-full justify-start">+ Register Lecturer</a>
            <a href="<?= e(url('admin/bulk-import/students.php')) ?>" class="btn-secondary w-full justify-start">Import Students (CSV)</a>
            <a href="<?= e(url('admin/enrolments/index.php')) ?>" class="btn-secondary w-full justify-start">Manage Enrolments</a>
            <a href="<?= e(url('admin/faculties/index.php')) ?>" class="btn-secondary w-full justify-start">Schools, Depts &amp; Programmes</a>
            <a href="<?= e(url('admin/deadline-amendments/index.php')) ?>" class="btn-secondary w-full justify-start">Deadline Amendments</a>
        </div>
    </div>
</div>

<!-- Recent Audit Activity -->
<div class="card overflow-hidden">
    <div class="px-6 py-4 border-b border-slate-200 dark:border-[#34445D] flex items-center justify-between">
        <h2 class="font-bold text-base">Recent System Activity</h2>
        <a href="<?= e(url('admin/audit-logs/index.php')) ?>" class="text-xs font-semibold text-[#263B60] dark:text-[#D2DCEC] hover:underline">View All Logs &rarr;</a>
    </div>
    <?php if ($recentLogs === []): ?>
        <div class="p-8 text-center text-sm text-[#52627A] dark:text-[#B8C7DC]">No activity recorded yet.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Timestamp</th>
                        <th>Actor</th>
                        <th>Action</th>
                        <th>Target</th>
                        <th>Details</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recentLogs as $log): ?>
                        <tr>
                            <td class="whitespace-nowrap text-xs"><?= e(format_dt((string) $log['created_at'])) ?></td>
                            <td class="whitespace-nowrap font-medium"><?= e($log['actor_name'] ?: 'System') ?></td>
                            <td><span class="badge-info"><?= e($log['action']) ?></span></td>
                            <td class="text-xs whitespace-nowrap"><?= e($log['entity_type']) ?><?= $log['entity_id'] ? ' #' . e($log['entity_id']) : '' ?></td>
                            <td class="text-xs text-[#52627A] dark:text-[#B8C7DC]"><?= e(str_preview((string) $log['description'], 90)) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php include APP_ROOT . '/includes/footer.php'; ?>
