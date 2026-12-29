<?php
declare(strict_types=1);
require_once 'identifier_service.php';
/**
 * Bulk CSV Import Service for Lecturers & Students (SRS Section 6).
 * - Never accepts or contains plain-text passwords.
 * - Detects duplicates within the uploaded CSV AND against the database.
 * - Validates identifiers against active configured identifier formats.
 * - Safe re-uploads: skips already-existing records without duplicating.
 */

/**
 * Parse a CSV file into normalized associative rows.
 * @param array<int, string> $expectedHeaders
 * @return array{ok:bool, error?:string, headers?:array<int, string>, rows?:array<int, array<string, string>>}
 */
function csv_parse_file(string $absPath, array $expectedHeaders): array
{
    $fh = fopen($absPath, 'rb');
    if ($fh === false) {
        return ['ok' => false, 'error' => 'Unable to read uploaded CSV file.'];
    }

    $rawHeaders = fgetcsv($fh, 0, ',', '"', '\\');
    if (!is_array($rawHeaders) || $rawHeaders === []) {
        fclose($fh);
        return ['ok' => false, 'error' => 'The CSV file appears to be empty.'];
    }

    // Strip UTF-8 BOM if present
    $rawHeaders[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $rawHeaders[0]) ?? (string) $rawHeaders[0];
    $headers = array_map(static fn ($h) => strtolower(trim((string) $h)), $rawHeaders);

    // Explicitly block any password column (SRS Section 6.5)
    foreach ($headers as $h) {
        if (str_contains($h, 'password') || $h === 'pwd' || $h === 'pass') {
            fclose($fh);
            return ['ok' => false, 'error' => 'CSV files must NOT contain password columns (SRS Section 6.5). Remove the password column and re-upload.'];
        }
    }

    $missing = array_diff($expectedHeaders, $headers);
    if ($missing !== []) {
        fclose($fh);
        return ['ok' => false, 'error' => 'Missing required CSV columns: ' . implode(', ', $missing)];
    }

    $rows = [];
    $lineNo = 1;
    while (($cols = fgetcsv($fh, 0, ',', '"', '\\')) !== false) {
        $lineNo++;
        if ($cols === [null] || count(array_filter($cols, static fn ($c) => trim((string) $c) !== '')) === 0) {
            continue;
        }
        $assoc = ['__row' => (string) $lineNo];
        foreach ($headers as $i => $h) {
            $assoc[$h] = trim((string) ($cols[$i] ?? ''));
        }
        $rows[] = $assoc;
        if (count($rows) > 1000) {
            fclose($fh);
            return ['ok' => false, 'error' => 'A single CSV batch is limited to 1,000 rows.'];
        }
    }
    fclose($fh);

    if ($rows === []) {
        return ['ok' => false, 'error' => 'No data rows were found below the CSV header row.'];
    }

    return ['ok' => true, 'headers' => $headers, 'rows' => $rows];
}

/**
 * Validate lecturer CSV rows without writing users.
 * @param array<int, array<string, string>> $rows
 * @return array{rows:array<int, array<string, mixed>>, counts:array<string, int>}
 */
function csv_validate_lecturers(array $rows): array
{
    $depts = [];
    foreach (db()->query('SELECT id, code, name FROM departments')->fetchAll() as $d) {
        $depts[strtoupper($d['code'])] = (int) $d['id'];
        $depts[strtoupper($d['name'])] = (int) $d['id'];
    }

    $existingEmails = [];
    foreach (db()->query('SELECT LOWER(email) FROM users')->fetchAll(PDO::FETCH_COLUMN) as $em) {
        $existingEmails[$em] = true;
    }
    $existingIds = [];
    foreach (db()->query('SELECT UPPER(staff_id) FROM lecturers')->fetchAll(PDO::FETCH_COLUMN) as $sid) {
        $existingIds[$sid] = true;
    }

    $seenEmails = [];
    $seenIds = [];
    $results = [];
    $counts = ['valid' => 0, 'duplicate' => 0, 'invalid' => 0];

    foreach ($rows as $row) {
        $rowNum = (int) ($row['__row'] ?? 0);
        $staffId = strtoupper(trim($row['staff_id'] ?? ''));
        $fullName = trim($row['full_name'] ?? '');
        $email = strtolower(trim($row['email'] ?? ''));
        $phone = trim($row['phone'] ?? '');
        $deptKey = strtoupper(trim($row['department_code'] ?? ''));

        $reasons = [];
        $outcome = 'valid';

        if ($staffId === '' || $fullName === '' || $email === '' || $deptKey === '') {
            $outcome = 'invalid';
            $reasons[] = 'Missing required field (staff_id, full_name, email, or department_code).';
        }
        if ($email !== '' && !v_email($email)) {
            $outcome = 'invalid';
            $reasons[] = 'Invalid email address.';
        }
        if ($phone !== '' && !v_phone($phone)) {
            $outcome = 'invalid';
            $reasons[] = 'Invalid phone number format.';
        }
        $deptId = $depts[$deptKey] ?? null;
        if ($deptKey !== '' && $deptId === null) {
            $outcome = 'invalid';
            $reasons[] = "Unknown department \"{$deptKey}\".";
        }
        $formatId = null;
        if ($staffId !== '') {
            $val = id_validate_manual(ID_CATEGORY_LECTURER, $staffId);
            if (!$val['ok']) {
                $outcome = 'invalid';
                $reasons[] = $val['error'] ?? 'Invalid staff ID format.';
            } else {
                $formatId = $val['format_id'] ?? null;
            }
        }

        if ($outcome === 'valid') {
            if (isset($seenEmails[$email]) || isset($existingEmails[$email])) {
                $outcome = 'duplicate';
                $reasons[] = isset($seenEmails[$email]) ? 'Duplicate email within uploaded CSV.' : 'Email already exists in system.';
            } elseif (isset($seenIds[$staffId]) || isset($existingIds[$staffId])) {
                $outcome = 'duplicate';
                $reasons[] = isset($seenIds[$staffId]) ? 'Duplicate staff ID within uploaded CSV.' : 'Staff ID already exists in system.';
            }
        }

        if ($email !== '') {
            $seenEmails[$email] = true;
        }
        if ($staffId !== '') {
            $seenIds[$staffId] = true;
        }
        $counts[$outcome]++;

        $results[] = [
            'row_number' => $rowNum,
            'identifier' => $staffId,
            'full_name'  => $fullName,
            'email'      => $email,
            'phone'      => $phone,
            'dept_code'  => $deptKey,
            'dept_id'    => $deptId,
            'format_id'  => $formatId,
            'outcome'    => $outcome,
            'reason'     => implode(' ', $reasons),
        ];
    }

    return ['rows' => $results, 'counts' => $counts];
}

/**
 * Validate student CSV rows without writing users.
 * @param array<int, array<string, string>> $rows
 * @return array{rows:array<int, array<string, mixed>>, counts:array<string, int>}
 */
function csv_validate_students(array $rows): array
{
    $depts = [];
    foreach (db()->query('SELECT id, code, name FROM departments')->fetchAll() as $d) {
        $depts[strtoupper($d['code'])] = (int) $d['id'];
        $depts[strtoupper($d['name'])] = (int) $d['id'];
    }
    $progs = [];
    foreach (db()->query('SELECT id, code, department_id FROM programmes')->fetchAll() as $p) {
        $progs[strtoupper($p['code'])] = $p;
    }
    $sessions = [];
    foreach (db()->query('SELECT id, code FROM academic_sessions')->fetchAll() as $s) {
        $sessions[strtoupper($s['code'])] = (int) $s['id'];
    }

    $existingEmails = [];
    foreach (db()->query('SELECT LOWER(email) FROM users')->fetchAll(PDO::FETCH_COLUMN) as $em) {
        $existingEmails[$em] = true;
    }
    $existingMatrics = [];
    foreach (db()->query('SELECT UPPER(matric_number) FROM students')->fetchAll(PDO::FETCH_COLUMN) as $m) {
        $existingMatrics[$m] = true;
    }

    $seenEmails = [];
    $seenMatrics = [];
    $results = [];
    $counts = ['valid' => 0, 'duplicate' => 0, 'invalid' => 0];
    $validStatuses = ['active', 'graduated', 'deferred', 'withdrawn', 'suspended'];

    foreach ($rows as $row) {
        $rowNum = (int) ($row['__row'] ?? 0);
        $matric = strtoupper(trim($row['matric_number'] ?? ''));
        $fullName = trim($row['full_name'] ?? '');
        $email = strtolower(trim($row['email'] ?? ''));
        $phone = trim($row['phone'] ?? '');
        $deptKey = strtoupper(trim($row['department_code'] ?? ''));
        $progKey = strtoupper(trim($row['programme_code'] ?? ''));
        $level = strtoupper(trim($row['level'] ?? ''));
        $sessKey = strtoupper(trim($row['academic_session'] ?? ''));
        $status = strtolower(trim($row['status'] ?? 'active'));
        if ($status === '') {
            $status = 'active';
        }

        $reasons = [];
        $outcome = 'valid';

        if ($matric === '' || $fullName === '' || $email === '' || $deptKey === '' || $progKey === '' || $level === '' || $sessKey === '') {
            $outcome = 'invalid';
            $reasons[] = 'Missing required field.';
        }
        if ($email !== '' && !v_email($email)) {
            $outcome = 'invalid';
            $reasons[] = 'Invalid email address.';
        }
        if (!in_array($level, ALL_LEVELS, true)) {
            $outcome = 'invalid';
            $reasons[] = 'Level must be ND1 or ND2.';
        }
        if (!in_array($status, $validStatuses, true)) {
            $outcome = 'invalid';
            $reasons[] = "Invalid student status \"{$status}\".";
        }
        $deptId = $depts[$deptKey] ?? null;
        if ($deptKey !== '' && $deptId === null) {
            $outcome = 'invalid';
            $reasons[] = "Unknown department \"{$deptKey}\".";
        }
        $progRow = $progs[$progKey] ?? null;
        if ($progKey !== '' && $progRow === null) {
            $outcome = 'invalid';
            $reasons[] = "Unknown programme \"{$progKey}\".";
        }
        $sessionId = $sessions[$sessKey] ?? null;
        if ($sessKey !== '' && $sessionId === null) {
            $outcome = 'invalid';
            $reasons[] = "Unknown academic session \"{$sessKey}\".";
        }

        $formatId = null;
        if ($matric !== '' && in_array($level, ALL_LEVELS, true)) {
            $category = $level === LEVEL_ND1 ? ID_CATEGORY_ND1 : ID_CATEGORY_ND2;
            $val = id_validate_manual($category, $matric, $sessionId);
            if (!$val['ok']) {
                $outcome = 'invalid';
                $reasons[] = $val['error'] ?? 'Invalid matriculation number format.';
            } else {
                $formatId = $val['format_id'] ?? null;
            }
        }

        if ($outcome === 'valid') {
            if (isset($seenEmails[$email]) || isset($existingEmails[$email])) {
                $outcome = 'duplicate';
                $reasons[] = isset($seenEmails[$email]) ? 'Duplicate email within uploaded CSV.' : 'Email already exists in system.';
            } elseif (isset($seenMatrics[$matric]) || isset($existingMatrics[$matric])) {
                $outcome = 'duplicate';
                $reasons[] = isset($seenMatrics[$matric]) ? 'Duplicate matriculation number within CSV.' : 'Matriculation number already exists.';
            }
        }

        if ($email !== '') {
            $seenEmails[$email] = true;
        }
        if ($matric !== '') {
            $seenMatrics[$matric] = true;
        }
        $counts[$outcome]++;

        $results[] = [
            'row_number' => $rowNum,
            'identifier' => $matric,
            'full_name'  => $fullName,
            'email'      => $email,
            'phone'      => $phone,
            'dept_code'  => $deptKey,
            'dept_id'    => $deptId,
            'prog_code'  => $progKey,
            'prog_id'    => $progRow ? (int) $progRow['id'] : null,
            'level'      => $level,
            'session'    => $sessKey,
            'session_id' => $sessionId,
            'status'     => $status,
            'format_id'  => $formatId,
            'outcome'    => $outcome,
            'reason'     => implode(' ', $reasons),
        ];
    }

    return ['rows' => $results, 'counts' => $counts];
}
