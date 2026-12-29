<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/config/app.php';
require_once APP_ROOT . '/includes/identifier_service.php';

$currentUser = require_role(ROLE_ADMIN);
$sessions = db()->query('SELECT id, code, name, nd2_segment_code, nd1_segment_code FROM academic_sessions ORDER BY is_current DESC, start_date DESC')->fetchAll();

$preCategory = strtolower(v_string($_GET['category'] ?? 'nd1', 20));
if (!in_array($preCategory, ALL_ID_CATEGORIES, true)) {
    $preCategory = ID_CATEGORY_ND1;
}

$errors = [];
$preview = '';

if (is_post()) {
    csrf_require();
    $category = strtolower(v_string($_POST['category'] ?? '', 20));
    $name = v_string($_POST['name'] ?? '', 120);
    $sessionId = v_int($_POST['academic_session_id'] ?? null, 1);
    $seqStart = v_int($_POST['sequence_start'] ?? 1, 0, 999999) ?? 1;
    $effectiveFrom = v_string($_POST['effective_from'] ?? '', 10) ?: null;
    $autoGen = isset($_POST['auto_generate']) ? 1 : 0;
    $activateNow = isset($_POST['is_active']) ? 1 : 0;
    $reason = v_string($_POST['reason'] ?? '', 500);
    $notes = v_string($_POST['notes'] ?? '', 1000);

    $segTypes = $_POST['seg_type'] ?? [];
    $segValues = $_POST['seg_value'] ?? [];
    $segFields = $_POST['seg_session_field'] ?? [];
    $segWidths = $_POST['seg_width'] ?? [];
    $segSeps = $_POST['seg_sep'] ?? [];

    $segments = [];
    $hasSequence = false;
    foreach ($segTypes as $i => $t) {
        $type = (string) $t;
        if (!in_array($type, ['literal', 'session_code', 'constant', 'sequence'], true)) {
            continue;
        }
        $val = trim((string) ($segValues[$i] ?? ''));
        $field = (string) ($segFields[$i] ?? 'nd2_segment_code');
        $width = max(1, min(10, (int) ($segWidths[$i] ?? 3)));
        $sep = (string) ($segSeps[$i] ?? '');
        if ($type === 'sequence') {
            $hasSequence = true;
        }
        if (in_array($type, ['literal', 'constant'], true) && $val === '') {
            continue;
        }
        $segments[] = [
            'segment_type'    => $type,
            'segment_value'   => $type === 'sequence' ? null : $val,
            'session_field'   => $type === 'session_code' ? $field : null,
            'sequence_width'  => $type === 'sequence' ? $width : null,
            'separator_after' => $sep,
        ];
    }

    if (!in_array($category, ALL_ID_CATEGORIES, true)) {
        $errors[] = 'Please choose a valid category (Lecturer, ND1, or ND2).';
    }
    if ($name === '') {
        $errors[] = 'Format name is required.';
    }
    if ($segments === [] || !$hasSequence) {
        $errors[] = 'Define at least one segment including a Sequence segment.';
    }
    if ($reason === '') {
        $errors[] = 'Please record the reason / authority for creating this format.';
    }

    $sessionRow = null;
    if ($sessionId !== null) {
        foreach ($sessions as $s) {
            if ((int) $s['id'] === $sessionId) {
                $sessionRow = $s;
                break;
            }
        }
    }

    if ($errors === []) {
        $compiled = id_compile_segments($segments, $sessionRow, $seqStart);
        $pdo = db();
        $pdo->beginTransaction();
        try {
            if ($activateNow === 1) {
                if ($sessionId === null) {
                    $pdo->prepare('UPDATE identifier_formats SET is_active = 0 WHERE category = ? AND academic_session_id IS NULL')->execute([$category]);
                } else {
                    $pdo->prepare('UPDATE identifier_formats SET is_active = 0 WHERE category = ? AND academic_session_id = ?')->execute([$category, $sessionId]);
                }
            }

            $pdo->prepare(
                'INSERT INTO identifier_formats
                 (category, name, template_preview, regex_pattern, academic_session_id, sequence_width, sequence_start, next_sequence, auto_generate, effective_from, is_active, notes, created_by, updated_by, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $category,
                $name,
                $compiled['template'],
                $compiled['regex'],
                $sessionId,
                $compiled['sequence_width'],
                $seqStart,
                $seqStart,
                $autoGen,
                $effectiveFrom,
                $activateNow,
                $notes,
                (int) $currentUser['id'],
                (int) $currentUser['id'],
                utc_now(),
                utc_now(),
            ]);
            $formatId = (int) $pdo->lastInsertId();

            $insSeg = $pdo->prepare(
                'INSERT INTO identifier_format_segments (format_id, sort_order, segment_type, segment_value, session_field, sequence_width, separator_after)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            foreach ($segments as $idx => $seg) {
                $insSeg->execute([
                    $formatId,
                    $idx + 1,
                    $seg['segment_type'],
                    $seg['segment_value'],
                    $seg['session_field'],
                    $seg['sequence_width'],
                    $seg['separator_after'],
                ]);
            }

            $pdo->prepare(
                'INSERT INTO identifier_format_history (format_id, action, previous_value, new_value, reason, changed_by, changed_at)
                 VALUES (?, "created", NULL, ?, ?, ?, ?)'
            )->execute([
                $formatId,
                json_encode([
                    'category' => $category,
                    'name' => $name,
                    'template' => $compiled['template'],
                    'regex' => $compiled['regex'],
                    'is_active' => $activateNow,
                ]),
                $reason,
                (int) $currentUser['id'],
                utc_now(),
            ]);

            $pdo->commit();
            audit_log('identifier_format_created', 'identifier_format', $formatId, $reason, null, ['template' => $compiled['template']]);
            flash_set('success', "Identifier format created. Sample preview: {$compiled['sample']}");
            redirect('admin/identifier-formats/index.php');
        } catch (Throwable $e) {
            $pdo->rollBack();
            $errors[] = 'Failed to save identifier format: ' . $e->getMessage();
        }
    }
}

$pageTitle = 'Create Identifier Format';
$activeNav = 'id_formats';
include APP_ROOT . '/includes/header.php';
?>
<div class="max-w-4xl">
    <a href="<?= e(url('admin/identifier-formats/index.php')) ?>" class="text-sm text-[#263B60] dark:text-[#D2DCEC] hover:underline mb-4 inline-block">&larr; Back to Identifier Formats</a>

    <?php if ($errors !== []): ?>
        <div class="alert-danger mb-5 space-y-1">
            <?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="post" class="card p-6 sm:p-8 space-y-6" id="format-builder-form">
        <?= csrf_field() ?>
        <div class="grid sm:grid-cols-2 gap-4">
            <div>
                <label for="category" class="form-label">Category *</label>
                <select id="category" name="category" class="form-input" required>
                    <option value="lecturer" <?= $preCategory === 'lecturer' ? 'selected' : '' ?>>Lecturer Staff ID</option>
                    <option value="nd2" <?= $preCategory === 'nd2' ? 'selected' : '' ?>>ND2 Student Matriculation</option>
                    <option value="nd1" <?= $preCategory === 'nd1' ? 'selected' : '' ?>>ND1 Student Matriculation</option>
                </select>
            </div>
            <div>
                <label for="name" class="form-label">Configuration Name *</label>
                <input id="name" name="name" type="text" required placeholder="e.g. Official ND1 Matriculation Format" class="form-input">
            </div>
            <div>
                <label for="academic_session_id" class="form-label">Academic Session Scope</label>
                <select id="academic_session_id" name="academic_session_id" class="form-input">
                    <option value="">All / Global (not session-specific)</option>
                    <?php foreach ($sessions as $s): ?>
                        <option value="<?= (int) $s['id'] ?>"><?= e($s['name']) ?> (<?= e($s['code']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="effective_from" class="form-label">Effective Date</label>
                <input id="effective_from" name="effective_from" type="date" value="<?= e(date('Y-m-d')) ?>" class="form-input">
            </div>
            <div>
                <label for="sequence_start" class="form-label">Starting Sequence Value</label>
                <input id="sequence_start" name="sequence_start" type="number" min="0" value="1" class="form-input">
            </div>
            <div class="flex flex-col justify-end gap-2 pb-1">
                <label class="inline-flex items-center gap-2 text-sm">
                    <input type="checkbox" name="auto_generate" value="1" checked class="rounded border-slate-300">
                    Enable concurrency-safe auto-generation
                </label>
                <label class="inline-flex items-center gap-2 text-sm">
                    <input type="checkbox" name="is_active" value="1" class="rounded border-slate-300">
                    Activate immediately (deactivates previous format for same scope)
                </label>
            </div>
        </div>

        <!-- Dynamic Segment Builder -->
        <div class="border-t border-slate-200 dark:border-[#34445D] pt-5">
            <div class="flex items-center justify-between mb-3">
                <div>
                    <h2 class="font-bold text-base">Identifier Segments</h2>
                    <p class="text-xs text-[#52627A] dark:text-[#B8C7DC]">Combine literal text, session-dependent codes, constants, and a padded numeric sequence.</p>
                </div>
                <button type="button" id="add-segment-btn" class="btn-secondary btn-sm">+ Add Segment</button>
            </div>

            <div id="segments-container" class="space-y-3">
                <div class="segment-row grid grid-cols-12 gap-2 items-end card-muted p-3">
                    <div class="col-span-6 sm:col-span-3">
                        <label class="form-label text-xs">Type</label>
                        <select name="seg_type[]" class="form-input py-2 text-xs seg-type">
                            <option value="literal">Literal</option>
                            <option value="session_code">Session Segment</option>
                            <option value="constant">Constant</option>
                            <option value="sequence">Sequence</option>
                        </select>
                    </div>
                    <div class="col-span-6 sm:col-span-3">
                        <label class="form-label text-xs">Value / Fallback</label>
                        <input name="seg_value[]" type="text" placeholder="e.g. FPOG" class="form-input py-2 text-xs seg-val">
                    </div>
                    <div class="col-span-6 sm:col-span-2">
                        <label class="form-label text-xs">Session Field</label>
                        <select name="seg_session_field[]" class="form-input py-2 text-xs seg-field">
                            <option value="nd2_segment_code">nd2_segment</option>
                            <option value="nd1_segment_code">nd1_segment</option>
                            <option value="code">session_code</option>
                        </select>
                    </div>
                    <div class="col-span-3 sm:col-span-1">
                        <label class="form-label text-xs">Width</label>
                        <input name="seg_width[]" type="number" min="1" max="10" value="3" class="form-input py-2 text-xs seg-width">
                    </div>
                    <div class="col-span-3 sm:col-span-2">
                        <label class="form-label text-xs">Separator After</label>
                        <input name="seg_sep[]" type="text" value="/" maxlength="5" class="form-input py-2 text-xs seg-sep">
                    </div>
                    <div class="col-span-12 sm:col-span-1 text-right">
                        <button type="button" class="remove-seg btn-secondary btn-sm text-[#DC2626]">&times;</button>
                    </div>
                </div>

                <div class="segment-row grid grid-cols-12 gap-2 items-end card-muted p-3">
                    <div class="col-span-6 sm:col-span-3">
                        <label class="form-label text-xs">Type</label>
                        <select name="seg_type[]" class="form-input py-2 text-xs seg-type">
                            <option value="literal">Literal</option>
                            <option value="session_code">Session Segment</option>
                            <option value="constant">Constant</option>
                            <option value="sequence" selected>Sequence</option>
                        </select>
                    </div>
                    <div class="col-span-6 sm:col-span-3">
                        <label class="form-label text-xs">Value / Fallback</label>
                        <input name="seg_value[]" type="text" placeholder="(unused for sequence)" class="form-input py-2 text-xs seg-val">
                    </div>
                    <div class="col-span-6 sm:col-span-2">
                        <label class="form-label text-xs">Session Field</label>
                        <select name="seg_session_field[]" class="form-input py-2 text-xs seg-field">
                            <option value="nd2_segment_code">nd2_segment</option>
                            <option value="nd1_segment_code">nd1_segment</option>
                            <option value="code">session_code</option>
                        </select>
                    </div>
                    <div class="col-span-3 sm:col-span-1">
                        <label class="form-label text-xs">Width</label>
                        <input name="seg_width[]" type="number" min="1" max="10" value="3" class="form-input py-2 text-xs seg-width">
                    </div>
                    <div class="col-span-3 sm:col-span-2">
                        <label class="form-label text-xs">Separator After</label>
                        <input name="seg_sep[]" type="text" value="" maxlength="5" class="form-input py-2 text-xs seg-sep">
                    </div>
                    <div class="col-span-12 sm:col-span-1 text-right">
                        <button type="button" class="remove-seg btn-secondary btn-sm text-[#DC2626]">&times;</button>
                    </div>
                </div>
            </div>

            <div class="mt-4 alert-info flex items-center justify-between gap-4">
                <span class="text-xs font-medium uppercase tracking-wider">Live Sample Preview</span>
                <code id="live-id-preview" class="text-sm font-bold">—</code>
            </div>
        </div>

        <div class="grid sm:grid-cols-2 gap-4 border-t border-slate-200 dark:border-[#34445D] pt-5">
            <div>
                <label for="reason" class="form-label">Change Reason / Official Authority *</label>
                <input id="reason" name="reason" type="text" required placeholder="e.g. Official memo from Registry dated ..." class="form-input">
            </div>
            <div>
                <label for="notes" class="form-label">Notes (Optional)</label>
                <input id="notes" name="notes" type="text" placeholder="Additional guidance for administrators" class="form-input">
            </div>
        </div>

        <div class="flex justify-end gap-3">
            <a href="<?= e(url('admin/identifier-formats/index.php')) ?>" class="btn-secondary">Cancel</a>
            <button type="submit" class="btn-primary">Save Identifier Format</button>
        </div>
    </form>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  var container = document.getElementById('segments-container');
  var addBtn = document.getElementById('add-segment-btn');
  var preview = document.getElementById('live-id-preview');
  var seqStartInput = document.getElementById('sequence_start');

  function updatePreview() {
    var start = Math.max(0, parseInt(seqStartInput.value || '1', 10));
    var out = '';
    container.querySelectorAll('.segment-row').forEach(function (row) {
      var type = row.querySelector('.seg-type').value;
      var val = row.querySelector('.seg-val').value.trim();
      var width = Math.max(1, Math.min(10, parseInt(row.querySelector('.seg-width').value || '3', 10)));
      var sep = row.querySelector('.seg-sep').value;
      if (type === 'sequence') {
        out += String(start).padStart(width, '0') + sep;
      } else if (type === 'session_code') {
        out += (val || 'SESSION') + sep;
      } else {
        out += val + sep;
      }
    });
    preview.textContent = out || '—';
  }

  addBtn.addEventListener('click', function () {
    var first = container.querySelector('.segment-row');
    var clone = first.cloneNode(true);
    clone.querySelector('.seg-val').value = '';
    container.appendChild(clone);
    updatePreview();
  });

  container.addEventListener('click', function (ev) {
    if (ev.target.classList.contains('remove-seg')) {
      if (container.querySelectorAll('.segment-row').length > 1) {
        ev.target.closest('.segment-row').remove();
        updatePreview();
      }
    }
  });
  container.addEventListener('input', updatePreview);
  container.addEventListener('change', updatePreview);
  seqStartInput.addEventListener('input', updatePreview);
  updatePreview();
});
</script>
<?php include APP_ROOT . '/includes/footer.php'; ?>
