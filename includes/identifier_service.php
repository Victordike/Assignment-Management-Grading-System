<?php
declare(strict_types=1);

/**
 * Configurable Institutional Identifier Service (SRS Section 5).
 * NEVER hard-codes FPOG/REG/PF/XXX or ND2025/1010/XXX or any ND1 format.
 * Reads structured rules from `identifier_formats` and `identifier_format_segments`.
 */

/**
 * Fetch the active identifier format for a category (and optional academic session).
 * @return array<string, mixed>|null
 */
function id_get_active_format(string $category, ?int $academicSessionId = null): ?array
{
    if ($academicSessionId !== null) {
        $stmt = db()->prepare(
            'SELECT * FROM identifier_formats
             WHERE category = ? AND is_active = 1 AND academic_session_id = ?
             ORDER BY effective_from DESC, id DESC LIMIT 1'
        );
        $stmt->execute([$category, $academicSessionId]);
        $row = $stmt->fetch();
        if ($row) {
            return $row;
        }
    }

    // Fallback to global active format for that category (academic_session_id IS NULL)
    $stmt = db()->prepare(
        'SELECT * FROM identifier_formats
         WHERE category = ? AND is_active = 1 AND academic_session_id IS NULL
         ORDER BY effective_from DESC, id DESC LIMIT 1'
    );
    $stmt->execute([$category]);
    $row = $stmt->fetch();
    if ($row) {
        return $row;
    }

    // If a format exists for the category with a session, return null so ND1 remains unconfigured unless explicitly matched
    return null;
}

/**
 * Fetch ordered segments for a format.
 * @return array<int, array<string, mixed>>
 */
function id_get_segments(int $formatId): array
{
    $stmt = db()->prepare(
        'SELECT * FROM identifier_format_segments WHERE format_id = ? ORDER BY sort_order ASC, id ASC'
    );
    $stmt->execute([$formatId]);
    return $stmt->fetchAll();
}

/**
 * Compile template preview and anchored PCRE regex from structured segments.
 * @param array<int, array<string, mixed>> $segments
 * @param array<string, mixed>|null $sessionRow
 * @return array{template:string, regex:string, sample:string, sequence_width:int}
 */
function id_compile_segments(array $segments, ?array $sessionRow = null, int $sampleSequence = 1): array
{
    $templateParts = [];
    $regexParts = [];
    $sampleParts = [];
    $seqWidth = 3;

    foreach ($segments as $seg) {
        $type = (string) ($seg['segment_type'] ?? 'literal');
        $val = trim((string) ($seg['segment_value'] ?? ''));
        $sep = (string) ($seg['separator_after'] ?? '');
        $sessionField = (string) ($seg['session_field'] ?? 'nd2_segment_code');

        if ($type === 'literal' || $type === 'constant') {
            $templateParts[] = $val . $sep;
            $regexParts[] = preg_quote($val, '/') . preg_quote($sep, '/');
            $sampleParts[] = $val . $sep;
        } elseif ($type === 'session_code') {
            $resolved = $val;
            if ($sessionRow !== null && !empty($sessionRow[$sessionField])) {
                $resolved = (string) $sessionRow[$sessionField];
            }
            if ($resolved === '') {
                $resolved = '{SESSION}';
                $templateParts[] = '{SESSION}' . $sep;
                $regexParts[] = '[A-Z0-9\-]+' . preg_quote($sep, '/');
                $sampleParts[] = 'SESSION' . $sep;
            } else {
                $templateParts[] = $resolved . $sep;
                $regexParts[] = preg_quote($resolved, '/') . preg_quote($sep, '/');
                $sampleParts[] = $resolved . $sep;
            }
        } elseif ($type === 'sequence') {
            $w = max(1, min(10, (int) ($seg['sequence_width'] ?? 3)));
            $seqWidth = $w;
            $templateParts[] = "{SEQ:{$w}}" . $sep;
            $regexParts[] = '[0-9]{' . $w . '}' . preg_quote($sep, '/');
            $sampleParts[] = str_pad((string) $sampleSequence, $w, '0', STR_PAD_LEFT) . $sep;
        }
    }

    return [
        'template'       => implode('', $templateParts),
        'regex'          => '^' . implode('', $regexParts) . '$',
        'sample'         => implode('', $sampleParts),
        'sequence_width' => $seqWidth,
    ];
}

/**
 * Validate a manually supplied identifier against the active configured format.
 * Returns null if no format is configured for the category (caller must block or prompt admin).
 * @return array{ok:bool, format_id?:int, error?:string, normalized?:string}
 */
function id_validate_manual(string $category, string $identifier, ?int $academicSessionId = null): array
{
    $format = id_get_active_format($category, $academicSessionId);
    if (!$format) {
        $label = strtoupper($category);
        return [
            'ok'    => false,
            'error' => "No active identifier format is configured for {$label}. An administrator must define and activate the format under Identifier Formats first.",
        ];
    }

    $normalized = strtoupper(trim($identifier));
    $pattern = '/' . $format['regex_pattern'] . '/i';

    if (@preg_match($pattern, '') === false) {
        return [
            'ok'    => false,
            'error' => 'The active identifier format pattern is invalid. Please review it in Identifier Formats.',
        ];
    }

    if (!preg_match($pattern, $normalized)) {
        $sample = id_preview_sample((int) $format['id'], $academicSessionId, (int) $format['sequence_start']);
        return [
            'ok'    => false,
            'error' => "Identifier \"{$normalized}\" does not match the active format ({$format['template_preview']}). Example: {$sample}",
        ];
    }

    return [
        'ok'         => true,
        'format_id'  => (int) $format['id'],
        'normalized' => $normalized,
    ];
}

/**
 * Generate a preview sample string for a stored format.
 */
function id_preview_sample(int $formatId, ?int $academicSessionId = null, int $seq = 1): string
{
    $stmt = db()->prepare('SELECT * FROM identifier_formats WHERE id = ? LIMIT 1');
    $stmt->execute([$formatId]);
    $format = $stmt->fetch();
    if (!$format) {
        return '';
    }
    $segments = id_get_segments($formatId);
    $sessionId = $academicSessionId ?? (!empty($format['academic_session_id']) ? (int) $format['academic_session_id'] : null);
    $sessionRow = null;
    if ($sessionId !== null) {
        $st = db()->prepare('SELECT * FROM academic_sessions WHERE id = ? LIMIT 1');
        $st->execute([$sessionId]);
        $sessionRow = $st->fetch() ?: null;
    }
    $compiled = id_compile_segments($segments, $sessionRow, $seq);
    return $compiled['sample'];
}

/**
 * Concurrency-safe next identifier generator (MUST be called inside an active PDO transaction
 * OR will open its own transaction when none is active).
 * Uses SELECT ... FOR UPDATE on the identifier_formats row and verifies uniqueness against target table.
 *
 * @return array{ok:bool, identifier?:string, format_id?:int, error?:string}
 */
function id_generate_next(string $category, ?int $academicSessionId = null): array
{
    $pdo = db();
    $ownsTx = !$pdo->inTransaction();
    if ($ownsTx) {
        $pdo->beginTransaction();
    }

    try {
        $format = id_get_active_format($category, $academicSessionId);
        if (!$format) {
            if ($ownsTx) {
                $pdo->rollBack();
            }
            $label = strtoupper($category);
            return [
                'ok'    => false,
                'error' => "No active identifier format is configured for {$label}. Configure it first under Identifier Formats.",
            ];
        }

        if ((int) $format['auto_generate'] !== 1) {
            if ($ownsTx) {
                $pdo->rollBack();
            }
            return [
                'ok'    => false,
                'error' => 'Automatic generation is disabled for this identifier format. Please enter the identifier manually.',
            ];
        }

        // Lock format row to prevent concurrent duplicate sequences
        $lock = $pdo->prepare('SELECT * FROM identifier_formats WHERE id = ? FOR UPDATE');
        $lock->execute([(int) $format['id']]);
        $locked = $lock->fetch();
        if (!$locked) {
            if ($ownsTx) {
                $pdo->rollBack();
            }
            return ['ok' => false, 'error' => 'Identifier format record could not be locked.'];
        }

        $segments = id_get_segments((int) $locked['id']);
        $sessionRow = null;
        $targetSessionId = $academicSessionId ?? (!empty($locked['academic_session_id']) ? (int) $locked['academic_session_id'] : null);
        if ($targetSessionId !== null) {
            $st = $pdo->prepare('SELECT * FROM academic_sessions WHERE id = ? LIMIT 1');
            $st->execute([$targetSessionId]);
            $sessionRow = $st->fetch() ?: null;
        }

        $seq = max((int) $locked['sequence_start'], (int) $locked['next_sequence']);
        $maxTries = 1000;
        $candidate = '';

        for ($i = 0; $i < $maxTries; $i++) {
            $compiled = id_compile_segments($segments, $sessionRow, $seq);
            $candidate = strtoupper($compiled['sample']);

            if ($category === ID_CATEGORY_LECTURER) {
                $chk = $pdo->prepare('SELECT 1 FROM lecturers WHERE staff_id = ? LIMIT 1');
            } else {
                $chk = $pdo->prepare('SELECT 1 FROM students WHERE matric_number = ? LIMIT 1');
            }
            $chk->execute([$candidate]);
            if (!$chk->fetchColumn()) {
                break;
            }
            $seq++;
        }

        $pdo->prepare('UPDATE identifier_formats SET next_sequence = ? WHERE id = ?')
            ->execute([$seq + 1, (int) $locked['id']]);

        if ($ownsTx) {
            $pdo->commit();
        }

        return [
            'ok'         => true,
            'identifier' => $candidate,
            'format_id'  => (int) $locked['id'],
        ];
    } catch (Throwable $e) {
        if ($ownsTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'error' => 'Failed to generate identifier: ' . $e->getMessage()];
    }
}
