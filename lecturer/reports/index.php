<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/config/app.php';

$currentUser = require_role(ROLE_LECTURER);
$lecturerId = (int) $currentUser['lecturer_id'];
$export = v_string($_GET['export'] ?? '', 20);
$assignmentFilter = v_int($_GET['assignment_id'] ?? null, 1);

$stmt = db()->prepare(
    'SELECT a.id, c.code AS course_code, a.title, a.total_marks,
            (SELECT COUNT(*) FROM course_enrollments ce WHERE ce.course_id = a.course_id AND ce.academic_session_id = a.academic_session_id AND ce.status = "enrolled") AS enrolled_count,
            (SELECT COUNT(*) FROM submissions sub WHERE sub.assignment_id = a.id AND sub.submission_status != "draft") AS submitted_count,
            (SELECT COUNT(*) FROM submissions sub WHERE sub.assignment_id = a.id AND sub.submission_status IN ("awaiting_grading", "grading_in_progress")) AS outstanding_count,
            (SELECT COUNT(*) FROM submissions sub WHERE sub.assignment_id = a.id AND sub.submission_status = "results_published") AS published_count,
            (SELECT AVG(sub.total_final_score) FROM submissions sub WHERE sub.assignment_id = a.id AND sub.submission_status = "results_published") AS avg_score
     FROM assignments a
     JOIN courses c ON c.id = a.course_id
     WHERE a.lecturer_id = ?
     ORDER BY a.deadline_at DESC'
);
$stmt->execute([$lecturerId]);
$rows = $stmt->fetchAll();

// Marks distribution over published results (optionally for one assignment).
$distSql = 'SELECT sub.total_final_score, a.total_marks, a.id AS assignment_id, a.title
            FROM submissions sub
            JOIN assignments a ON a.id = sub.assignment_id
            WHERE a.lecturer_id = ? AND sub.submission_status = "results_published" AND sub.total_final_score IS NOT NULL';
$distParams = [$lecturerId];
if ($assignmentFilter !== null) {
    $distSql .= ' AND a.id = ?';
    $distParams[] = $assignmentFilter;
}
$distStmt = db()->prepare($distSql);
$distStmt->execute($distParams);
$publishedRows = $distStmt->fetchAll();

$percentages = [];
$percentValues = [];
foreach ($publishedRows as $pr) {
    $max = (float) $pr['total_marks'];
    if ($max <= 0) {
        continue;
    }
    $pct = ((float) $pr['total_final_score'] / $max) * 100.0;
    $percentages[] = $pct;
    $percentValues[] = $pct;
}
$distribution = marks_distribution($percentages);
$distTotal = count($percentValues);
$avgPercent = $distTotal > 0 ? round(array_sum($percentValues) / $distTotal, 1) : 0.0;
$highestPercent = $distTotal > 0 ? round(max($percentValues), 1) : 0.0;
$lowestPercent = $distTotal > 0 ? round(min($percentValues), 1) : 0.0;
$passCount = count(array_filter($percentValues, static fn (float $p): bool => $p >= 50.0));
$passRate = $distTotal > 0 ? round(($passCount / $distTotal) * 100, 1) : 0.0;

$barColors = ['bg-[#DC2626]', 'bg-[#D97706]', 'bg-[#263B60]', 'bg-[#16A34A]', 'bg-[#16A34A]'];

if ($export === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="amgs_lecturer_report_' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'wb');
    fputcsv($out, ['Course', 'Assignment', 'Total Marks', 'Enrolled', 'Submitted', 'Submission Rate %', 'Outstanding Grading', 'Published', 'Average Score']);
    foreach ($rows as $r) {
        $rate = (int) $r['enrolled_count'] > 0 ? round(((int) $r['submitted_count'] / (int) $r['enrolled_count']) * 100, 1) : 0;
        fputcsv($out, array_map('csv_safe', [
            $r['course_code'], $r['title'], $r['total_marks'], $r['enrolled_count'], $r['submitted_count'],
            $rate, $r['outstanding_count'], $r['published_count'], $r['avg_score'] !== null ? round((float) $r['avg_score'], 2) : '',
        ]));
    }
    fclose($out);
    exit;
}

if ($export === 'distribution') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="amgs_marks_distribution_' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'wb');
    fputcsv($out, ['Marks Band (%)', 'Published Results', 'Share of Results (%)']);
    foreach ($distribution as $band) {
        fputcsv($out, array_map('csv_safe', [$band['label'], $band['count'], $band['percent']]));
    }
    fputcsv($out, ['Average (%)', $avgPercent, '']);
    fputcsv($out, ['Highest (%)', $highestPercent, '']);
    fputcsv($out, ['Lowest (%)', $lowestPercent, '']);
    fputcsv($out, ['Pass Rate (>= 50%)', $passRate, '']);
    fclose($out);
    exit;
}

$pageTitle = 'Course & Assessment Reports';
$activeNav = 'reports';
include APP_ROOT . '/includes/header.php';
?>
<div class="no-print flex flex-wrap justify-between items-center gap-3 mb-5">
    <form method="get" class="flex flex-wrap items-center gap-2">
        <label for="assignment_id" class="text-xs font-semibold">Marks distribution for:</label>
        <select id="assignment_id" name="assignment_id" class="form-input py-1.5 text-sm w-64" onchange="this.form.submit()">
            <option value="">All my assignments</option>
            <?php foreach ($rows as $r): ?>
                <option value="<?= (int) $r['id'] ?>" <?= $assignmentFilter === (int) $r['id'] ? 'selected' : '' ?>><?= e($r['course_code'] . ' — ' . $r['title']) ?></option>
            <?php endforeach; ?>
        </select>
    </form>
    <div class="flex gap-2">
        <a href="<?= e(url('lecturer/reports/index.php?export=csv')) ?>" class="btn-secondary btn-sm">Export Summary CSV</a>
        <a href="<?= e(url('lecturer/reports/index.php?' . http_build_query(array_filter(['assignment_id' => $assignmentFilter, 'export' => 'distribution'])))) ?>" class="btn-secondary btn-sm">Export Distribution CSV</a>
        <button type="button" onclick="window.print()" class="btn-primary btn-sm">Print Report</button>
    </div>
</div>

<!-- Marks Distribution -->
<div class="grid lg:grid-cols-3 gap-6 mb-6">
    <div class="lg:col-span-2 card p-6">
        <div class="flex items-center justify-between gap-3 mb-4">
            <h2 class="font-bold text-base">Marks Distribution</h2>
            <span class="text-xs text-[#52627A] dark:text-[#B8C7DC]"><?= $distTotal ?> published result(s)</span>
        </div>
        <?php if ($distTotal === 0): ?>
            <p class="text-sm text-[#52627A] dark:text-[#B8C7DC]">No published results yet. Distribution appears after you publish graded results.</p>
        <?php else: ?>
            <div class="space-y-3">
                <?php foreach ($distribution as $i => $band): ?>
                    <div>
                        <div class="flex justify-between text-xs mb-1">
                            <span class="font-semibold"><?= e($band['label']) ?></span>
                            <span class="text-[#52627A] dark:text-[#B8C7DC]"><?= (int) $band['count'] ?> · <?= e($band['percent']) ?>%</span>
                        </div>
                        <div class="h-2.5 w-full rounded-full bg-slate-100 dark:bg-[#172743] overflow-hidden" role="presentation">
                            <div class="h-full rounded-full <?= $barColors[$i] ?? 'bg-[#263B60]' ?>" style="width: <?= e((string) $band['percent']) ?>%"></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <div class="card p-6">
        <h2 class="font-bold text-base mb-4">Performance Summary</h2>
        <dl class="space-y-3 text-sm">
            <div class="flex justify-between border-b border-slate-100 dark:border-[#34445D] pb-2">
                <dt class="text-[#52627A] dark:text-[#B8C7DC]">Average score</dt>
                <dd class="font-bold"><?= e($avgPercent) ?>%</dd>
            </div>
            <div class="flex justify-between border-b border-slate-100 dark:border-[#34445D] pb-2">
                <dt class="text-[#52627A] dark:text-[#B8C7DC]">Highest score</dt>
                <dd class="font-bold text-[#16A34A]"><?= e($highestPercent) ?>%</dd>
            </div>
            <div class="flex justify-between border-b border-slate-100 dark:border-[#34445D] pb-2">
                <dt class="text-[#52627A] dark:text-[#B8C7DC]">Lowest score</dt>
                <dd class="font-bold text-[#DC2626]"><?= e($lowestPercent) ?>%</dd>
            </div>
            <div class="flex justify-between">
                <dt class="text-[#52627A] dark:text-[#B8C7DC]">Pass rate (&ge; 50%)</dt>
                <dd class="font-bold"><?= e($passRate) ?>%</dd>
            </div>
        </dl>
    </div>
</div>

<div class="card overflow-hidden">
    <div class="px-6 py-4 border-b border-slate-200 dark:border-[#34445D] font-bold text-base">Assignment Submission Rates</div>
    <div class="table-wrap"><table class="data-table">
        <thead><tr><th>Course</th><th>Assignment</th><th>Enrolled</th><th>Submitted</th><th>Rate</th><th>Outstanding</th><th>Published</th><th>Avg Score</th></tr></thead>
        <tbody>
            <?php if ($rows === []): ?>
                <tr><td colspan="8" class="text-center py-8 text-sm text-[#52627A] dark:text-[#B8C7DC]">No assignment data available yet.</td></tr>
            <?php else: ?>
                <?php foreach ($rows as $r): ?>
                    <?php $rate = (int) $r['enrolled_count'] > 0 ? round(((int) $r['submitted_count'] / (int) $r['enrolled_count']) * 100, 1) : 0; ?>
                    <tr>
                        <td class="font-mono text-xs font-semibold"><?= e($r['course_code']) ?></td>
                        <td class="text-xs font-semibold"><?= e($r['title']) ?></td>
                        <td class="text-xs"><?= (int) $r['enrolled_count'] ?></td>
                        <td class="text-xs"><?= (int) $r['submitted_count'] ?></td>
                        <td class="text-xs font-semibold"><?= $rate ?>%</td>
                        <td class="text-xs text-[#D97706] font-semibold"><?= (int) $r['outstanding_count'] ?></td>
                        <td class="text-xs text-[#16A34A] font-semibold"><?= (int) $r['published_count'] ?></td>
                        <td class="text-xs"><?= $r['avg_score'] !== null ? format_marks($r['avg_score']) . ' / ' . format_marks($r['total_marks']) : '—' ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table></div>
</div>
<?php include APP_ROOT . '/includes/footer.php'; ?>
