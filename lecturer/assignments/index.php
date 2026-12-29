<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/config/app.php';

$currentUser = require_role(ROLE_LECTURER);
$lecturerId = (int) $currentUser['lecturer_id'];

$stmt = db()->prepare(
    'SELECT a.*, c.code AS course_code, c.title AS course_title, s.code AS session_code,
            (SELECT COALESCE(SUM(q.max_marks), 0) FROM questions q WHERE q.assignment_id = a.id) AS question_marks_sum,
            (SELECT COUNT(*) FROM questions q WHERE q.assignment_id = a.id) AS question_count,
            (SELECT COUNT(*) FROM submissions sub WHERE sub.assignment_id = a.id AND sub.submission_status != "draft") AS sub_count
     FROM assignments a
     JOIN courses c ON c.id = a.course_id
     JOIN academic_sessions s ON s.id = a.academic_session_id
     WHERE a.lecturer_id = ?
     ORDER BY a.created_at DESC'
);
$stmt->execute([$lecturerId]);
$assignments = $stmt->fetchAll();

$pageTitle = 'My Assignments';
$activeNav = 'assignments';
include APP_ROOT . '/includes/header.php';
?>
<div class="flex flex-wrap items-center justify-between gap-3 mb-5">
    <p class="text-sm text-[#52627A] dark:text-[#B8C7DC]">Create and publish assignments strictly for courses assigned to you.</p>
    <a href="<?= e(url('lecturer/assignments/create.php')) ?>" class="btn-primary">+ Create Assignment</a>
</div>

<div class="card overflow-hidden">
    <div class="table-wrap"><table class="data-table">
        <thead><tr><th>Assignment</th><th>Opens / Deadline</th><th>Marks</th><th>Status</th><th>Submissions</th><th class="text-right">Actions</th></tr></thead>
        <tbody>
            <?php if ($assignments === []): ?>
                <tr><td colspan="6" class="text-center py-8 text-[#52627A] dark:text-[#B8C7DC]">No assignments created yet.</td></tr>
            <?php else: ?>
                <?php foreach ($assignments as $a): ?>
                    <?php
                    $eff = assignment_effective_status($a);
                    $sumMatch = abs((float) $a['question_marks_sum'] - (float) $a['total_marks']) < 0.01;
                    ?>
                    <tr>
                        <td>
                            <div class="font-semibold"><?= e($a['title']) ?></div>
                            <div class="text-xs text-[#52627A] dark:text-[#B8C7DC]"><?= e($a['course_code']) ?> · <?= e($a['session_code']) ?> · <?= (int) $a['question_count'] ?> Q(s)</div>
                        </td>
                        <td class="text-xs whitespace-nowrap">
                            <div>Open: <?= e(format_dt((string) $a['opens_at'], 'd M Y H:i')) ?></div>
                            <div class="font-semibold">Due: <?= e(format_dt((string) $a['deadline_at'], 'd M Y H:i')) ?></div>
                        </td>
                        <td class="text-xs whitespace-nowrap">
                            <strong><?= format_marks($a['total_marks']) ?></strong>
                            <?php if (!$sumMatch): ?>
                                <div class="text-[#D97706]">Q sum: <?= format_marks($a['question_marks_sum']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="<?= status_badge_class($eff) ?>"><?= e(ucfirst($eff)) ?></span>
                            <?php if ($a['results_published_at']): ?><div class="text-[11px] text-[#16A34A] mt-0.5">Results published</div><?php endif; ?>
                        </td>
                        <td class="text-xs font-semibold"><?= (int) $a['sub_count'] ?></td>
                        <td class="text-right whitespace-nowrap space-x-1">
                            <a href="<?= e(url('lecturer/assignments/questions.php?id=' . (int) $a['id'])) ?>" class="btn-secondary btn-sm">Questions</a>
                            <a href="<?= e(url('lecturer/assignments/edit.php?id=' . (int) $a['id'])) ?>" class="btn-secondary btn-sm">Edit</a>
                            <a href="<?= e(url('lecturer/submissions/index.php?assignment_id=' . (int) $a['id'])) ?>" class="btn-primary btn-sm">Submissions</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table></div>
</div>
<?php include APP_ROOT . '/includes/footer.php'; ?>
