<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/config/app.php';

$currentUser = require_role(ROLE_STUDENT);
$id = v_int($_GET['id'] ?? null, 1);
if ($id === null) {
    redirect('student/results/index.php');
}

// Enforce publication gate in SQL query!
$stmt = db()->prepare(
    'SELECT sub.*, a.title, a.total_marks, c.code AS course_code, c.title AS course_title, ses.name AS session_name
     FROM submissions sub
     JOIN assignments a ON a.id = sub.assignment_id
     JOIN courses c ON c.id = a.course_id
     JOIN academic_sessions ses ON ses.id = sub.academic_session_id
     WHERE sub.id = ? AND sub.student_id = ? AND sub.submission_status = "results_published"
     LIMIT 1'
);
$stmt->execute([$id, (int) $currentUser['student_id']]);
$sub = $stmt->fetch();
if (!$sub) {
    http_response_code(403);
    flash_set('error', 'Results are not available or have not been published yet.');
    redirect('student/results/index.php');
}

$overallStmt = db()->prepare('SELECT feedback_text, updated_at FROM grading_feedback WHERE submission_id = ? AND question_id IS NULL ORDER BY updated_at DESC LIMIT 1');
$overallStmt->execute([$id]);
$overall = $overallStmt->fetch();

$qStmt = db()->prepare(
    'SELECT q.id, q.prompt, q.question_type, q.max_marks, qg.final_score,
            gf.feedback_text AS comment, sa.answer_text, qo.option_text AS selected_option
     FROM questions q
     LEFT JOIN question_grades qg ON qg.question_id = q.id AND qg.submission_id = ?
     LEFT JOIN grading_feedback gf ON gf.question_id = q.id AND gf.submission_id = ?
     LEFT JOIN student_answers sa ON sa.question_id = q.id AND sa.submission_id = ?
     LEFT JOIN question_options qo ON qo.id = sa.selected_option_id
     WHERE q.assignment_id = ?
     ORDER BY q.sort_order ASC, q.id ASC'
);
$qStmt->execute([$id, $id, $id, (int) $sub['assignment_id']]);
$items = $qStmt->fetchAll();

$pageTitle = 'Result & Lecturer Feedback';
$activeNav = 'results';
include APP_ROOT . '/includes/header.php';
?>
<div class="mb-4 no-print flex justify-between">
    <a href="<?= e(url('student/results/index.php')) ?>" class="text-sm text-[#263B60] dark:text-[#D2DCEC] hover:underline">&larr; Back to Results</a>
    <button type="button" onclick="window.print()" class="btn-secondary btn-sm">Print Result Slip</button>
</div>

<div class="card p-6 mb-6 flex flex-wrap items-center justify-between gap-4">
    <div>
        <div class="text-xs text-[#52627A] dark:text-[#B8C7DC]"><?= e($sub['course_code']) ?> — <?= e($sub['course_title']) ?> · <?= e($sub['session_name']) ?></div>
        <h2 class="text-xl font-bold mt-0.5"><?= e($sub['title']) ?></h2>
        <p class="text-xs text-[#52627A] dark:text-[#B8C7DC] mt-1">Published: <?= e(format_dt($sub['published_at'])) ?> · Receipt: <code><?= e($sub['receipt_reference']) ?></code></p>
    </div>
    <div class="card-muted px-6 py-4 text-center">
        <div class="text-xs text-[#52627A] dark:text-[#B8C7DC]">Final Score</div>
        <div class="text-2xl font-bold text-[#16A34A]"><?= format_marks($sub['total_final_score']) ?> / <?= format_marks($sub['total_marks']) ?></div>
    </div>
</div>

<?php if ($overall && trim((string) $overall['feedback_text']) !== ''): ?>
    <div class="alert-info mb-6">
        <div class="text-xs font-bold uppercase tracking-wider mb-1">Overall Lecturer Feedback</div>
        <p class="text-sm whitespace-pre-line"><?= e($overall['feedback_text']) ?></p>
    </div>
<?php endif; ?>

<div class="space-y-4">
    <?php foreach ($items as $idx => $it): ?>
        <div class="card p-5 space-y-2.5">
            <div class="flex justify-between items-start gap-3">
                <span class="badge-primary">Q<?= $idx + 1 ?></span>
                <span class="font-bold text-sm"><?= format_marks($it['final_score']) ?> / <?= format_marks($it['max_marks']) ?> marks</span>
            </div>
            <p class="text-sm font-medium"><?= e($it['prompt']) ?></p>
            <div class="card-muted p-3 text-xs">
                <strong>Your answer:</strong> <?= e($it['selected_option'] ?: ($it['answer_text'] ?: '(No text answer)')) ?>
            </div>
            <?php if (!empty($it['comment'])): ?>
                <div class="text-xs text-[#263B60] dark:text-[#D2DCEC]"><strong>Lecturer comment:</strong> <?= e($it['comment']) ?></div>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
</div>
<?php include APP_ROOT . '/includes/footer.php'; ?>
