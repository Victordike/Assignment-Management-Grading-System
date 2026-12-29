<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/config/app.php';
require_once APP_ROOT . '/includes/deadline_service.php';
require_once APP_ROOT . '/includes/upload_service.php';
require_once APP_ROOT . '/includes/grading_service.php';
require_once APP_ROOT . '/includes/notification_service.php';

$currentUser = require_role(ROLE_STUDENT);
$studentId = (int) $currentUser['student_id'];
$assignmentId = v_int($_GET['id'] ?? $_POST['assignment_id'] ?? null, 1);
if ($assignmentId === null) {
    redirect('student/assignments/index.php');
}

$assignment = student_get_assignment($studentId, $assignmentId);
if (!$assignment) {
    http_response_code(403);
    render_forbidden_page($currentUser);
    exit;
}

$dl = deadline_check($assignment);

$subStmt = db()->prepare('SELECT * FROM submissions WHERE assignment_id = ? AND student_id = ? LIMIT 1');
$subStmt->execute([$assignmentId, $studentId]);
$submission = $subStmt->fetch() ?: null;

$alreadyFinal = $submission && $submission['submission_status'] !== SUB_DRAFT;
$canEdit = $dl['allowed'] && (!$alreadyFinal || (int) $assignment['allow_resubmission'] === 1);

$errors = [];

// Handle final submission (STRICT SERVER-SIDE DEADLINE ENFORCEMENT — SRS Section 10)
if (is_post() && ($_POST['submit_action'] ?? '') === 'final_submit') {
    csrf_require();

    // Authoritative server-side re-check (never trust JS/client clock!)
    $recheck = deadline_check($assignment);
    if (!$recheck['allowed']) {
        audit_log('late_submission_rejected', 'assignment', $assignmentId, 'Rejected final submission at/after server deadline.', null, ['server_utc' => $recheck['server_utc']]);
        flash_set('error', $recheck['reason']);
        redirect('student/assignments/view.php?id=' . $assignmentId);
    }

    if (empty($_POST['confirm_final'])) {
        $errors[] = 'Please tick the confirmation checkbox before final submission.';
    } else {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $lockStmt = $pdo->prepare('SELECT * FROM submissions WHERE assignment_id = ? AND student_id = ? FOR UPDATE');
            $lockStmt->execute([$assignmentId, $studentId]);
            $sub = $lockStmt->fetch();

            if ($sub && $sub['submission_status'] !== SUB_DRAFT && (int) $assignment['allow_resubmission'] !== 1) {
                $pdo->rollBack();
                flash_set('warning', 'You have already submitted this assignment and resubmission is disabled.');
                redirect('student/submissions/receipt.php?id=' . (int) $sub['id']);
            }

            $now = utc_now();
            // Final microsecond server deadline guard inside transaction
            if ($now >= (string) $assignment['deadline_at']) {
                $pdo->rollBack();
                audit_log('late_submission_rejected', 'assignment', $assignmentId, 'Rejected inside DB transaction at/after deadline.', null, ['server_utc' => $now]);
                flash_set('error', 'The server deadline passed before your submission could be finalized.');
                redirect('student/assignments/view.php?id=' . $assignmentId);
            }

            $version = 1;
            if (!$sub) {
                $pdo->prepare(
                    'INSERT INTO submissions (assignment_id, student_id, academic_session_id, submission_status, version_number, created_at, updated_at)
                     VALUES (?, ?, ?, ?, 1, ?, ?)'
                )->execute([$assignmentId, $studentId, (int) $assignment['academic_session_id'], SUB_DRAFT, $now, $now]);
                $submissionId = (int) $pdo->lastInsertId();
            } else {
                $submissionId = (int) $sub['id'];
                if ($sub['submission_status'] !== SUB_DRAFT) {
                    // Archive previous version before replacing (SRS Section 9.5)
                    $prevAns = $pdo->prepare('SELECT question_id, selected_option_id, answer_text, file_id FROM student_answers WHERE submission_id = ?');
                    $prevAns->execute([$submissionId]);
                    $pdo->prepare(
                        'INSERT INTO submission_versions (submission_id, version_number, receipt_reference, submitted_at, answers_snapshot, created_at)
                         VALUES (?, ?, ?, ?, ?, ?)'
                    )->execute([
                        $submissionId,
                        (int) $sub['version_number'],
                        (string) ($sub['receipt_reference'] ?: generate_receipt_reference()),
                        (string) ($sub['submitted_at'] ?: $now),
                        json_encode($prevAns->fetchAll()),
                        $now,
                    ]);
                    $version = (int) $sub['version_number'] + 1;
                }
            }

            // Save latest posted answers (including any uploaded files)
            $qStmt = $pdo->prepare('SELECT id, question_type FROM questions WHERE assignment_id = ?');
            $qStmt->execute([$assignmentId]);
            foreach ($qStmt->fetchAll() as $q) {
                $qid = (int) $q['id'];
                $type = (string) $q['question_type'];
                $selectedOptionId = null;
                $answerText = null;
                $fileId = null;

                if ($type === 'mcq' || $type === 'true_false') {
                    $opt = v_int($_POST['answer_opt_' . $qid] ?? null, 1);
                    if ($opt !== null) {
                        $chk = $pdo->prepare('SELECT id FROM question_options WHERE id = ? AND question_id = ? LIMIT 1');
                        $chk->execute([$opt, $qid]);
                        if ($chk->fetchColumn()) {
                            $selectedOptionId = $opt;
                        }
                    }
                } elseif ($type === 'file_upload') {
                    $fk = 'answer_file_' . $qid;
                    if (!empty($_FILES[$fk]) && (int) ($_FILES[$fk]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
                        $up = handle_secure_upload($_FILES[$fk], 'submissions', (int) $currentUser['id']);
                        if (!$up['ok']) {
                            throw new RuntimeException($up['error'] ?? 'Uploaded file rejected.');
                        }
                        $fileId = (int) $up['file_id'];
                    }
                } else {
                    $answerText = mb_substr((string) ($_POST['answer_text_' . $qid] ?? ''), 0, 50000);
                }

                $ex = $pdo->prepare('SELECT id, file_id FROM student_answers WHERE submission_id = ? AND question_id = ? LIMIT 1');
                $ex->execute([$submissionId, $qid]);
                $exRow = $ex->fetch();
                if ($exRow) {
                    $keepFile = $fileId ?? ($exRow['file_id'] !== null ? (int) $exRow['file_id'] : null);
                    $pdo->prepare('UPDATE student_answers SET selected_option_id = ?, answer_text = ?, file_id = ?, updated_at = ? WHERE id = ?')
                        ->execute([$selectedOptionId, $answerText, $keepFile, $now, (int) $exRow['id']]);
                } else {
                    $pdo->prepare('INSERT INTO student_answers (submission_id, question_id, selected_option_id, answer_text, file_id, updated_at) VALUES (?, ?, ?, ?, ?, ?)')
                        ->execute([$submissionId, $qid, $selectedOptionId, $answerText, $fileId, $now]);
                }
            }

            $receiptRef = generate_receipt_reference();
            $pdo->prepare(
                'UPDATE submissions SET submission_status = ?, version_number = ?, receipt_reference = ?, submitted_at = ?, updated_at = ?
                 WHERE id = ?'
            )->execute([SUB_AWAITING_GRADING, $version, $receiptRef, $now, $now, $submissionId]);

            // Run deterministic rule-based automatic grading for objective items
            grading_run_auto($submissionId);
            $pdo->commit();

            audit_log('assignment_submitted', 'submission', $submissionId, "Final submission accepted. Receipt: {$receiptRef} (v{$version}).", null, ['receipt' => $receiptRef, 'server_utc' => $now]);
            notify_user(
                (int) $currentUser['id'],
                'submission',
                'Submission received: ' . $assignment['title'],
                "Your final submission for {$assignment['course_code']} was recorded at " . format_dt($now) . ". Receipt: {$receiptRef}.",
                'student/submissions/receipt.php?id=' . $submissionId
            );

            flash_set('success', "Assignment submitted successfully. Receipt reference: {$receiptRef}");
            redirect('student/submissions/receipt.php?id=' . $submissionId);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = $e->getMessage();
        }
    }
}

// Fetch questions, attachments, and saved answers
$qStmt = db()->prepare('SELECT * FROM questions WHERE assignment_id = ? ORDER BY sort_order ASC, id ASC');
$qStmt->execute([$assignmentId]);
$questions = $qStmt->fetchAll();

// Batch-load MCQ / True-False options for all questions in one query.
$questionOptions = [];
if ($questions !== []) {
    $qIds = array_map(static fn (array $q): int => (int) $q['id'], $questions);
    $in = implode(',', array_fill(0, count($qIds), '?'));
    $optAll = db()->prepare("SELECT * FROM question_options WHERE question_id IN ({$in}) ORDER BY question_id, sort_order, id");
    $optAll->execute($qIds);
    foreach ($optAll->fetchAll() as $o) {
        $questionOptions[(int) $o['question_id']][] = $o;
    }
}
$uploadAccept = '.' . implode(',.', array_filter(array_map('trim', explode(',', strtolower(setting('allowed_upload_extensions', 'pdf,doc,docx,txt,rtf,odt,png,jpg,jpeg'))))));

$savedAnswers = [];
if ($submission) {
    $ansStmt = db()->prepare(
        'SELECT sa.*, uf.original_name AS file_name
         FROM student_answers sa
         LEFT JOIN uploaded_files uf ON uf.id = sa.file_id
         WHERE sa.submission_id = ?'
    );
    $ansStmt->execute([(int) $submission['id']]);
    foreach ($ansStmt->fetchAll() as $row) {
        $savedAnswers[(int) $row['question_id']] = $row;
    }
}

$attStmt = db()->prepare(
    'SELECT uf.id, uf.original_name, uf.file_size FROM assignment_attachments aa JOIN uploaded_files uf ON uf.id = aa.file_id WHERE aa.assignment_id = ?'
);
$attStmt->execute([$assignmentId]);
$attachments = $attStmt->fetchAll();

$autosaveSec = (int) setting('autosave_interval_seconds', '30');
$pageTitle = 'Assignment Workspace';
$activeNav = 'assignments';
$extraScripts = ['assets/js/draft-autosave.js'];
include APP_ROOT . '/includes/header.php';
?>
<div class="mb-4 flex flex-wrap justify-between items-center gap-3">
    <a href="<?= e(url('student/assignments/index.php')) ?>" class="text-sm text-[#263B60] dark:text-[#D2DCEC] hover:underline">&larr; Back to My Assignments</a>
    <?php if ($alreadyFinal): ?>
        <a href="<?= e(url('student/submissions/receipt.php?id=' . (int) $submission['id'])) ?>" class="btn-secondary btn-sm">View Submission Receipt</a>
    <?php endif; ?>
</div>

<!-- Assignment Header Card -->
<div class="card p-6 mb-6 space-y-4">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <div class="text-xs text-[#52627A] dark:text-[#B8C7DC]"><?= e($assignment['course_code']) ?> — <?= e($assignment['course_title']) ?> · <?= e($assignment['lecturer_name']) ?></div>
            <h2 class="text-xl font-bold mt-0.5"><?= e($assignment['title']) ?></h2>
        </div>
        <div class="text-right">
            <span class="<?= status_badge_class($dl['effective_status']) ?>"><?= e(ucfirst($dl['effective_status'])) ?></span>
            <div class="text-xs font-semibold mt-1">Total: <?= format_marks($assignment['total_marks']) ?> marks</div>
        </div>
    </div>

    <div class="card-muted p-4 text-sm whitespace-pre-line"><?= e($assignment['instructions']) ?></div>

    <?php if ($attachments !== []): ?>
        <div class="flex flex-wrap gap-2 items-center text-xs">
            <span class="font-semibold">Attachments:</span>
            <?php foreach ($attachments as $att): ?>
                <a href="<?= e(url('download.php?file_id=' . (int) $att['id'])) ?>" class="btn-secondary btn-sm">Download: <?= e($att['original_name']) ?></a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="flex flex-wrap items-center justify-between gap-3 pt-3 border-t border-slate-100 dark:border-[#34445D] text-xs">
        <div>
            Opens: <strong><?= e(format_dt((string) $assignment['opens_at'])) ?></strong> ·
            Strict Deadline: <strong><?= e(format_dt((string) $assignment['deadline_at'])) ?></strong>
        </div>
        <?php if ($dl['allowed']): ?>
            <div class="font-semibold text-[#263B60] dark:text-[#D2DCEC]" data-countdown-utc="<?= e($assignment['deadline_at']) ?>" data-server-utc="<?= e(utc_now()) ?>"></div>
        <?php endif; ?>
    </div>
</div>

<?php if (!$dl['allowed']): ?>
    <div class="alert-danger mb-5">
        <strong>Read-Only Mode:</strong> <?= e($dl['reason']) ?>
        <?php if ($submission && $submission['submission_status'] === SUB_DRAFT): ?>
            <div class="mt-1 text-xs">Your unsubmitted draft is preserved as read-only and cannot be finalised.</div>
        <?php endif; ?>
    </div>
<?php elseif ($alreadyFinal && (int) $assignment['allow_resubmission'] !== 1): ?>
    <div class="alert-success mb-5">
        You submitted this assignment on <strong><?= e(format_dt((string) $submission['submitted_at'])) ?></strong>. Resubmissions are not enabled.
    </div>
<?php endif; ?>

<?php if ($errors !== []): ?><div class="alert-danger mb-5"><?php foreach ($errors as $err) echo '<div>' . e($err) . '</div>'; ?></div><?php endif; ?>

<form id="assignment-work-form" method="post" enctype="multipart/form-data"
      data-autosave-url="<?= e(url('api/save-draft.php')) ?>"
      data-csrf="<?= e(csrf_token()) ?>"
      data-autosave-interval="<?= $autosaveSec ?>"
      data-readonly="<?= $canEdit ? '0' : '1' ?>"
      class="space-y-5">
    <?= csrf_field() ?>
    <input type="hidden" name="assignment_id" value="<?= $assignmentId ?>">
    <input type="hidden" name="submit_action" value="final_submit">

    <?php foreach ($questions as $idx => $q): ?>
        <?php
        $qid = (int) $q['id'];
        $ans = $savedAnswers[$qid] ?? null;
        $disabledAttr = $canEdit ? '' : 'disabled';
        ?>
        <div class="card p-6 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2">
                    <span class="badge-primary">Question <?= $idx + 1 ?></span>
                    <span class="badge-info"><?= e(QUESTION_TYPES[$q['question_type']] ?? $q['question_type']) ?></span>
                </div>
                <span class="text-xs font-bold"><?= format_marks($q['max_marks']) ?> mark(s)</span>
            </div>
            <p class="text-sm whitespace-pre-line"><?= e($q['prompt']) ?></p>

            <?php if ($q['question_type'] === 'mcq' || $q['question_type'] === 'true_false'): ?>
                <?php
                $selectedOpt = isset($ans['selected_option_id']) ? (int) $ans['selected_option_id'] : 0;
                ?>
                <div class="space-y-2 pt-1">
                    <?php foreach ($questionOptions[$qid] ?? [] as $o): ?>
                        <label class="flex items-start gap-2.5 card-muted p-3 text-sm cursor-pointer">
                            <input type="radio" name="answer_opt_<?= $qid ?>" value="<?= (int) $o['id'] ?>" <?= $selectedOpt === (int) $o['id'] ? 'checked' : '' ?> <?= $disabledAttr ?> class="mt-0.5">
                            <span><strong><?= e($o['option_label']) ?>.</strong> <?= e($o['option_text']) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            <?php elseif ($q['question_type'] === 'fill_blank' || $q['question_type'] === 'short_answer'): ?>
                <input type="text" name="answer_text_<?= $qid ?>" value="<?= e($ans['answer_text'] ?? '') ?>" <?= $disabledAttr ?> placeholder="Type your answer…" class="form-input">
            <?php elseif ($q['question_type'] === 'essay'): ?>
                <textarea name="answer_text_<?= $qid ?>" rows="6" <?= $disabledAttr ?> placeholder="Write your detailed response here…" class="form-input"><?= e($ans['answer_text'] ?? '') ?></textarea>
            <?php elseif ($q['question_type'] === 'file_upload'): ?>
                <?php if (!empty($ans['file_id'])): ?>
                    <div class="text-xs alert-info flex items-center justify-between gap-2">
                        <span>Uploaded file: <strong><?= e($ans['file_name']) ?></strong></span>
                        <a href="<?= e(url('download.php?file_id=' . (int) $ans['file_id'])) ?>" class="underline font-semibold">Download</a>
                    </div>
                <?php endif; ?>
                <?php if ($canEdit): ?>
                    <input type="file" name="answer_file_<?= $qid ?>" accept="<?= e($uploadAccept) ?>" class="form-input">
                    <p class="form-help">Allowed: <?= e(str_replace(',', ', ', setting('allowed_upload_extensions', 'pdf,doc,docx,txt,rtf,odt,png,jpg,jpeg'))) ?> · max <?= e((string) round(((int) setting('max_upload_size_bytes', '10485760')) / 1048576, 1)) ?> MB. Click "Save Draft" or "Confirm &amp; Final Submit" to upload the selected file.</p>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>

    <?php if ($canEdit): ?>
        <div class="card p-6 space-y-4 border-[#263B60]/40 dark:border-[#D2DCEC]/30">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <div class="text-sm font-semibold">Draft &amp; Submission Controls</div>
                    <div id="draft-save-status" class="text-xs text-[#52627A] dark:text-[#B8C7DC]">
                        <?php if ($submission && $submission['draft_saved_at']): ?>
                            Last draft saved: <?= e(format_dt((string) $submission['draft_saved_at'])) ?> (not a final submission)
                        <?php else: ?>
                            Not yet saved. Drafts auto-save every <?= $autosaveSec ?>s while editing.
                        <?php endif; ?>
                    </div>
                </div>
                <button type="button" id="btn-save-draft" class="btn-secondary">Save Draft Now</button>
            </div>

            <div class="pt-3 border-t border-slate-200 dark:border-[#34445D] space-y-3">
                <label class="flex items-start gap-2.5 text-sm">
                    <input type="checkbox" name="confirm_final" value="1" class="mt-1 rounded border-slate-300">
                    <span>I confirm this is my final submission. The server timestamp at receipt will determine acceptance before the deadline.</span>
                </label>
                <div class="flex justify-end">
                    <button type="submit" class="btn-primary px-6" onclick="this.form.dataset.submitting='1'">Confirm &amp; Final Submit</button>
                </div>
            </div>
        </div>
    <?php endif; ?>
</form>
<?php include APP_ROOT . '/includes/footer.php'; ?>
