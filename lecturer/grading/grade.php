<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/config/app.php';
require_once APP_ROOT . '/includes/grading_service.php';
require_once APP_ROOT . '/includes/notification_service.php';

$currentUser = require_role(ROLE_LECTURER);
$lecturerId = (int) $currentUser['lecturer_id'];
$submissionId = v_int($_GET['id'] ?? $_POST['submission_id'] ?? null, 1);
if ($submissionId === null) {
    redirect('lecturer/grading/index.php');
}

$stmt = db()->prepare(
    'SELECT sub.*, a.title, a.total_marks, a.lecturer_id, a.course_id,
            c.code AS course_code, c.title AS course_title,
            s.matric_number, s.user_id AS student_user_id, u.full_name AS student_name
     FROM submissions sub
     JOIN assignments a ON a.id = sub.assignment_id
     JOIN courses c ON c.id = a.course_id
     JOIN students s ON s.id = sub.student_id
     JOIN users u ON u.id = s.user_id
     WHERE sub.id = ? AND sub.submission_status != "draft"
     LIMIT 1'
);
$stmt->execute([$submissionId]);
$sub = $stmt->fetch();
if (!$sub || !lecturer_get_assignment($lecturerId, (int) $sub['assignment_id'])) {
    http_response_code(403);
    render_forbidden_page($currentUser);
    exit;
}

$errors = [];

if (is_post()) {
    csrf_require();
    $action = (string) ($_POST['grade_action'] ?? 'save');

    $qStmt = db()->prepare('SELECT id, max_marks FROM questions WHERE assignment_id = ?');
    $qStmt->execute([(int) $sub['assignment_id']]);
    $questions = $qStmt->fetchAll();

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $now = utc_now();
        foreach ($questions as $q) {
            $qid = (int) $q['id'];
            $max = (float) $q['max_marks'];
            $rawScore = $_POST['score_' . $qid] ?? '';
            $reason = v_string($_POST['reason_' . $qid] ?? '', 500);
            $comment = trim((string) ($_POST['comment_' . $qid] ?? ''));

            if ($rawScore !== '') {
                $score = v_float($rawScore, 0, $max);
                if ($score === null) {
                    throw new RuntimeException("Score for question #{$qid} must be between 0 and {$max}.");
                }

                $qgStmt = $pdo->prepare('SELECT * FROM question_grades WHERE submission_id = ? AND question_id = ? LIMIT 1');
                $qgStmt->execute([$submissionId, $qid]);
                $qg = $qgStmt->fetch();

                $newStatus = in_array($action, ['approve', 'publish'], true) ? GRADE_APPROVED : GRADE_GRADED;

                if (!$qg) {
                    $pdo->prepare(
                        'INSERT INTO question_grades (submission_id, question_id, auto_score, final_score, max_marks, grade_status, graded_by, graded_at, updated_at)
                         VALUES (?, ?, NULL, ?, ?, ?, ?, ?, ?)'
                    )->execute([$submissionId, $qid, $score, $max, $newStatus, (int) $currentUser['id'], $now, $now]);
                    $qgId = (int) $pdo->lastInsertId();
                    $prevScore = null;
                    $prevStatus = null;
                } else {
                    $qgId = (int) $qg['id'];
                    $prevScore = $qg['final_score'] !== null ? (float) $qg['final_score'] : null;
                    $prevStatus = (string) $qg['grade_status'];
                    // NEVER overwrite auto_score! It stays retained for audit (SRS §11.5)
                    $pdo->prepare(
                        'UPDATE question_grades SET final_score = ?, grade_status = ?, graded_by = ?, graded_at = ?, updated_at = ?
                         WHERE id = ?'
                    )->execute([$score, $newStatus, (int) $currentUser['id'], $now, $now, $qgId]);
                }

                if ($prevScore === null || abs($prevScore - $score) >= 0.001 || $prevStatus !== $newStatus) {
                    $pdo->prepare(
                        'INSERT INTO grading_history (question_grade_id, previous_score, new_score, previous_status, new_status, reason, changed_by, changed_at)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                    )->execute([$qgId, $prevScore, $score, $prevStatus, $newStatus, $reason ?: 'Lecturer review/grading.', (int) $currentUser['id'], $now]);
                }
            }

            if ($comment !== '') {
                $gfEx = $pdo->prepare('SELECT id FROM grading_feedback WHERE submission_id = ? AND question_id = ? LIMIT 1');
                $gfEx->execute([$submissionId, $qid]);
                $gfId = $gfEx->fetchColumn();
                if ($gfId) {
                    $pdo->prepare('UPDATE grading_feedback SET feedback_text = ?, author_id = ?, updated_at = ? WHERE id = ?')
                        ->execute([$comment, (int) $currentUser['id'], $now, (int) $gfId]);
                } else {
                    $pdo->prepare('INSERT INTO grading_feedback (submission_id, question_id, feedback_text, author_id, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)')
                        ->execute([$submissionId, $qid, $comment, (int) $currentUser['id'], $now, $now]);
                }
            }
        }

        // Overall feedback
        $overallFb = trim((string) ($_POST['overall_feedback'] ?? ''));
        if ($overallFb !== '') {
            $ovEx = $pdo->prepare('SELECT id FROM grading_feedback WHERE submission_id = ? AND question_id IS NULL LIMIT 1');
            $ovEx->execute([$submissionId]);
            $ovId = $ovEx->fetchColumn();
            if ($ovId) {
                $pdo->prepare('UPDATE grading_feedback SET feedback_text = ?, author_id = ?, updated_at = ? WHERE id = ?')
                    ->execute([$overallFb, (int) $currentUser['id'], $now, (int) $ovId]);
            } else {
                $pdo->prepare('INSERT INTO grading_feedback (submission_id, question_id, feedback_text, author_id, created_at, updated_at) VALUES (?, NULL, ?, ?, ?, ?)')
                    ->execute([$submissionId, $overallFb, (int) $currentUser['id'], $now, $now]);
            }
        }

        $totalFinal = grading_recompute_total($submissionId);
        $newSubStatus = match ($action) {
            'publish' => SUB_RESULTS_PUBLISHED,
            'approve' => SUB_AWAITING_APPROVAL,
            default   => SUB_GRADING_PROGRESS,
        };
        if ($action === 'publish') {
            $pdo->prepare('UPDATE submissions SET submission_status = ?, approved_at = ?, published_at = ?, updated_at = ? WHERE id = ?')
                ->execute([$newSubStatus, $now, $now, $now, $submissionId]);
            $revAction = 'published';
        } elseif ($action === 'approve') {
            $pdo->prepare('UPDATE submissions SET submission_status = ?, approved_at = ?, updated_at = ? WHERE id = ?')
                ->execute([$newSubStatus, $now, $now, $submissionId]);
            $revAction = 'approved';
        } else {
            $pdo->prepare('UPDATE submissions SET submission_status = ?, updated_at = ? WHERE id = ?')
                ->execute([$newSubStatus, $now, $submissionId]);
            $revAction = 'saved_progress';
        }

        $pdo->prepare('INSERT INTO grading_reviews (submission_id, reviewed_by, review_action, notes, reviewed_at) VALUES (?, ?, ?, ?, ?)')
            ->execute([$submissionId, (int) $currentUser['id'], $revAction, "Total score: {$totalFinal}", $now]);

        $pdo->commit();

        audit_log('submission_' . $revAction, 'submission', $submissionId, "Submission {$revAction} with total score {$totalFinal}.");
        if ($action === 'publish') {
            notify_user(
                (int) $sub['student_user_id'],
                'result',
                'Result published: ' . $sub['title'],
                "Your score and feedback for {$sub['course_code']} are now available.",
                'student/feedback/view.php?id=' . $submissionId
            );
        } elseif ($action === 'approve') {
            notify_user(
                (int) $sub['student_user_id'],
                'grading',
                'Grading completed: ' . $sub['title'],
                "Your submission for {$sub['course_code']} has been graded and awaits final publication.",
                'student/submissions/receipt.php?id=' . $submissionId
            );
        }

        flash_set('success', match ($action) {
            'publish' => "Result approved and published ({$totalFinal} / " . format_marks($sub['total_marks']) . ").",
            'approve' => "Grading saved and marked Ready for Publication ({$totalFinal} / " . format_marks($sub['total_marks']) . ").",
            default   => "Grading progress saved ({$totalFinal} / " . format_marks($sub['total_marks']) . ").",
        });
        redirect('lecturer/grading/grade.php?id=' . $submissionId);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $errors[] = $e->getMessage();
    }
}

// Re-fetch current submission + per-question detail
$qStmt = db()->prepare(
    'SELECT q.*, sa.answer_text, sa.file_id, uf.original_name AS file_name, qo.option_label, qo.option_text,
            qg.id AS qg_id, qg.auto_score, qg.final_score, qg.grade_status,
            gf.feedback_text AS comment,
            (SELECT description FROM marking_criteria mc WHERE mc.question_id = q.id LIMIT 1) AS rubric
     FROM questions q
     LEFT JOIN student_answers sa ON sa.question_id = q.id AND sa.submission_id = ?
     LEFT JOIN uploaded_files uf ON uf.id = sa.file_id
     LEFT JOIN question_options qo ON qo.id = sa.selected_option_id
     LEFT JOIN question_grades qg ON qg.question_id = q.id AND qg.submission_id = ?
     LEFT JOIN grading_feedback gf ON gf.question_id = q.id AND gf.submission_id = ?
     WHERE q.assignment_id = ?
     ORDER BY q.sort_order ASC, q.id ASC'
);
$qStmt->execute([$submissionId, $submissionId, $submissionId, (int) $sub['assignment_id']]);
$items = $qStmt->fetchAll();

$ovStmt = db()->prepare('SELECT feedback_text FROM grading_feedback WHERE submission_id = ? AND question_id IS NULL LIMIT 1');
$ovStmt->execute([$submissionId]);
$overallFeedback = (string) ($ovStmt->fetchColumn() ?: '');

$pageTitle = 'Review & Grade Submission';
$activeNav = 'grading';
include APP_ROOT . '/includes/header.php';
?>
<div class="mb-4 flex flex-wrap justify-between items-center gap-3">
    <a href="<?= e(url('lecturer/submissions/index.php?assignment_id=' . (int) $sub['assignment_id'])) ?>" class="text-sm text-[#263B60] dark:text-[#D2DCEC] hover:underline">&larr; Back to Submissions</a>
    <span class="<?= status_badge_class((string) $sub['submission_status']) ?>"><?= e(status_label((string) $sub['submission_status'])) ?></span>
</div>

<div class="card p-6 mb-6 flex flex-wrap justify-between gap-4">
    <div>
        <div class="text-xs text-[#52627A] dark:text-[#B8C7DC]"><?= e($sub['course_code']) ?> — <?= e($sub['title']) ?></div>
        <h2 class="text-lg font-bold mt-0.5"><?= e($sub['student_name']) ?> <span class="font-mono text-sm font-normal text-[#52627A] dark:text-[#B8C7DC]">(<?= e($sub['matric_number']) ?>)</span></h2>
        <div class="text-xs text-[#52627A] dark:text-[#B8C7DC] mt-1">Submitted: <?= e(format_dt($sub['submitted_at'])) ?> · Receipt: <code><?= e($sub['receipt_reference']) ?></code></div>
    </div>
    <div class="text-right">
        <div class="text-xs text-[#52627A] dark:text-[#B8C7DC]">Current Total</div>
        <div class="text-2xl font-bold"><?= format_marks($sub['total_final_score']) ?> / <?= format_marks($sub['total_marks']) ?></div>
    </div>
</div>

<?php if ($errors !== []): ?><div class="alert-danger mb-5"><?php foreach ($errors as $err) echo '<div>' . e($err) . '</div>'; ?></div><?php endif; ?>

<form method="post" class="space-y-5">
    <?= csrf_field() ?>
    <input type="hidden" name="submission_id" value="<?= $submissionId ?>">

    <?php foreach ($items as $idx => $it): ?>
        <?php $qid = (int) $it['id']; ?>
        <div class="card p-6 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2">
                    <span class="badge-primary">Q<?= $idx + 1 ?></span>
                    <span class="badge-info"><?= e(QUESTION_TYPES[$it['question_type']] ?? $it['question_type']) ?></span>
                    <span class="<?= status_badge_class((string) ($it['grade_status'] ?? GRADE_PENDING)) ?>"><?= e(status_label((string) ($it['grade_status'] ?? GRADE_PENDING))) ?></span>
                </div>
                <span class="text-xs font-bold">Max: <?= format_marks($it['max_marks']) ?> mark(s)</span>
            </div>

            <p class="text-sm font-medium"><?= e($it['prompt']) ?></p>

            <?php if (!empty($it['rubric'])): ?>
                <div class="alert-info text-xs"><strong>Marking Rubric:</strong> <?= e($it['rubric']) ?></div>
            <?php endif; ?>

            <div class="card-muted p-3.5 text-sm">
                <div class="text-[11px] uppercase font-semibold text-[#52627A] dark:text-[#B8C7DC] mb-1">Student Answer</div>
                <?php if ($it['question_type'] === 'file_upload' && !empty($it['file_id'])): ?>
                    <a href="<?= e(url('download.php?file_id=' . (int) $it['file_id'])) ?>" class="btn-secondary btn-sm">Download: <?= e($it['file_name']) ?></a>
                <?php elseif (!empty($it['option_text'])): ?>
                    <strong><?= e($it['option_label']) ?>.</strong> <?= e($it['option_text']) ?>
                <?php else: ?>
                    <div class="whitespace-pre-line"><?= e($it['answer_text'] !== null && $it['answer_text'] !== '' ? $it['answer_text'] : '(No answer provided)') ?></div>
                <?php endif; ?>
            </div>

            <div class="grid sm:grid-cols-3 gap-3 pt-1">
                <div>
                    <label class="form-label text-xs">Awarded Score (0–<?= format_marks($it['max_marks']) ?>)</label>
                    <input type="number" step="0.25" min="0" max="<?= e($it['max_marks']) ?>" name="score_<?= $qid ?>" value="<?= e($it['final_score'] ?? '') ?>" class="form-input py-2">
                    <?php if ($it['auto_score'] !== null): ?>
                        <p class="form-help">Original auto-mark (retained): <strong><?= format_marks($it['auto_score']) ?></strong></p>
                    <?php endif; ?>
                </div>
                <div class="sm:col-span-2">
                    <label class="form-label text-xs">Question Comment (Visible after publication)</label>
                    <input type="text" name="comment_<?= $qid ?>" value="<?= e($it['comment'] ?? '') ?>" placeholder="Optional constructive feedback" class="form-input py-2">
                </div>
                <div class="sm:col-span-3">
                    <label class="form-label text-xs">Reason for Score / Adjustment (Audit History)</label>
                    <input type="text" name="reason_<?= $qid ?>" placeholder="Required when overriding an automatic score" class="form-input py-1.5 text-xs">
                </div>
            </div>
        </div>
    <?php endforeach; ?>

    <div class="card p-6 space-y-4">
        <div>
            <label class="form-label">Overall Feedback</label>
            <textarea name="overall_feedback" rows="3" placeholder="Summary comments visible to the student after result publication." class="form-input"><?= e($overallFeedback) ?></textarea>
        </div>
        <div class="flex flex-wrap justify-end gap-2.5">
            <button type="submit" name="grade_action" value="save" class="btn-secondary">Save Progress</button>
            <button type="submit" name="grade_action" value="approve" class="btn-primary">Approve (Hold for Bulk Publish)</button>
            <button type="submit" name="grade_action" value="publish" class="btn-success">Approve &amp; Publish to Student</button>
        </div>
    </div>
</form>
<?php include APP_ROOT . '/includes/footer.php'; ?>
