<?php
declare(strict_types=1);

/**
 * Deadline reminder service (SRS Section 10.5).
 * Sends in-application reminders to enrolled students shortly before closure.
 * Reminders are supplementary: failures never block deadlines or submissions.
 * Safely re-runnable: each (assignment, student, window) is sent at most once.
 */

/**
 * Parse a comma-separated list of reminder windows (hours) into a sorted list.
 *
 * @return array<int, int> Window hours, ascending (e.g. [1, 24, 48]).
 */
function reminder_parse_windows(string $raw): array
{
    $windows = [];
    foreach (preg_split('/[\s,]+/', trim($raw)) ?: [] as $part) {
        if ($part === '' || !ctype_digit($part)) {
            continue;
        }
        $hours = (int) $part;
        if ($hours >= 1 && $hours <= 720) {
            $windows[$hours] = $hours;
        }
    }
    ksort($windows);
    return array_values($windows);
}

/**
 * Return the configured reminder windows (hours, ascending).
 *
 * @return array<int, int>
 */
function reminder_windows(): array
{
    $windows = reminder_parse_windows(setting('deadline_reminder_windows', '48,24,1'));
    return $windows !== [] ? $windows : [48, 24, 1];
}

/**
 * Pick the tightest reminder window that applies at the current remaining time.
 * Example: remaining 20h with windows [1, 24, 48] returns 24.
 *
 * @param array<int, int> $windows Ascending window hours.
 * @return int|null Window hours, or null if no reminder is due.
 */
function reminder_due_window(int $remainingSeconds, array $windows): ?int
{
    if ($remainingSeconds <= 0) {
        return null;
    }
    foreach ($windows as $hours) {
        if ($remainingSeconds <= $hours * 3600) {
            return $hours;
        }
    }
    return null;
}

/**
 * Human-readable remaining time for reminder messages.
 */
function reminder_humanize(int $remainingSeconds): string
{
    if ($remainingSeconds <= 0) {
        return 'less than a minute';
    }
    $minutes = (int) ceil($remainingSeconds / 60);
    if ($minutes < 60) {
        return $minutes . ' minute' . ($minutes === 1 ? '' : 's');
    }
    $hours = intdiv($minutes, 60);
    $remMinutes = $minutes % 60;
    if ($remMinutes === 0) {
        return $hours . ' hour' . ($hours === 1 ? '' : 's');
    }
    return $hours . 'h ' . $remMinutes . 'm';
}

/**
 * Send all due deadline reminders using the authoritative UTC server clock.
 *
 * @param DateTimeImmutable|null $now Optional clock override (UTC).
 * @return array{enabled:bool, assignments_scanned:int, reminders_sent:int}
 */
function reminder_run_due(?DateTimeImmutable $now = null): array
{
    if (setting('deadline_reminders_enabled', '1') !== '1') {
        return ['enabled' => false, 'assignments_scanned' => 0, 'reminders_sent' => 0];
    }

    $windows = reminder_windows();
    $maxWindow = max($windows);
    $now = $now !== null ? $now->setTimezone(new DateTimeZone('UTC')) : utc_now_obj();
    $nowSql = $now->format('Y-m-d H:i:s');
    $nowTs = $now->getTimestamp();
    $upperSql = $now->modify('+' . $maxWindow . ' hours')->format('Y-m-d H:i:s');

    $pdo = db();

    $stmt = $pdo->prepare(
        "SELECT a.id, a.title, a.deadline_at, a.course_id, a.academic_session_id, c.code AS course_code
         FROM assignments a
         JOIN courses c ON c.id = a.course_id
         WHERE a.status IN ('scheduled', 'open')
           AND a.deadline_at > ?
           AND a.deadline_at <= ?
         ORDER BY a.deadline_at ASC"
    );
    $stmt->execute([$nowSql, $upperSql]);
    $assignments = $stmt->fetchAll();

    // Enrolled students who do not yet have a final submission for the assignment.
    $studentStmt = $pdo->prepare(
        "SELECT s.id, s.user_id
         FROM course_enrollments ce
         JOIN students s ON s.id = ce.student_id
         JOIN users u ON u.id = s.user_id
         WHERE ce.course_id = ?
           AND ce.academic_session_id = ?
           AND ce.status = 'enrolled'
           AND u.status = 'active'
           AND NOT EXISTS (
               SELECT 1 FROM submissions sub
               WHERE sub.assignment_id = ? AND sub.student_id = s.id
                 AND sub.submission_status <> 'draft'
           )"
    );

    $claimStmt = $pdo->prepare(
        'INSERT IGNORE INTO deadline_reminders (assignment_id, student_id, window_hours, sent_at)
         VALUES (?, ?, ?, ?)'
    );

    $sent = 0;
    foreach ($assignments as $a) {
        $deadlineTs = strtotime((string) $a['deadline_at'] . ' UTC');
        if ($deadlineTs === false) {
            continue;
        }
        $remaining = $deadlineTs - $nowTs;
        $window = reminder_due_window($remaining, $windows);
        if ($window === null) {
            continue;
        }

        $studentStmt->execute([
            (int) $a['course_id'],
            (int) $a['academic_session_id'],
            (int) $a['id'],
        ]);
        $students = $studentStmt->fetchAll();
        if ($students === []) {
            continue;
        }

        $title = 'Deadline reminder: ' . $a['title'];
        $message = $a['course_code'] . ' — ' . $a['title'] . ' closes on ' . format_dt((string) $a['deadline_at'])
            . '. Time remaining: ' . reminder_humanize($remaining) . '. Submit before the server deadline.';
        $link = 'student/assignments/view.php?id=' . (int) $a['id'];

        foreach ($students as $s) {
            $claimStmt->execute([(int) $a['id'], (int) $s['id'], $window, $nowSql]);
            if ($claimStmt->rowCount() !== 1) {
                continue; // Already reminded for this window.
            }
            notify_user((int) $s['user_id'], 'deadline', $title, $message, $link);
            $sent++;
        }
    }

    return [
        'enabled'             => true,
        'assignments_scanned' => count($assignments),
        'reminders_sent'      => $sent,
    ];
}
