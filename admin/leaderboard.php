<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/performance_engine.php';
require_admin_login();

$pdo = get_db_connection();

// Distinct faculties (falling back to program where faculty was never set) for the filter dropdown.
$facultyRows = $pdo->query(
    "SELECT DISTINCT COALESCE(faculty, program) AS grouping FROM students WHERE COALESCE(faculty, program) IS NOT NULL ORDER BY grouping"
)->fetchAll();

// Distinct academic years/semesters seen in the data, for the scope filters.
$yearRows = $pdo->query('SELECT DISTINCT academic_year FROM academic_records WHERE academic_year IS NOT NULL ORDER BY academic_year DESC')->fetchAll();
$semesterRows = $pdo->query('SELECT DISTINCT semester FROM academic_records WHERE semester IS NOT NULL ORDER BY semester')->fetchAll();

$faculty = trim($_GET['faculty'] ?? '');
$academicYear = trim($_GET['academic_year'] ?? '');
$semester = trim($_GET['semester'] ?? '');

$isFacultyMode = $faculty !== '';
$results = rank_students($pdo, $isFacultyMode ? $faculty : null, $academicYear ?: null, $semester ?: null);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Leaderboard - <?= htmlspecialchars(APP_NAME) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
<div class="app-sidebar">
  <div class="brand">🛡️ Admin Panel</div>
  <nav class="mt-3">
    <a href="dashboard.php">📊 Dashboard</a>
    <a href="students.php">👥 Manage Students</a>
    <a href="verifications.php">✅ Verification Requests</a>
    <a href="trainings.php">📚 Training Catalog</a>
    <a href="performance_settings.php">⚖️ Performance Settings</a>
    <a href="leaderboard.php" class="active">🏆 Leaderboard</a>
    <a href="../auth/logout.php" class="mt-3 text-danger">🚪 Logout</a>
  </nav>
</div>

<div class="app-main">
  <h3 class="fw-bold mb-2"><?= $isFacultyMode ? 'Faculty-Wise Best Performer' : 'College-Wise Best Student' ?></h3>
  <p class="text-muted">
    <?= $isFacultyMode
        ? 'Ranked within the selected faculty/program.'
        : 'Ranked across the entire college. Select a faculty below to narrow the scope.' ?>
    Scores use the current weights configured in <a href="performance_settings.php">Performance Settings</a>.
  </p>

  <div class="card stat-card p-3 mb-4">
    <form method="GET" class="row g-2 align-items-end">
      <div class="col-md-3">
        <label class="form-label small">Faculty / Program</label>
        <select name="faculty" class="form-select">
          <option value="">All (College-Wide)</option>
          <?php foreach ($facultyRows as $f): ?>
            <option value="<?= htmlspecialchars($f['grouping']) ?>" <?= $faculty === $f['grouping'] ? 'selected' : '' ?>><?= htmlspecialchars($f['grouping']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-3">
        <label class="form-label small">Academic Year</label>
        <select name="academic_year" class="form-select">
          <option value="">All Years</option>
          <?php foreach ($yearRows as $y): ?>
            <option value="<?= htmlspecialchars($y['academic_year']) ?>" <?= $academicYear === $y['academic_year'] ? 'selected' : '' ?>><?= htmlspecialchars($y['academic_year']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-3">
        <label class="form-label small">Semester</label>
        <select name="semester" class="form-select">
          <option value="">All Semesters</option>
          <?php foreach ($semesterRows as $s): ?>
            <option value="<?= htmlspecialchars($s['semester']) ?>" <?= $semester === $s['semester'] ? 'selected' : '' ?>>Semester <?= htmlspecialchars($s['semester']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-3">
        <button type="submit" class="btn btn-primary w-100">Apply Filters</button>
      </div>
    </form>
    
  </div>

  <!-- Top performer cards -->
  <div class="row g-3 mb-4">
    <div class="col-md-4">
      <div class="card stat-card p-3 text-center h-100">
        <div class="text-muted small text-uppercase">🎓 Best Academic Performer</div>
        <?php if ($results['best_academic']): ?>
          <h5 class="fw-bold mt-2 mb-0"><?= htmlspecialchars($results['best_academic']['full_name']) ?></h5>
          <p class="small text-muted"><?= htmlspecialchars($results['best_academic']['student_code']) ?></p>
          <span class="badge bg-primary">Score: <?= $results['best_academic']['academic_score'] ?></span>
        <?php else: ?>
          <p class="text-muted small mt-3">No qualifying students in this scope.</p>
        <?php endif; ?>
      </div>
    </div>
    <div class="col-md-4">
      <div class="card stat-card p-3 text-center h-100">
        <div class="text-muted small text-uppercase">💼 Best Non-Academic Performer</div>
        <?php if ($results['best_nonacademic']): ?>
          <h5 class="fw-bold mt-2 mb-0"><?= htmlspecialchars($results['best_nonacademic']['full_name']) ?></h5>
          <p class="small text-muted"><?= htmlspecialchars($results['best_nonacademic']['student_code']) ?></p>
          <span class="badge bg-success">Score: <?= $results['best_nonacademic']['nonacademic_score'] ?></span>
        <?php else: ?>
          <p class="text-muted small mt-3">No qualifying students in this scope.</p>
        <?php endif; ?>
      </div>
    </div>
    <div class="col-md-4">
      <div class="card stat-card p-3 text-center h-100 border border-warning">
        <div class="text-muted small text-uppercase">🏆 Best Overall Performer</div>
        <?php if ($results['best_overall']): ?>
          <h5 class="fw-bold mt-2 mb-0"><?= htmlspecialchars($results['best_overall']['full_name']) ?></h5>
          <p class="small text-muted"><?= htmlspecialchars($results['best_overall']['student_code']) ?></p>
          <span class="badge bg-warning text-dark">Score: <?= $results['best_overall']['overall_score'] ?></span>
        <?php else: ?>
          <p class="text-muted small mt-3">No qualifying students in this scope.</p>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- Full ranked table -->
  <div class="card stat-card p-3">
    <strong>Full Ranking (<?= count($results['ranked_by_overall']) ?> students)</strong>
    <div class="table-responsive mt-2">
      <table class="table align-middle">
        <thead><tr><th>#</th><th>Student</th><th>Faculty/Program</th><th>Academic</th><th>Non-Academic</th><th>Overall</th></tr></thead>
        <tbody>
        <?php foreach ($results['ranked_by_overall'] as $i => $r): ?>
          <tr class="<?= $i === 0 ? 'table-warning' : '' ?>">
            <td><?= $i + 1 ?></td>
            <td><?= htmlspecialchars($r['full_name']) ?> <span class="text-muted small">(<?= htmlspecialchars($r['student_code']) ?>)</span></td>
            <td><?= htmlspecialchars($r['faculty'] ?? '-') ?></td>
            <td><?= $r['academic_score'] ?></td>
            <td><?= $r['nonacademic_score'] ?></td>
            <td><strong><?= $r['overall_score'] ?></strong></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$results['ranked_by_overall']): ?>
          <tr><td colspan="6" class="text-center text-muted py-4">No students with recorded performance data in this scope yet.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
</body>
</html>
