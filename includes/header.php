<?php
declare(strict_types=1);

/**
 * Shared authenticated page header.
 * Expected variables before include:
 *   $pageTitle (string)
 *   $activeNav (string) optional sidebar key
 *   $currentUser (array) optional (defaults to current_user())
 */
$currentUser = $currentUser ?? current_user();
$pageTitle = $pageTitle ?? APP_NAME;
$activeNav = $activeNav ?? '';
$instName = setting('institution_name', 'Federal Polytechnic of Oil and Gas, Bonny');
$instShort = setting('institution_short_name', 'FPOG Bonny');
$appName = setting('app_name', APP_NAME);
$unreadCount = $currentUser ? unread_notification_count((int) $currentUser['id']) : 0;
$userTheme = $currentUser['theme_preference'] ?? '';
$logoUrl = institution_logo_url();
?>
<!doctype html>
<html lang="en" data-user-theme="<?= e($userTheme) ?>" data-theme-endpoint="<?= e(url('api/save-theme.php')) ?>" data-csrf="<?= e(csrf_token()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> — <?= e($instShort) ?> AMGS</title>
    <script src="<?= e(url('assets/js/theme.js')) ?>"></script>
    <script>
        (function () {
            try {
                if (window.localStorage.getItem('amgs-sidebar-collapsed') === '1') {
                    document.documentElement.classList.add('sidebar-collapsed');
                }
            } catch (e) {}
        })();
    </script>
    <link rel="stylesheet" href="<?= e(url('assets/css/app.css')) ?>">
</head>
<body class="min-h-screen bg-[#F5F7FB] dark:bg-[#0B1425] text-[#101D35] dark:text-white">
<div class="flex min-h-screen">
    <?php include __DIR__ . '/sidebar.php'; ?>

    <div class="amgs-main flex-1 flex flex-col min-w-0 lg:pl-64">
        <!-- Top Header -->
        <header class="no-print sticky top-0 z-20 h-16 bg-white/95 dark:bg-[#101D35]/95 backdrop-blur border-b border-slate-200 dark:border-[#34445D] flex items-center justify-between px-4 sm:px-6 gap-4">
            <div class="flex items-center gap-3 min-w-0">
                <button id="amgs-sidebar-open" type="button" class="lg:hidden p-2 rounded-lg text-[#101D35] dark:text-white hover:bg-slate-100 dark:hover:bg-[#172743]" aria-label="Open navigation">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"/></svg>
                </button>
                <button id="amgs-sidebar-toggle" type="button" class="hidden lg:inline-flex p-2 rounded-lg text-[#101D35] dark:text-white hover:bg-slate-100 dark:hover:bg-[#172743]" aria-label="Collapse sidebar" aria-controls="amgs-sidebar" aria-expanded="true" title="Collapse or expand sidebar">
                    <svg id="amgs-sidebar-toggle-icon" class="w-5 h-5 transition-transform duration-200" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M18.75 19.5l-7.5-7.5 7.5-7.5m-6 15L5.25 12l7.5-7.5"/></svg>
                </button>
                <div class="min-w-0">
                    <h1 class="text-base sm:text-lg font-bold text-[#101D35] dark:text-white truncate"><?= e($pageTitle) ?></h1>
                    <p class="hidden sm:block text-xs text-[#52627A] dark:text-[#B8C7DC] truncate"><?= e($instName) ?></p>
                </div>
            </div>

            <div class="flex items-center gap-2 sm:gap-3 shrink-0">
                <button type="button" onclick="window.toggleAmgsTheme()" class="p-2 rounded-lg border border-slate-200 dark:border-[#34445D] text-[#52627A] dark:text-[#D2DCEC] hover:bg-slate-100 dark:hover:bg-[#172743]" aria-label="Toggle light or dark mode" title="Toggle theme">
                    <svg data-theme-icon="moon" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21 12.79A9 9 0 1111.21 3 7 7 0 0021 12.79z"/></svg>
                    <svg data-theme-icon="sun" class="w-4 h-4 hidden" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="5"/><path stroke-linecap="round" d="M12 1v2m0 18v2M4.22 4.22l1.42 1.42m12.72 12.72l1.42 1.42M1 12h2m18 0h2M4.22 19.78l1.42-1.42M18.36 5.64l1.42-1.42"/></svg>
                </button>

                <?php if ($currentUser): ?>
                    <a href="<?= e(url('notifications.php')) ?>" class="relative p-2 rounded-lg border border-slate-200 dark:border-[#34445D] text-[#52627A] dark:text-[#D2DCEC] hover:bg-slate-100 dark:hover:bg-[#172743]" aria-label="Notifications" title="Notifications">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
                        <?php if ($unreadCount > 0): ?>
                            <span class="absolute -top-1 -right-1 min-w-[18px] h-[18px] px-1 rounded-full bg-[#DC2626] text-white text-[10px] font-bold flex items-center justify-center"><?= $unreadCount > 99 ? '99+' : $unreadCount ?></span>
                        <?php endif; ?>
                    </a>

                    <div class="hidden md:flex flex-col items-end leading-tight pl-1">
                        <span class="text-sm font-semibold text-[#101D35] dark:text-white"><?= e($currentUser['full_name']) ?></span>
                        <span class="text-xs text-[#52627A] dark:text-[#B8C7DC] capitalize">
                            <?= e($currentUser['role']) ?>
                            <?php if (!empty($currentUser['staff_id'])): ?>· <?= e($currentUser['staff_id']) ?><?php endif; ?>
                            <?php if (!empty($currentUser['matric_number'])): ?>· <?= e($currentUser['matric_number']) ?><?php endif; ?>
                        </span>
                    </div>
                <?php endif; ?>
            </div>
        </header>

        <!-- Main Content -->
        <main class="flex-1 p-4 sm:p-6 lg:p-8 max-w-7xl w-full mx-auto">
            <?= flash_render() ?>
