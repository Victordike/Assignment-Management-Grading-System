<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/config/app.php';

$currentUser = require_role(ROLE_ADMIN);

$q = v_string($_GET['q'] ?? '', 100);
$entity = v_string($_GET['entity'] ?? '', 60);
$page = max(1, (int) ($_GET['page'] ?? 1));

$where = [];
$params = [];
if ($q !== '') {
    $where[] = '(al.action LIKE ? OR al.description LIKE ? OR u.full_name LIKE ?)';
    $like = '%' . $q . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
if ($entity !== '') {
    $where[] = 'al.entity_type = ?';
    $params[] = $entity;
}
$whereSql = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';

$cnt = db()->prepare("SELECT COUNT(*) FROM activity_logs al LEFT JOIN users u ON u.id = al.actor_user_id {$whereSql}");
$cnt->execute($params);
$meta = paginate_meta((int) $cnt->fetchColumn(), $page, 25);

$stmt = db()->prepare(
    "SELECT al.*, u.full_name AS actor_name, u.role AS actor_role
     FROM activity_logs al
     LEFT JOIN users u ON u.id = al.actor_user_id
     {$whereSql}
     ORDER BY al.created_at DESC
     LIMIT ? OFFSET ?"
);
$idx = 1;
foreach ($params as $p) {
    $stmt->bindValue($idx++, $p);
}
$stmt->bindValue($idx++, $meta['per_page'], PDO::PARAM_INT);
$stmt->bindValue($idx, $meta['offset'], PDO::PARAM_INT);
$stmt->execute();
$logs = $stmt->fetchAll();

$entities = db()->query('SELECT DISTINCT entity_type FROM activity_logs ORDER BY entity_type')->fetchAll(PDO::FETCH_COLUMN);

$pageTitle = 'Audit Logs';
$activeNav = 'audit';
include APP_ROOT . '/includes/header.php';
?>
<form method="get" class="card p-4 mb-5 flex flex-wrap gap-3 items-end">
    <div class="flex-1 min-w-[200px]">
        <label class="form-label text-xs">Search action, description, or actor</label>
        <input name="q" value="<?= e($q) ?>" placeholder="Search logs…" class="form-input py-2">
    </div>
    <div class="w-48">
        <label class="form-label text-xs">Entity Type</label>
        <select name="entity" class="form-input py-2">
            <option value="">All entities</option>
            <?php foreach ($entities as $et): ?>
                <option value="<?= e($et) ?>" <?= $entity === $et ? 'selected' : '' ?>><?= e($et) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <button type="submit" class="btn-primary py-2">Filter</button>
    <a href="<?= e(url('admin/audit-logs/index.php')) ?>" class="btn-secondary py-2">Reset</a>
</form>

<div class="card overflow-hidden">
    <div class="px-5 py-3 border-b border-slate-200 dark:border-[#34445D] text-xs text-[#52627A] dark:text-[#B8C7DC]">
        Audit logs are read-only and append-only (SRS §20.2).
    </div>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Timestamp</th>
                    <th>Actor</th>
                    <th>Action</th>
                    <th>Entity</th>
                    <th>Description / Changes</th>
                    <th>IP</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($logs === []): ?>
                    <tr><td colspan="6" class="text-center py-8 text-[#52627A] dark:text-[#B8C7DC]">No matching audit records.</td></tr>
                <?php else: ?>
                    <?php foreach ($logs as $log): ?>
                        <tr>
                            <td class="text-xs whitespace-nowrap"><?= e(format_dt((string) $log['created_at'])) ?></td>
                            <td class="text-xs whitespace-nowrap">
                                <div class="font-semibold"><?= e($log['actor_name'] ?: 'System') ?></div>
                                <?php if ($log['actor_role']): ?><span class="text-[#52627A] dark:text-[#B8C7DC] capitalize"><?= e($log['actor_role']) ?></span><?php endif; ?>
                            </td>
                            <td><span class="badge-info"><?= e($log['action']) ?></span></td>
                            <td class="text-xs whitespace-nowrap"><?= e($log['entity_type']) ?><?= $log['entity_id'] ? ' #' . e($log['entity_id']) : '' ?></td>
                            <td class="text-xs max-w-md">
                                <div><?= e($log['description']) ?></div>
                                <?php if ($log['before_values'] || $log['after_values']): ?>
                                    <details class="mt-1">
                                        <summary class="cursor-pointer text-[#263B60] dark:text-[#D2DCEC] font-medium">View payload</summary>
                                        <div class="mt-1 p-2 rounded bg-slate-50 dark:bg-[#172743] font-mono text-[10px] break-all space-y-1">
                                            <?php if ($log['before_values']): ?><div><strong>Before:</strong> <?= e($log['before_values']) ?></div><?php endif; ?>
                                            <?php if ($log['after_values']): ?><div><strong>After:</strong> <?= e($log['after_values']) ?></div><?php endif; ?>
                                        </div>
                                    </details>
                                <?php endif; ?>
                            </td>
                            <td class="text-xs text-[#52627A] dark:text-[#B8C7DC] whitespace-nowrap"><?= e($log['ip_address'] ?: '—') ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <div class="px-5 pb-4"><?= render_pagination($meta, 'admin/audit-logs/index.php', array_filter(['q' => $q, 'entity' => $entity])) ?></div>
</div>
<?php include APP_ROOT . '/includes/footer.php'; ?>
