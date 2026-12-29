<?php
declare(strict_types=1);

// Base project filesystem root
define('APP_ROOT', dirname(__DIR__));

// Internal authoritative clock is ALWAYS UTC (SRS Section 10.5)
date_default_timezone_set('UTC');

define('APP_DEFAULT_DISPLAY_TIMEZONE', 'Africa/Lagos');
define('APP_NAME', 'Assignment Management and Grading System');
define('APP_ACRONYM', 'AMGS');

// Detect base URL so the app works cleanly in XAMPP subfolders (/assignment-management-system)
// as well as at a virtual-host root (/).
if (!defined('APP_BASE_URL')) {
    if (PHP_SAPI === 'cli') {
        define('APP_BASE_URL', getenv('AMGS_BASE_URL') ?: '');
    } else {
        $docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? realpath((string) $_SERVER['DOCUMENT_ROOT']) : false;
        $appRootReal = realpath(APP_ROOT);
        $base = '';
        if ($docRoot !== false && $appRootReal !== false) {
            $docRootNorm = rtrim(str_replace('\\', '/', $docRoot), '/');
            $appRootNorm = rtrim(str_replace('\\', '/', $appRootReal), '/');
            if (str_starts_with($appRootNorm, $docRootNorm)) {
                $base = substr($appRootNorm, strlen($docRootNorm));
            }
        }
        define('APP_BASE_URL', rtrim($base, '/'));
    }
}

require_once __DIR__ . '/constants.php';
require_once __DIR__ . '/database.php';

// Security headers (web requests only)
if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
}

// Harden and start session for web requests
if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((int) ($_SERVER['SERVER_PORT'] ?? 80) === 443);

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');

    session_name('AMGS_SESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => APP_BASE_URL !== '' ? APP_BASE_URL . '/' : '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// Load shared helpers
require_once APP_ROOT . '/includes/functions.php';
require_once APP_ROOT . '/includes/flash.php';
require_once APP_ROOT . '/includes/csrf.php';
require_once APP_ROOT . '/includes/validation.php';
require_once APP_ROOT . '/includes/audit.php';
require_once APP_ROOT . '/includes/auth.php';
require_once APP_ROOT . '/includes/permissions.php';
