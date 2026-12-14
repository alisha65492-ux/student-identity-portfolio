<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/security.php';
require_admin_login();

$pdo = get_db_connection();
$success = '';
$errors = [];

// ---- Handle account suspend/activate action ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $userId = (int) ($_POST['user_id'] ?? 0);

    if ($action === 'toggle_status') {
        $stmt = $pdo->prepare('SELECT status, email FROM users WHERE user_id = ? AND role = "student"');
        $stmt->execute([$userId]);
        $user = $stmt->fetch();

        if (!$user) {
            $errors[] = 'Student account not found.';
        } else {
            $newStatus = $user['status'] === 'active' ? 'suspended' : 'active';
            $pdo->prepare('UPDATE users SET status = ? WHERE user_id = ?')->execute([$newStatus, $userId]);
            log_activity((int) $_SESSION['user_id'], 'student_account_' . $newStatus, "user_id=$userId, email={$user['email']}");
            notify($userId,
                $newStatus === 'suspended' ? 'Account Suspended' : 'Account Reactivated',
                $newStatus === 'suspended'
                    ? 'Your account has been suspended by an administrator. Contact your institution for details.'
                    : 'Your account has been reactivated. You can log in normally again.',
                'general');
            $success = 'Account ' . ($newStatus === 'suspended' ? 'suspended' : 'reactivated') . ' successfully.';
        }
    }
}

// ---- Search / filter (Section 25 of the spec) ----
$q         = trim($_GET['q'] ?? '');
$program   = trim($_GET['program'] ?? '');
$semester  = trim($_GET['semester'] ?? '');
$status    = trim($_GET['status'] ?? '');

$where = [];
$params = [];

if ($q !== '') {
    $where[] = '(s.full_name LIKE ? OR s.student_code LIKE ? OR u.email LIKE ?)';
    $params[] = "%$q%"; $params[] = "%$q%"; $params[] = "%$q%";
}
if ($program !== '') {
    $where[] = 's.program LIKE ?';
    $params[] = "%$program%";
}
if ($semester !== '') {
    $where[] = 's.semester = ?';
    $params[] = $semester;
}
if ($status !== '' && in_array($status, ['active', 'suspended'], true)) {
    $where[] = 'u.status = ?';
    $params[] = $status;
}

$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$sql = "
    SELECT s.student_id, s.student_code, s.full_name, s.program, s.semester, s.college,
           u.user_id, u.email, u.status, u.created_at, u.last_login
    FROM students s JOIN users u ON u.user_id = s.user_id
    $whereSql
    ORDER BY s.created_at DESC
";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$students = $stmt->fetchAll();

// Pull a lightweight verification snapshot per listed student (pending count) so
// admins can see who needs attention without opening each profile individually.
$pendingCounts = [];
if ($students) {
    $ids = array_column($students, 'student_id');
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $pcStmt = $pdo->prepare("
        SELECT student_id, COUNT(*) as cnt FROM (
            SELECT student_id FROM academic_records WHERE verification_status='pending' AND student_id IN ($placeholders)
            UNION ALL SELECT student_id FROM certifications WHERE verification_status='pending' AND student_id IN ($placeholders)
            UNION ALL SELECT student_id FROM projects WHERE verification_status='pending' AND student_id IN ($placeholders)
            UNION ALL SELECT student_id FROM internships WHERE verification_status='pending' AND student_id IN ($placeholders)
        ) t GROUP BY student_id
    ");
    $pcStmt->execute(array_merge($ids, $ids, $ids, $ids));
    foreach ($pcStmt->fetchAll() as $row) {
        $pendingCounts[$row['student_id']] = (int) $row['cnt'];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Manage Students - <?= htmlspecialchars(APP_NAME) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
<div class="app-sidebar">
  <div class="brand">🛡️ Admin Panel</div>
  <nav class="mt-3">
    <a href="dashboard.php">📊 Dashboard</a>
    <a href="students.php" class="active">👥 Manage Students</a>
    <a href="verifications.php">✅ Verification Requests</a>
    <a href="trainings.php">📚 Training Catalog</a>
    <a href="performance_settings.php">⚖️ Performance Settings</a>
    <a href="leaderboard.php">🏆 Leaderboard</a>
    <a href="settings.php">⚙️ System Settings</a>
    <a href="../auth/logout.php" class="mt-3 text-danger">🚪 Logout</a>
  </nav>
</div>

<div class="app-main">
  <h3 class="fw-bold mb-4">Manage Students</h3>

  <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>
  <?php if ($errors): ?>
    <div class="alert alert-danger"><ul class="mb-0"><?php foreach ($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?></ul></div>
  <?php endif; ?>

  <!-- Search / filter form -->
  <div class="card stat-card p-3 mb-4">
    <form method="GET" class="row g-2 align-items-end">
      <div class="col-md-4">
        <label class="form-label small">Search (name, student ID, or email)</label>
        <input type="text" name="q" class="form-control" value="<?= htmlspecialchars($q) ?>" placeholder="e.g. Aashish or BIM-2023-045">
      </div>
      <div class="col-md-3">
        <label class="form-label small">Program</label>
        <input type="text" name="program" class="form-control" value="<?= htmlspecialchars($program) ?>" placeholder="e.g. BIM">
      </div>
      <div class="col-md-2">
        <label class="form-label small">Semester</label>
        <input type="text" name="semester" class="form-control" value="<?= htmlspecialchars($semester) ?>" placeholder="e.g. 6">
      </div>
      <div class="col-md-2">
        <label class="form-label small">Account Status</label>
        <select name="status" class="form-select">
          <option value="">All</option>
          <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Active</option>
          <option value="suspended" <?= $status === 'suspended' ? 'selected' : '' ?>>Suspended</option>
        </select>
      </div>
      <div class="col-md-1">
        <button type="submit" class="btn btn-primary w-100">Search</button>
      </div>
    </form>
    <?php if ($q || $program || $semester || $status): ?>
      <a href="students.php" class="small d-inline-block mt-2">Clear filters</a>
    <?php endif; ?>
  </div>

  <div class="card stat-card p-3">
    <div class="d-flex justify-content-between align-items-center mb-2">
      <strong>Students (<?= count($students) ?>)</strong>
    </div>
    <div class="table-responsive">
      <table class="table align-middle">
        <thead>
          <tr><th>Name</th><th>Student ID</th><th>Email</th><th>Program</th><th>Semester</th><th>Status</th><th>Pending Items</th><th>Joined</th><th></th></tr>
        </thead>
        <tbody>
        <?php foreach ($students as $s): ?>
          <tr>
            <td><?= htmlspecialchars($s['full_name']) ?></td>
            <td><?= htmlspecialchars($s['student_code']) ?></td>
            <td><?= htmlspecialchars($s['email']) ?></td>
            <td><?= htmlspecialchars($s['program'] ?? '-') ?></td>
            <td><?= htmlspecialchars($s['semester'] ?? '-') ?></td>
            <td>
              <span class="badge <?= $s['status'] === 'active' ? 'bg-success' : 'bg-secondary' ?>"><?= ucfirst($s['status']) ?></span>
            </td>
            <td>
              <?php $pending = $pendingCounts[$s['student_id']] ?? 0; ?>
              <?php if ($pending > 0): ?>
                <span class="badge badge-pending"><?= $pending ?> pending</span>
              <?php else: ?>
                <span class="text-muted small">None</span>
              <?php endif; ?>
            </td>
            <td class="small text-muted"><?= htmlspecialchars(date('Y-m-d', strtotime($s['created_at']))) ?></td>
            <td class="text-nowrap">
              <a href="student_view.php?id=<?= $s['student_id'] ?>" class="btn btn-sm btn-outline-primary">View</a>
              <form method="POST" class="d-inline" data-confirm="<?= $s['status'] === 'active' ? 'Suspend' : 'Reactivate' ?> this student's account?">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="toggle_status">
                <input type="hidden" name="user_id" value="<?= $s['user_id'] ?>">
                <button type="submit" class="btn btn-sm <?= $s['status'] === 'active' ? 'btn-outline-danger' : 'btn-outline-success' ?>">
                  <?= $s['status'] === 'active' ? 'Suspend' : 'Reactivate' ?>
                </button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$students): ?>
          <tr><td colspan="9" class="text-center text-muted py-4">No students match your search.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/main.js"></script>
</body>
</html>
