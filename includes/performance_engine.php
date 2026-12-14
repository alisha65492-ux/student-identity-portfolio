<?php
/**
 * performance_engine.php
 *
 * Features 6-10: Academic Performance Analysis, Non-Academic Performance
 * Analysis, Overall Performance Score, Faculty-Wise Best Performer, and
 * College-Wide Best Student.
 *
 * HONEST DESIGN NOTE: this is deterministic statistics and weighted
 * arithmetic over real database records - not AI/ML, and not routed
 * through the Python service, because there's no pattern-matching or
 * knowledge-base judgment call involved here, just counting, averaging,
 * and weighting numbers the way a spreadsheet would. Keeping it in PHP
 * also means it's instant and never affected by the AI service being down.
 *
 * KEY ASSUMPTIONS (documented here so they're easy to defend in a viva):
 * 1. GRADE SCALE: `academic_records.grade_gpa` is free text (the spec calls
 *    it "Marks/grade/GPA"). This engine only uses grade_gpa values that are
 *    numeric (is_numeric()) and assumes they're on a 4.0-style scale by
 *    default. If your institution uses percentages, change `max_gpa_scale`
 *    in performance_config to 100 via admin/performance_settings.php.
 *    Non-numeric grades (e.g. "A+", "Distinction") are excluded from the
 *    average rather than guessed at.
 * 2. SEMESTER/YEAR SCOPING FOR NON-ACADEMIC ITEMS: academic_records carry
 *    their own semester/academic_year per record, so academic scoring can
 *    be scoped precisely. Certifications/projects/internships/achievements/
 *    extracurricular/trainings do NOT have a semester field in the schema -
 *    they're scoped to a selected year by matching the calendar year of
 *    their most relevant date field (issue_date, start_date, achievement_date,
 *    activity_date, completion_date). This is a practical approximation,
 *    not an exact semester match, and is called out on-screen wherever a
 *    semester/year scope is used for leaderboards.
 * 3. ONLY VERIFIED RECORDS COUNT for academic records, certifications,
 *    projects, and internships - unverified/rejected claims never
 *    contribute to any score. Achievements/extracurricular/trainings have
 *    no verification workflow (by design, see earlier stages), so they
 *    count as recorded rather than "verified".
 * 4. WEIGHTS ARE NORMALIZED PROPORTIONALLY at calculation time - an admin
 *    typing weights that sum to 90 or 110 still produces a mathematically
 *    valid 0-100 score, since each weight is divided by the sum of its group.
 */

require_once __DIR__ . '/../config/db.php';

/** Returns all performance_config rows as key => numeric value. */
function get_performance_config(PDO $pdo): array
{
    static $cache = null;
    if ($cache !== null) return $cache;

    $rows = $pdo->query('SELECT config_key, config_value FROM performance_config')->fetchAll();
    $cache = [];
    foreach ($rows as $row) {
        $cache[$row['config_key']] = is_numeric($row['config_value']) ? (float) $row['config_value'] : $row['config_value'];
    }
    return $cache;
}

/** Normalizes a set of weights (key => raw weight) so they sum to 1.0. */
function normalize_weights(array $weights): array
{
    $sum = array_sum($weights);
    if ($sum <= 0) {
        // Fall back to equal weighting rather than dividing by zero.
        $n = count($weights);
        return array_fill_keys(array_keys($weights), $n > 0 ? 1 / $n : 0);
    }
    $normalized = [];
    foreach ($weights as $key => $w) {
        $normalized[$key] = $w / $sum;
    }
    return $normalized;
}

/**
 * Academic Performance Analysis (Feature 6).
 * Returns semester-wise SGPA, overall CGPA, subject list, trend, and
 * improvement areas for one student, optionally scoped to a single
 * academic_year and/or semester.
 */
function compute_academic_performance(PDO $pdo, int $studentId, ?string $academicYear = null, ?string $semester = null): array
{
    $config = get_performance_config($pdo);
    $maxScale = $config['max_gpa_scale'] ?? 4.0;
    $threshold = $config['improvement_threshold'] ?? 2.5;

    $sql = "SELECT * FROM academic_records WHERE student_id = ? AND verification_status = 'verified'";
    $params = [$studentId];
    if ($academicYear !== null && $academicYear !== '') {
        $sql .= ' AND academic_year = ?';
        $params[] = $academicYear;
    }
    if ($semester !== null && $semester !== '') {
        $sql .= ' AND semester = ?';
        $params[] = $semester;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $records = $stmt->fetchAll();

    // Only numeric grades feed the average - "A+", "Distinction", etc. are shown
    // in the subject list but excluded from SGPA/CGPA math rather than guessed at.
    $numericRecords = array_values(array_filter($records, fn($r) => is_numeric($r['grade_gpa'])));

    // Semester-wise SGPA: group by (academic_year, semester), average numeric grades.
    $bySemester = [];
    foreach ($numericRecords as $r) {
        $key = trim(($r['academic_year'] ?: '?') . ' - Sem ' . ($r['semester'] ?: '?'));
        $bySemester[$key]['sum'] = ($bySemester[$key]['sum'] ?? 0) + (float) $r['grade_gpa'];
        $bySemester[$key]['count'] = ($bySemester[$key]['count'] ?? 0) + 1;
        $bySemester[$key]['year'] = $r['academic_year'];
        $bySemester[$key]['semester'] = $r['semester'];
    }
    $semesterPoints = [];
    foreach ($bySemester as $label => $data) {
        $semesterPoints[] = [
            'label' => $label,
            'year' => $data['year'],
            'semester' => $data['semester'],
            'sgpa' => round($data['sum'] / $data['count'], 2),
        ];
    }
    // Sort chronologically by year then semester (numeric-aware, falls back to string compare).
    usort($semesterPoints, function ($a, $b) {
        $yearCompare = strnatcmp((string) $a['year'], (string) $b['year']);
        if ($yearCompare !== 0) return $yearCompare;
        return strnatcmp((string) $a['semester'], (string) $b['semester']);
    });

    // Overall CGPA: average of all numeric grades in scope.
    $cgpa = $numericRecords ? round(array_sum(array_column($numericRecords, 'grade_gpa')) / count($numericRecords), 2) : null;

    // Trend: compare the last two semester points, if there are at least two.
    $trend = 'insufficient_data';
    if (count($semesterPoints) >= 2) {
        $last = end($semesterPoints)['sgpa'];
        $prev = $semesterPoints[count($semesterPoints) - 2]['sgpa'];
        if ($last > $prev + 0.05) $trend = 'improving';
        elseif ($last < $prev - 0.05) $trend = 'declining';
        else $trend = 'stable';
    }

    // Improvement areas: any numeric-graded subject below the configured threshold.
    $improvementAreas = [];
    foreach ($numericRecords as $r) {
        if ((float) $r['grade_gpa'] < $threshold) {
            $improvementAreas[] = [
                'subject' => $r['subject'] ?: $r['degree_program'],
                'grade' => $r['grade_gpa'],
                'semester' => $r['semester'],
                'academic_year' => $r['academic_year'],
            ];
        }
    }

    // 0-100 score for use in the Overall Performance Score.
    $academicScore = $cgpa !== null ? min(100, round(($cgpa / $maxScale) * 100, 1)) : 0;

    return [
        'records' => $records,
        'semester_points' => $semesterPoints,
        'cgpa' => $cgpa,
        'trend' => $trend,
        'improvement_areas' => $improvementAreas,
        'score_0_100' => $academicScore,
        'max_gpa_scale' => $maxScale,
        'improvement_threshold' => $threshold,
    ];
}

/**
 * Non-Academic Performance Analysis (Feature 7).
 * Counts verified certifications/projects/internships plus self-reported
 * achievements/extracurricular/trainings, normalizes each category against
 * its admin-configured cap, and combines them using admin-configured
 * sub-weights. Optionally scoped to a calendar year (see class doc-comment
 * for why this is year-based rather than semester-based).
 */
function compute_nonacademic_performance(PDO $pdo, int $studentId, ?string $year = null): array
{
    $config = get_performance_config($pdo);

    $yearFilter = fn(string $dateCol) => $year ? " AND YEAR($dateCol) = " . (int) $year : '';

    $certCount = (int) $pdo->query(
        "SELECT COUNT(*) FROM certifications WHERE student_id = $studentId AND verification_status='verified'" . $yearFilter('issue_date')
    )->fetchColumn();
    $projectCount = (int) $pdo->query(
        "SELECT COUNT(*) FROM projects WHERE student_id = $studentId AND verification_status='verified'" . $yearFilter('start_date')
    )->fetchColumn();
    $internshipCount = (int) $pdo->query(
        "SELECT COUNT(*) FROM internships WHERE student_id = $studentId AND verification_status='verified'" . $yearFilter('start_date')
    )->fetchColumn();
    $trainingCount = (int) $pdo->query(
        "SELECT COUNT(*) FROM student_trainings WHERE student_id = $studentId" . $yearFilter('completion_date')
    )->fetchColumn();
    $achievementCount = (int) $pdo->query(
        "SELECT COUNT(*) FROM achievements WHERE student_id = $studentId" . $yearFilter('achievement_date')
    )->fetchColumn();
    $extracurricularCount = (int) $pdo->query(
        "SELECT COUNT(*) FROM extracurricular_activities WHERE student_id = $studentId" . $yearFilter('activity_date')
    )->fetchColumn();

    $categories = [
        'certifications' => ['count' => $certCount, 'cap' => $config['cap_certifications'] ?? 5, 'weight' => $config['weight_certifications'] ?? 20, 'label' => 'Certifications'],
        'projects' => ['count' => $projectCount, 'cap' => $config['cap_projects'] ?? 5, 'weight' => $config['weight_projects'] ?? 25, 'label' => 'Projects'],
        'internships' => ['count' => $internshipCount, 'cap' => $config['cap_internships'] ?? 3, 'weight' => $config['weight_internships'] ?? 25, 'label' => 'Internships'],
        'trainings' => ['count' => $trainingCount, 'cap' => $config['cap_trainings'] ?? 5, 'weight' => $config['weight_trainings'] ?? 10, 'label' => 'Trainings Completed'],
        'achievements' => ['count' => $achievementCount, 'cap' => $config['cap_achievements'] ?? 5, 'weight' => $config['weight_achievements'] ?? 10, 'label' => 'Achievements'],
        'extracurricular' => ['count' => $extracurricularCount, 'cap' => $config['cap_extracurricular'] ?? 5, 'weight' => $config['weight_extracurricular'] ?? 10, 'label' => 'Extracurricular Activities'],
    ];

    $rawWeights = array_combine(array_keys($categories), array_column($categories, 'weight'));
    $normalizedWeights = normalize_weights($rawWeights);

    $weightedTotal = 0;
    foreach ($categories as $key => &$cat) {
        $cat['normalized_score'] = $cat['cap'] > 0 ? min(100, round(($cat['count'] / $cat['cap']) * 100, 1)) : 0;
        $cat['weight_used'] = round($normalizedWeights[$key] * 100, 1); // as a percentage, for display
        $weightedTotal += $cat['normalized_score'] * $normalizedWeights[$key];
    }
    unset($cat);

    return [
        'categories' => $categories,
        'score_0_100' => round($weightedTotal, 1),
    ];
}

/**
 * Overall Performance Score (Feature 8).
 * Combines academic + non-academic using admin-configured top-level
 * weights. Deliberately never returns CGPA alone - see spec: "Do not use
 * CGPA alone."
 */
function compute_overall_performance(PDO $pdo, int $studentId, ?string $academicYear = null, ?string $semester = null): array
{
    $config = get_performance_config($pdo);
    $academic = compute_academic_performance($pdo, $studentId, $academicYear, $semester);
    $nonacademic = compute_nonacademic_performance($pdo, $studentId, $academicYear);

    $topWeights = normalize_weights([
        'academic' => $config['weight_academic'] ?? 60,
        'nonacademic' => $config['weight_nonacademic'] ?? 40,
    ]);

    $overallScore = round(
        $academic['score_0_100'] * $topWeights['academic'] + $nonacademic['score_0_100'] * $topWeights['nonacademic'],
        1
    );

    return [
        'academic' => $academic,
        'nonacademic' => $nonacademic,
        'overall_score' => $overallScore,
        'weight_academic_pct' => round($topWeights['academic'] * 100, 1),
        'weight_nonacademic_pct' => round($topWeights['nonacademic'] * 100, 1),
    ];
}

/**
 * Ranks a group of students (by faculty, or the whole college if $faculty is
 * null) for a given academic_year/semester scope, returning the ranked list
 * plus the top performer in each of the three categories.
 * Used by both Feature 9 (Faculty-Wise) and Feature 10 (College-Wide) -
 * the only difference between the two features is whether $faculty is set.
 */
function rank_students(PDO $pdo, ?string $faculty, ?string $academicYear, ?string $semester): array
{
    $sql = 'SELECT student_id, full_name, student_code, faculty, program FROM students WHERE 1=1';
    $params = [];
    if ($faculty !== null && $faculty !== '') {
        $sql .= ' AND (faculty = ? OR (faculty IS NULL AND program = ?))'; // falls back to `program` if faculty was never set
        $params[] = $faculty;
        $params[] = $faculty;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $students = $stmt->fetchAll();

    $results = [];
    foreach ($students as $s) {
        $perf = compute_overall_performance($pdo, (int) $s['student_id'], $academicYear, $semester);
        // Skip students with genuinely no data in scope, so an empty profile
        // can't "win" a leaderboard by default.
        if ($perf['academic']['score_0_100'] == 0 && $perf['nonacademic']['score_0_100'] == 0) {
            continue;
        }
        $results[] = [
            'student_id' => $s['student_id'],
            'full_name' => $s['full_name'],
            'student_code' => $s['student_code'],
            'faculty' => $s['faculty'] ?: $s['program'],
            'academic_score' => $perf['academic']['score_0_100'],
            'nonacademic_score' => $perf['nonacademic']['score_0_100'],
            'overall_score' => $perf['overall_score'],
        ];
    }

    $byOverall = $results;
    usort($byOverall, fn($a, $b) => $b['overall_score'] <=> $a['overall_score']);
    $byAcademic = $results;
    usort($byAcademic, fn($a, $b) => $b['academic_score'] <=> $a['academic_score']);
    $byNonacademic = $results;
    usort($byNonacademic, fn($a, $b) => $b['nonacademic_score'] <=> $a['nonacademic_score']);

    return [
        'ranked_by_overall' => $byOverall,
        'best_academic' => $byAcademic[0] ?? null,
        'best_nonacademic' => $byNonacademic[0] ?? null,
        'best_overall' => $byOverall[0] ?? null,
    ];
}
