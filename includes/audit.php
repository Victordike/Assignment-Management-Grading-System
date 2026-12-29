<?php
declare(strict_types=1);

/**
 * Append-only audit logger (SRS Section 20).
 * Records important system actions with actor, target, timestamp, and before/after values.
 *
 * @param array<string, mixed>|null $beforeValues
 * @param array<string, mixed>|null $afterValues
 */
function audit_log(
    string $action,
    string $entityType,
    string|int|null $entityId = null,
    ?string $description = null,
    ?array $beforeValues = null,
    ?array $afterValues = null,
    ?int $actorUserId = null
): void {
    try {
        if ($actorUserId === null && isset($_SESSION['user_id'])) {
            $actorUserId = (int) $_SESSION['user_id'];
        }
        $ip = PHP_SAPI === 'cli' ? 'CLI' : substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
        $ua = PHP_SAPI === 'cli' ? 'CLI' : substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);

        $stmt = db()->prepare(
            'INSERT INTO activity_logs
             (actor_user_id, action, entity_type, entity_id, description, before_values, after_values, ip_address, user_agent, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $actorUserId,
            $action,
            $entityType,
            $entityId !== null ? (string) $entityId : null,
            $description !== null ? mb_substr($description, 0, 500) : null,
            $beforeValues !== null ? json_encode($beforeValues, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
            $afterValues !== null ? json_encode($afterValues, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
            $ip !== '' ? $ip : null,
            $ua !== '' ? $ua : null,
            utc_now(),
        ]);
    } catch (Throwable $e) {
        error_log('[AMGS Audit Error] ' . $e->getMessage());
    }
}
