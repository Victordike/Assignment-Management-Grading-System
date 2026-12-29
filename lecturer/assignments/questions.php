<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/config/app.php';
require_once APP_ROOT . '/includes/notification_service.php';

$currentUser = require_role(ROLE_LECTURER);
$lecturerId = (int) $currentUser['lecturer_id'];
$assignmentId = v_int($_GET['id'] ?? $_POST['assignment_id'] ?? null, 1);
if ($assignmentId === null) {
    redirect('lecturer/assignments/index.php');
}

$assignment = lecturer_get_assignment($lecturerId, $assignmentId);
if (!$assignment) {
    flash_set('error', 'Assignment not found or access denied.');
    redirect('lecturer/assignments/index.php');
}

/**
 * Question types permitted by the assignment's response type (SRS Section 8.3).
 * @return array<int, string>
 */
function question_allowed_types(string $responseType): array
{
    return match ($responseType) {
        'structured'  => ['mcq', 'true_false', 'fill_blank', 'short_answer', 'essay'],
        'file_upload' => ['file_upload'],
        default       => array_keys(QUESTION_TYPES),
    };
}

$allowedTypes = question_allowed_types((string) $assignment['response_type']);
$subCountStmt = db()->prepare('SELECT COUNT(*) FROM submissions WHERE assignment_id = ?');
$subCountStmt->execute([$assignmentId]);
$hasStudentWork = ((int) $subCountStmt->fetchColumn()) > 0;

$errors = [];
$editId = v_int($_GET['edit'] ?? null, 1);
if (is_post() && ($_POST['action'] ?? '') === 'update_question') {
    $editId = v_int($_POST['question_id'] ?? null, 1);
}

if (is_post()) {
    csrf_require();
    $action = (string) ($_POST['action'] ?? 'add_question');

    if ($action === 'publish') {
        $sumStmt = db()->prepare('SELECT COALESCE(SUM(max_marks), 0) FROM questions WHERE assignment_id = ?');
        $sumStmt->execute([$assignmentId]);
        $qSum = (float) $sumStmt->fetchColumn();
        if ($qSum <= 0 || abs($qSum - (float) $assignment['total_marks']) >= 0.01) {
            flash_set('error', "Cannot publish yet: question marks sum ({$qSum}) must equal assignment total (" . format_marks($assignment['total_marks']) . ").");
        } else {
            $newStatus = utc_now() < $assignment['opens_at'] ? ASSIGNMENT_SCHEDULED : ASSIGNMENT_OPEN;
            db()->prepare('UPDATE assignments SET status = ?, updated_at = ? WHERE id = ?')->execute([$newStatus, utc_now(), $assignmentId]);
            notify_enrolled_students(
                (int) $assignment['course_id'],
                (int) $assignment['academic_session_id'],
                'assignment',
                'New assignment: ' . $assignment['title'],
                "{$assignment['course_code']} assignment is {$newStatus}. Due " . format_dt((string) $assignment['deadline_at']) . '.',
                'student/assignments/view.php?id=' . $assignmentId
            );
            audit_log('assignment_published', 'assignment', $assignmentId, "Published assignment ({$newStatus}).");
            flash_set('success', "Assignment published with status: " . ucfirst($newStatus) . '.');
        }
        redirect('lecturer/assignments/questions.php?id=' . $assignmentId);
    } elseif ($action === 'delete_question') {
        $qid = v_int($_POST['question_id'] ?? null, 1);
        if ($qid) {
            $ansCnt = db()->prepare('SELECT COUNT(*) FROM student_answers WHERE question_id = ?');
            $ansCnt->execute([$qid]);
            $gradeCnt = db()->prepare('SELECT COUNT(*) FROM question_grades WHERE question_id = ?');
            $gradeCnt->execute([$qid]);
            if ((int) $ansCnt->fetchColumn() > 0 || (int) $gradeCnt->fetchColumn() > 0) {
                flash_set('error', 'This question already has student answers or grades and cannot be removed. Edit it instead so the audit trail is preserved.');
            } else {
                $beforeStmt = db()->prepare('SELECT prompt, question_type, max_marks FROM questions WHERE id = ? AND assignment_id = ? LIMIT 1');
                $beforeStmt->execute([$qid, $assignmentId]);
                $beforeQ = $beforeStmt->fetch();
                db()->prepare('DELETE FROM questions WHERE id = ? AND assignment_id = ?')->execute([$qid, $assignmentId]);
                if ($hasStudentWork && $beforeQ) {
                    db()->prepare(
                        'INSERT INTO assignment_revisions (assignment_id, changed_by, change_summary, before_snapshot, after_snapshot, created_at)
                         VALUES (?, ?, ?, ?, ?, ?)'
                    )->execute([$assignmentId, (int) $currentUser['id'], "Removed question #{$qid} after student work began.", json_encode($beforeQ), json_encode(['removed' => true]), utc_now()]);
                }
                audit_log('question_deleted', 'question', $qid, "Removed question from assignment #{$assignmentId}.", $beforeQ ?: null);
                flash_set('info', 'Question removed.');
            }
        }
        redirect('lecturer/assignments/questions.php?id=' . $assignmentId);
    } elseif ($action === 'add_question') {
        $qType = v_string($_POST['question_type'] ?? 'mcq', 20);
        $prompt = trim((string) ($_POST['prompt'] ?? ''));
        $maxMarks = v_float($_POST['max_marks'] ?? null, 0.5, 500);
        $autoGradable = isset($_POST['is_auto_gradable']) ? 1 : 0;
        $rubric = trim((string) ($_POST['rubric_text'] ?? ''));

        if (!array_key_exists($qType, QUESTION_TYPES) || $prompt === '' || $maxMarks === null) {
            $errors[] = 'Question type, prompt, and positive maximum marks are required.';
        } elseif (!in_array($qType, $allowedTypes, true)) {
            $errors[] = 'Question type "' . (QUESTION_TYPES[$qType] ?? $qType) . '" is not permitted for this assignment response type (' . $assignment['response_type'] . ').';
        }

        $mcqTexts = [];
        $mcqCorrect = (int) ($_POST['mcq_correct'] ?? 0);
        if ($errors === [] && $qType === 'mcq') {
            foreach (['A', 'B', 'C', 'D'] as $idx => $lbl) {
                $mcqTexts[$lbl] = trim((string) ($_POST['opt_' . $lbl] ?? ''));
            }
            if (count(array_filter($mcqTexts, static fn (string $t): bool => $t !== '')) < 2) {
                $errors[] = 'Provide at least two non-empty options for a multiple-choice question.';
            } elseif (($mcqTexts[['A', 'B', 'C', 'D'][$mcqCorrect] ?? ''] ?? '') === '') {
                $errors[] = 'The option marked as correct must contain text.';
            }
        }

        if ($errors === []) {
            $pdo = db();
            $pdo->beginTransaction();
            try {
                $nextOrderStmt = $pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM questions WHERE assignment_id = ?');
                $nextOrderStmt->execute([$assignmentId]);
                $nextOrder = (int) $nextOrderStmt->fetchColumn();
                $isAuto = in_array($qType, ['mcq', 'true_false'], true) ? 1 : (in_array($qType, ['fill_blank', 'short_answer'], true) ? $autoGradable : 0);

                $pdo->prepare(
                    'INSERT INTO questions (assignment_id, sort_order, question_type, prompt, max_marks, is_auto_gradable, is_required, created_at, updated_at)
                     VALUES (?, ?, ?, ?, ?, ?, 1, ?, ?)'
                )->execute([$assignmentId, $nextOrder, $qType, $prompt, $maxMarks, $isAuto, utc_now(), utc_now()]);
                $qid = (int) $pdo->lastInsertId();

                if ($qType === 'mcq') {
                    foreach (['A', 'B', 'C', 'D'] as $idx => $lbl) {
                        $text = $mcqTexts[$lbl] ?? '';
                        if ($text !== '') {
                            $pdo->prepare('INSERT INTO question_options (question_id, option_label, option_text, sort_order, is_correct) VALUES (?, ?, ?, ?, ?)')
                                ->execute([$qid, $lbl, $text, $idx + 1, $idx === $mcqCorrect ? 1 : 0]);
                        }
                    }
                } elseif ($qType === 'true_false') {
                    $tfCorrect = (string) ($_POST['tf_correct'] ?? 'true');
                    $pdo->prepare('INSERT INTO question_options (question_id, option_label, option_text, sort_order, is_correct) VALUES (?, "T", "True", 1, ?)')
                        ->execute([$qid, $tfCorrect === 'true' ? 1 : 0]);
                    $pdo->prepare('INSERT INTO question_options (question_id, option_label, option_text, sort_order, is_correct) VALUES (?, "F", "False", 2, ?)')
                        ->execute([$qid, $tfCorrect === 'false' ? 1 : 0]);
                } elseif (in_array($qType, ['fill_blank', 'short_answer'], true)) {
                    $matchMode = v_string($_POST['match_mode'] ?? 'normalized', 30);
                    $tolerance = v_float($_POST['numeric_tolerance'] ?? null, 0, 10000);
                    $answersRaw = trim((string) ($_POST['accepted_answers'] ?? ''));
                    if ($answersRaw !== '') {
                        foreach (preg_split('/\r\n|\r|\n/', $answersRaw) ?: [] as $line) {
                            $line = trim($line);
                            if ($line !== '') {
                                $pdo->prepare('INSERT INTO answer_keys (question_id, accepted_answer, match_mode, numeric_tolerance, case_sensitive) VALUES (?, ?, ?, ?, 0)')
                                    ->execute([$qid, $line, in_array($matchMode, ['exact', 'normalized', 'keyword', 'numeric_tolerance'], true) ? $matchMode : 'normalized', $tolerance]);
                            }
                        }
                    }
                }

                if ($rubric !== '') {
                    $pdo->prepare('INSERT INTO marking_criteria (question_id, criterion_title, description, max_marks, sort_order) VALUES (?, "Marking Rubric", ?, ?, 1)')
                        ->execute([$qid, $rubric, $maxMarks]);
                }

                $pdo->commit();
                audit_log('question_created', 'question', $qid, "Added {$qType} question to assignment #{$assignmentId}.");
                flash_set('success', 'Question added.');
                redirect('lecturer/assignments/questions.php?id=' . $assignmentId);
            } catch (Throwable $e) {
                $pdo->rollBack();
                $errors[] = 'Failed to add question: ' . $e->getMessage();
            }
        }
    } elseif ($action === 'update_question') {
        $qid = v_int($_POST['question_id'] ?? null, 1);
        $qStmtFind = db()->prepare('SELECT * FROM questions WHERE id = ? AND assignment_id = ? LIMIT 1');
        $qStmtFind->execute([$qid, $assignmentId]);
        $question = $qid ? ($qStmtFind->fetch() ?: null) : null;

        $prompt = trim((string) ($_POST['prompt'] ?? ''));
        $maxMarks = v_float($_POST['max_marks'] ?? null, 0.5, 500);
        $rubric = trim((string) ($_POST['rubric_text'] ?? ''));
        $qType = (string) ($question['question_type'] ?? '');

        if (!$question) {
            flash_set('error', 'Question not found for this assignment.');
            redirect('lecturer/assignments/questions.php?id=' . $assignmentId);
        }
        if ($prompt === '' || $maxMarks === null) {
            $errors[] = 'Question prompt and positive maximum marks are required.';
        } elseif (!in_array($qType, $allowedTypes, true)) {
            $errors[] = 'This question type is not permitted for the assignment response type.';
        }

        $mcqTexts = [];
        $mcqCorrect = (int) ($_POST['mcq_correct'] ?? 0);
        if ($errors === [] && $qType === 'mcq') {
            foreach (['A', 'B', 'C', 'D'] as $idx => $lbl) {
                $mcqTexts[$lbl] = trim((string) ($_POST['opt_' . $lbl] ?? ''));
            }
            if (count(array_filter($mcqTexts, static fn (string $t): bool => $t !== '')) < 2) {
                $errors[] = 'Provide at least two non-empty options for a multiple-choice question.';
            } elseif (($mcqTexts[['A', 'B', 'C', 'D'][$mcqCorrect] ?? ''] ?? '') === '') {
                $errors[] = 'The option marked as correct must contain text.';
            }
        }

        if ($errors === []) {
            $pdo = db();
            $pdo->beginTransaction();
            try {
                $now = utc_now();
                $beforeSnapshot = [
                    'prompt' => $question['prompt'],
                    'max_marks' => (float) $question['max_marks'],
                    'is_auto_gradable' => (int) $question['is_auto_gradable'],
                ];

                $isAuto = in_array($qType, ['mcq', 'true_false'], true)
                    ? 1
                    : (in_array($qType, ['fill_blank', 'short_answer'], true) ? (isset($_POST['is_auto_gradable']) ? 1 : 0) : 0);

                $pdo->prepare('UPDATE questions SET prompt = ?, max_marks = ?, is_auto_gradable = ?, updated_at = ? WHERE id = ? AND assignment_id = ?')
                    ->execute([$prompt, $maxMarks, $isAuto, $now, $qid, $assignmentId]);

                if ($qType === 'mcq') {
                    // Update options in place to preserve references from existing student answers.
                    $optStmt = $pdo->prepare('SELECT * FROM question_options WHERE question_id = ? ORDER BY sort_order, id');
                    $optStmt->execute([$qid]);
                    $byLabel = [];
                    foreach ($optStmt->fetchAll() as $o) {
                        if (!isset($byLabel[$o['option_label']])) {
                            $byLabel[$o['option_label']] = $o;
                        }
                    }
                    foreach (['A', 'B', 'C', 'D'] as $idx => $lbl) {
                        $text = $mcqTexts[$lbl] ?? '';
                        $isCorrect = $idx === $mcqCorrect ? 1 : 0;
                        if (isset($byLabel[$lbl])) {
                            $existing = $byLabel[$lbl];
                            if ($text === '') {
                                $refStmt = $pdo->prepare('SELECT COUNT(*) FROM student_answers WHERE selected_option_id = ?');
                                $refStmt->execute([(int) $existing['id']]);
                                if ((int) $refStmt->fetchColumn() > 0) {
                                    $text = (string) $existing['option_text'];
                                } else {
                                    $pdo->prepare('DELETE FROM question_options WHERE id = ?')->execute([(int) $existing['id']]);
                                    continue;
                                }
                            }
                            $pdo->prepare('UPDATE question_options SET option_text = ?, sort_order = ?, is_correct = ? WHERE id = ?')
                                ->execute([$text, $idx + 1, $isCorrect, (int) $existing['id']]);
                        } elseif ($text !== '') {
                            $pdo->prepare('INSERT INTO question_options (question_id, option_label, option_text, sort_order, is_correct) VALUES (?, ?, ?, ?, ?)')
                                ->execute([$qid, $lbl, $text, $idx + 1, $isCorrect]);
                        }
                    }
                } elseif ($qType === 'true_false') {
                    $tfCorrect = (string) ($_POST['tf_correct'] ?? 'true');
                    foreach ([['T', 'True', 1], ['F', 'False', 2]] as [$lbl, $text, $order]) {
                        $isCorrect = (($tfCorrect === 'true' && $lbl === 'T') || ($tfCorrect === 'false' && $lbl === 'F')) ? 1 : 0;
                        $exStmt = $pdo->prepare('SELECT id FROM question_options WHERE question_id = ? AND option_label = ? LIMIT 1');
                        $exStmt->execute([$qid, $lbl]);
                        $optId = $exStmt->fetchColumn();
                        if ($optId) {
                            $pdo->prepare('UPDATE question_options SET option_text = ?, sort_order = ?, is_correct = ? WHERE id = ?')
                                ->execute([$text, $order, $isCorrect, (int) $optId]);
                        } else {
                            $pdo->prepare('INSERT INTO question_options (question_id, option_label, option_text, sort_order, is_correct) VALUES (?, ?, ?, ?, ?)')
                                ->execute([$qid, $lbl, $text, $order, $isCorrect]);
                        }
                    }
                } elseif (in_array($qType, ['fill_blank', 'short_answer'], true)) {
                    $matchMode = v_string($_POST['match_mode'] ?? 'normalized', 30);
                    $tolerance = v_float($_POST['numeric_tolerance'] ?? null, 0, 10000);
                    $answersRaw = trim((string) ($_POST['accepted_answers'] ?? ''));
                    $pdo->prepare('DELETE FROM answer_keys WHERE question_id = ?')->execute([$qid]);
                    if ($answersRaw !== '') {
                        foreach (preg_split('/\r\n|\r|\n/', $answersRaw) ?: [] as $line) {
                            $line = trim($line);
                            if ($line !== '') {
                                $pdo->prepare('INSERT INTO answer_keys (question_id, accepted_answer, match_mode, numeric_tolerance, case_sensitive) VALUES (?, ?, ?, ?, 0)')
                                    ->execute([$qid, $line, in_array($matchMode, ['exact', 'normalized', 'keyword', 'numeric_tolerance'], true) ? $matchMode : 'normalized', $tolerance]);
                            }
                        }
                    }
                }

                // Rubric: update, insert, or remove.
                $rubStmt = $pdo->prepare('SELECT id FROM marking_criteria WHERE question_id = ? ORDER BY sort_order, id LIMIT 1');
                $rubStmt->execute([$qid]);
                $rubId = $rubStmt->fetchColumn();
                if ($rubric === '') {
                    $pdo->prepare('DELETE FROM marking_criteria WHERE question_id = ?')->execute([$qid]);
                } elseif ($rubId) {
                    $pdo->prepare('UPDATE marking_criteria SET description = ?, max_marks = ? WHERE id = ?')
                        ->execute([$rubric, $maxMarks, (int) $rubId]);
                } else {
                    $pdo->prepare('INSERT INTO marking_criteria (question_id, criterion_title, description, max_marks, sort_order) VALUES (?, "Marking Rubric", ?, ?, 1)')
                        ->execute([$qid, $rubric, $maxMarks]);
                }

                $afterSnapshot = [
                    'prompt' => $prompt,
                    'max_marks' => $maxMarks,
                    'is_auto_gradable' => $isAuto,
                    'rubric_changed' => true,
                ];

                if ($hasStudentWork) {
                    $pdo->prepare(
                        'INSERT INTO assignment_revisions (assignment_id, changed_by, change_summary, before_snapshot, after_snapshot, created_at)
                         VALUES (?, ?, ?, ?, ?, ?)'
                    )->execute([
                        $assignmentId,
                        (int) $currentUser['id'],
                        "Updated question #{$qid} ({$qType}) after student work began.",
                        json_encode($beforeSnapshot),
                        json_encode($afterSnapshot),
                        $now,
                    ]);
                }

                $pdo->commit();
                audit_log('question_updated', 'question', $qid, "Updated {$qType} question in assignment #{$assignmentId}.", $beforeSnapshot, $afterSnapshot);
                flash_set('success', 'Question updated.');
                redirect('lecturer/assignments/questions.php?id=' . $assignmentId);
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $errors[] = 'Failed to update question: ' . $e->getMessage();
            }
        }
    }
}

// Fetch questions and related data in batch (avoids per-row queries).
$qStmt = db()->prepare('SELECT * FROM questions WHERE assignment_id = ? ORDER BY sort_order ASC, id ASC');
$qStmt->execute([$assignmentId]);
$questions = $qStmt->fetchAll();

$optionsByQ = [];
$keysByQ = [];
$rubricByQ = [];
if ($questions !== []) {
    $qIds = array_map(static fn (array $q): int => (int) $q['id'], $questions);
    $in = implode(',', array_fill(0, count($qIds), '?'));

    $optAll = db()->prepare("SELECT * FROM question_options WHERE question_id IN ({$in}) ORDER BY question_id, sort_order, id");
    $optAll->execute($qIds);
    foreach ($optAll->fetchAll() as $o) {
        $optionsByQ[(int) $o['question_id']][] = $o;
    }

    $keyAll = db()->prepare("SELECT * FROM answer_keys WHERE question_id IN ({$in}) ORDER BY question_id, id");
    $keyAll->execute($qIds);
    foreach ($keyAll->fetchAll() as $k) {
        $keysByQ[(int) $k['question_id']][] = $k;
    }

    $rubAll = db()->prepare("SELECT question_id, description FROM marking_criteria WHERE question_id IN ({$in}) ORDER BY question_id, sort_order, id");
    $rubAll->execute($qIds);
    foreach ($rubAll->fetchAll() as $r) {
        $qidKey = (int) $r['question_id'];
        if (!isset($rubricByQ[$qidKey])) {
            $rubricByQ[$qidKey] = (string) $r['description'];
        }
    }
}

// Load the question being edited (if any).
$editQuestion = null;
if ($editId !== null) {
    foreach ($questions as $q) {
        if ((int) $q['id'] === $editId) {
            $editQuestion = $q;
            break;
        }
    }
    if ($editQuestion === null) {
        redirect('lecturer/assignments/questions.php?id=' . $assignmentId);
    }
}

$formAction = $editQuestion ? 'update_question' : 'add_question';
$formType = $editQuestion ? (string) $editQuestion['question_type'] : (in_array('mcq', $allowedTypes, true) ? 'mcq' : $allowedTypes[0]);
$formPrompt = $editQuestion ? (string) $editQuestion['prompt'] : '';
$formMarks = $editQuestion ? format_marks($editQuestion['max_marks']) : '5';
$formRubric = $editQuestion ? ($rubricByQ[(int) $editQuestion['id']] ?? '') : '';

$formMcqTexts = ['A' => '', 'B' => '', 'C' => '', 'D' => ''];
$formMcqCorrect = 0;
$formTfCorrect = 'true';
$formAutoGradable = !$editQuestion || (int) $editQuestion['is_auto_gradable'] === 1;
$formMatchMode = 'normalized';
$formTolerance = '';
$formAnswers = '';
if ($editQuestion) {
    $eqId = (int) $editQuestion['id'];
    foreach ($optionsByQ[$eqId] ?? [] as $o) {
        $lbl = (string) $o['option_label'];
        if ($formType === 'mcq' && array_key_exists($lbl, $formMcqTexts)) {
            $formMcqTexts[$lbl] = (string) $o['option_text'];
            if ((int) $o['is_correct'] === 1) {
                $formMcqCorrect = ['A' => 0, 'B' => 1, 'C' => 2, 'D' => 3][$lbl] ?? 0;
            }
        } elseif ($formType === 'true_false' && (int) $o['is_correct'] === 1) {
            $formTfCorrect = $lbl === 'F' ? 'false' : 'true';
        }
    }
    $eqKeys = $keysByQ[$eqId] ?? [];
    if ($eqKeys !== []) {
        $formMatchMode = (string) $eqKeys[0]['match_mode'];
        $formTolerance = $eqKeys[0]['numeric_tolerance'] !== null ? (string) (float) $eqKeys[0]['numeric_tolerance'] : '';
        $formAnswers = implode("\n", array_map(static fn (array $k): string => (string) $k['accepted_answer'], $eqKeys));
    }
}

$totalAssigned = 0.0;
foreach ($questions as $q) {
    $totalAssigned += (float) $q['max_marks'];
}
$marksBalanced = abs($totalAssigned - (float) $assignment['total_marks']) < 0.01 && $questions !== [];

$pageTitle = 'Assignment Questions & Rubric';
$activeNav = 'assignments';
include APP_ROOT . '/includes/header.php';
?>
<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <a href="<?= e(url('lecturer/assignments/index.php')) ?>" class="text-sm text-[#263B60] dark:text-[#D2DCEC] hover:underline">&larr; Back to Assignments</a>
    <div class="flex gap-2">
        <?php if ($assignment['status'] === ASSIGNMENT_DRAFT): ?>
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="publish">
                <input type="hidden" name="assignment_id" value="<?= $assignmentId ?>">
                <button type="submit" class="btn-success btn-sm" <?= !$marksBalanced ? 'disabled title="Question marks must equal assignment total"' : '' ?>>Publish Assignment</button>
            </form>
        <?php endif; ?>
        <a href="<?= e(url('lecturer/assignments/edit.php?id=' . $assignmentId)) ?>" class="btn-secondary btn-sm">Edit Details</a>
        <a href="<?= e(url('lecturer/submissions/index.php?assignment_id=' . $assignmentId)) ?>" class="btn-secondary btn-sm">View Submissions</a>
    </div>
</div>

<div class="card p-5 mb-6 flex flex-wrap items-center justify-between gap-4">
    <div>
        <div class="text-xs text-[#52627A] dark:text-[#B8C7DC]"><?= e($assignment['course_code']) ?> · <?= e($assignment['session_code']) ?> · Response type: <?= e(ucwords(str_replace('_', ' ', (string) $assignment['response_type']))) ?></div>
        <h2 class="text-lg font-bold"><?= e($assignment['title']) ?></h2>
        <div class="text-xs text-[#52627A] dark:text-[#B8C7DC] mt-0.5">Deadline: <strong><?= e(format_dt((string) $assignment['deadline_at'])) ?></strong></div>
    </div>
    <div class="flex items-center gap-3">
        <div class="text-right">
            <div class="text-xs text-[#52627A] dark:text-[#B8C7DC]">Marks Allocated</div>
            <div class="text-lg font-bold <?= $marksBalanced ? 'text-[#16A34A]' : 'text-[#D97706]' ?>">
                <?= format_marks($totalAssigned) ?> / <?= format_marks($assignment['total_marks']) ?>
            </div>
        </div>
        <span class="<?= status_badge_class((string) $assignment['status']) ?>"><?= e(ucfirst((string) $assignment['status'])) ?></span>
    </div>
</div>

<?php if ($hasStudentWork): ?>
    <div class="alert-warning text-xs mb-5">
        <strong>Controlled editing active (SRS §8.5):</strong> Students have already started work on this assignment. Question changes are recorded in <code>assignment_revisions</code> and the audit log. Questions with student answers cannot be deleted.
    </div>
<?php endif; ?>

<?php if ($errors !== []): ?><div class="alert-danger mb-5"><?php foreach ($errors as $err) echo '<div>' . e($err) . '</div>'; ?></div><?php endif; ?>

<div class="grid lg:grid-cols-12 gap-6">
    <!-- Add / Edit Question Form -->
    <div id="question-form" class="lg:col-span-5 card p-6 h-fit">
        <div class="flex items-center justify-between gap-2 mb-4">
            <h3 class="font-bold text-base"><?= $editQuestion ? 'Edit Question' : 'Add Question' ?></h3>
            <?php if ($editQuestion): ?>
                <a href="<?= e(url('lecturer/assignments/questions.php?id=' . $assignmentId)) ?>" class="text-xs font-semibold text-[#263B60] dark:text-[#D2DCEC] hover:underline">Cancel Edit</a>
            <?php endif; ?>
        </div>
        <form method="post" class="space-y-4">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= e($formAction) ?>">
            <input type="hidden" name="assignment_id" value="<?= $assignmentId ?>">
            <?php if ($editQuestion): ?>
                <input type="hidden" name="question_id" value="<?= (int) $editQuestion['id'] ?>">
            <?php endif; ?>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="form-label text-xs">Question Type</label>
                    <?php if ($editQuestion): ?>
                        <div class="form-input py-2 text-xs opacity-80"><?= e(QUESTION_TYPES[$formType] ?? $formType) ?></div>
                        <input type="hidden" id="q-type-select" value="<?= e($formType) ?>">
                    <?php else: ?>
                        <select id="q-type-select" name="question_type" class="form-input py-2 text-xs">
                            <?php foreach ($allowedTypes as $k): ?>
                                <option value="<?= e($k) ?>"><?= e(QUESTION_TYPES[$k] ?? $k) ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                </div>
                <div>
                    <label class="form-label text-xs">Max Marks *</label>
                    <input name="max_marks" type="number" step="0.5" min="0.5" value="<?= e($formMarks) ?>" required class="form-input py-2 text-xs">
                </div>
            </div>
            <div>
                <label class="form-label text-xs">Question Prompt *</label>
                <textarea name="prompt" rows="3" required class="form-input text-sm" placeholder="Write the question clearly…"><?= e($formPrompt) ?></textarea>
            </div>

            <!-- MCQ Options -->
            <div id="block-mcq" class="space-y-2 card-muted p-3">
                <div class="text-xs font-semibold mb-1">Options (select the correct answer)</div>
                <?php foreach (['A', 'B', 'C', 'D'] as $i => $lbl): ?>
                    <div class="flex items-center gap-2">
                        <input type="radio" name="mcq_correct" value="<?= $i ?>" <?= $i === $formMcqCorrect ? 'checked' : '' ?> title="Mark <?= $lbl ?> correct">
                        <span class="text-xs font-bold w-4"><?= $lbl ?></span>
                        <input name="opt_<?= $lbl ?>" type="text" value="<?= e($formMcqTexts[$lbl]) ?>" placeholder="Option <?= $lbl ?>" class="form-input py-1.5 text-xs flex-1">
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- True/False -->
            <div id="block-tf" class="hidden card-muted p-3">
                <div class="text-xs font-semibold mb-2">Correct Answer</div>
                <div class="flex gap-4 text-sm">
                    <label class="inline-flex items-center gap-1.5"><input type="radio" name="tf_correct" value="true" <?= $formTfCorrect === 'true' ? 'checked' : '' ?>> True</label>
                    <label class="inline-flex items-center gap-1.5"><input type="radio" name="tf_correct" value="false" <?= $formTfCorrect === 'false' ? 'checked' : '' ?>> False</label>
                </div>
            </div>

            <!-- Fill-blank / Short answer -->
            <div id="block-auto-text" class="hidden card-muted p-3 space-y-2">
                <label class="inline-flex items-center gap-2 text-xs font-semibold">
                    <input type="checkbox" name="is_auto_gradable" value="1" <?= $formAutoGradable ? 'checked' : '' ?>> Enable rule-based automatic marking
                </label>
                <div>
                    <label class="form-label text-xs">Matching Rule</label>
                    <select name="match_mode" class="form-input py-1.5 text-xs">
                        <?php foreach (['normalized' => 'Normalized text match', 'exact' => 'Exact match', 'keyword' => 'Required keywords (comma-separated)', 'numeric_tolerance' => 'Numeric with tolerance'] as $mode => $modeLbl): ?>
                            <option value="<?= e($mode) ?>" <?= $formMatchMode === $mode ? 'selected' : '' ?>><?= e($modeLbl) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="form-label text-xs">Accepted Answers (one per line)</label>
                    <textarea name="accepted_answers" rows="2" class="form-input text-xs" placeholder="Enter accepted answer(s)…"><?= e($formAnswers) ?></textarea>
                </div>
                <div>
                    <label class="form-label text-xs">Numeric Tolerance (optional)</label>
                    <input name="numeric_tolerance" type="number" step="0.01" min="0" value="<?= e($formTolerance) ?>" placeholder="e.g. 0.05" class="form-input py-1.5 text-xs">
                </div>
            </div>

            <div>
                <label class="form-label text-xs">Marking Rubric / Criteria (optional)</label>
                <textarea name="rubric_text" rows="2" class="form-input text-xs" placeholder="Guidance shown to lecturer during manual grading."><?= e($formRubric) ?></textarea>
            </div>
            <div class="flex gap-2">
                <button type="submit" class="btn-primary flex-1"><?= $editQuestion ? 'Save Question Changes' : '+ Add Question' ?></button>
                <?php if ($editQuestion): ?>
                    <a href="<?= e(url('lecturer/assignments/questions.php?id=' . $assignmentId)) ?>" class="btn-secondary">Cancel</a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <!-- Question List -->
    <div class="lg:col-span-7 space-y-3">
        <?php if ($questions === []): ?>
            <div class="card p-10 text-center text-sm text-[#52627A] dark:text-[#B8C7DC]">No questions added yet. Add questions on the left until marks total <?= format_marks($assignment['total_marks']) ?>.</div>
        <?php else: ?>
            <?php foreach ($questions as $idx => $q): ?>
                <?php $qid = (int) $q['id']; ?>
                <div class="card p-5 space-y-2 <?= $editQuestion && (int) $editQuestion['id'] === $qid ? 'border-[#263B60] dark:border-[#D2DCEC]' : '' ?>">
                    <div class="flex items-start justify-between gap-3">
                        <div class="flex items-center gap-2 flex-wrap">
                            <span class="badge-primary">Q<?= $idx + 1 ?></span>
                            <span class="badge-info"><?= e(QUESTION_TYPES[$q['question_type']] ?? $q['question_type']) ?></span>
                            <span class="text-xs font-bold"><?= format_marks($q['max_marks']) ?> mark(s)</span>
                            <?php if ((int) $q['is_auto_gradable'] === 1): ?><span class="badge-success">Auto-mark</span><?php else: ?><span class="badge-warning">Lecturer review</span><?php endif; ?>
                        </div>
                        <div class="flex items-center gap-2">
                            <a href="<?= e(url('lecturer/assignments/questions.php?id=' . $assignmentId . '&edit=' . $qid)) ?>#question-form" class="text-xs font-semibold text-[#263B60] dark:text-[#D2DCEC] hover:underline">Edit</a>
                            <form method="post" data-confirm="Remove this question?">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete_question">
                                <input type="hidden" name="assignment_id" value="<?= $assignmentId ?>">
                                <input type="hidden" name="question_id" value="<?= $qid ?>">
                                <button type="submit" class="text-xs text-[#DC2626] hover:underline">Remove</button>
                            </form>
                        </div>
                    </div>
                    <p class="text-sm whitespace-pre-line"><?= e($q['prompt']) ?></p>
                    <?php
                    if (in_array($q['question_type'], ['mcq', 'true_false'], true)) {
                        echo '<ul class="text-xs space-y-1 pl-4">';
                        foreach ($optionsByQ[$qid] ?? [] as $o) {
                            $mark = (int) $o['is_correct'] === 1 ? ' ✓' : '';
                            $cls = (int) $o['is_correct'] === 1 ? 'font-semibold text-[#16A34A]' : 'text-[#52627A] dark:text-[#B8C7DC]';
                            echo '<li class="' . $cls . '">' . e($o['option_label']) . '. ' . e($o['option_text']) . $mark . '</li>';
                        }
                        echo '</ul>';
                    } elseif (in_array($q['question_type'], ['fill_blank', 'short_answer'], true)) {
                        $kRows = $keysByQ[$qid] ?? [];
                        if ($kRows) {
                            echo '<div class="text-xs text-[#52627A] dark:text-[#B8C7DC]">Accepted (' . e($kRows[0]['match_mode']) . '): ' . e(implode(' | ', array_column($kRows, 'accepted_answer'))) . '</div>';
                        }
                    }
                    $rub = $rubricByQ[$qid] ?? '';
                    if ($rub !== '') {
                        echo '<div class="card-muted p-2.5 text-xs"><strong>Rubric:</strong> ' . e($rub) . '</div>';
                    }
                    ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  var sel = document.getElementById('q-type-select');
  function sync() {
    var t = sel.value;
    document.getElementById('block-mcq').classList.toggle('hidden', t !== 'mcq');
    document.getElementById('block-tf').classList.toggle('hidden', t !== 'true_false');
    document.getElementById('block-auto-text').classList.toggle('hidden', t !== 'fill_blank' && t !== 'short_answer');
  }
  sel.addEventListener('change', sync);
  sync();
});
</script>
<?php include APP_ROOT . '/includes/footer.php'; ?>
