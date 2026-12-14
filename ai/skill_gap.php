<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/ai_client.php';
require_student_login();

$pdo = get_db_connection();
$studentId = (int) $_SESSION['student_id'];

$student = $pdo->prepare('SELECT full_name, career_interest FROM students WHERE student_id = ?');
$student->execute([$studentId]);
$student = $student->fetch();

$serviceDown = false;
$runError = '';
$justRan = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'run_analysis') {
    verify_csrf();

    if (empty($student['career_interest'])) {
        $runError = 'Please set a career interest in your profile first, so the analysis has something to compare your skills against.';
    } else {
        $skillsStmt = $pdo->prepare(
            'SELECT sk.skill_name FROM student_skills ss JOIN skills sk ON sk.skill_id = ss.skill_id WHERE ss.student_id = ?'
        );
        $skillsStmt->execute([$studentId]);
        $currentSkills = array_column($skillsStmt->fetchAll(), 'skill_name');

        $gapResult = ai_skill_gap($currentSkills, $student['career_interest']);
        $recResult = ai_recommendations($currentSkills, $student['career_interest']);

        if ($gapResult === null || $recResult === null) {
            $serviceDown = true;
            $runError = 'The AI service is currently unavailable. Please try again in a moment.';
        } else {
            $ins = $pdo->prepare(
                'INSERT INTO ai_skill_analysis (student_id, strengths, skill_gaps, summary) VALUES (?, ?, ?, ?)'
            );
            $ins->execute([
                $studentId,
                json_encode($gapResult['strengths']),
                json_encode($gapResult['gaps']),
                $gapResult['summary'],
            ]);

            // Replace previous recommendations with the fresh set.
            $pdo->prepare('DELETE FROM skill_recommendations WHERE student_id = ?')->execute([$studentId]);
            $insRec = $pdo->prepare(
                'INSERT INTO skill_recommendations (student_id, skill_name, reason, priority, learning_direction) VALUES (?, ?, ?, ?, ?)'
            );
            foreach ($recResult['recommendations'] as $rec) {
                $insRec->execute([$studentId, $rec['skill_name'], $rec['reason'], $rec['priority'], $rec['learning_direction']]);
            }

            log_activity((int) $_SESSION['user_id'], 'ai_skill_analysis_run');
            notify((int) $_SESSION['user_id'], 'New AI Recommendations Available',
                'Your skill-gap analysis and recommendations have been updated.', 'recommendation');
            $justRan = true;
        }
    }
}

// Always show the most recently saved analysis, whether from just now or a previous run.
$latest = $pdo->prepare('SELECT * FROM ai_skill_analysis WHERE student_id = ? ORDER BY generated_at DESC LIMIT 1');
$latest->execute([$studentId]);
$latest = $latest->fetch();
$strengths = $latest ? json_decode($latest['strengths'], true) : [];
$gaps = $latest ? json_decode($latest['skill_gaps'], true) : [];

$recs = $pdo->prepare('SELECT * FROM skill_recommendations WHERE student_id = ? ORDER BY FIELD(priority, "high","medium","low")');
$recs->execute([$studentId]);
$recs = $recs->fetchAll();

$priorityBadge = ['high' => 'bg-danger', 'medium' => 'bg-warning text-dark', 'low' => 'bg-secondary'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>AI Skill Analysis - <?= htmlspecialchars(APP_NAME) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
<?php include __DIR__ . '/../includes/student_sidebar.php'; ?>

<div class="app-main">
  <div class="d-flex justify-content-between align-items-center mb-4">
    <h3 class="fw-bold mb-0">AI Skill-Gap Analysis</h3>
    <a href="portfolio_suggestions.php" class="btn btn-outline-secondary btn-sm">Portfolio Improvement Suggestions →</a>
  </div>

  <?php if ($justRan): ?><div class="alert alert-success">Analysis complete! Results are below.</div><?php endif; ?>
  <?php if ($runError): ?><div class="alert alert-warning"><?= htmlspecialchars($runError) ?></div><?php endif; ?>

  <div class="card stat-card p-3 mb-4">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <strong>Career Interest:</strong>
        <?= $student['career_interest'] ? htmlspecialchars($student['career_interest']) : '<span class="text-muted">Not set — update it in your Profile</span>' ?>
      </div>
      <form method="POST">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="run_analysis">
        <button type="submit" class="btn btn-primary btn-sm">
          <?= $latest ? 'Re-run Analysis' : 'Run Analysis' ?>
        </button>
      </form>
    </div>
    <p class="small text-muted mt-2 mb-0">
      This is an automated, rule-based analysis meant as a general guide — not guaranteed career
      advice. It compares your listed skills against common skill sets for your stated career
      interest.
    </p>
  </div>

  <?php if (!$latest): ?>
    <div class="card stat-card p-4 text-center text-muted">
      No analysis yet. Make sure you've added some skills and set a career interest, then click "Run Analysis" above.
    </div>
  <?php else: ?>
    <div class="row g-3 mb-4">
      <div class="col-md-6">
        <div class="card stat-card p-3 h-100">
          <strong>✅ Your Strengths</strong>
          <?php if ($strengths): ?>
            <ul class="mt-2 mb-0">
              <?php foreach ($strengths as $s): ?>
                <li><?= htmlspecialchars($s['skill']) ?> <span class="text-muted small">(<?= htmlspecialchars($s['category']) ?>)</span></li>
              <?php endforeach; ?>
            </ul>
          <?php else: ?>
            <p class="small text-muted mt-2 mb-0">No matched strengths found yet for this career interest.</p>
          <?php endif; ?>
        </div>
      </div>
      <div class="col-md-6">
        <div class="card stat-card p-3 h-100">
          <strong>📈 Possible Skill Gaps</strong>
          <?php if ($gaps): ?>
            <ul class="mt-2 mb-0">
              <?php foreach ($gaps as $g): ?>
                <li><?= htmlspecialchars($g['skill']) ?> <span class="badge <?= $priorityBadge[$g['priority']] ?? 'bg-secondary' ?>"><?= ucfirst($g['priority']) ?></span></li>
              <?php endforeach; ?>
            </ul>
          <?php else: ?>
            <p class="small text-muted mt-2 mb-0">No gaps identified — nice work!</p>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <div class="card stat-card p-3 mb-4">
      <strong>Summary</strong>
      <p class="mt-2 mb-0"><?= htmlspecialchars($latest['summary']) ?></p>
      <p class="small text-muted mt-2 mb-0">Generated: <?= htmlspecialchars($latest['generated_at']) ?></p>
    </div>

    <div class="card stat-card p-3">
      <strong>🎯 Recommended Skills to Learn Next</strong>
      <?php if ($recs): ?>
        <div class="table-responsive mt-2">
          <table class="table align-middle">
            <thead><tr><th>Skill</th><th>Priority</th><th>Why</th><th>Suggested Direction</th></tr></thead>
            <tbody>
            <?php foreach ($recs as $r): ?>
              <tr>
                <td><strong><?= htmlspecialchars($r['skill_name']) ?></strong></td>
                <td><span class="badge <?= $priorityBadge[$r['priority']] ?? 'bg-secondary' ?>"><?= ucfirst($r['priority']) ?></span></td>
                <td class="small"><?= htmlspecialchars($r['reason']) ?></td>
                <td class="small"><?= htmlspecialchars($r['learning_direction']) ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php else: ?>
        <p class="small text-muted mt-2 mb-0">No recommendations yet.</p>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</div>
</body>
</html>
