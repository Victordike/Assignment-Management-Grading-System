<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/app.php';
require_once APP_ROOT . '/includes/deadline_service.php';
require_once APP_ROOT . '/includes/upload_service.php';

/**
 * Student draft save endpoint (manual & periodic auto-save) — SRS Section 9.2.
 * Strict server-side deadline & enrolment enforcement.
 */
if (!is_post()) {
    json_response(['ok' => false, 'error' => 'Method not allowed.'], 405);
}

$user = require_role(ROLE_STUDENT, true);
csrf_require(true);

$assignmentId = v_int($_POST['assignment_id'] ?? null, 1);
if ($assignmentId === null) {
    json_response(['ok' => false, 'error' => 'Missing assignment reference.'], 400);
}

$studentId = (int) $user['student_id'];
$assignment = student_get_assignment($studentId, $assignmentId);
if ($assignment === null) {
    json_response(['ok' => false, 'error' => 'Assignment not found or you are not enrolled.'], 403);
}

$dl = deadline_check($assignment);
if (!$dl['allowed']) {
    json_response([
        'ok'              => false,
        'deadline_passed' => true,
        'error'           => $dl['reason'],
    ], 409);
}

$pdo = db();
$pdo->beginTransaction();
try {
    $subStmt = $pdo->prepare('SELECT * FROM submissions WHERE assignment_id = ? AND student_id = ? FOR UPDATE');
    $subStmt->execute([$assignmentId, $studentId]);
    $sub = $subStmt->fetch();

    if ($sub && $sub['submission_status'] !== SUB_DRAFT && (int) $assignment['allow_resubmission'] !== 1) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'You have already submitted this assignment and resubmission is disabled.'], 409);
    }

    $now = utc_now();
    if (!$sub) {
        $pdo->prepare(
            'INSERT INTO submissions (assignment_id, student_id, academic_session_id, submission_status, draft_saved_at, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        )->execute([$assignmentId, $studentId, (int) $assignment['academic_session_id'], SUB_DRAFT, $now, $now, $now]);
        $submissionId = (int) $pdo->lastInsertId();
    } else {
        $submissionId = (int) $sub['id'];
        $pdo->prepare('UPDATE submissions SET draft_saved_at = ?, updated_at = ? WHERE id = ?')
            ->execute([$now, $now, $submissionId]);
    }

    $qStmt = $pdo->prepare('SELECT id, question_type FROM questions WHERE assignment_id = ?');
    $qStmt->execute([$assignmentId]);
    $questions = $qStmt->fetchAll();

    foreach ($questions as $q) {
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
            $fileKey = 'answer_file_' . $qid;
            if (!empty($_FILES[$fileKey]) && (int) ($_FILES[$fileKey]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
                $up = handle_secure_upload($_FILES[$fileKey], 'submissions', (int) $user['id']);
                if (!$up['ok']) {
                    $pdo->rollBack();
                    json_response(['ok' => false, 'error' => $up['error'] ?? 'File upload failed.'], 400);
                }
                $fileId = (int) $up['file_id'];
            }
        } else {
            $rawText = (string) ($_POST['answer_text_' . $qid] ?? '');
            $answerText = mb_substr($rawText, 0, 50000);
        }

        // Preserve existing file_id if no new file uploaded during autosave
        $ex = $pdo->prepare('SELECT id, file_id FROM student_answers WHERE submission_id = ? AND question_id = ? LIMIT 1');
        $ex->execute([$submissionId, $qid]);
        $exRow = $ex->fetch();

        if ($exRow) {
            $keepFile = $fileId ?? ($exRow['file_id'] !== null ? (int) $exRow['file_id'] : null);
            $pdo->prepare(
                'UPDATE student_answers SET selected_option_id = ?, answer_text = ?, file_id = ?, updated_at = ?
                 WHERE id = ?'
            )->execute([$selectedOptionId, $answerText, $keepFile, $now, (int) $exRow['id']]);
        } else {
            $pdo->prepare(
                'INSERT INTO student_answers (submission_id, question_id, selected_option_id, answer_text, file_id, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?)'
            )->execute([$submissionId, $qid, $selectedOptionId, $answerText, $fileId, $now]);
        }
    }

    $pdo->commit();
    json_response([
        'ok'               => true,
        'saved_at_utc'     => $now,
        'saved_at_display' => format_dt($now, 'H:i:s T'),
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[AMGS Draft Save Error] ' . $e->getMessage());
    json_response(['ok' => false, 'error' => 'Failed to save draft. Please try again.'], 500);
}
