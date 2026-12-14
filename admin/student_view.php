<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/security.php';
require_admin_login();

$pdo = get_db_connection();
$studentId = (int) ($_GET['id'] ?? 0);
$success = '';
$errors = [];

$stmt = $pdo->prepare('SELECT s.*, u.email, u.status, u.user_id, u.created_at AS account_created, u.last_login FROM students s JOIN users u ON u.user_id = s.user_id WHERE s.student_id = ?');
$stmt->execute([$studentId]);
$student = $stmt->fetch();

if (!$student) {
    http_response_code(404);
    die('Student not found.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'toggle_status') {
        $newStatus = $student['status'] === 'active' ? 'suspended' : 'active';
        $pdo->prepare('UPDATE users SET status = ? WHERE user_id = ?')->execute([$newStatus, $student['user_id']]);
        log_activity((int) $_SESSION['user_id'], 'student_account_' . $newStatus, "user_id={$student['user_id']}, email={$student['email']}");
        notify((int) $student['user_id'],
            $newStatus === 'suspended' ? 'Account Suspended' : 'Account Reactivated',
            $newStatus === 'suspended'
                ? 'Your account has been suspended by an administrator. Contact your institution for details.'
                : 'Your account has been reactivated. You can log in normally again.',
            'general');
        $success = 'Account ' . ($newStatus === 'suspended' ? 'suspended' : 'reactivated') . ' successfully.';
        $student['status'] = $newStatus; // reflect immediately without a re-query
    } elseif ($action === 'remove_achievement') {
        $id = (int) ($_POST['record_id'] ?? 0);
        $find = $pdo->prepare('SELECT * FROM achievements WHERE achievement_id = ? AND student_id = ?');
        $find->execute([$id, $studentId]);
        $rec = $find->fetch();
        if ($rec) {
            if (!empty($rec['document_file'])) @unlink(UPLOAD_BASE_PATH . $rec['document_file']);
            $pdo->prepare('DELETE FROM achievements WHERE achievement_id = ?')->execute([$id]);
            log_activity((int) $_SESSION['user_id'], 'admin_removed_achievement', "student_id=$studentId, title={$rec['title']}");
            notify((int) $student['user_id'], 'Achievement Removed',
                'An administrator removed an achievement ("' . $rec['title'] . '") from your profile for review purposes. Contact your institution for details.', 'general');
            $success = 'Achievement removed.';
        }
    } elseif ($action === 'remove_extracurricular') {
        $id = (int) ($_POST['record_id'] ?? 0);
        $find = $pdo->prepare('SELECT * FROM extracurricular_activities WHERE activity_id = ? AND student_id = ?');
        $find->execute([$id, $studentId]);
        $rec = $find->fetch();
        if ($rec) {
            $pdo->prepare('DELETE FROM extracurricular_activities WHERE activity_id = ?')->execute([$id]);
            log_activity((int) $_SESSION['user_id'], 'admin_removed_extracurricular', "student_id=$studentId, name={$rec['activity_name']}");
            notify((int) $student['user_id'], 'Extracurricular Activity Removed',
                'An administrator removed an activity ("' . $rec['activity_name'] . '") from your profile for review purposes. Contact your institution for details.', 'general');
            $success = 'Activity removed.';
        }
    }
}

// ---- Pull everything read-only for the profile view ----
$academic = $pdo->prepare('SELECT * FROM academic_records WHERE student_id = ? ORDER BY created_at DESC');
$academic->execute([$studentId]); $academic = $academic->fetchAll();

$skills = $pdo->prepare('SELECT sk.skill_name, sk.skill_type, ss.proficiency FROM student_skills ss JOIN skills sk ON sk.skill_id = ss.skill_id WHERE ss.student_id = ?');
$skills->execute([$studentId]); $skills = $skills->fetchAll();

$certs = $pdo->prepare('SELECT * FROM certifications WHERE student_id = ? ORDER BY created_at DESC');
$certs->execute([$studentId]); $certs = $certs->fetchAll();

$projects = $pdo->prepare('SELECT * FROM projects WHERE student_id = ? ORDER BY created_at DESC');
$projects->execute([$studentId]); $projects = $projects->fetchAll();

$internships = $pdo->prepare('SELECT * FROM internships WHERE student_id = ? ORDER BY created_at DESC');
$internships->execute([$studentId]); $internships = $internships->fetchAll();

$achievements = $pdo->prepare('SELECT * FROM achievements WHERE student_id = ? ORDER BY created_at DESC');
$achievements->execute([$studentId]); $achievements = $achievements->fetchAll();

$extracurricular = $pdo->prepare('SELECT * FROM extracurricular_activities WHERE student_id = ? ORDER BY created_at DESC');
$extracurricular->execute([$studentId]); $extracurricular = $extracurricular->fetchAll();

function status_badge(string $status): string
{
    $map = ['pending' => 'badge-pending', 'verified' => 'badge-verified', 'rejected' => 'badge-rejected'];
    return '<span class="badge ' . $map[$status] . '">' . ucfirst($status) . '</span>';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($student['full_name']) ?> - <?= htmlspecialchars(APP_NAME) ?></title>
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
  <a href="students.php" class="btn btn-sm btn-outline-secondary mb-3">← Back to Manage Students</a>

  <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>
  <?php if ($errors): ?>
    <div class="alert alert-danger"><ul class="mb-0"><?php foreach ($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?></ul></div>
  <?php endif; ?>

  <!-- Profile header -->
  <div class="card stat-card p-4 mb-4">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3">
      <div class="d-flex align-items-center gap-3">
        <?php if (!empty($student['profile_photo'])): ?>
          <img src="../uploads/<?= htmlspecialchars($student['profile_photo']) ?>" class="rounded-circle" width="70" height="70" style="object-fit:cover;">
        <?php else: ?>
          <div class="rounded-circle bg-secondary text-white d-flex align-items-center justify-content-center" style="width:70px;height:70px;font-size:1.4rem;">
            <?= htmlspecialchars(strtoupper(substr($student['full_name'], 0, 1))) ?>
          </div>
        <?php endif; ?>
        <div>
          <h4 class="fw-bold mb-0"><?= htmlspecialchars($student['full_name']) ?></h4>
          <p class="text-muted mb-1"><?= htmlspecialchars($student['student_code']) ?> · <?= htmlspecialchars($student['email']) ?></p>
          <span class="badge <?= $student['status'] === 'active' ? 'bg-success' : 'bg-secondary' ?>"><?= ucfirst($student['status']) ?></span>
        </div>
      </div>
      <form method="POST" data-confirm="<?= $student['status'] === 'active' ? 'Suspend' : 'Reactivate' ?> this student's account?">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="toggle_status">
        <button type="submit" class="btn <?= $student['status'] === 'active' ? 'btn-outline-danger' : 'btn-outline-success' ?>">
          <?= $student['status'] === 'active' ? 'Suspend Account' : 'Reactivate Account' ?>
        </button>
      </form>
    </div>
    <hr>
    <div class="row small">
      <div class="col-md-2"><strong>College:</strong> <?= htmlspecialchars($student['college'] ?? '-') ?></div>
      <div class="col-md-2"><strong>Faculty:</strong> <?= htmlspecialchars($student['faculty'] ?? '-') ?></div>
      <div class="col-md-2"><strong>Program:</strong> <?= htmlspecialchars($student['program'] ?? '-') ?></div>
      <div class="col-md-2"><strong>Semester:</strong> <?= htmlspecialchars($student['semester'] ?? '-') ?></div>
      <div class="col-md-2"><strong>Joined:</strong> <?= htmlspecialchars(date('Y-m-d', strtotime($student['account_created']))) ?></div>
      <div class="col-md-2"><strong>Last Login:</strong> <?= $student['last_login'] ? htmlspecialchars(date('Y-m-d H:i', strtotime($student['last_login']))) : 'Never' ?></div>
    </div>
    <?php if ($student['bio']): ?><p class="small mt-3 mb-0"><?= nl2br(htmlspecialchars($student['bio'])) ?></p><?php endif; ?>
  </div>

  <!-- Academic Records -->
  <div class="card stat-card p-3 mb-3">
    <strong>Academic Records (<?= count($academic) ?>)</strong>
    <table class="table table-sm mt-2">
      <thead><tr><th>Institution</th><th>Program</th><th>Year</th><th>Grade</th><th>Status</th></tr></thead>
      <tbody>
        <?php foreach ($academic as $a): ?>
          <tr><td><?= htmlspecialchars($a['institution']) ?></td><td><?= htmlspecialchars($a['degree_program']) ?></td>
              <td><?= htmlspecialchars($a['academic_year'] ?? '-') ?></td><td><?= htmlspecialchars($a['grade_gpa'] ?? '-') ?></td>
              <td><?= status_badge($a['verification_status']) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$academic): ?><tr><td colspan="5" class="text-muted text-center">None recorded.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>

  <!-- Skills -->
  <div class="card stat-card p-3 mb-3">
    <strong>Skills (<?= count($skills) ?>)</strong>
    <div class="mt-2">
      <?php foreach ($skills as $s): ?>
        <span class="badge bg-light text-dark border me-1 mb-1"><?= htmlspecialchars($s['skill_name']) ?> · <?= ucfirst($s['proficiency']) ?></span>
      <?php endforeach; ?>
      <?php if (!$skills): ?><span class="text-muted small">None recorded.</span><?php endif; ?>
    </div>
  </div>

  <!-- Certifications -->
  <div class="card stat-card p-3 mb-3">
    <strong>Certifications (<?= count($certs) ?>)</strong>
    <table class="table table-sm mt-2">
      <thead><tr><th>Name</th><th>Issuer</th><th>Status</th></tr></thead>
      <tbody>
        <?php foreach ($certs as $c): ?>
          <tr><td><?= htmlspecialchars($c['certificate_name']) ?></td><td><?= htmlspecialchars($c['issuing_organization']) ?></td><td><?= status_badge($c['verification_status']) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$certs): ?><tr><td colspan="3" class="text-muted text-center">None recorded.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>

  <!-- Projects -->
  <div class="card stat-card p-3 mb-3">
    <strong>Projects (<?= count($projects) ?>)</strong>
    <table class="table table-sm mt-2">
      <thead><tr><th>Title</th><th>Role</th><th>Status</th></tr></thead>
      <tbody>
        <?php foreach ($projects as $p): ?>
          <tr><td><?= htmlspecialchars($p['title']) ?></td><td><?= htmlspecialchars($p['role'] ?? '-') ?></td><td><?= status_badge($p['verification_status']) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$projects): ?><tr><td colspan="3" class="text-muted text-center">None recorded.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>

  <!-- Internships -->
  <div class="card stat-card p-3 mb-3">
    <strong>Internships (<?= count($internships) ?>)</strong>
    <table class="table table-sm mt-2">
      <thead><tr><th>Organization</th><th>Position</th><th>Status</th></tr></thead>
      <tbody>
        <?php foreach ($internships as $i): ?>
          <tr><td><?= htmlspecialchars($i['organization']) ?></td><td><?= htmlspecialchars($i['position']) ?></td><td><?= status_badge($i['verification_status']) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$internships): ?><tr><td colspan="3" class="text-muted text-center">None recorded.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>

  <!-- Achievements - admin can remove inappropriate entries (Section 22 of the spec) -->
  <div class="card stat-card p-3 mb-3">
    <strong>Achievements (<?= count($achievements) ?>)</strong>
    <p class="small text-muted mb-2">Self-reported by the student, not part of the verification workflow. Admins may remove entries that are inappropriate.</p>
    <table class="table table-sm mt-2">
      <thead><tr><th>Title</th><th>Category</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($achievements as $a): ?>
          <tr>
            <td><?= htmlspecialchars($a['title']) ?></td>
            <td><?= ucfirst($a['category']) ?></td>
            <td>
              <form method="POST" data-confirm="Remove this achievement? This cannot be undone.">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="remove_achievement">
                <input type="hidden" name="record_id" value="<?= $a['achievement_id'] ?>">
                <button type="submit" class="btn btn-sm btn-outline-danger">Remove</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$achievements): ?><tr><td colspan="3" class="text-muted text-center">None recorded.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>

  <!-- Extracurricular - same removal rule -->
  <div class="card stat-card p-3">
    <strong>Extracurricular Activities (<?= count($extracurricular) ?>)</strong>
    <p class="small text-muted mb-2">Self-reported by the student, not part of the verification workflow. Admins may remove entries that are inappropriate.</p>
    <table class="table table-sm mt-2">
      <thead><tr><th>Activity</th><th>Type</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($extracurricular as $e): ?>
          <tr>
            <td><?= htmlspecialchars($e['activity_name']) ?></td>
            <td><?= ucfirst($e['activity_type']) ?></td>
            <td>
              <form method="POST" data-confirm="Remove this activity? This cannot be undone.">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="remove_extracurricular">
                <input type="hidden" name="record_id" value="<?= $e['activity_id'] ?>">
                <button type="submit" class="btn btn-sm btn-outline-danger">Remove</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$extracurricular): ?><tr><td colspan="3" class="text-muted text-center">None recorded.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/main.js"></script>
</body>
</html>
