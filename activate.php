<?php
declare(strict_types=1);
require_once __DIR__ . '/config/app.php';

$tokenRaw = trim((string) ($_GET['token'] ?? $_POST['token'] ?? ''));
$tokenRow = $tokenRaw !== '' ? find_valid_password_token($tokenRaw, 'activation') : null;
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
        consume_password_token((int) $tokenRow['id'], (int) $tokenRow['user_id'], $password, true);
        audit_log('account_activated', 'user', (int) $tokenRow['user_id'], 'User activated account and set initial password.', null, null, (int) $tokenRow['user_id']);
        flash_set('success', 'Your account is now active. You may sign in with your new password.');
        redirect('login.php?switch=1');
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Activate Account — AMGS</title>
    <script src="<?= e(url('assets/js/theme.js')) ?>"></script>
    <link rel="stylesheet" href="<?= e(url('assets/css/app.css')) ?>">
</head>
<body class="min-h-screen bg-[#F5F7FB] dark:bg-[#0B1425] text-[#101D35] dark:text-white flex items-center justify-center p-4">
    <div class="w-full max-w-md card p-8 shadow-elevated">
        <h1 class="text-xl font-bold mb-2">Activate Your AMGS Account</h1>
        <?php if ($tokenRow === null): ?>
            <div class="alert-danger mt-4">This activation link is invalid or has expired. Please ask your administrator to issue a new activation link.</div>
            <a href="<?= e(url('login.php')) ?>" class="btn-secondary w-full mt-5">Return to Sign In</a>
        <?php else: ?>
            <p class="text-sm text-[#52627A] dark:text-[#B8C7DC] mb-5">
                Welcome, <strong><?= e($tokenRow['full_name']) ?></strong> (<?= e($tokenRow['email']) ?>). Set a strong password to activate your account.
            </p>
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
                    <p class="form-help">At least <?= PASSWORD_MIN_LENGTH ?> characters, containing letters and numbers.</p>
                </div>
                <div>
                    <label for="password_confirm" class="form-label">Confirm Password</label>
                    <input id="password_confirm" name="password_confirm" type="password" required class="form-input">
                </div>
                <button type="submit" class="btn-primary w-full">Activate &amp; Set Password</button>
            </form>
        <?php endif; ?>
    </div>
</body>
</html>
