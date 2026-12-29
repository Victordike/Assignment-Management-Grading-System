<?php
declare(strict_types=1);
require_once __DIR__ . '/config/app.php';

$submitted = false;
$error = '';

if (is_post()) {
    csrf_require();
    $email = v_string($_POST['email'] ?? '', 190);
    if (!v_email($email)) {
        $error = 'Enter the email address linked to your AMGS account.';
    } else {
        // Always create a request only if the account exists; never reveal the outcome.
        password_reset_request_submit($email);
        $submitted = true;
    }
}

$contactEmail = setting('contact_email', 'amgs-support@fpogbonny.edu.ng');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Password Reset — AMGS</title>
    <script src="<?= e(url('assets/js/theme.js')) ?>"></script>
    <link rel="stylesheet" href="<?= e(url('assets/css/app.css')) ?>">
</head>
<body class="min-h-screen bg-[#F5F7FB] dark:bg-[#0B1425] text-[#101D35] dark:text-white flex items-center justify-center p-4">
    <div class="w-full max-w-md card p-8 shadow-elevated space-y-4">
        <h1 class="text-xl font-bold">Reset Your Password</h1>

        <?php if ($submitted): ?>
            <div class="alert-success text-sm" role="status">
                Request received. If an active AMGS account uses that email address, an administrator has been notified
                and will issue a one-time reset link to you through your registered email or department office.
            </div>
            <a href="<?= e(url('login.php')) ?>" class="btn-primary w-full">Back to Sign In</a>
        <?php else: ?>
            <p class="text-sm text-[#52627A] dark:text-[#B8C7DC] leading-relaxed">
                Enter your registered email address below. An administrator will review the request and issue a
                single-use reset link that lets you set a new password.
            </p>
            <?php if ($error !== ''): ?>
                <div class="alert-danger text-sm" role="alert"><?= e($error) ?></div>
            <?php endif; ?>
            <form method="post" class="space-y-4">
                <?= csrf_field() ?>
                <div>
                    <label for="email" class="form-label">Registered Email Address</label>
                    <input id="email" name="email" type="email" required autocomplete="email" class="form-input"
                           placeholder="name@fpogbonny.edu.ng">
                </div>
                <button type="submit" class="btn-primary w-full">Request Password Reset</button>
            </form>
            <p class="text-xs text-[#52627A] dark:text-[#B8C7DC]">
                Prefer direct help? Contact <strong><?= e($contactEmail) ?></strong>.
            </p>
            <a href="<?= e(url('login.php')) ?>" class="btn-secondary w-full">Back to Sign In</a>
        <?php endif; ?>
    </div>
</body>
</html>
