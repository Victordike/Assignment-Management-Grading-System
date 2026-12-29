<?php
declare(strict_types=1);

/**
 * Authoritative server-side deadline enforcement service (SRS Section 10).
 * Client JavaScript clocks are NEVER consulted here.
 * Per-student late-submission overrides are strictly forbidden.
 */

/**
 * Check whether an assignment currently accepts draft saves or final submissions.
 * Final submission is accepted ONLY when $serverUtcNow < $assignment['deadline_at'].
 *
 * @param array<string, mixed> $assignment
 * @return array{allowed:bool, reason:string, server_utc:string, effective_status:string}
 */
function deadline_check(array $assignment): array
{
    $now = utc_now();
    $status = (string) ($assignment['status'] ?? ASSIGNMENT_DRAFT);
    $opensAt = (string) ($assignment['opens_at'] ?? '');
    $deadlineAt = (string) ($assignment['deadline_at'] ?? '');

    if ($status === ASSIGNMENT_DRAFT) {
        return [
            'allowed'          => false,
            'reason'           => 'This assignment is still a draft and is not open for submission.',
            'server_utc'       => $now,
            'effective_status' => ASSIGNMENT_DRAFT,
        ];
    }

    if ($status === ASSIGNMENT_CLOSED) {
        return [
            'allowed'          => false,
            'reason'           => 'This assignment is closed and no longer accepts submissions.',
            'server_utc'       => $now,
            'effective_status' => ASSIGNMENT_CLOSED,
        ];
    }

    if ($opensAt !== '' && $now < $opensAt) {
        return [
            'allowed'          => false,
            'reason'           => 'This assignment opens on ' . format_dt($opensAt) . '.',
            'server_utc'       => $now,
            'effective_status' => ASSIGNMENT_SCHEDULED,
        ];
    }

    // CORE RULE (SRS 10.1): Reject AT OR AFTER the deadline (>=)
    if ($deadlineAt !== '' && $now >= $deadlineAt) {
        return [
            'allowed'          => false,
            'reason'           => 'The deadline (' . format_dt($deadlineAt) . ') has passed. Final submissions and draft edits are rejected at or after the server deadline.',
            'server_utc'       => $now,
            'effective_status' => ASSIGNMENT_CLOSED,
        ];
    }

    return [
        'allowed'          => true,
        'reason'           => 'Open for submission.',
        'server_utc'       => $now,
        'effective_status' => ASSIGNMENT_OPEN,
    ];
}

/**
 * Institutional deadline amendment (SRS Section 10.4).
 * Applies to the entire assignment — NEVER to an individual student.
 */
function deadline_amend_institutional(
    int $assignmentId,
    string $revisedDeadlineUtc,
    int $approverUserId,
    string $reason
): void {
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT * FROM assignments WHERE id = ? FOR UPDATE');
        $stmt->execute([$assignmentId]);
        $assignment = $stmt->fetch();
        if (!$assignment) {
            throw new RuntimeException('Assignment not found.');
        }

        $originalDeadline = (string) $assignment['deadline_at'];
        if ($revisedDeadlineUtc === $originalDeadline) {
            throw new RuntimeException('Revised deadline must differ from the current deadline.');
        }
        if (trim($reason) === '') {
            throw new RuntimeException('An official institutional reason is required for deadline amendments.');
        }

        $pdo->prepare(
            'INSERT INTO deadline_amendments (assignment_id, original_deadline_at, revised_deadline_at, approved_by, reason, amended_at)
             VALUES (?, ?, ?, ?, ?, ?)'
        )->execute([
            $assignmentId,
            $originalDeadline,
            $revisedDeadlineUtc,
            $approverUserId,
            trim($reason),
            utc_now(),
        ]);

        // Re-open automatically if previously closed solely because old deadline elapsed
        $newStatus = $assignment['status'];
        if ($newStatus === ASSIGNMENT_CLOSED && utc_now() < $revisedDeadlineUtc) {
            $newStatus = ASSIGNMENT_OPEN;
        }

        $pdo->prepare('UPDATE assignments SET deadline_at = ?, status = ?, updated_at = ? WHERE id = ?')
            ->execute([$revisedDeadlineUtc, $newStatus, utc_now(), $assignmentId]);

        $pdo->commit();

        audit_log(
            'deadline_amended',
            'assignment',
            $assignmentId,
            'Institutional deadline amendment applied to assignment: ' . $assignment['title'],
            ['deadline_at' => $originalDeadline, 'status' => $assignment['status']],
            ['deadline_at' => $revisedDeadlineUtc, 'status' => $newStatus, 'reason' => trim($reason)],
            $approverUserId
        );
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}
