<?php
declare(strict_types=1);

/**
 * CLI scheduler entry point for deadline reminders (SRS Section 10.5).
 *
 * Usage:
 *   php cron/send-reminders.php
 *
 * Run it every 15–60 minutes (cron or Windows Task Scheduler).
 * Reminders are idempotent: each student receives at most one reminder per window.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden: this script may only be executed from the command line.');
}

require_once dirname(__DIR__) . '/config/app.php';
require_once APP_ROOT . '/includes/notification_service.php';
require_once APP_ROOT . '/includes/reminder_service.php';

try {
    $result = reminder_run_due();
    if (!$result['enabled']) {
        echo "Deadline reminders are disabled in System Settings.\n";
        exit(0);
    }
    echo '[' . utc_now() . " UTC] Assignments scanned: {$result['assignments_scanned']}, reminders sent: {$result['reminders_sent']}.\n";
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, 'Failed to send deadline reminders: ' . $e->getMessage() . "\n");
    exit(1);
}
