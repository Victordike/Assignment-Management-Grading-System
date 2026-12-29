<?php
declare(strict_types=1);

/**
 * Return (and lazily generate) the per-session CSRF token.
 */
function csrf_token(): string
{
    if (empty($_SESSION['_csrf_token']) || !is_string($_SESSION['_csrf_token'])) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf_token'];
}

/**
 * Render hidden CSRF form input.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="_csrf_token" value="' . e(csrf_token()) . '">';
}

/**
 * Verify a supplied CSRF token using timing-safe comparison.
 */
function csrf_verify(?string $token): bool
{
    if ($token === null || $token === '' || empty($_SESSION['_csrf_token'])) {
        return false;
    }
    return hash_equals((string) $_SESSION['_csrf_token'], $token);
}

/**
 * Enforce CSRF validation on state-changing POST requests.
 */
function csrf_require(bool $json = false): void
{
    $token = $_POST['_csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
    if (!csrf_verify(is_string($token) ? $token : null)) {
        if ($json) {
            json_response(['ok' => false, 'error' => 'Invalid or expired security token. Please reload the page.'], 419);
        }
        http_response_code(419);
        flash_set('error', 'Your session security token expired. Please try submitting the form again.');
        $ref = $_SERVER['HTTP_REFERER'] ?? '';
        if ($ref !== '' && str_starts_with($ref, (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? ''))) {
            header('Location: ' . $ref);
            exit;
        }
        redirect('index.php');
    }
}
