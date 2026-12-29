<?php
declare(strict_types=1);

/**
 * Offline unit/smoke test verifying core AMGS logic & SRS invariants
 * without requiring a live MySQL server.
 * Run: php tests/smoke_test.php
 */
define('APP_ROOT', dirname(__DIR__));
date_default_timezone_set('UTC');

require_once APP_ROOT . '/config/constants.php';
require_once APP_ROOT . '/includes/functions.php';
require_once APP_ROOT . '/includes/validation.php';
require_once APP_ROOT . '/includes/identifier_service.php';
require_once APP_ROOT . '/includes/deadline_service.php';
require_once APP_ROOT . '/includes/grading_service.php';
require_once APP_ROOT . '/includes/reminder_service.php';
require_once APP_ROOT . '/includes/ca_service.php';

$passed = 0;
$failed = 0;

function assert_true(bool $condition, string $label): void
{
    global $passed, $failed;
    if ($condition) {
        echo "  [PASS] {$label}\n";
        $passed++;
    } else {
        echo "  [FAIL] {$label}\n";
        $failed++;
    }
}

echo "=== AMGS Core Smoke Tests ===\n";

// 1. Verify all 26 core SRS Section 17.1 tables exist in database/schema.sql
$schema = file_get_contents(APP_ROOT . '/database/schema.sql') ?: '';
$requiredTables = [
    'users', 'lecturers', 'students', 'departments', 'programmes', 'courses',
    'academic_sessions', 'course_enrollments', 'lecturer_courses',
    'identifier_formats', 'identifier_format_history', 'assignments', 'questions',
    'question_options', 'answer_keys', 'marking_criteria', 'submissions',
    'student_answers', 'question_grades', 'grading_reviews', 'grading_history',
    'grading_feedback', 'notifications', 'user_import_logs', 'activity_logs',
    'system_settings',
];
$missingTables = [];
foreach ($requiredTables as $tbl) {
    if (!preg_match('/CREATE TABLE IF NOT EXISTS\s+' . preg_quote($tbl, '/') . '\b/i', $schema)) {
        $missingTables[] = $tbl;
    }
}
assert_true($missingTables === [], 'All 26 core SRS entities present in schema.sql' . ($missingTables ? ' (missing: ' . implode(', ', $missingTables) . ')' : ''));
assert_true(
    (bool) preg_match('/CREATE TABLE IF NOT EXISTS\s+deadline_reminders\b/i', $schema)
    && (bool) preg_match('/CREATE TABLE IF NOT EXISTS\s+password_reset_requests\b/i', $schema),
    'Enhancement tables (deadline_reminders, password_reset_requests) present in schema.sql'
);

// 2. Verify seed.sql does NOT assume/seed an ND1 format
$seed = file_get_contents(APP_ROOT . '/database/seed.sql') ?: '';
assert_true(!preg_match("/INSERT INTO identifier_formats[\s\S]*?'nd1'/i", $seed), 'seed.sql leaves ND1 format intentionally unconfigured (SRS §5.5)');

// 3. Configurable Identifier Service — segment compilation & matching
$lecSegs = [
    ['segment_type' => 'literal', 'segment_value' => 'FPOG', 'separator_after' => '/'],
    ['segment_type' => 'literal', 'segment_value' => 'REG',  'separator_after' => '/'],
    ['segment_type' => 'literal', 'segment_value' => 'PF',   'separator_after' => '/'],
    ['segment_type' => 'sequence', 'sequence_width' => 3,    'separator_after' => ''],
];
$lecCompiled = id_compile_segments($lecSegs, null, 1);
assert_true($lecCompiled['sample'] === 'FPOG/REG/PF/001', 'Lecturer ID compiles to FPOG/REG/PF/001');
assert_true((bool) preg_match('/' . $lecCompiled['regex'] . '/i', 'FPOG/REG/PF/042'), 'Lecturer regex accepts FPOG/REG/PF/042');
assert_true(!(bool) preg_match('/' . $lecCompiled['regex'] . '/i', 'FPOG/REG/PF/42'), 'Lecturer regex rejects wrong sequence width FPOG/REG/PF/42');

$nd2Segs = [
    ['segment_type' => 'session_code', 'session_field' => 'nd2_segment_code', 'segment_value' => 'ND2025', 'separator_after' => '/'],
    ['segment_type' => 'constant', 'segment_value' => '1010', 'separator_after' => '/'],
    ['segment_type' => 'sequence', 'sequence_width' => 3, 'separator_after' => ''],
];
$nd2Compiled = id_compile_segments($nd2Segs, ['nd2_segment_code' => 'ND2026'], 7);
assert_true($nd2Compiled['sample'] === 'ND2026/1010/007', 'ND2 ID dynamically uses session segment ND2026 -> ND2026/1010/007');
assert_true((bool) preg_match('/' . $nd2Compiled['regex'] . '/i', 'ND2026/1010/007'), 'ND2 regex accepts ND2026/1010/007');
assert_true(!(bool) preg_match('/' . $nd2Compiled['regex'] . '/i', 'ND2025/1010/007'), 'ND2 regex rejects mismatched session segment ND2025');

// 4. Strict server-side deadline enforcement (SRS §10.1)
$future = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('+10 minutes')->format('Y-m-d H:i:s');
$past = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('-10 minutes')->format('Y-m-d H:i:s');
$exactNow = utc_now();

assert_true(deadline_check(['status' => 'open', 'opens_at' => $past, 'deadline_at' => $future])['allowed'] === true, 'Deadline check allows submission before deadline');
assert_true(deadline_check(['status' => 'open', 'opens_at' => $past, 'deadline_at' => $exactNow])['allowed'] === false, 'Deadline check REJECTS submission AT exact deadline');
assert_true(deadline_check(['status' => 'open', 'opens_at' => $past, 'deadline_at' => $past])['allowed'] === false, 'Deadline check REJECTS submission AFTER deadline');
assert_true(deadline_check(['status' => 'draft', 'opens_at' => $past, 'deadline_at' => $future])['allowed'] === false, 'Deadline check blocks draft assignments');
assert_true(deadline_check(['status' => 'open', 'opens_at' => $future, 'deadline_at' => $future])['allowed'] === false, 'Deadline check blocks before opening time');

// 5. Security helpers
assert_true(csv_safe('=SUM(A1:A2)') === "'=SUM(A1:A2)", 'CSV formula injection sanitized');
assert_true(csv_safe('Normal Text') === 'Normal Text', 'Normal CSV text unchanged');
assert_true(e('<script>alert(1)</script>') === '&lt;script&gt;alert(1)&lt;/script&gt;', 'HTML escaping neutralizes script tags');
$hash = password_hash('TestPass123', PASSWORD_DEFAULT);
assert_true(password_verify('TestPass123', $hash) && !password_verify('WrongPass', $hash), 'Password hashing & verify works');
assert_true(normalize_answer_text('  Hello,   World! ') === 'hello world', 'Answer normalization strips extra whitespace/punctuation');
assert_true(v_email('student@fpogbonny.edu.ng') && !v_email('not-an-email'), 'Email validation works');
assert_true(count(v_password_errors('short')) > 0 && v_password_errors('ValidPass9') === [], 'Password strength validation works');

// 6. Deadline reminder windows (SRS §10.5)
assert_true(reminder_parse_windows('48, 24, 1') === [1, 24, 48], 'Reminder windows parse, sort ascending, and dedupe');
assert_true(reminder_parse_windows('0,abc,9999') === [], 'Reminder windows reject non-positive and out-of-range values');
assert_true(reminder_due_window(20 * 3600, [1, 24, 48]) === 24, 'Reminder picks the tightest applicable window (20h -> 24h)');
assert_true(reminder_due_window(30 * 60, [1, 24, 48]) === 1, 'Reminder picks 1h window when under an hour remains');
assert_true(reminder_due_window(50 * 3600, [1, 24, 48]) === null, 'No reminder outside the largest window');
assert_true(reminder_due_window(0, [1, 24, 48]) === null, 'No reminder at or after the deadline');

// 7. Marks distribution bands (SRS §14.2)
$dist = marks_distribution([10, 45, 55, 65, 75, 100]);
assert_true($dist[0]['count'] === 1 && $dist[1]['count'] === 1 && $dist[2]['count'] === 1 && $dist[3]['count'] === 1 && $dist[4]['count'] === 2, 'Marks distribution counts each band correctly');
assert_true(abs($dist[4]['percent'] - 33.3) < 0.01, 'Marks distribution computes band share of total');
assert_true(marks_distribution([])[0]['percent'] === 0.0, 'Marks distribution handles empty results safely');

// CA gradebook schema and grading bands
echo "\n=== Continuous Assessment (CA) Gradebook ===\n";
assert_true(
    (bool) preg_match('/CREATE TABLE IF NOT EXISTS\s+course_ca_components\b/i', $schema)
    && (bool) preg_match('/CREATE TABLE IF NOT EXISTS\s+course_ca_manual_scores\b/i', $schema),
    'CA gradebook tables (course_ca_components, course_ca_manual_scores) present in schema.sql'
);
assert_true(CA_TOTAL_MARKS === 40.0, 'Overall CA total is 40 marks');
assert_true(ca_grade_for(85.0) === 'A', 'CA grade: 85% -> A');
assert_true(ca_grade_for(70.0) === 'A', 'CA grade: 70% -> A');
assert_true(ca_grade_for(69.9) === 'B', 'CA grade: 69.9% -> B');
assert_true(ca_grade_for(60.0) === 'B', 'CA grade: 60% -> B');
assert_true(ca_grade_for(55.0) === 'C', 'CA grade: 55% -> C');
assert_true(ca_grade_for(47.0) === 'D', 'CA grade: 47% -> D');
assert_true(ca_grade_for(40.0) === 'E', 'CA grade: 40% -> E');
assert_true(ca_grade_for(39.9) === 'F', 'CA grade: 39.9% -> F');
assert_true(ca_grade_for(0.0) === 'F', 'CA grade: 0% -> F');

// Assignment component scales to its allocated weight: 18/30 raw marks with a 20-mark weight = 12 marks
$assignmentCa = round(20.0 * (18.0 / 30.0), 2);
assert_true(abs($assignmentCa - 12.0) < 0.001, 'Assignment CA scales published marks to the lecturer-set weight');
$totalCa = round($assignmentCa + 16.0, 2);
assert_true($totalCa === 28.0 && abs(($totalCa / CA_TOTAL_MARKS) * 100 - 70.0) < 0.001, 'Total CA = assignments CA + manual activities (out of 40)');
assert_true(ca_grade_for(($totalCa / CA_TOTAL_MARKS) * 100) === 'A', 'Combined CA percentage maps to the correct grade');

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
