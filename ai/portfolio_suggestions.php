<?php
/**
 * Portfolio Improvement Suggestions (Section 20 of the spec).
 *
 * DESIGN NOTE: unlike skill-gap analysis, this feature is implemented entirely
 * in PHP as straightforward completeness checks against the student's own
 * database records. It doesn't call the Python AI service at all - so even if
 * that service is completely down, this feature keeps working. This is a
 * deliberate resilience choice worth mentioning in a viva.
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/security.php';
require_student_login();

$pdo = get_db_connection();
$studentId = (int) $_SESSION['student_id'];

$student = $pdo->prepare('SELECT * FROM students WHERE student_id = ?');
$student->execute([$studentId]);
$student = $student->fetch();

$skillCountStmt = $pdo->prepare('SELECT COUNT(*) FROM student_skills WHERE student_id = ?');
$skillCountStmt->execute([$studentId]);
$skillCount = (int) $skillCountStmt->fetchColumn();

$certCountStmt = $pdo->prepare('SELECT COUNT(*) FROM certifications WHERE student_id = ?');
$certCountStmt->execute([$studentId]);
$certCount = (int) $certCountStmt->fetchColumn();

$internCountStmt = $pdo->prepare('SELECT COUNT(*) FROM internships WHERE student_id = ?');
$internCountStmt->execute([$studentId]);
$internCount = (int) $internCountStmt->fetchColumn();

$projectsStmt = $pdo->prepare('SELECT * FROM projects WHERE student_id = ?');
$projectsStmt->execute([$studentId]);
$projects = $projectsStmt->fetchAll();

$achievementsStmt = $pdo->prepare('SELECT * FROM achievements WHERE student_id = ?');
$achievementsStmt->execute([$studentId]);
$achievements = $achievementsStmt->fetchAll();

// --- Build the checklist ---
$checklist = [];

// Profile summary
$checklist[] = [
    'ok' => !empty($student['bio']) && strlen($student['bio']) >= 50,
    'label' => 'Profile summary',
    'detail' => (!empty($student['bio']) && strlen($student['bio']) >= 50)
        ? 'Your bio gives visitors a solid introduction.'
        : 'Your bio is missing or very short. A 2-3 sentence summary helps visitors understand who you are at a glance.',
];

// Career interest set (needed for AI skill-gap too)
$checklist[] = [
    'ok' => !empty($student['career_interest']),
    'label' => 'Career interest',
    'detail' => !empty($student['career_interest'])
        ? 'Career interest is set — this also powers your AI skill-gap analysis.'
        : 'Add a career interest in your profile so employers (and the AI analysis) understand your direction.',
];

// Skills count
$checklist[] = [
    'ok' => $skillCount >= 3,
    'label' => 'Technical & soft skills',
    'detail' => $skillCount >= 3
        ? "You've listed $skillCount skills — good coverage."
        : "You've only listed $skillCount skill(s). Add a few more technical and soft skills to strengthen your profile.",
];

// Certifications count
$checklist[] = [
    'ok' => $certCount >= 1,
    'label' => 'Certifications',
    'detail' => $certCount >= 1
        ? "You have $certCount certification(s) on file."
        : 'No certifications added yet. Even one relevant certificate can strengthen your credibility.',
];

// Internships
$checklist[] = [
    'ok' => $internCount >= 1,
    'label' => 'Internship experience',
    'detail' => $internCount >= 1
        ? "You have $internCount internship(s) recorded."
        : 'No internships recorded. If you have any work or volunteer experience, add it — it strengthens your portfolio significantly.',
];

// Projects: presence
$checklist[] = [
    'ok' => count($projects) >= 1,
    'label' => 'Projects',
    'detail' => count($projects) >= 1
        ? 'You have at least one project — the most important section for most portfolios.' 
        : 'No projects added. Projects are usually the single most persuasive part of a student portfolio.',
];

// Projects: quality checks (description, technologies, links)
$projectsMissingDescription = array_filter($projects, fn($p) => empty($p['description']));
$projectsMissingTech = array_filter($projects, fn($p) => empty($p['technologies_used']));
$projectsMissingLinks = array_filter($projects, fn($p) => empty($p['github_url']) && empty($p['demo_url']));

if ($projects) {
    $checklist[] = [
        'ok' => count($projectsMissingDescription) === 0,
        'label' => 'Project descriptions',
        'detail' => count($projectsMissingDescription) === 0
            ? 'All your projects have descriptions.'
            : count($projectsMissingDescription) . ' of your ' . count($projects) . ' project(s) are missing a description.',
    ];
    $checklist[] = [
        'ok' => count($projectsMissingTech) === 0,
        'label' => 'Project technologies listed',
        'detail' => count($projectsMissingTech) === 0
            ? 'All your projects list the technologies used.'
            : count($projectsMissingTech) . ' project(s) don\'t list any technologies — this helps visitors quickly see your stack.',
    ];
    $checklist[] = [
        'ok' => count($projectsMissingLinks) === 0,
        'label' => 'Project links (GitHub/demo)',
        'detail' => count($projectsMissingLinks) === 0
            ? 'All your projects have at least a GitHub or demo link.'
            : count($projectsMissingLinks) . ' project(s) have no GitHub or demo link — add one so visitors can see your work directly.',
    ];
}

// Achievements: description completeness
if ($achievements) {
    $achievementsMissingDesc = array_filter($achievements, fn($a) => empty($a['description']));
    $checklist[] = [
        'ok' => count($achievementsMissingDesc) === 0,
        'label' => 'Achievement details',
        'detail' => count($achievementsMissingDesc) === 0
            ? 'Your achievements all have descriptions.'
            : count($achievementsMissingDesc) . ' achievement(s) are missing a description — a short sentence of context goes a long way.',
    ];
}

// Profile photo
$checklist[] = [
    'ok' => !empty($student['profile_photo']),
    'label' => 'Profile photo',
    'detail' => !empty($student['profile_photo'])
        ? 'Profile photo uploaded.'
        : 'No profile photo uploaded. A photo makes your portfolio feel more personal and trustworthy.',
];

$doneCount = count(array_filter($checklist, fn($c) => $c['ok']));
$totalCount = count($checklist);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Portfolio Suggestions - <?= htmlspecialchars(APP_NAME) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
<?php include __DIR__ . '/../includes/student_sidebar.php'; ?>

<div class="app-main">
  <div class="d-flex justify-content-between align-items-center mb-4">
    <h3 class="fw-bold mb-0">Portfolio Improvement Suggestions</h3>
    <a href="skill_gap.php" class="btn btn-outline-secondary btn-sm">← AI Skill Analysis</a>
  </div>

  <div class="card stat-card p-3 mb-4">
    <div class="d-flex justify-content-between align-items-center">
      <strong>Portfolio Checklist</strong>
      <span class="badge bg-primary"><?= $doneCount ?> / <?= $totalCount ?> complete</span>
    </div>
    <div class="progress mt-2" style="height:8px;">
      <div class="progress-bar" style="width: <?= $totalCount ? round($doneCount / $totalCount * 100) : 0 ?>%"></div>
    </div>
    <p class="small text-muted mt-2 mb-0">
      This checklist runs entirely on your own data — it works even if the AI skill-analysis
      service is offline. Each item is a suggestion, not a requirement.
    </p>
  </div>

  <div class="card stat-card p-3">
    <ul class="list-group list-group-flush">
      <?php foreach ($checklist as $item): ?>
        <li class="list-group-item d-flex align-items-start gap-2">
          <span><?= $item['ok'] ? '✅' : '⬜' ?></span>
          <div>
            <strong><?= htmlspecialchars($item['label']) ?></strong>
            <div class="small text-muted"><?= htmlspecialchars($item['detail']) ?></div>
          </div>
        </li>
      <?php endforeach; ?>
    </ul>
  </div>
</div>
</body>
</html>
