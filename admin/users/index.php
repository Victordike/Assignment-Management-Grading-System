<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/config/app.php';

$currentUser = require_role(ROLE_ADMIN);
$issuedLink = null;

if (is_post()) {
    csrf_require();
    $userId = v_int($_POST['user_id'] ?? null, 1);
    $action = (string) ($_POST['action'] ?? '');

    if ($userId !== null) {
        $stmt = db()->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$userId]);
        $target = $stmt->fetch();

        if ($target) {
            if ($action === 'suspend' && $userId !== (int) $currentUser['id']) {
                db()->prepare('UPDATE users SET status = ? WHERE id = ?')->execute([USER_SUSPENDED, $userId]);
                audit_log('user_suspended', 'user', $userId, 'Suspended account: ' . $target['email']);
                flash_set('warning', 'Account suspended.');
                redirect('admin/users/index.php');
            } elseif ($action === 'activate') {
                db()->prepare('UPDATE users SET status = ? WHERE id = ?')->execute([USER_ACTIVE, $userId]);
                audit_log('user_activated', 'user', $userId, 'Reactivated account: ' . $target['email']);
                flash_set('success', 'Account marked active.');
                redirect('admin/users/index.php');
            } elseif ($action === 'issue_activation') {
                $raw = create_password_token($userId, 'activation', (int) $currentUser['id']);
                db()->prepare('UPDATE password_reset_requests SET status = "handled", handled_at = ?, handled_by = ? WHERE user_id = ? AND status = "pending"')
                    ->execute([utc_now(), (int) $currentUser['id'], $userId]);
                audit_log('activation_link_issued', 'user', $userId, 'Issued one-time activation link for ' . $target['email']);
                $issuedLink = ['email' => $target['email'], 'type' => 'Activation', 'url' => absolute_url('activate.php?token=' . urlencode($raw))];
            } elseif ($action === 'issue_reset') {
                $raw = create_password_token($userId, 'reset', (int) $currentUser['id']);
                db()->prepare('UPDATE password_reset_requests SET status = "handled", handled_at = ?, handled_by = ? WHERE user_id = ? AND status = "pending"')
                    ->execute([utc_now(), (int) $currentUser['id'], $userId]);
                audit_log('reset_link_issued', 'user', $userId, 'Issued one-time password reset link for ' . $target['email']);
                $issuedLink = ['email' => $target['email'], 'type' => 'Password Reset', 'url' => absolute_url('reset-password.php?token=' . urlencode($raw))];
            } elseif ($action === 'dismiss_reset_request') {
                $requestId = v_int($_POST['request_id'] ?? null, 1);
                if ($requestId !== null) {
                    db()->prepare('UPDATE password_reset_requests SET status = "dismissed", handled_at = ?, handled_by = ? WHERE id = ? AND status = "pending"')
                        ->execute([utc_now(), (int) $currentUser['id'], $requestId]);
                    audit_log('reset_request_dismissed', 'user', $userId, 'Dismissed password reset request #' . $requestId . ' for ' . $target['email']);
                    flash_set('info', 'Password reset request dismissed.');
                }
                redirect('admin/users/index.php#reset-requests');
            }
        }
    }
}

$roleFilter = v_string($_GET['role'] ?? '', 20);
$q = v_string($_GET['q'] ?? '', 100);
$page = max(1, (int) ($_GET['page'] ?? 1));

$where = [];
$params = [];
if (in_array($roleFilter, ALL_ROLES, true)) {
    $where[] = 'u.role = ?';
    $params[] = $roleFilter;
}
if ($q !== '') {
    $where[] = '(u.full_name LIKE ? OR u.email LIKE ?)';
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
}
$whereSql = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';

$cnt = db()->prepare("SELECT COUNT(*) FROM users u {$whereSql}");
$cnt->execute($params);
$meta = paginate_meta((int) $cnt->fetchColumn(), $page, 20);

$stmt = db()->prepare(
    "SELECT u.*, l.staff_id, s.matric_number, s.current_level
     FROM users u
     LEFT JOIN lecturers l ON l.user_id = u.id
     LEFT JOIN students s ON s.user_id = u.id
     {$whereSql}
     ORDER BY u.created_at DESC LIMIT ? OFFSET ?"
);
$i = 1;
foreach ($params as $p) {
    $stmt->bindValue($i++, $p);
}
$stmt->bindValue($i++, $meta['per_page'], PDO::PARAM_INT);
$stmt->bindValue($i, $meta['offset'], PDO::PARAM_INT);
$stmt->execute();
$users = $stmt->fetchAll();

$pendingRequests = db()->query(
    'SELECT r.id AS request_id, r.requested_at, u.id AS user_id, u.full_name, u.email, u.role, u.status AS user_status
     FROM password_reset_requests r
     JOIN users u ON u.id = r.user_id
     WHERE r.status = "pending"
     ORDER BY r.requested_at DESC LIMIT 50'
)->fetchAll();

$pageTitle = 'User Accounts & Lifecycle';
$activeNav = 'users';
include APP_ROOT . '/includes/header.php';
?>
<?php if ($issuedLink): ?>
    <div class="alert-success mb-5 space-y-2">
        <div class="font-semibold">One-time <?= e($issuedLink['type']) ?> link generated for <?= e($issuedLink['email']) ?>:</div>
        <div class="flex flex-wrap gap-2 items-center">
            <input id="generated-link" type="text" readonly value="<?= e($issuedLink['url']) ?>" class="form-input py-1.5 text-xs flex-1 min-w-[260px]">
            <button type="button" data-copy-target="#generated-link" class="btn-primary btn-sm">Copy Link</button>
        </div>
        <p class="text-xs opacity-80">Share this securely with the user. It is hashed in the database and will not be shown again.</p>
    </div>
<?php endif; ?>

<?php if ($pendingRequests !== []): ?>
    <div id="reset-requests" class="card p-5 mb-5 border-[#D97706]/50">
        <div class="flex items-center justify-between gap-3 mb-3">
            <h2 class="font-bold text-base">Pending Password Reset Requests <span class="badge-warning"><?= count($pendingRequests) ?></span></h2>
        </div>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr><th>Requested</th><th>User</th><th>Role</th><th>Status</th><th class="text-right">Action</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($pendingRequests as $pr): ?>
                        <tr>
                            <td class="text-xs whitespace-nowrap"><?= e(format_dt($pr['requested_at'])) ?></td>
                            <td>
                                <div class="font-semibold text-sm"><?= e($pr['full_name']) ?></div>
                                <div class="text-xs text-[#52627A] dark:text-[#B8C7DC]"><?= e($pr['email']) ?></div>
                            </td>
                            <td><span class="badge-primary capitalize"><?= e($pr['role']) ?></span></td>
                            <td><span class="<?= status_badge_class((string) $pr['user_status']) ?>"><?= e(status_label((string) $pr['user_status'])) ?></span></td>
                            <td class="text-right whitespace-nowrap space-x-1">
                                <?php if ($pr['user_status'] === USER_PENDING): ?>
                                    <form method="post" class="inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="user_id" value="<?= (int) $pr['user_id'] ?>">
                                        <input type="hidden" name="action" value="issue_activation">
                                        <button type="submit" class="btn-secondary btn-sm">Activation Link</button>
                                    </form>
                                <?php else: ?>
                                    <form method="post" class="inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="user_id" value="<?= (int) $pr['user_id'] ?>">
                                        <input type="hidden" name="action" value="issue_reset">
                                        <button type="submit" class="btn-primary btn-sm">Issue Reset Link</button>
                                    </form>
                                <?php endif; ?>
                                <form method="post" class="inline" data-confirm="Dismiss this reset request without issuing a link?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="user_id" value="<?= (int) $pr['user_id'] ?>">
                                    <input type="hidden" name="request_id" value="<?= (int) $pr['request_id'] ?>">
                                    <input type="hidden" name="action" value="dismiss_reset_request">
                                    <button type="submit" class="btn-secondary btn-sm">Dismiss</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<form method="get" class="card p-4 mb-5 flex flex-wrap gap-3 items-end">
    <div class="flex-1 min-w-[200px]">
        <label class="form-label text-xs">Search name or email</label>
        <input name="q" value="<?= e($q) ?>" placeholder="Search users…" class="form-input py-2">
    </div>
    <div class="w-40">
        <label class="form-label text-xs">Role</label>
        <select name="role" class="form-input py-2">
            <option value="">All roles</option>
            <?php foreach (ALL_ROLES as $r): ?>
                <option value="<?= $r ?>" <?= $roleFilter === $r ? 'selected' : '' ?>><?= ucfirst($r) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <button type="submit" class="btn-primary py-2">Filter</button>
</form>

<div class="card overflow-hidden">
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>User</th>
                    <th>Role &amp; ID</th>
                    <th>Status</th>
                    <th>Last Login</th>
                    <th class="text-right">Lifecycle Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($users as $u): ?>
                    <tr>
                        <td>
                            <div class="font-semibold"><?= e($u['full_name']) ?></div>
                            <div class="text-xs text-[#52627A] dark:text-[#B8C7DC]"><?= e($u['email']) ?></div>
                        </td>
                        <td class="text-xs">
                            <span class="badge-primary capitalize"><?= e($u['role']) ?></span>
                            <?php if ($u['staff_id']): ?><div class="mt-1 font-mono"><?= e($u['staff_id']) ?></div><?php endif; ?>
                            <?php if ($u['matric_number']): ?><div class="mt-1 font-mono"><?= e($u['matric_number']) ?> (<?= e($u['current_level']) ?>)</div><?php endif; ?>
                        </td>
                        <td><span class="<?= status_badge_class((string) $u['status']) ?>"><?= e(status_label((string) $u['status'])) ?></span></td>
                        <td class="text-xs whitespace-nowrap"><?= e(format_dt($u['last_login_at'])) ?></td>
                        <td class="text-right whitespace-nowrap space-x-1">
                            <?php if ($u['status'] === USER_PENDING): ?>
                                <form method="post" class="inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                    <input type="hidden" name="action" value="issue_activation">
                                    <button type="submit" class="btn-secondary btn-sm">Activation Link</button>
                                </form>
                            <?php else: ?>
                                <form method="post" class="inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                    <input type="hidden" name="action" value="issue_reset">
                                    <button type="submit" class="btn-secondary btn-sm">Reset Link</button>
                                </form>
                            <?php endif; ?>
                            <?php if ((int) $u['id'] !== (int) $currentUser['id']): ?>
                                <?php if ($u['status'] === USER_SUSPENDED): ?>
                                    <form method="post" class="inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                        <input type="hidden" name="action" value="activate">
                                        <button type="submit" class="btn-success btn-sm">Activate</button>
                                    </form>
                                <?php else: ?>
                                    <form method="post" class="inline" data-confirm="Suspend this user account? They will be signed out immediately.">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                        <input type="hidden" name="action" value="suspend">
                                        <button type="submit" class="btn-danger btn-sm">Suspend</button>
                                    </form>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="px-5 pb-4"><?= render_pagination($meta, 'admin/users/index.php', array_filter(['role' => $roleFilter, 'q' => $q])) ?></div>
</div>
<?php include APP_ROOT . '/includes/footer.php'; ?>
