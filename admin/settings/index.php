<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/config/app.php';
require_once APP_ROOT . '/includes/upload_service.php';

$currentUser = require_role(ROLE_ADMIN);

$editableKeys = [
    'institution_name'          => 'Institution Name',
    'institution_short_name'    => 'Short Name',
    'app_name'                  => 'Application Title',
    'contact_email'             => 'Support Email',
    'contact_phone'             => 'Support Phone',
    'contact_address'           => 'Campus Address',
    'footer_text'               => 'Footer Notice',
    'display_timezone'          => 'Display Timezone (IANA)',
    'autosave_interval_seconds' => 'Draft Auto-save Interval (seconds)',
    'max_upload_size_bytes'     => 'Max Upload Size (bytes)',
    'allowed_upload_extensions' => 'Allowed Upload Extensions (comma-separated)',
    'login_allow_identifier'    => 'Allow Login via Staff ID / Matric No (1 or 0)',
    'deadline_reminders_enabled'=> 'Deadline Reminders Enabled (1 or 0)',
    'deadline_reminder_windows' => 'Deadline Reminder Windows in Hours (comma-separated, e.g. 48,24,1)',
];

if (is_post()) {
    csrf_require();
    $pdo = db();
    $stmt = $pdo->prepare(
        'INSERT INTO system_settings (setting_key, setting_value, updated_by, updated_at)
         VALUES (?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by), updated_at = VALUES(updated_at)'
    );

    $changes = [];
    foreach ($editableKeys as $key => $label) {
        if (array_key_exists($key, $_POST)) {
            $val = v_string($_POST[$key], 500);
            if ($key === 'display_timezone' && !in_array($val, timezone_identifiers_list(), true)) {
                flash_set('error', "Invalid timezone identifier: {$val}");
                redirect('admin/settings/index.php');
            }
            if ($key === 'deadline_reminder_windows') {
                require_once APP_ROOT . '/includes/reminder_service.php';
                $parsed = reminder_parse_windows($val);
                if ($parsed === []) {
                    flash_set('error', 'Reminder windows must be comma-separated whole hours (for example 48,24,1).');
                    redirect('admin/settings/index.php');
                }
                $val = implode(',', $parsed);
            }
            if (in_array($key, ['login_allow_identifier', 'deadline_reminders_enabled'], true)) {
                $val = $val === '1' ? '1' : '0';
            }
            $stmt->execute([$key, $val, (int) $currentUser['id'], utc_now()]);
            $changes[$key] = $val;
        }
    }

    if (!empty($_FILES['institution_logo']) && (int) ($_FILES['institution_logo']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
        $up = handle_secure_upload($_FILES['institution_logo'], 'branding', (int) $currentUser['id'], ['png', 'jpg', 'jpeg', 'webp'], 2097152);
        if ($up['ok']) {
            $stmt->execute(['institution_logo_file_id', (string) $up['file_id'], (int) $currentUser['id'], utc_now()]);
            $changes['institution_logo_file_id'] = $up['file_id'];
        } else {
            flash_set('warning', 'Settings saved, but logo upload failed: ' . ($up['error'] ?? 'Unknown error'));
            redirect('admin/settings/index.php');
        }
    }

    audit_log('settings_updated', 'system_settings', 'global', 'System branding and operational settings updated.', null, $changes);
    flash_set('success', 'System settings updated.');
    redirect('admin/settings/index.php');
}

$pageTitle = 'System Settings & Branding';
$activeNav = 'settings';
include APP_ROOT . '/includes/header.php';
?>
<form method="post" enctype="multipart/form-data" class="max-w-3xl card p-6 sm:p-8 space-y-5">
    <?= csrf_field() ?>
    <div>
        <h2 class="font-bold text-base">Institution Branding &amp; Configuration</h2>
        <p class="text-xs text-[#52627A] dark:text-[#B8C7DC] mt-0.5">Changes update the public home page, login page, and headers without editing source code (SRS §15.2).</p>
    </div>

    <div class="grid sm:grid-cols-2 gap-4">
        <?php foreach ($editableKeys as $key => $label): ?>
            <div class="<?= in_array($key, ['institution_name', 'footer_text', 'contact_address'], true) ? 'sm:col-span-2' : '' ?>">
                <label for="s_<?= e($key) ?>" class="form-label"><?= e($label) ?></label>
                <input id="s_<?= e($key) ?>" name="<?= e($key) ?>" type="text" value="<?= e(setting($key)) ?>" class="form-input">
            </div>
        <?php endforeach; ?>
        <div class="sm:col-span-2">
            <label for="institution_logo" class="form-label">Institution Logo (PNG/JPG/WEBP, max 2 MB)</label>
            <input id="institution_logo" name="institution_logo" type="file" accept=".png,.jpg,.jpeg,.webp" class="form-input">
        </div>
    </div>

    <div class="flex justify-end pt-2">
        <button type="submit" class="btn-primary">Save Settings</button>
    </div>
</form>
<?php include APP_ROOT . '/includes/footer.php'; ?>
