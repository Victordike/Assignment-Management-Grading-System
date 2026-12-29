<?php
declare(strict_types=1);
require_once __DIR__ . '/config/app.php';

// After a password activation or reset, do not send the browser to the
// dashboard of whoever happened to be signed in. Show the sign-in form.
if (isset($_GET['switch'])) {
    unset($_SESSION['user_id'], $_SESSION['user_role'], $_SESSION['login_at']);
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
}

// Redirect already-authenticated users to their dashboard
$existing = current_user();
if ($existing !== null) {
    redirect(role_dashboard_path((string) $existing['role']));
}

$error = '';
$identifier = '';

if (is_post()) {
    csrf_require();
    $identifier = v_string($_POST['identifier'] ?? '', 190);
    $password = (string) ($_POST['password'] ?? '');

    $result = auth_attempt($identifier, $password);
    if ($result['ok'] && isset($result['user'])) {
        flash_set('success', 'Welcome back, ' . $result['user']['full_name'] . '.');
        redirect(role_dashboard_path((string) $result['user']['role']));
    }
    $error = $result['error'] ?? 'Unable to sign in.';
}

$instName = setting('institution_name', 'Federal Polytechnic of Oil and Gas, Bonny');
$allowId = setting('login_allow_identifier', '1') === '1';
$logoUrl = institution_logo_url();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign In — AMGS | <?= e($instName) ?></title>
    <script src="<?= e(url('assets/js/theme.js')) ?>"></script>
    <link rel="stylesheet" href="<?= e(url('assets/css/app.css')) ?>">
</head>
<body class="min-h-screen bg-[#F5F7FB] dark:bg-[#0B1425] text-[#101D35] dark:text-white flex flex-col">
    <header class="h-16 px-4 sm:px-6 flex items-center justify-between max-w-7xl w-full mx-auto">
        <a href="<?= e(url('index.php')) ?>" class="text-sm font-semibold text-[#263B60] dark:text-[#D2DCEC] hover:underline">&larr; Back to Home</a>
        <button type="button" onclick="window.toggleAmgsTheme()" class="p-2 rounded-lg border border-slate-200 dark:border-[#34445D] text-[#52627A] dark:text-[#D2DCEC] hover:bg-white dark:hover:bg-[#172743]" aria-label="Toggle theme">
            <svg data-theme-icon="moon" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21 12.79A9 9 0 1111.21 3 7 7 0 0021 12.79z"/></svg>
            <svg data-theme-icon="sun" class="w-4 h-4 hidden" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="5"/><path stroke-linecap="round" d="M12 1v2m0 18v2M4.22 4.22l1.42 1.42m12.72 12.72l1.42 1.42M1 12h2m18 0h2M4.22 19.78l1.42-1.42M18.36 5.64l1.42-1.42"/></svg>
        </button>
    </header>

    <main class="flex-1 flex items-center justify-center p-4 sm:p-6">
        <div class="w-full max-w-md card p-7 sm:p-9 shadow-elevated">
            <div class="text-center mb-7">
                <?php if ($logoUrl): ?>
                    <img src="<?= e($logoUrl) ?>" alt="Logo" class="w-12 h-12 mx-auto mb-3 rounded-lg object-contain">
                <?php else: ?>
                    <div class="w-12 h-12 mx-auto mb-3 rounded-xl bg-[#101D35] dark:bg-[#263B60] text-white flex items-center justify-center font-bold tracking-wider">AG</div>
                <?php endif; ?>
                <h1 class="text-2xl font-bold">Sign in to AMGS</h1>
                <p class="text-xs text-[#52627A] dark:text-[#B8C7DC] mt-1"><?= e($instName) ?></p>
            </div>

            <?= flash_render() ?>
            <?php if ($error !== ''): ?>
                <div class="alert-danger mb-5" role="alert"><?= e($error) ?></div>
            <?php endif; ?>

            <form method="post" action="<?= e(url('login.php')) ?>" class="space-y-4" novalidate>
                <?= csrf_field() ?>
                <div>
                    <label for="identifier" class="form-label"><?= $allowId ? 'Email, Staff ID, or Matric Number' : 'Email Address' ?></label>
                    <input id="identifier" name="identifier" type="text" required autocomplete="username" autofocus
                           value="<?= e($identifier) ?>"
                           placeholder="<?= $allowId ? 'e.g. name@fpogbonny.edu.ng or FPOG/REG/PF/001' : 'name@fpogbonny.edu.ng' ?>"
                           class="form-input">
                </div>
                <div>
                    <div class="flex items-center justify-between mb-1.5">
                        <label for="password" class="form-label mb-0">Password</label>
                        <a href="<?= e(url('forgot-password.php')) ?>" class="text-xs font-medium text-[#263B60] dark:text-[#D2DCEC] hover:underline">Reset help?</a>
                    </div>
                    <input id="password" name="password" type="password" required autocomplete="current-password" class="form-input" placeholder="Enter your password">
                </div>
                <button type="submit" class="btn-primary w-full py-2.5 mt-2">Sign In</button>
            </form>

            <p class="mt-6 text-center text-xs text-[#52627A] dark:text-[#B8C7DC]">
                Accounts are provisioned by the institution administrator. Public self-registration is disabled.
            </p>
        </div>
    </main>
</body>
</html>
