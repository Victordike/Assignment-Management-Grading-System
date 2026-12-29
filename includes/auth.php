<?php
declare(strict_types=1);

/**
 * Return the currently authenticated user row (with role profile IDs) or null.
 * @return array<string, mixed>|null
 */
function current_user(): ?array
{
    static $loaded = false;
    static $user = null;

    if ($loaded) {
        return $user;
    }
    $loaded = true;

    $uid = $_SESSION['user_id'] ?? null;
    if (!$uid || !is_int($uid) && !ctype_digit((string) $uid)) {
        return null;
    }

    try {
        $stmt = db()->prepare(
            'SELECT u.id, u.role, u.email, u.full_name, u.phone, u.status,
                    u.theme_preference, u.is_super_admin, u.last_login_at,
                    l.id AS lecturer_id, l.staff_id, l.department_id AS lecturer_department_id,
                    s.id AS student_id, s.matric_number, s.current_level,
                    s.department_id AS student_department_id, s.programme_id AS student_programme_id,
                    s.academic_session_id AS student_session_id
             FROM users u
             LEFT JOIN lecturers l ON l.user_id = u.id
             LEFT JOIN students s ON s.user_id = u.id
             WHERE u.id = ?
             LIMIT 1'
        );
        $stmt->execute([(int) $uid]);
        $row = $stmt->fetch();
        if (!$row || $row['status'] !== USER_ACTIVE) {
            // Account suspended or deleted mid-session — invalidate cleanly
            auth_clear_session();
            return null;
        }
        $user = $row;
    } catch (Throwable) {
        return null;
    }

    return $user;
}

function auth_clear_session(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            (bool) $params['secure'],
            (bool) $params['httponly']
        );
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

/**
 * Attempt authentication using email OR (if enabled) Staff ID / Matriculation Number.
 * @return array{ok:bool, error?:string, user?:array<string, mixed>}
 */
function auth_attempt(string $identifier, string $password): array
{
    $identifier = trim($identifier);
    if ($identifier === '' || $password === '') {
        return ['ok' => false, 'error' => 'Please enter both your login identifier and password.'];
    }

    $allowInstitutionalId = setting('login_allow_identifier', '1') === '1';

    $sql = 'SELECT u.*, l.staff_id, s.matric_number
            FROM users u
            LEFT JOIN lecturers l ON l.user_id = u.id
            LEFT JOIN students s ON s.user_id = u.id
            WHERE LOWER(u.email) = LOWER(?)';
    $params = [$identifier];

    if ($allowInstitutionalId) {
        $sql .= ' OR UPPER(l.staff_id) = UPPER(?) OR UPPER(s.matric_number) = UPPER(?)';
        $params[] = $identifier;
        $params[] = $identifier;
    }
    $sql .= ' LIMIT 1';

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $user = $stmt->fetch();

    if (!$user || empty($user['password_hash'])) {
        audit_log('login_failed', 'user', null, 'Failed sign-in attempt for identifier: ' . mb_substr($identifier, 0, 80), null, null, null);
        return ['ok' => false, 'error' => 'Invalid login credentials.'];
    }

    if (!password_verify($password, (string) $user['password_hash'])) {
        audit_log('login_failed', 'user', (int) $user['id'], 'Incorrect password attempt.', null, null, (int) $user['id']);
        return ['ok' => false, 'error' => 'Invalid login credentials.'];
    }

    if ($user['status'] === USER_PENDING) {
        return ['ok' => false, 'error' => 'Your account has not been activated yet. Please use your activation link to set a password.'];
    }

    if ($user['status'] === USER_SUSPENDED) {
        return ['ok' => false, 'error' => 'Your account has been suspended. Please contact the system administrator.'];
    }

    // Rehash password if algorithm defaults upgraded
    if (password_needs_rehash((string) $user['password_hash'], PASSWORD_DEFAULT)) {
        $newHash = password_hash($password, PASSWORD_DEFAULT);
        db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$newHash, (int) $user['id']]);
    }

    // Regenerate session ID to prevent fixation (SRS Section 4.2)
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['user_role'] = (string) $user['role'];
    $_SESSION['login_at'] = time();
    $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));

    db()->prepare('UPDATE users SET last_login_at = ? WHERE id = ?')->execute([utc_now(), (int) $user['id']]);
    audit_log('login_success', 'user', (int) $user['id'], 'User signed in successfully.', null, ['role' => $user['role']], (int) $user['id']);

    return ['ok' => true, 'user' => $user];
}

function role_dashboard_path(string $role): string
{
    return match ($role) {
        ROLE_ADMIN    => 'admin/dashboard.php',
        ROLE_LECTURER => 'lecturer/dashboard.php',
        ROLE_STUDENT  => 'student/dashboard.php',
        default       => 'login.php',
    };
}

/**
 * Create a single-use hashed token for account activation or password reset.
 * Returns the raw token (show once to admin or send via configured email).
 */
function create_password_token(int $userId, string $purpose, ?int $createdBy = null): string
{
    $hours = $purpose === 'activation' ? TOKEN_ACTIVATION_HOURS : TOKEN_RESET_HOURS;
    $raw = bin2hex(random_bytes(32));
    $hash = hash('sha256', $raw);
    $expiresAt = (new DateTimeImmutable('now', new DateTimeZone('UTC')))
        ->modify("+{$hours} hours")
        ->format('Y-m-d H:i:s');

    // Invalidate earlier unused tokens of the same purpose for cleanliness
    db()->prepare('UPDATE password_tokens SET used_at = ? WHERE user_id = ? AND purpose = ? AND used_at IS NULL')
        ->execute([utc_now(), $userId, $purpose]);

    $stmt = db()->prepare(
        'INSERT INTO password_tokens (user_id, token_hash, purpose, expires_at, created_by, created_at)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([$userId, $hash, $purpose, $expiresAt, $createdBy, utc_now()]);

    return $raw;
}

/**
 * Find a valid, unexpired, unused password token record.
 * @return array<string, mixed>|null
 */
function find_valid_password_token(string $rawToken, ?string $purpose = null): ?array
{
    if (strlen($rawToken) < 32) {
        return null;
    }
    $hash = hash('sha256', $rawToken);
    $sql = 'SELECT pt.*, u.email, u.full_name, u.status AS user_status, u.role
            FROM password_tokens pt
            JOIN users u ON u.id = pt.user_id
            WHERE pt.token_hash = ? AND pt.used_at IS NULL AND pt.expires_at > ?';
    $params = [$hash, utc_now()];
    if ($purpose !== null) {
        $sql .= ' AND pt.purpose = ?';
        $params[] = $purpose;
    }
    $sql .= ' LIMIT 1';
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * Create a self-service password reset request and alert administrators (SRS Section 4.3).
 * No account details are revealed to the requester; duplicate requests within 15 minutes are ignored.
 */
function password_reset_request_submit(string $email): void
{
    $email = strtolower(trim($email));
    if ($email === '' || !v_email($email)) {
        return;
    }
    try {
        $stmt = db()->prepare('SELECT id, full_name FROM users WHERE LOWER(email) = LOWER(?) AND status <> ? LIMIT 1');
        $stmt->execute([$email, USER_SUSPENDED]);
        $target = $stmt->fetch();
        if (!$target) {
            return;
        }
        $userId = (int) $target['id'];

        $throttle = db()->prepare(
            'SELECT 1 FROM password_reset_requests
             WHERE user_id = ? AND requested_at > ? LIMIT 1'
        );
        $throttle->execute([$userId, (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('-15 minutes')->format('Y-m-d H:i:s')]);
        if ($throttle->fetchColumn()) {
            return;
        }

        db()->prepare('INSERT INTO password_reset_requests (user_id, status, requested_at) VALUES (?, "pending", ?)')
            ->execute([$userId, utc_now()]);

        require_once APP_ROOT . '/includes/notification_service.php';
        $admins = db()->query("SELECT id FROM users WHERE role = 'admin' AND status = 'active'")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($admins as $adminId) {
            notify_user(
                (int) $adminId,
                'system',
                'Password reset requested',
                $target['full_name'] . ' (' . $email . ') requested a password reset. Issue a one-time reset link from User Accounts.',
                'admin/users/index.php#reset-requests'
            );
        }
        audit_log('password_reset_requested', 'user', $userId, 'Self-service password reset requested for ' . $email . '.', null, null, $userId);
    } catch (Throwable $e) {
        error_log('[AMGS Password Reset Request Error] ' . $e->getMessage());
    }
}

/**
 * Consume a token and update the user's hashed password atomically.
 */
function consume_password_token(int $tokenId, int $userId, string $newPassword, bool $activateUser = false): void
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $hash = password_hash($newPassword, PASSWORD_DEFAULT);
        if ($activateUser) {
            $pdo->prepare('UPDATE users SET password_hash = ?, status = ?, must_change_password = 0 WHERE id = ? AND status != ?')
                ->execute([$hash, USER_ACTIVE, $userId, USER_SUSPENDED]);
        } else {
            $pdo->prepare('UPDATE users SET password_hash = ?, must_change_password = 0 WHERE id = ?')
                ->execute([$hash, $userId]);
        }
        $pdo->prepare('UPDATE password_tokens SET used_at = ? WHERE id = ?')
            ->execute([utc_now(), $tokenId]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}
