<?php
declare(strict_types=1);
require_once __DIR__ . '/config/app.php';

$tokenRaw = trim((string) ($_GET['token'] ?? $_POST['token'] ?? ''));
$tokenRow = $tokenRaw !== '' ? find_valid_password_token($tokenRaw, 'reset') : null;
$errors = [];

if (is_post() && $tokenRow !== null) {
    csrf_require();
    $password = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['password_confirm'] ?? '');
    $errors = v_password_errors($password);
    if ($password !== $confirm) {
        $errors[] = 'Passwords do not match.';
    }
    if ($errors === []) {
        consume_password_token((int) $tokenRow['id'], (int) $tokenRow['user_id'], $password, false);
        audit_log('password_reset_completed', 'user', (int) $tokenRow['user_id'], 'Password reset completed via single-use token.', null, null, (int) $tokenRow['user_id']);
        flash_set('success', 'Your password has been updated. Please sign in.');
        redirect('login.php?switch=1');
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Reset Password — AMGS</title>
    <script src="<?= e(url('assets/js/theme.js')) ?>"></script>
    <link rel="stylesheet" href="<?= e(url('assets/css/app.css')) ?>">
</head>
<body class="min-h-screen bg-[#F5F7FB] dark:bg-[#0B1425] text-[#101D35] dark:text-white flex items-center justify-center p-4">
    <div class="w-full max-w-md card p-8 shadow-elevated">
        <h1 class="text-xl font-bold mb-2">Reset Your Password</h1>
        <?php if ($tokenRow === null): ?>
            <div class="alert-danger mt-4">This password reset link is invalid or has expired. Contact your administrator for a new reset link.</div>
            <a href="<?= e(url('login.php')) ?>" class="btn-secondary w-full mt-5">Return to Sign In</a>
        <?php else: ?>
            <p class="text-sm text-[#52627A] dark:text-[#B8C7DC] mb-5">Set a new password for <strong><?= e($tokenRow['email']) ?></strong>.</p>
            <?php if ($errors !== []): ?>
                <div class="alert-danger mb-4 space-y-1">
                    <?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach; ?>
                </div>
            <?php endif; ?>
            <form method="post" class="space-y-4">
                <?= csrf_field() ?>
                <input type="hidden" name="token" value="<?= e($tokenRaw) ?>">
                <div>
                    <label for="password" class="form-label">New Password</label>
                    <input id="password" name="password" type="password" required minlength="<?= PASSWORD_MIN_LENGTH ?>" class="form-input">
                </div>
                <div>
                    <label for="password_confirm" class="form-label">Confirm Password</label>
                    <input id="password_confirm" name="password_confirm" type="password" required class="form-input">
                </div>
                <button type="submit" class="btn-primary w-full">Update Password</button>
            </form>
        <?php endif; ?>
    </div>
</body>
</html>
