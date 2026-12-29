<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/config/app.php';
require_once APP_ROOT . '/includes/deadline_service.php';

$currentUser = require_role(ROLE_ADMIN);
$errors = [];

if (is_post()) {
    csrf_require();
    $assignmentId = v_int($_POST['assignment_id'] ?? null, 1);
    $revisedLocal = v_string($_POST['revised_deadline'] ?? '', 30);
    $reason = v_string($_POST['reason'] ?? '', 1000);
    $revisedUtc = local_input_to_utc($revisedLocal);

    if ($assignmentId === null || $revisedUtc === null || $reason === '') {
        $errors[] = 'Assignment, valid revised deadline, and official institutional reason are required.';
    } else {
        try {
            deadline_amend_institutional($assignmentId, $revisedUtc, (int) $currentUser['id'], $reason);
            flash_set('success', 'Institutional deadline amendment recorded and applied to the entire assignment.');
            redirect('admin/deadline-amendments/index.php');
        } catch (Throwable $e) {
            $errors[] = $e->getMessage();
        }
    }
}

$assignments = db()->query(
    'SELECT a.id, a.title, a.deadline_at, a.status, c.code AS course_code, s.code AS session_code
     FROM assignments a
     JOIN courses c ON c.id = a.course_id
     JOIN academic_sessions s ON s.id = a.academic_session_id
     WHERE a.status != "draft"
     ORDER BY a.deadline_at DESC'
)->fetchAll();

$amendments = db()->query(
    'SELECT da.*, a.title, c.code AS course_code, u.full_name AS approver_name
     FROM deadline_amendments da
     JOIN assignments a ON a.id = da.assignment_id
     JOIN courses c ON c.id = a.course_id
     JOIN users u ON u.id = da.approved_by
     ORDER BY da.amended_at DESC LIMIT 100'
)->fetchAll();

$pageTitle = 'Institutional Deadline Amendments';
$activeNav = 'deadlines';
include APP_ROOT . '/includes/header.php';
?>
<div class="alert-info mb-6">
    <strong>Policy Notice (SRS §10.3–10.4):</strong> AMGS does <strong>not</strong> permit per-student late-submission overrides. Use this module strictly for formally approved, institution-wide deadline amendments (e.g., verified system outages).
</div>

<div class="grid lg:grid-cols-3 gap-6">
    <div class="card p-6 h-fit">
        <h2 class="font-bold text-base mb-4">Record Amendment</h2>
        <?php if ($errors !== []): ?>
            <div class="alert-danger mb-4 space-y-1">
                <?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach; ?>
            </div>
        <?php endif; ?>
        <form method="post" class="space-y-4" data-confirm="Apply this institutional deadline amendment to ALL enrolled students for the selected assignment?">
            <?= csrf_field() ?>
            <div>
                <label class="form-label">Assignment *</label>
                <select name="assignment_id" class="form-input" required>
                    <option value="">Select assignment…</option>
                    <?php foreach ($assignments as $a): ?>
                        <option value="<?= (int) $a['id'] ?>"><?= e($a['course_code']) ?> — <?= e($a['title']) ?> (Due: <?= e(format_dt((string) $a['deadline_at'], 'd M Y H:i')) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="form-label">Revised Deadline (<?= e(setting('display_timezone', 'Africa/Lagos')) ?>) *</label>
                <input name="revised_deadline" type="datetime-local" required class="form-input">
            </div>
            <div>
                <label class="form-label">Official Reason / Approval Ref *</label>
                <textarea name="reason" rows="3" required placeholder="e.g. Verified campus power/network outage on ... approved by Academic Board." class="form-input"></textarea>
            </div>
            <button type="submit" class="btn-primary w-full">Apply Institutional Amendment</button>
        </form>
    </div>

    <div class="lg:col-span-2 card overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-200 dark:border-[#34445D]">
            <h2 class="font-bold text-base">Amendment Audit Log</h2>
        </div>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Amended At</th>
                        <th>Assignment</th>
                        <th>Original → Revised</th>
                        <th>Approver</th>
                        <th>Reason</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($amendments === []): ?>
                        <tr><td colspan="5" class="text-center py-8 text-[#52627A] dark:text-[#B8C7DC]">No deadline amendments recorded.</td></tr>
                    <?php else: ?>
                        <?php foreach ($amendments as $m): ?>
                            <tr>
                                <td class="text-xs whitespace-nowrap"><?= e(format_dt((string) $m['amended_at'])) ?></td>
                                <td><span class="font-semibold"><?= e($m['course_code']) ?></span><br><span class="text-xs text-[#52627A] dark:text-[#B8C7DC]"><?= e($m['title']) ?></span></td>
                                <td class="text-xs whitespace-nowrap">
                                    <span class="line-through text-[#52627A] dark:text-[#B8C7DC]"><?= e(format_dt((string) $m['original_deadline_at'])) ?></span><br>
                                    <strong class="text-[#16A34A]"><?= e(format_dt((string) $m['revised_deadline_at'])) ?></strong>
                                </td>
                                <td class="text-xs whitespace-nowrap"><?= e($m['approver_name']) ?></td>
                                <td class="text-xs"><?= e($m['reason']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php include APP_ROOT . '/includes/footer.php'; ?>
