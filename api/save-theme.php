<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/app.php';

if (!is_post()) {
    json_response(['ok' => false, 'error' => 'Method not allowed.'], 405);
}

$user = current_user();
if ($user === null) {
    json_response(['ok' => false, 'error' => 'Not authenticated.'], 401);
}
csrf_require(true);

$raw = file_get_contents('php://input');
$payload = json_decode($raw ?: '{}', true);
$theme = (string) ($payload['theme'] ?? '');
if (!in_array($theme, ['light', 'dark'], true)) {
    json_response(['ok' => false, 'error' => 'Invalid theme value.'], 400);
}

db()->prepare('UPDATE users SET theme_preference = ? WHERE id = ?')->execute([$theme, (int) $user['id']]);
json_response(['ok' => true, 'theme' => $theme]);
