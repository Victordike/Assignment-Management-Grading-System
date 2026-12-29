<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/config/app.php';
require_once APP_ROOT . '/includes/ca_service.php';

$currentUser = require_role(ROLE_LECTURER);
$lecturerId = (int) $currentUser['lecturer_id'];
$offerings = ca_offerings_for_lecturer($lecturerId);
$offeringId = v_int($_GET['offering'] ?? $_POST['offering'] ?? null, 1);
if ($offeringId === null && $offerings !== []) {
    $offeringId = (int) $offerings[0]['id'];
}
$offering = $offeringId !== null ? ca_offering_get($lecturerId, $offeringId) : null;

if (is_post()) {
    csrf_require();
    if (!$offering || $offeringId === null) {
        flash_set('error', 'Select one of your assigned courses first.');
        redirect('lecturer/ca/index.php');
    }

    $pdo = db();
    $action = (string) ($_POST['action'] ?? '');
    $now = utc_now();

    try {
        if ($action === 'add_component') {
            $type = ($_POST['component_type'] ?? '') === CA_COMPONENT_ASSIGNMENTS ? CA_COMPONENT_ASSIGNMENTS : CA_COMPONENT_MANUAL;
            $weight = v_float($_POST['weight'] ?? null, 0.01, CA_TOTAL_MARKS);
            $name = $type === CA_COMPONENT_ASSIGNMENTS ? 'Assignments' : v_string($_POST['name'] ?? '', 100);
            if ($weight === null) {
                throw new RuntimeException('Weight must be a number between 0.01 and ' . format_marks(CA_TOTAL_MARKS) . '.');
            }
            if ($name === '') {
                throw new RuntimeException('Enter a name for the activity (for example, Test 1 or Class Activity).');
            }
            if ($type === CA_COMPONENT_ASSIGNMENTS) {
                $ex = $pdo->prepare('SELECT 1 FROM course_ca_components WHERE lecturer_course_id = ? AND component_type = "assignments" LIMIT 1');
                $ex->execute([$offeringId]);
                if ($ex->fetchColumn()) {
                    throw new RuntimeException('An Assignments component already exists for this course.');
                }
            }
            $current = ca_component_weight_sum($offeringId);
            if ($current + $weight > CA_TOTAL_MARKS + 0.001) {
                throw new RuntimeException(
                    'Total CA weight cannot exceed ' . format_marks(CA_TOTAL_MARKS) . ' marks. Already allocated: '
                    . format_marks($current) . '; remaining: ' . format_marks(max(0.0, CA_TOTAL_MARKS - $current)) . '.'
                );
            }
            $orderStmt = $pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM course_ca_components WHERE lecturer_course_id = ?');
            $orderStmt->execute([$offeringId]);
            $order = (int) $orderStmt->fetchColumn();
            try {
                $pdo->prepare(
                    'INSERT INTO course_ca_components (lecturer_course_id, component_type, name, weight, sort_order, created_by, created_at, updated_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                )->execute([$offeringId, $type, $name, $weight, $order, (int) $currentUser['id'], $now, $now]);
            } catch (PDOException) {
                throw new RuntimeException('A CA component with that name already exists for this course.');
            }
            audit_log('ca_component_added', 'course_ca_component', (int) $pdo->lastInsertId(), "Added CA component '{$name}' ({$weight} marks) for {$offering['course_code']}.");
            flash_set('success', "CA component '{$name}' added ({$weight} marks).");
        } elseif ($action === 'update_weight') {
            $compId = v_int($_POST['component_id'] ?? null, 1);
            $weight = v_float($_POST['weight'] ?? null, 0.01, CA_TOTAL_MARKS);
            $compStmt = $pdo->prepare('SELECT * FROM course_ca_components WHERE id = ? AND lecturer_course_id = ? LIMIT 1');
            $compStmt->execute([$compId, $offeringId]);
            $comp = $compStmt->fetch();
            if (!$comp) {
                throw new RuntimeException('CA component not found for this course.');
            }
            if ($weight === null) {
                throw new RuntimeException('Weight must be a number between 0.01 and ' . format_marks(CA_TOTAL_MARKS) . '.');
            }
            $others = ca_component_weight_sum($offeringId, (int) $comp['id']);
            if ($others + $weight > CA_TOTAL_MARKS + 0.001) {
                throw new RuntimeException(
                    'Total CA weight cannot exceed ' . format_marks(CA_TOTAL_MARKS) . ' marks. Other components use '
                    . format_marks($others) . '; maximum for this component is ' . format_marks(CA_TOTAL_MARKS - $others) . '.'
                );
            }
            $pdo->prepare('UPDATE course_ca_components SET weight = ?, updated_at = ? WHERE id = ?')
                ->execute([$weight, $now, (int) $comp['id']]);
            // Keep recorded manual scores within the new maximum.
            $pdo->prepare('UPDATE course_ca_manual_scores SET score = ?, updated_at = ? WHERE component_id = ? AND score > ?')
                ->execute([$weight, $now, (int) $comp['id'], $weight]);
            audit_log('ca_component_updated', 'course_ca_component', (int) $comp['id'], "Changed CA component '{$comp['name']}' weight to {$weight} marks.");
            flash_set('success', "Weight for '{$comp['name']}' updated to {$weight} marks.");
        } elseif ($action === 'remove_component') {
            $compId = v_int($_POST['component_id'] ?? null, 1);
            $compStmt = $pdo->prepare('SELECT * FROM course_ca_components WHERE id = ? AND lecturer_course_id = ? LIMIT 1');
            $compStmt->execute([$compId, $offeringId]);
            $comp = $compStmt->fetch();
            if (!$comp) {
                throw new RuntimeException('CA component not found for this course.');
            }
            $pdo->prepare('DELETE FROM course_ca_components WHERE id = ?')->execute([(int) $comp['id']]);
            audit_log('ca_component_removed', 'course_ca_component', (int) $comp['id'], "Removed CA component '{$comp['name']}' from {$offering['course_code']}.");
            flash_set('info', "CA component '{$comp['name']}' removed.");
        } elseif ($action === 'save_scores') {
            $gradebook = ca_gradebook($offering);
            $manualMap = [];
            foreach ($gradebook['manual_components'] as $mc) {
                $manualMap[(int) $mc['id']] = (float) $mc['weight'];
            }
            $studentSet = [];
            foreach ($gradebook['students'] as $r) {
                $studentSet[(int) $r['student']['id']] = true;
            }
            $input = $_POST['scores'] ?? [];
            if (!is_array($input)) {
                $input = [];
            }

            $pdo->beginTransaction();
            $upsert = $pdo->prepare(
                'INSERT INTO course_ca_manual_scores (component_id, student_id, score, recorded_by, recorded_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE score = VALUES(score), recorded_by = VALUES(recorded_by), updated_at = VALUES(updated_at)'
            );
            $delete = $pdo->prepare('DELETE FROM course_ca_manual_scores WHERE component_id = ? AND student_id = ?');
            $saved = 0;

            foreach ($input as $studentIdRaw => $byComponent) {
                $sid = (int) $studentIdRaw;
                if (!isset($studentSet[$sid]) || !is_array($byComponent)) {
                    continue;
                }
                foreach ($byComponent as $compIdRaw => $raw) {
                    $cid = (int) $compIdRaw;
                    if (!isset($manualMap[$cid])) {
                        continue;
                    }
                    $raw = trim((string) $raw);
                    if ($raw === '') {
                        $delete->execute([$cid, $sid]);
                        continue;
                    }
                    $score = v_float($raw, 0, $manualMap[$cid]);
                    if ($score === null) {
                        throw new RuntimeException('Every score must be between 0 and its activity maximum (' . format_marks($manualMap[$cid]) . ').');
                    }
                    $upsert->execute([$cid, $sid, $score, (int) $currentUser['id'], $now, $now]);
                    $saved++;
                }
            }
            $pdo->commit();

            audit_log('ca_scores_saved', 'course_ca_manual_scores', $offeringId, "Saved {$saved} CA activity score(s) for {$offering['course_code']} ({$offering['session_code']}).");
            flash_set('success', "CA scores saved ({$saved} score(s) stored). Total CA is out of " . format_marks(CA_TOTAL_MARKS) . ' marks.');
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        flash_set('error', $e->getMessage());
    }

    redirect('lecturer/ca/index.php?offering=' . $offeringId);
}

$book = $offering !== null ? ca_gradebook($offering) : null;
$remaining = $book !== null ? max(0.0, CA_TOTAL_MARKS - (float) $book['allocated_total']) : 0.0;

$pageTitle = 'CA Gradebook';
$activeNav = 'ca';
include APP_ROOT . '/includes/header.php';
?>
<div class="no-print card p-5 mb-6 flex flex-wrap items-end justify-between gap-3">
    <form method="get" class="flex flex-wrap items-end gap-3">
        <div>
            <label for="offering" class="form-label text-xs">Course Offering</label>
            <select id="offering" name="offering" class="form-input py-2" onchange="this.form.submit()">
                <?php if ($offerings === []): ?><option value="">No assigned courses</option><?php endif; ?>
                <?php foreach ($offerings as $o): ?>
                    <option value="<?= (int) $o['id'] ?>" <?= $offeringId === (int) $o['id'] ? 'selected' : '' ?>>
                        <?= e($o['course_code'] . ' — ' . $o['course_title'] . ' (' . $o['session_code'] . ', ' . $o['semester'] . ')') ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <noscript><button type="submit" class="btn-secondary btn-sm">Open</button></noscript>
    </form>
    <?php if ($offering !== null): ?>
        <div class="flex flex-wrap gap-2">
            <a href="<?= e(url('lecturer/students/index.php?offering=' . $offeringId)) ?>" class="btn-secondary btn-sm">View Students</a>
            <a href="<?= e(url('lecturer/assignments/index.php')) ?>" class="btn-secondary btn-sm">Assignments</a>
        </div>
    <?php endif; ?>
</div>

<?php if ($offering === null || $book === null): ?>
    <div class="card p-8 text-center text-sm text-[#52627A] dark:text-[#B8C7DC]">
        No assigned course was found. Contact the administrator to assign you to a course.
    </div>
<?php else: ?>
    <div class="card p-6 mb-6 flex flex-wrap justify-between items-center gap-4">
        <div>
            <div class="text-xs text-[#52627A] dark:text-[#B8C7DC]"><?= e($offering['session_code']) ?> · <?= e($offering['semester']) ?> Semester · <?= e($offering['course_level']) ?></div>
            <h2 class="text-lg font-bold mt-0.5"><?= e($offering['course_code']) ?> — <?= e($offering['course_title']) ?></h2>
            <div class="text-xs text-[#52627A] dark:text-[#B8C7DC] mt-1">
                <?= count($book['students']) ?> student(s) · Allocated <?= format_marks($book['allocated_total']) ?> / <?= format_marks(CA_TOTAL_MARKS) ?> CA marks
                <?php if ($remaining > 0): ?>· <span class="font-semibold text-[#D97706]"><?= format_marks($remaining) ?> mark(s) unallocated</span><?php endif; ?>
            </div>
        </div>
        <div class="text-right">
            <div class="text-xs text-[#52627A] dark:text-[#B8C7DC]">Assignments component</div>
            <div class="text-2xl font-bold"><?= $book['assignment_component'] ? format_marks($book['assignment_weight']) : '—' ?> <span class="text-sm font-normal">/ <?= format_marks($book['assignment_weight']) ?> marks</span></div>
        </div>
    </div>

    <!-- CA Structure -->
    <div class="card p-6 mb-6 space-y-4" id="ca-structure">
        <div>
            <h2 class="font-bold text-base">CA Structure (<?= format_marks(CA_TOTAL_MARKS) ?> Marks)</h2>
            <p class="text-xs text-[#52627A] dark:text-[#B8C7DC] mt-0.5">
                You decide how many marks each activity carries. The Assignments component is scored automatically from published assignment results.
                Tests and other class activities are recorded here directly. The total allocation cannot exceed <?= format_marks(CA_TOTAL_MARKS) ?> marks.
            </p>
        </div>

        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>Component</th><th>Type</th><th>Marks</th><th class="text-right">Action</th></tr></thead>
                <tbody>
                    <?php if ($book['components'] === []): ?>
                        <tr><td colspan="4" class="text-center py-6 text-sm text-[#52627A] dark:text-[#B8C7DC]">No CA components yet. Add the Assignments component and your class activities below.</td></tr>
                    <?php else: ?>
                        <?php foreach ($book['components'] as $comp): ?>
                            <tr>
                                <td class="text-xs font-semibold"><?= e($comp['name']) ?></td>
                                <td><span class="<?= $comp['component_type'] === CA_COMPONENT_ASSIGNMENTS ? 'badge-info' : 'badge-primary' ?>"><?= $comp['component_type'] === CA_COMPONENT_ASSIGNMENTS ? 'Assignments' : 'Class activity' ?></span></td>
                                <td>
                                    <form method="post" class="flex items-center gap-2">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="offering" value="<?= $offeringId ?>">
                                        <input type="hidden" name="action" value="update_weight">
                                        <input type="hidden" name="component_id" value="<?= (int) $comp['id'] ?>">
                                        <input type="number" name="weight" step="0.01" min="0.01" max="<?= e((string) CA_TOTAL_MARKS) ?>" value="<?= e(format_marks($comp['weight'])) ?>" class="form-input py-1 text-sm" style="width: 6rem" aria-label="Marks for <?= e($comp['name']) ?>" required>
                                        <button type="submit" class="btn-secondary btn-sm">Save Marks</button>
                                    </form>
                                </td>
                                <td class="text-right">
                                    <form method="post" class="inline" data-confirm="Remove '<?= e($comp['name']) ?>'? Any scores recorded for this activity will also be deleted.">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="offering" value="<?= $offeringId ?>">
                                        <input type="hidden" name="action" value="remove_component">
                                        <input type="hidden" name="component_id" value="<?= (int) $comp['id'] ?>">
                                        <button type="submit" class="btn-danger btn-sm">Remove</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <form method="post" class="card-muted p-4 flex flex-wrap items-end gap-3">
            <?= csrf_field() ?>
            <input type="hidden" name="offering" value="<?= $offeringId ?>">
            <input type="hidden" name="action" value="add_component">
            <div>
                <label for="component_type" class="form-label text-xs">Component Type</label>
                <select id="component_type" name="component_type" class="form-input py-2">
                    <option value="<?= e(CA_COMPONENT_MANUAL) ?>">Test / Class activity (entered manually)</option>
                    <option value="<?= e(CA_COMPONENT_ASSIGNMENTS) ?>" <?= $book['assignment_component'] ? 'disabled' : '' ?>>Assignments (from published results)</option>
                </select>
            </div>
            <div>
                <label for="component_name" class="form-label text-xs">Activity Name</label>
                <input id="component_name" name="name" maxlength="100" placeholder="e.g. Test 1, Class Activity" class="form-input py-2">
            </div>
            <div>
                <label for="component_weight" class="form-label text-xs">Marks (out of <?= format_marks(CA_TOTAL_MARKS) ?>)</label>
                <input id="component_weight" name="weight" type="number" step="0.01" min="0.01" max="<?= e((string) $remaining) ?>" class="form-input py-2" style="width: 7rem" required>
            </div>
            <button type="submit" class="btn-primary py-2">Add Component</button>
            <span class="text-xs text-[#52627A] dark:text-[#B8C7DC]">Remaining: <strong><?= format_marks($remaining) ?></strong> mark(s)</span>
        </form>
    </div>

    <!-- Gradebook -->
    <div class="card overflow-hidden mb-6">
        <div class="px-6 py-4 border-b border-slate-200 dark:border-[#34445D] flex flex-wrap justify-between items-center gap-2">
            <div>
                <h2 class="font-bold text-base">Comprehensive CA Gradebook</h2>
                <p class="text-xs text-[#52627A] dark:text-[#B8C7DC] mt-0.5">Scores for every student across all assignments and class activities. Total CA is out of <?= format_marks(CA_TOTAL_MARKS) ?> marks.</p>
            </div>
            <span class="text-xs text-[#52627A] dark:text-[#B8C7DC]">Grade bands: <?php $legendParts = []; foreach (CA_GRADE_LEGEND as $g => $range) { $legendParts[] = $g . ' ' . $range; } echo e(implode(' · ', $legendParts)); ?></span>
        </div>

        <?php if ($book['students'] === []): ?>
            <div class="px-6 py-10 text-center text-sm text-[#52627A] dark:text-[#B8C7DC]">No students are enrolled in this course yet. Enrolments are managed by the administrator.</div>
        <?php else: ?>
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="offering" value="<?= $offeringId ?>">
                <input type="hidden" name="action" value="save_scores">
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Student</th>
                                <th>Matric No</th>
                                <?php foreach ($book['assignments'] as $a): ?>
                                    <th><?= e($a['title']) ?><br><span class="font-normal"><?= format_marks($a['total_marks']) ?> marks</span></th>
                                <?php endforeach; ?>
                                <th>Assignments CA<br><span class="font-normal">(<?= format_marks($book['assignment_weight']) ?> marks)</span></th>
                                <?php foreach ($book['manual_components'] as $mc): ?>
                                    <th><?= e($mc['name']) ?><br><span class="font-normal">(<?= format_marks($mc['weight']) ?> marks)</span></th>
                                <?php endforeach; ?>
                                <th>Other Activities<br><span class="font-normal">(<?= format_marks($book['manual_weight_total']) ?> marks)</span></th>
                                <th>Total CA<br><span class="font-normal">(<?= format_marks(CA_TOTAL_MARKS) ?> marks)</span></th>
                                <th>%</th>
                                <th>Grade</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($book['students'] as $row): ?>
                                <?php $sid = (int) $row['student']['id']; ?>
                                <tr>
                                    <td class="text-xs font-semibold"><?= e($row['student']['full_name']) ?></td>
                                    <td class="text-xs font-mono"><?= e($row['student']['matric_number']) ?></td>
                                    <?php foreach ($book['assignments'] as $a): ?>
                                        <?php $aid = (int) $a['id']; $sc = $row['assignments'][$aid] ?? null; ?>
                                        <td class="text-xs whitespace-nowrap"><?= $sc !== null ? format_marks($sc) . ' / ' . format_marks($a['total_marks']) : '—' ?></td>
                                    <?php endforeach; ?>
                                    <td class="text-xs font-semibold whitespace-nowrap"><?= format_marks($row['assignment_ca']) ?> / <?= format_marks($book['assignment_weight']) ?></td>
                                    <?php foreach ($book['manual_components'] as $mc): ?>
                                        <?php $cid = (int) $mc['id']; $val = $row['manual'][$cid] ?? null; ?>
                                        <td>
                                            <input type="number" name="scores[<?= $sid ?>][<?= $cid ?>]" step="0.01" min="0" max="<?= e(format_marks($mc['weight'])) ?>" value="<?= $val !== null ? e(format_marks($val)) : '' ?>" class="form-input py-1 text-xs" style="width: 5.5rem" placeholder="—" aria-label="<?= e($mc['name'] . ' for ' . $row['student']['full_name']) ?>">
                                        </td>
                                    <?php endforeach; ?>
                                    <td class="text-xs font-semibold whitespace-nowrap"><?= format_marks($row['manual_sum']) ?> / <?= format_marks($book['manual_weight_total']) ?></td>
                                    <td class="text-sm font-bold whitespace-nowrap"><?= format_marks($row['total_ca']) ?> / <?= format_marks(CA_TOTAL_MARKS) ?></td>
                                    <td class="text-xs whitespace-nowrap"><?= e(number_format($row['percent'], 1)) ?>%</td>
                                    <td><span class="<?= in_array($row['grade'], ['A', 'B', 'C'], true) ? 'badge-success' : ($row['grade'] === 'F' ? 'badge-danger' : 'badge-warning') ?>"><?= e($row['grade']) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php if ($book['manual_components'] === []): ?>
                    <div class="px-6 pt-4 text-xs text-[#52627A] dark:text-[#B8C7DC]">
                        Add a test or class activity above to enter scores that are done outside the system.
                    </div>
                <?php endif; ?>
                <div class="px-6 py-4 border-t border-slate-200 dark:border-[#34445D] flex flex-wrap justify-between items-center gap-3">
                    <p class="text-xs text-[#52627A] dark:text-[#B8C7DC]">Leave a box empty to clear that score. Assignment columns come from published assignment results and are not edited here.</p>
                    <?php if ($book['manual_components'] !== []): ?>
                        <button type="submit" class="btn-primary">Save CA Scores</button>
                    <?php endif; ?>
                </div>
            </form>
        <?php endif; ?>
    </div>
<?php endif; ?>
<?php include APP_ROOT . '/includes/footer.php'; ?>
