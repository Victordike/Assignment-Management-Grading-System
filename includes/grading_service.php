<?php
declare(strict_types=1);

/**
 * Hybrid Rule-Based Automatic & Manual Grading Service (SRS Section 11).
 * Zero paid AI API dependency. Original automatic marks are retained on override.
 */

function normalize_answer_text(string $text): string
{
    $t = mb_strtolower(trim($text));
    $t = preg_replace('/[^\p{L}\p{N}\s.+-]/u', ' ', $t) ?? $t;
    $t = preg_replace('/\s+/u', ' ', $t) ?? $t;
    return trim($t);
}

/**
 * Run deterministic automatic grading for a submission's objective questions.
 * Routes essays, file uploads, and ambiguous answers to `requires_review`.
 * Returns summary counts.
 * @return array{auto_graded:int, requires_review:int, total_auto_score:float}
 */
function grading_run_auto(int $submissionId): array
{
    $pdo = db();
    $subStmt = $pdo->prepare('SELECT * FROM submissions WHERE id = ? LIMIT 1');
    $subStmt->execute([$submissionId]);
    $submission = $subStmt->fetch();
    if (!$submission) {
        return ['auto_graded' => 0, 'requires_review' => 0, 'total_auto_score' => 0.0];
    }

    $qStmt = $pdo->prepare(
        'SELECT * FROM questions WHERE assignment_id = ? ORDER BY sort_order ASC, id ASC'
    );
    $qStmt->execute([(int) $submission['assignment_id']]);
    $questions = $qStmt->fetchAll();

    $ansStmt = $pdo->prepare('SELECT * FROM student_answers WHERE submission_id = ?');
    $ansStmt->execute([$submissionId]);
    $answersByQ = [];
    foreach ($ansStmt->fetchAll() as $ans) {
        $answersByQ[(int) $ans['question_id']] = $ans;
    }

    $autoGraded = 0;
    $requiresReview = 0;
    $totalAutoScore = 0.0;
    $now = utc_now();

    foreach ($questions as $q) {
        $qid = (int) $q['id'];
        $qType = (string) $q['question_type'];
        $maxMarks = (float) $q['max_marks'];
        $ans = $answersByQ[$qid] ?? null;

        $autoScore = null;
        $status = GRADE_REQUIRES_REVIEW;

        if ($qType === 'mcq' || $qType === 'true_false') {
            $optStmt = $pdo->prepare('SELECT id, is_correct FROM question_options WHERE question_id = ?');
            $optStmt->execute([$qid]);
            $correctIds = [];
            foreach ($optStmt->fetchAll() as $o) {
                if ((int) $o['is_correct'] === 1) {
                    $correctIds[] = (int) $o['id'];
                }
            }
            if ($correctIds !== []) {
                $selectedId = isset($ans['selected_option_id']) ? (int) $ans['selected_option_id'] : 0;
                $autoScore = in_array($selectedId, $correctIds, true) ? $maxMarks : 0.0;
                $status = GRADE_GRADED;
                $autoGraded++;
            } else {
                $requiresReview++;
            }
        } elseif ($qType === 'fill_blank' || $qType === 'short_answer') {
            $keyStmt = $pdo->prepare('SELECT * FROM answer_keys WHERE question_id = ?');
            $keyStmt->execute([$qid]);
            $keys = $keyStmt->fetchAll();
            $studentRaw = trim((string) ($ans['answer_text'] ?? ''));

            if ($keys !== [] && (int) $q['is_auto_gradable'] === 1) {
                $matched = false;
                if ($studentRaw !== '') {
                    foreach ($keys as $k) {
                        $mode = (string) $k['match_mode'];
                        $expected = (string) $k['accepted_answer'];
                        $caseSensitive = (int) $k['case_sensitive'] === 1;

                        if ($mode === 'exact') {
                            $cmp = $caseSensitive
                                ? strcmp($studentRaw, trim($expected)) === 0
                                : mb_strtolower($studentRaw) === mb_strtolower(trim($expected));
                            if ($cmp) {
                                $matched = true;
                                break;
                            }
                        } elseif ($mode === 'normalized') {
                            if (normalize_answer_text($studentRaw) === normalize_answer_text($expected)) {
                                $matched = true;
                                break;
                            }
                        } elseif ($mode === 'keyword') {
                            $haystack = normalize_answer_text($studentRaw);
                            $keywords = array_filter(array_map('normalize_answer_text', explode(',', $expected)));
                            if ($keywords !== []) {
                                $allHit = true;
                                foreach ($keywords as $kw) {
                                    if ($kw !== '' && !str_contains($haystack, $kw)) {
                                        $allHit = false;
                                        break;
                                    }
                                }
                                if ($allHit) {
                                    $matched = true;
                                    break;
                                }
                            }
                        } elseif ($mode === 'numeric_tolerance') {
                            $tol = $k['numeric_tolerance'] !== null ? (float) $k['numeric_tolerance'] : 0.0;
                            if (is_numeric($studentRaw) && is_numeric($expected)) {
                                if (abs((float) $studentRaw - (float) $expected) <= $tol) {
                                    $matched = true;
                                    break;
                                }
                            }
                        }
                    }
                }
                if ($matched) {
                    $autoScore = $maxMarks;
                    $status = GRADE_GRADED;
                    $autoGraded++;
                } elseif ($qType === 'fill_blank') {
                    // Fill-in-the-blank non-matches receive 0 provisionally (lecturer can still adjust)
                    $autoScore = 0.0;
                    $status = GRADE_REQUIRES_REVIEW;
                    $requiresReview++;
                } else {
                    // Short answers that didn't match keywords go to lecturer review
                    $autoScore = 0.0;
                    $status = GRADE_REQUIRES_REVIEW;
                    $requiresReview++;
                }
            } else {
                $status = GRADE_REQUIRES_REVIEW;
                $requiresReview++;
            }
        } else {
            // Essay / descriptive / document upload always routed to lecturer
            $status = GRADE_REQUIRES_REVIEW;
            $requiresReview++;
        }

        if ($autoScore !== null) {
            $totalAutoScore += $autoScore;
        }

        // Upsert question_grades while preserving existing manual override if already graded by lecturer
        $existingStmt = $pdo->prepare('SELECT id, graded_by FROM question_grades WHERE submission_id = ? AND question_id = ? LIMIT 1');
        $existingStmt->execute([$submissionId, $qid]);
        $existing = $existingStmt->fetch();

        if (!$existing) {
            $pdo->prepare(
                'INSERT INTO question_grades
                 (submission_id, question_id, auto_score, final_score, max_marks, grade_status, auto_graded_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $submissionId,
                $qid,
                $autoScore,
                $autoScore,
                $maxMarks,
                $status,
                $autoScore !== null ? $now : null,
                $now,
            ]);
        } elseif ($existing['graded_by'] === null) {
            $pdo->prepare(
                'UPDATE question_grades SET auto_score = ?, final_score = ?, grade_status = ?, auto_graded_at = ?, updated_at = ?
                 WHERE id = ?'
            )->execute([$autoScore, $autoScore, $status, $autoScore !== null ? $now : null, $now, (int) $existing['id']]);
        }
    }

    $nextSubStatus = $requiresReview > 0 ? SUB_AWAITING_GRADING : SUB_AWAITING_APPROVAL;
    $pdo->prepare(
        'UPDATE submissions SET total_auto_score = ?, total_final_score = ?, submission_status = ?, updated_at = ?
         WHERE id = ? AND submission_status != ?'
    )->execute([
        round($totalAutoScore, 2),
        round($totalAutoScore, 2),
        $nextSubStatus,
        $now,
        $submissionId,
        SUB_RESULTS_PUBLISHED,
    ]);

    return [
        'auto_graded'      => $autoGraded,
        'requires_review'  => $requiresReview,
        'total_auto_score' => round($totalAutoScore, 2),
    ];
}

/**
 * Recompute and save a submission's total final score from its question_grades.
 */
function grading_recompute_total(int $submissionId): float
{
    $stmt = db()->prepare('SELECT COALESCE(SUM(final_score), 0) FROM question_grades WHERE submission_id = ?');
    $stmt->execute([$submissionId]);
    $total = round((float) $stmt->fetchColumn(), 2);
    db()->prepare('UPDATE submissions SET total_final_score = ?, updated_at = ? WHERE id = ?')
        ->execute([$total, utc_now(), $submissionId]);
    return $total;
}
