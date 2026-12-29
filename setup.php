<?php
declare(strict_types=1);

/**
 * CLI-only secure initial Administrator account setup (SRS Section 4.3).
 * Usage:
 *   php setup.php
 * Refuses to run over HTTP or if an active admin already exists.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden: setup.php may only be executed from the command line.');
}

require_once __DIR__ . '/config/app.php';

$existingAdmin = (int) db()->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
if ($existingAdmin > 0) {
    fwrite(STDERR, "An administrator account already exists ({$existingAdmin} found). Aborting for security.\n");
    exit(1);
}

echo "=== AMGS Initial Administrator Setup ===\n";
echo "Full name: ";
$fullName = trim((string) fgets(STDIN));
echo "Email address: ";
$email = strtolower(trim((string) fgets(STDIN)));
echo "Password (min " . PASSWORD_MIN_LENGTH . " chars, letters + numbers): ";
$password = rtrim((string) fgets(STDIN), "\r\n");

if ($fullName === '' || !v_email($email)) {
    fwrite(STDERR, "Error: Valid full name and email address are required.\n");
    exit(1);
}
$pwErrors = v_password_errors($password);
if ($pwErrors !== []) {
    fwrite(STDERR, "Error: " . implode(' ', $pwErrors) . "\n");
    exit(1);
}

$hash = password_hash($password, PASSWORD_DEFAULT);
$stmt = db()->prepare(
    'INSERT INTO users (role, email, password_hash, full_name, status, is_super_admin, created_at, updated_at)
     VALUES (?, ?, ?, ?, ?, 1, ?, ?)'
);
$now = utc_now();
$stmt->execute([ROLE_ADMIN, $email, $hash, $fullName, USER_ACTIVE, $now, $now]);
$newId = (int) db()->lastInsertId();

audit_log('initial_admin_created', 'user', $newId, 'Initial super administrator created via CLI setup.php.', null, ['email' => $email], $newId);
echo "Success: Administrator account created (ID: {$newId}, Email: {$email}).\n";
echo "You may now sign in at login.php.\n";
