<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/config/app.php';

$currentUser = require_role(ROLE_ADMIN);

$rows = db()->query(
    'SELECT h.*, f.category, f.name AS format_name, u.full_name AS actor_name
     FROM identifier_format_history h
     JOIN identifier_formats f ON f.id = h.format_id
     LEFT JOIN users u ON u.id = h.changed_by
     ORDER BY h.changed_at DESC
     LIMIT 200'
)->fetchAll();

$pageTitle = 'Identifier Format History';
$activeNav = 'id_formats';
include APP_ROOT . '/includes/header.php';
?>
<div class="mb-5">
    <a href="<?= e(url('admin/identifier-formats/index.php')) ?>" class="text-sm text-[#263B60] dark:text-[#D2DCEC] hover:underline">&larr; Back to Identifier Formats</a>
</div>
<div class="card overflow-hidden">
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Timestamp</th>
                    <th>Format</th>
                    <th>Action</th>
                    <th>Changed By</th>
                    <th>Reason</th>
                    <th>Previous → New</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($rows === []): ?>
                    <tr><td colspan="6" class="text-center py-8 text-[#52627A] dark:text-[#B8C7DC]">No history recorded yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($rows as $r): ?>
                        <tr>
                            <td class="text-xs whitespace-nowrap"><?= e(format_dt((string) $r['changed_at'])) ?></td>
                            <td>
                                <div class="font-semibold text-xs"><?= e($r['format_name']) ?></div>
                                <span class="badge-primary uppercase mt-0.5"><?= e($r['category']) ?></span>
                            </td>
                            <td><span class="badge-info"><?= e($r['action']) ?></span></td>
                            <td class="text-xs"><?= e($r['actor_name'] ?: 'System Seed') ?></td>
                            <td class="text-xs"><?= e($r['reason']) ?></td>
                            <td class="text-[11px] font-mono text-[#52627A] dark:text-[#B8C7DC] max-w-xs break-all">
                                <?php if ($r['previous_value']): ?><div><strong>From:</strong> <?= e($r['previous_value']) ?></div><?php endif; ?>
                                <?php if ($r['new_value']): ?><div><strong>To:</strong> <?= e($r['new_value']) ?></div><?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php include APP_ROOT . '/includes/footer.php'; ?>
