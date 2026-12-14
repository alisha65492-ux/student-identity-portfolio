<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/security.php';
require_admin_login();

$pdo = get_db_connection();

$totalStudents   = (int) $pdo->query('SELECT COUNT(*) FROM students')->fetchColumn();
$verifiedRecords = (int) $pdo->query("
    SELECT COUNT(*) FROM (
      SELECT verification_status FROM academic_records WHERE verification_status='verified'
      UNION ALL SELECT verification_status FROM certifications WHERE verification_status='verified'
      UNION ALL SELECT verification_status FROM projects WHERE verification_status='verified'
      UNION ALL SELECT verification_status FROM internships WHERE verification_status='verified'
    ) t")->fetchColumn();
$pendingRecords = (int) $pdo->query("
    SELECT COUNT(*) FROM (
      SELECT verification_status FROM academic_records WHERE verification_status='pending'
      UNION ALL SELECT verification_status FROM certifications WHERE verification_status='pending'
      UNION ALL SELECT verification_status FROM projects WHERE verification_status='pending'
      UNION ALL SELECT verification_status FROM internships WHERE verification_status='pending'
    ) t")->fetchColumn();
$rejectedRecords = (int) $pdo->query("
    SELECT COUNT(*) FROM (
      SELECT verification_status FROM academic_records WHERE verification_status='rejected'
      UNION ALL SELECT verification_status FROM certifications WHERE verification_status='rejected'
      UNION ALL SELECT verification_status FROM projects WHERE verification_status='rejected'
      UNION ALL SELECT verification_status FROM internships WHERE verification_status='rejected'
    ) t")->fetchColumn();
$totalProjects = (int) $pdo->query('SELECT COUNT(*) FROM projects')->fetchColumn();
$totalCerts    = (int) $pdo->query('SELECT COUNT(*) FROM certifications')->fetchColumn();
$totalInternships = (int) $pdo->query('SELECT COUNT(*) FROM internships')->fetchColumn();

$recentStudents = $pdo->query('SELECT full_name, student_code, created_at FROM students ORDER BY created_at DESC LIMIT 5')->fetchAll();

$recentRequests = $pdo->query("
    SELECT 'Academic Record' AS type, ar.institution AS label, s.full_name, ar.created_at, ar.verification_status
    FROM academic_records ar JOIN students s ON s.student_id = ar.student_id
    WHERE ar.verification_status = 'pending'
    UNION ALL
    SELECT 'Certification', c.certificate_name, s.full_name, c.created_at, c.verification_status
    FROM certifications c JOIN students s ON s.student_id = c.student_id
    WHERE c.verification_status = 'pending'
    ORDER BY created_at DESC LIMIT 8
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin Dashboard - <?= htmlspecialchars(APP_NAME) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
<div class="app-sidebar">
  <div class="brand">🛡️ Admin Panel</div>
  <nav class="mt-3">
    <a href="dashboard.php" class="active">📊 Dashboard</a>
    <a href="students.php">👥 Manage Students</a>
    <a href="verifications.php">✅ Verification Requests</a>
    <a href="trainings.php">📚 Training Catalog</a>
    <a href="performance_settings.php">⚖️ Performance Settings</a>
    <a href="leaderboard.php">🏆 Leaderboard</a>
    <a href="settings.php">⚙️ System Settings</a>
    <a href="../auth/logout.php" class="mt-3 text-danger">🚪 Logout</a>
  </nav>
</div>

<div class="app-main">
  <h3 class="fw-bold mb-4">Admin Dashboard</h3>

  <div class="row g-3 mb-4">
    <div class="col-6 col-md-3"><div class="card stat-card p-3 text-center"><h4><?= $totalStudents ?></h4><small class="text-muted">Total Students</small></div></div>
    <div class="col-6 col-md-3"><div class="card stat-card p-3 text-center"><h4 class="text-success"><?= $verifiedRecords ?></h4><small class="text-muted">Verified Records</small></div></div>
    <div class="col-6 col-md-3"><div class="card stat-card p-3 text-center"><h4 class="text-warning"><?= $pendingRecords ?></h4><small class="text-muted">Pending Verifications</small></div></div>
    <div class="col-6 col-md-3"><div class="card stat-card p-3 text-center"><h4 class="text-danger"><?= $rejectedRecords ?></h4><small class="text-muted">Rejected Records</small></div></div>
    <div class="col-6 col-md-3"><div class="card stat-card p-3 text-center"><h4><?= $totalProjects ?></h4><small class="text-muted">Total Projects</small></div></div>
    <div class="col-6 col-md-3"><div class="card stat-card p-3 text-center"><h4><?= $totalCerts ?></h4><small class="text-muted">Total Certifications</small></div></div>
    <div class="col-6 col-md-3"><div class="card stat-card p-3 text-center"><h4><?= $totalInternships ?></h4><small class="text-muted">Total Internships</small></div></div>
  </div>

  <div class="row g-3">
    <div class="col-md-6">
      <div class="card stat-card p-3">
        <strong>Recent Registrations</strong>
        <table class="table table-sm mt-2">
          <thead><tr><th>Name</th><th>Student ID</th><th>Joined</th></tr></thead>
          <tbody>
          <?php foreach ($recentStudents as $s): ?>
            <tr><td><?= htmlspecialchars($s['full_name']) ?></td><td><?= htmlspecialchars($s['student_code']) ?></td><td><?= htmlspecialchars($s['created_at']) ?></td></tr>
          <?php endforeach; ?>
          <?php if (!$recentStudents): ?><tr><td colspan="3" class="text-muted">No students yet.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
    <div class="col-md-6">
      <div class="card stat-card p-3">
        <strong>Pending Verification Requests</strong>
        <table class="table table-sm mt-2">
          <thead><tr><th>Type</th><th>Item</th><th>Student</th></tr></thead>
          <tbody>
          <?php foreach ($recentRequests as $r): ?>
            <tr><td><?= htmlspecialchars($r['type']) ?></td><td><?= htmlspecialchars($r['label']) ?></td><td><?= htmlspecialchars($r['full_name']) ?></td></tr>
          <?php endforeach; ?>
          <?php if (!$recentRequests): ?><tr><td colspan="3" class="text-muted">No pending requests.</td></tr><?php endif; ?>
          </tbody>
        </table>
        <a href="verifications.php" class="btn btn-sm btn-primary mt-2">Review All</a>
      </div>
    </div>
  </div>
</div>
</body>
</html>
