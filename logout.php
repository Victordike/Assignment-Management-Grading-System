<?php
declare(strict_types=1);
require_once __DIR__ . '/config/app.php';

if (is_post()) {
    csrf_require();
}

$user = current_user();
if ($user !== null) {
    audit_log('logout', 'user', (int) $user['id'], 'User signed out.', null, null, (int) $user['id']);
}

auth_clear_session();
session_start();
session_regenerate_id(true);
flash_set('info', 'You have been signed out safely.');
redirect('login.php');
