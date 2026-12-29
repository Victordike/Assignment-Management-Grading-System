<?php
declare(strict_types=1);

/**
 * Continuous Assessment (CA) gradebook service.
 *
 * Overall CA = 40 marks (CA_TOTAL_MARKS). Each lecturer allocates marks to:
 *   - one "Assignments" component (auto-calculated from published results), and
 *   - any number of manual components (tests, class activities, etc.).
 */

/**
 * Convert a CA percentage (0–100) into a letter grade.
 */
function ca_grade_for(float $percent): string
{
    if ($percent >= 70.0) {
        return 'A';
    }
    if ($percent >= 60.0) {
        return 'B';
    }
    if ($percent >= 50.0) {
        return 'C';
    }
    if ($percent >= 45.0) {
        return 'D';
    }
    if ($percent >= 40.0) {
        return 'E';
    }
    return 'F';
}

/**
 * Fetch one active course offering owned by a lecturer.
 * @return array<string, mixed>|null
 */
function ca_offering_get(int $lecturerId, int $lecturerCourseId): ?array
{
    $stmt = db()->prepare(
        'SELECT lc.*, c.code AS course_code, c.title AS course_title, c.level AS course_level,
                c.credit_units, c.semester AS course_semester,
                s.code AS session_code, s.name AS session_name
         FROM lecturer_courses lc
         JOIN courses c ON c.id = lc.course_id
         JOIN academic_sessions s ON s.id = lc.academic_session_id
         WHERE lc.id = ? AND lc.lecturer_id = ? AND lc.status = "active"
         LIMIT 1'
    );
    $stmt->execute([$lecturerCourseId, $lecturerId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * List all active course offerings for a lecturer with student and CA counts.
 * @return array<int, array<string, mixed>>
 */
function ca_offerings_for_lecturer(int $lecturerId): array
{
    $stmt = db()->prepare(
        'SELECT lc.*, c.code AS course_code, c.title AS course_title, c.level AS course_level,
                c.credit_units, s.code AS session_code, s.name AS session_name,
                (SELECT COUNT(*) FROM course_enrollments ce
                  WHERE ce.course_id = lc.course_id AND ce.academic_session_id = lc.academic_session_id
                    AND ce.semester = lc.semester AND ce.status IN ("enrolled", "completed")) AS student_count,
                (SELECT COALESCE(SUM(comp.weight), 0) FROM course_ca_components comp
                  WHERE comp.lecturer_course_id = lc.id) AS allocated_marks,
                (SELECT COUNT(*) FROM course_ca_components comp
                  WHERE comp.lecturer_course_id = lc.id) AS component_count
         FROM lecturer_courses lc
         JOIN courses c ON c.id = lc.course_id
         JOIN academic_sessions s ON s.id = lc.academic_session_id
         WHERE lc.lecturer_id = ? AND lc.status = "active"
         ORDER BY s.start_date DESC, c.code ASC, lc.semester ASC'
    );
    $stmt->execute([$lecturerId]);
    return $stmt->fetchAll();
}

/**
 * CA components for a course offering. Assignments component comes first.
 * @return array<int, array<string, mixed>>
 */
function ca_components(int $lecturerCourseId): array
{
    $stmt = db()->prepare(
        'SELECT * FROM course_ca_components
         WHERE lecturer_course_id = ?
         ORDER BY (component_type = "assignments") DESC, sort_order ASC, id ASC'
    );
    $stmt->execute([$lecturerCourseId]);
    return $stmt->fetchAll();
}

/**
 * Sum of allocated component weights for an offering (optionally excluding one component).
 */
function ca_component_weight_sum(int $lecturerCourseId, ?int $excludeId = null): float
{
    $sql = 'SELECT COALESCE(SUM(weight), 0) FROM course_ca_components WHERE lecturer_course_id = ?';
    $params = [$lecturerCourseId];
    if ($excludeId !== null) {
        $sql .= ' AND id != ?';
        $params[] = $excludeId;
    }
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return round((float) $stmt->fetchColumn(), 2);
}

/**
 * Students enrolled in a course offering (course + session + semester).
 * @return array<int, array<string, mixed>>
 */
function ca_offering_students(int $courseId, int $sessionId, string $semester): array
{
    $stmt = db()->prepare(
        'SELECT s.id, s.matric_number, s.current_level, u.full_name, u.email, ce.status AS enrollment_status
         FROM course_enrollments ce
         JOIN students s ON s.id = ce.student_id
         JOIN users u ON u.id = s.user_id
         WHERE ce.course_id = ? AND ce.academic_session_id = ? AND ce.semester = ?
           AND ce.status IN ("enrolled", "completed")
         ORDER BY s.matric_number ASC'
    );
    $stmt->execute([$courseId, $sessionId, $semester]);
    return $stmt->fetchAll();
}

/**
 * Non-draft assignments for a course offering.
 * @return array<int, array<string, mixed>>
 */
function ca_offering_assignments(int $courseId, int $sessionId): array
{
    $stmt = db()->prepare(
        'SELECT id, title, total_marks, status, deadline_at
         FROM assignments
         WHERE course_id = ? AND academic_session_id = ? AND status != "draft"
         ORDER BY deadline_at ASC, id ASC'
    );
    $stmt->execute([$courseId, $sessionId]);
    return $stmt->fetchAll();
}

/**
 * Build the full component + student CA breakdown for a course offering.
 *
 * Assignment CA score = assignment component weight × (published marks earned ÷ total marks of all assignments).
 * Manual component score = recorded score (0 – component weight).
 * Total CA = assignment CA score + sum of manual scores (out of 40).
 *
 * @param array<string, mixed> $offering Row from ca_offering_get().
 * @return array<string, mixed>
 */
function ca_gradebook(array $offering): array
{
    $lcId = (int) $offering['id'];
    $courseId = (int) $offering['course_id'];
    $sessionId = (int) $offering['academic_session_id'];
    $semester = (string) $offering['semester'];

    $components = ca_components($lcId);
    $assignmentComponent = null;
    $manualComponents = [];
    foreach ($components as $comp) {
        if ($comp['component_type'] === CA_COMPONENT_ASSIGNMENTS && $assignmentComponent === null) {
            $assignmentComponent = $comp;
        } elseif ($comp['component_type'] === CA_COMPONENT_MANUAL) {
            $manualComponents[] = $comp;
        }
    }

    $students = ca_offering_students($courseId, $sessionId, $semester);
    $assignments = ca_offering_assignments($courseId, $sessionId);

    $assignmentMarksTotal = 0.0;
    foreach ($assignments as $a) {
        $assignmentMarksTotal += (float) $a['total_marks'];
    }

    $assignmentScores = [];
    if ($assignments !== []) {
        $aIds = array_map(static fn (array $a): int => (int) $a['id'], $assignments);
        $in = implode(',', array_fill(0, count($aIds), '?'));
        $stmt = db()->prepare(
            "SELECT student_id, assignment_id, total_final_score
             FROM submissions
             WHERE assignment_id IN ({$in}) AND submission_status = 'results_published'"
        );
        $stmt->execute($aIds);
        foreach ($stmt->fetchAll() as $row) {
            $assignmentScores[(int) $row['student_id']][(int) $row['assignment_id']] = (float) ($row['total_final_score'] ?? 0);
        }
    }

    $manualScores = [];
    if ($manualComponents !== []) {
        $cIds = array_map(static fn (array $c): int => (int) $c['id'], $manualComponents);
        $in = implode(',', array_fill(0, count($cIds), '?'));
        $stmt = db()->prepare(
            "SELECT student_id, component_id, score
             FROM course_ca_manual_scores
             WHERE component_id IN ({$in}) AND score IS NOT NULL"
        );
        $stmt->execute($cIds);
        foreach ($stmt->fetchAll() as $row) {
            $manualScores[(int) $row['student_id']][(int) $row['component_id']] = (float) $row['score'];
        }
    }

    $assignmentWeight = $assignmentComponent ? (float) $assignmentComponent['weight'] : 0.0;
    $manualWeightTotal = 0.0;
    foreach ($manualComponents as $mc) {
        $manualWeightTotal += (float) $mc['weight'];
    }

    $rows = [];
    foreach ($students as $st) {
        $sid = (int) $st['id'];

        $earned = 0.0;
        $perAssignment = [];
        foreach ($assignments as $a) {
            $aid = (int) $a['id'];
            $score = $assignmentScores[$sid][$aid] ?? null;
            $perAssignment[$aid] = $score;
            if ($score !== null) {
                $earned += $score;
            }
        }
        $assignmentCa = $assignmentMarksTotal > 0
            ? round($assignmentWeight * ($earned / $assignmentMarksTotal), 2)
            : 0.0;
        $assignmentCa = max(0.0, min($assignmentWeight, $assignmentCa));

        $manualPer = [];
        $manualSum = 0.0;
        foreach ($manualComponents as $mc) {
            $cid = (int) $mc['id'];
            $val = $manualScores[$sid][$cid] ?? null;
            $manualPer[$cid] = $val;
            if ($val !== null) {
                $manualSum += max(0.0, min((float) $mc['weight'], $val));
            }
        }
        $manualSum = round($manualSum, 2);
        $totalCa = round($assignmentCa + $manualSum, 2);
        $percent = CA_TOTAL_MARKS > 0 ? round(($totalCa / CA_TOTAL_MARKS) * 100, 2) : 0.0;

        $rows[] = [
            'student'      => $st,
            'assignments'  => $perAssignment,
            'assignment_ca' => $assignmentCa,
            'manual'       => $manualPer,
            'manual_sum'   => $manualSum,
            'total_ca'     => $totalCa,
            'percent'      => $percent,
            'grade'        => ca_grade_for($percent),
        ];
    }

    return [
        'components'             => $components,
        'assignment_component'   => $assignmentComponent,
        'manual_components'      => $manualComponents,
        'students'               => $rows,
        'assignments'            => $assignments,
        'assignment_marks_total' => $assignmentMarksTotal,
        'assignment_weight'      => $assignmentWeight,
        'manual_weight_total'    => round($manualWeightTotal, 2),
        'allocated_total'        => round($assignmentWeight + $manualWeightTotal, 2),
    ];
}
