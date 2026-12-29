<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/config/app.php';
require_once APP_ROOT . '/includes/identifier_service.php';

$currentUser = require_role(ROLE_ADMIN);

if (is_post()) {
    csrf_require();
    $action = (string) ($_POST['action'] ?? '');
    $formatId = v_int($_POST['format_id'] ?? null, 1);
    $reason = v_string($_POST['reason'] ?? '', 500);

    if ($formatId !== null && ($action === 'activate' || $action === 'deactivate')) {
        $stmt = db()->prepare('SELECT * FROM identifier_formats WHERE id = ? LIMIT 1');
        $stmt->execute([$formatId]);
        $fmt = $stmt->fetch();
        if ($fmt) {
            if ($reason === '') {
                $reason = $action === 'activate' ? 'Activated by administrator.' : 'Deactivated by administrator.';
            }
            $pdo = db();
            $pdo->beginTransaction();
            try {
                if ($action === 'activate') {
                    // Deactivate other formats for same category + session scope
                    if ($fmt['academic_session_id'] === null) {
                        $pdo->prepare('UPDATE identifier_formats SET is_active = 0 WHERE category = ? AND academic_session_id IS NULL')
                            ->execute([$fmt['category']]);
                    } else {
                        $pdo->prepare('UPDATE identifier_formats SET is_active = 0 WHERE category = ? AND academic_session_id = ?')
                            ->execute([$fmt['category'], (int) $fmt['academic_session_id']]);
                    }
                    $pdo->prepare('UPDATE identifier_formats SET is_active = 1, updated_by = ? WHERE id = ?')
                        ->execute([(int) $currentUser['id'], $formatId]);
                } else {
                    $pdo->prepare('UPDATE identifier_formats SET is_active = 0, updated_by = ? WHERE id = ?')
                        ->execute([(int) $currentUser['id'], $formatId]);
                }
                $pdo->prepare(
                    'INSERT INTO identifier_format_history (format_id, action, previous_value, new_value, reason, changed_by, changed_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?)'
                )->execute([
                    $formatId,
                    $action === 'activate' ? 'activated' : 'deactivated',
                    json_encode(['is_active' => (int) $fmt['is_active']]),
                    json_encode(['is_active' => $action === 'activate' ? 1 : 0]),
                    $reason,
                    (int) $currentUser['id'],
                    utc_now(),
                ]);
                $pdo->commit();
                audit_log('identifier_format_' . $action, 'identifier_format', $formatId, $reason);
                flash_set('success', 'Identifier format status updated. Existing records were not modified.');
            } catch (Throwable $e) {
                $pdo->rollBack();
                flash_set('error', 'Failed to update format status.');
            }
        }
        redirect('admin/identifier-formats/index.php');
    }
}

$formats = db()->query(
    'SELECT f.*, s.code AS session_code, s.name AS session_name
     FROM identifier_formats f
     LEFT JOIN academic_sessions s ON s.id = f.academic_session_id
     ORDER BY FIELD(f.category, "lecturer", "nd2", "nd1"), f.is_active DESC, f.id DESC'
)->fetchAll();

$hasActiveNd1 = false;
foreach ($formats as $f) {
    if ($f['category'] === ID_CATEGORY_ND1 && (int) $f['is_active'] === 1) {
        $hasActiveNd1 = true;
    }
}

$pageTitle = 'Identifier Formats';
$activeNav = 'id_formats';
include APP_ROOT . '/includes/header.php';
?>
<div class="flex flex-wrap items-center justify-between gap-3 mb-5">
    <p class="text-sm text-[#52627A] dark:text-[#B8C7DC] max-w-2xl">
        Configure institutional staff ID and matriculation patterns dynamically. Changes <strong>never</strong> rewrite existing lecturer or student identifiers.
    </p>
    <div class="flex gap-2">
        <a href="<?= e(url('admin/identifier-formats/history.php')) ?>" class="btn-secondary">View History</a>
        <a href="<?= e(url('admin/identifier-formats/create.php')) ?>" class="btn-primary">+ New Format</a>
    </div>
</div>

<?php if (!$hasActiveNd1): ?>
    <div class="alert-warning mb-5">
        <strong>ND1 format not yet configured:</strong> Per SRS Section 5.5, no ND1 matriculation pattern is assumed. Once the official pattern is confirmed by FPOG Bonny, click <strong>+ New Format</strong> and select category <code>ND1</code>.
    </div>
<?php endif; ?>

<div class="card overflow-hidden">
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Category</th>
                    <th>Name &amp; Template</th>
                    <th>Sample Preview</th>
                    <th>Session Scope</th>
                    <th>Sequence</th>
                    <th>Status</th>
                    <th class="text-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($formats === []): ?>
                    <tr><td colspan="7" class="text-center py-8 text-[#52627A] dark:text-[#B8C7DC]">No identifier formats defined yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($formats as $fmt): ?>
                        <?php $sample = id_preview_sample((int) $fmt['id'], $fmt['academic_session_id'] ? (int) $fmt['academic_session_id'] : null, max((int) $fmt['sequence_start'], (int) $fmt['next_sequence'])); ?>
                        <tr>
                            <td><span class="badge-primary uppercase"><?= e($fmt['category']) ?></span></td>
                            <td>
                                <div class="font-semibold"><?= e($fmt['name']) ?></div>
                                <code class="text-xs text-[#52627A] dark:text-[#B8C7DC]"><?= e($fmt['template_preview']) ?></code>
                            </td>
                            <td><code class="px-2 py-0.5 rounded bg-slate-100 dark:bg-[#172743] text-xs font-semibold"><?= e($sample) ?></code></td>
                            <td class="text-xs"><?= e($fmt['session_code'] ?: 'All / Global') ?></td>
                            <td class="text-xs">
                                Width: <?= (int) $fmt['sequence_width'] ?> · Next: <strong><?= (int) $fmt['next_sequence'] ?></strong><br>
                                <span class="text-[#52627A] dark:text-[#B8C7DC]"><?= (int) $fmt['auto_generate'] === 1 ? 'Auto-gen ON' : 'Manual only' ?></span>
                            </td>
                            <td><span class="<?= (int) $fmt['is_active'] === 1 ? 'badge-success' : 'badge-info' ?>"><?= (int) $fmt['is_active'] === 1 ? 'Active' : 'Inactive' ?></span></td>
                            <td class="text-right whitespace-nowrap space-x-1.5">
                                <a href="<?= e(url('admin/identifier-formats/edit.php?id=' . (int) $fmt['id'])) ?>" class="btn-secondary btn-sm">Edit</a>
                                <form method="post" class="inline" data-confirm="Change activation status of this identifier format? Existing IDs will remain unchanged.">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="format_id" value="<?= (int) $fmt['id'] ?>">
                                    <input type="hidden" name="action" value="<?= (int) $fmt['is_active'] === 1 ? 'deactivate' : 'activate' ?>">
                                    <button type="submit" class="btn-secondary btn-sm"><?= (int) $fmt['is_active'] === 1 ? 'Deactivate' : 'Activate' ?></button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php include APP_ROOT . '/includes/footer.php'; ?>
