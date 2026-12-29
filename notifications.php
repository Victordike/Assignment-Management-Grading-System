<?php
declare(strict_types=1);
require_once __DIR__ . '/config/app.php';

$user = require_auth();

if (is_post()) {
    csrf_require();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'mark_all_read') {
        db()->prepare('UPDATE notifications SET is_read = 1, read_at = ? WHERE user_id = ? AND is_read = 0')
            ->execute([utc_now(), (int) $user['id']]);
        flash_set('success', 'All notifications marked as read.');
        redirect('notifications.php');
    } elseif ($action === 'mark_read') {
        $id = v_int($_POST['id'] ?? null, 1);
        if ($id !== null) {
            db()->prepare('UPDATE notifications SET is_read = 1, read_at = ? WHERE id = ? AND user_id = ?')
                ->execute([utc_now(), $id, (int) $user['id']]);
        }
        redirect('notifications.php');
    }
}

$page = max(1, (int) ($_GET['page'] ?? 1));
$cntStmt = db()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ?');
$cntStmt->execute([(int) $user['id']]);
$meta = paginate_meta((int) $cntStmt->fetchColumn(), $page, 20);

$stmt = db()->prepare(
    'SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT ? OFFSET ?'
);
$stmt->bindValue(1, (int) $user['id'], PDO::PARAM_INT);
$stmt->bindValue(2, $meta['per_page'], PDO::PARAM_INT);
$stmt->bindValue(3, $meta['offset'], PDO::PARAM_INT);
$stmt->execute();
$notifications = $stmt->fetchAll();

$pageTitle = 'Notifications';
$activeNav = 'notifications';
include __DIR__ . '/includes/header.php';
?>
<div class="flex flex-wrap items-center justify-between gap-3 mb-5">
    <p class="text-sm text-[#52627A] dark:text-[#B8C7DC]">In-application updates regarding assignments, deadlines, submissions, grading, and published results.</p>
    <?php if ($notifications !== []): ?>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="mark_all_read">
            <button type="submit" class="btn-secondary btn-sm">Mark All as Read</button>
        </form>
    <?php endif; ?>
</div>

<div class="card overflow-hidden">
    <?php if ($notifications === []): ?>
        <div class="p-10 text-center text-sm text-[#52627A] dark:text-[#B8C7DC]">You have no notifications yet.</div>
    <?php else: ?>
        <ul class="divide-y divide-slate-100 dark:divide-[#34445D]">
            <?php foreach ($notifications as $n): ?>
                <li class="p-5 flex flex-col sm:flex-row sm:items-start justify-between gap-4 <?= (int) $n['is_read'] === 0 ? 'bg-[#D2DCEC]/20 dark:bg-[#172743]/70' : '' ?>">
                    <div class="space-y-1">
                        <div class="flex items-center gap-2">
                            <span class="<?= status_badge_class((string) $n['category']) ?>"><?= e(ucfirst((string) $n['category'])) ?></span>
                            <h2 class="text-sm font-semibold"><?= e($n['title']) ?></h2>
                            <?php if ((int) $n['is_read'] === 0): ?>
                                <span class="w-2 h-2 rounded-full bg-[#263B60] dark:bg-[#D2DCEC]" title="Unread"></span>
                            <?php endif; ?>
                        </div>
                        <p class="text-sm text-[#52627A] dark:text-[#B8C7DC]"><?= e($n['message']) ?></p>
                        <p class="text-xs text-[#52627A] dark:text-[#B8C7DC]/80"><?= e(format_dt((string) $n['created_at'])) ?></p>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <?php if (!empty($n['link_url'])): ?>
                            <a href="<?= e(url((string) $n['link_url'])) ?>" class="btn-secondary btn-sm">Open</a>
                        <?php endif; ?>
                        <?php if ((int) $n['is_read'] === 0): ?>
                            <form method="post">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="mark_read">
                                <input type="hidden" name="id" value="<?= (int) $n['id'] ?>">
                                <button type="submit" class="btn-secondary btn-sm">Mark Read</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
        <div class="px-5 pb-4"><?= render_pagination($meta, 'notifications.php') ?></div>
    <?php endif; ?>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>
