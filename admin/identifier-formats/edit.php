<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/config/app.php';
require_once APP_ROOT . '/includes/identifier_service.php';

$currentUser = require_role(ROLE_ADMIN);
$id = v_int($_GET['id'] ?? $_POST['id'] ?? null, 1);
if ($id === null) {
    redirect('admin/identifier-formats/index.php');
}

$stmt = db()->prepare('SELECT * FROM identifier_formats WHERE id = ? LIMIT 1');
$stmt->execute([$id]);
$format = $stmt->fetch();
if (!$format) {
    flash_set('error', 'Identifier format not found.');
    redirect('admin/identifier-formats/index.php');
}

$sessions = db()->query('SELECT id, code, name, nd2_segment_code, nd1_segment_code FROM academic_sessions ORDER BY is_current DESC, start_date DESC')->fetchAll();
$segments = id_get_segments($id);
$errors = [];

if (is_post()) {
    csrf_require();
    $name = v_string($_POST['name'] ?? '', 120);
    $nextSeq = v_int($_POST['next_sequence'] ?? $format['next_sequence'], 0, 9999999) ?? (int) $format['next_sequence'];
    $autoGen = isset($_POST['auto_generate']) ? 1 : 0;
    $effectiveFrom = v_string($_POST['effective_from'] ?? '', 10) ?: null;
    $notes = v_string($_POST['notes'] ?? '', 1000);
    $reason = v_string($_POST['reason'] ?? '', 500);

    if ($name === '') {
        $errors[] = 'Name is required.';
    }
    if ($reason === '') {
        $errors[] = 'A change reason is required for the audit log (SRS Section 5.8).';
    }

    if ($errors === []) {
        $prev = [
            'name'          => $format['name'],
            'next_sequence' => (int) $format['next_sequence'],
            'auto_generate' => (int) $format['auto_generate'],
            'effective_from'=> $format['effective_from'],
            'notes'         => $format['notes'],
        ];
        $next = [
            'name'          => $name,
            'next_sequence' => $nextSeq,
            'auto_generate' => $autoGen,
            'effective_from'=> $effectiveFrom,
            'notes'         => $notes,
        ];
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $pdo->prepare(
                'UPDATE identifier_formats SET name = ?, next_sequence = ?, auto_generate = ?, effective_from = ?, notes = ?, updated_by = ?, updated_at = ?
                 WHERE id = ?'
            )->execute([$name, $nextSeq, $autoGen, $effectiveFrom, $notes, (int) $currentUser['id'], utc_now(), $id]);

            $pdo->prepare(
                'INSERT INTO identifier_format_history (format_id, action, previous_value, new_value, reason, changed_by, changed_at)
                 VALUES (?, "updated", ?, ?, ?, ?, ?)'
            )->execute([$id, json_encode($prev), json_encode($next), $reason, (int) $currentUser['id'], utc_now()]);

            $pdo->commit();
            audit_log('identifier_format_updated', 'identifier_format', $id, $reason, $prev, $next);
            flash_set('success', 'Format updated. Existing staff IDs and matriculation numbers were not changed.');
            redirect('admin/identifier-formats/index.php');
        } catch (Throwable $e) {
            $pdo->rollBack();
            $errors[] = 'Failed to update format.';
        }
    }
}

$sample = id_preview_sample($id, $format['academic_session_id'] ? (int) $format['academic_session_id'] : null, max((int) $format['sequence_start'], (int) $format['next_sequence']));
$pageTitle = 'Edit Identifier Format';
$activeNav = 'id_formats';
include APP_ROOT . '/includes/header.php';
?>
<div class="max-w-3xl">
    <a href="<?= e(url('admin/identifier-formats/index.php')) ?>" class="text-sm text-[#263B60] dark:text-[#D2DCEC] hover:underline mb-4 inline-block">&larr; Back to Identifier Formats</a>

    <div class="alert-info mb-5">
        Existing identifiers attached to lecturer or student records are <strong>never rewritten</strong>. To adopt a structurally new pattern, create a new format configuration and activate it with an effective date.
    </div>

    <?php if ($errors !== []): ?>
        <div class="alert-danger mb-5 space-y-1">
            <?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="post" class="card p-6 sm:p-8 space-y-5">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int) $format['id'] ?>">

        <div class="card-muted p-4 flex flex-wrap items-center justify-between gap-3">
            <div>
                <div class="text-xs uppercase text-[#52627A] dark:text-[#B8C7DC]">Category: <?= e(strtoupper((string) $format['category'])) ?></div>
                <code class="text-sm font-bold"><?= e($format['template_preview']) ?></code>
            </div>
            <div class="text-right">
                <div class="text-xs text-[#52627A] dark:text-[#B8C7DC]">Next Generated Sample</div>
                <code class="text-sm font-semibold"><?= e($sample) ?></code>
            </div>
        </div>

        <div class="grid sm:grid-cols-2 gap-4">
            <div class="sm:col-span-2">
                <label for="name" class="form-label">Format Name *</label>
                <input id="name" name="name" type="text" required value="<?= e($format['name']) ?>" class="form-input">
            </div>
            <div>
                <label for="next_sequence" class="form-label">Next Sequence Number</label>
                <input id="next_sequence" name="next_sequence" type="number" min="0" value="<?= (int) $format['next_sequence'] ?>" class="form-input">
                <p class="form-help">Auto-generator skips numbers already in use.</p>
            </div>
            <div>
                <label for="effective_from" class="form-label">Effective Date</label>
                <input id="effective_from" name="effective_from" type="date" value="<?= e((string) ($format['effective_from'] ?? '')) ?>" class="form-input">
            </div>
            <div class="sm:col-span-2">
                <label class="inline-flex items-center gap-2 text-sm">
                    <input type="checkbox" name="auto_generate" value="1" <?= (int) $format['auto_generate'] === 1 ? 'checked' : '' ?> class="rounded border-slate-300">
                    Enable automatic concurrency-safe sequence generation
                </label>
            </div>
            <div class="sm:col-span-2">
                <label for="notes" class="form-label">Notes</label>
                <textarea id="notes" name="notes" rows="2" class="form-input"><?= e((string) ($format['notes'] ?? '')) ?></textarea>
            </div>
            <div class="sm:col-span-2">
                <label for="reason" class="form-label">Reason for Change (Logged to History) *</label>
                <input id="reason" name="reason" type="text" required placeholder="Explain why this configuration is being updated" class="form-input">
            </div>
        </div>

        <div class="flex justify-end gap-3">
            <a href="<?= e(url('admin/identifier-formats/index.php')) ?>" class="btn-secondary">Cancel</a>
            <button type="submit" class="btn-primary">Update Format Metadata</button>
        </div>
    </form>
</div>
<?php include APP_ROOT . '/includes/footer.php'; ?>
