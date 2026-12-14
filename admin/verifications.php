<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/security.php';
require_admin_login();

$pdo = get_db_connection();
$adminId = (int) $_SESSION['admin_id'];
$errors = [];
$success = '';

// Config for each verifiable record type. Adding a new verifiable module later
// (there currently are none left to add) means adding one entry here.
$typeConfig = [
    'academic_record' => [
        'table' => 'academic_records', 'pk' => 'record_id', 'label' => 'Academic Record',
        'title_field' => 'institution', 'subtitle_field' => 'degree_program',
    ],
    'certification' => [
        'table' => 'certifications', 'pk' => 'certification_id', 'label' => 'Certification',
        'title_field' => 'certificate_name', 'subtitle_field' => 'issuing_organization',
    ],
    'project' => [
        'table' => 'projects', 'pk' => 'project_id', 'label' => 'Project',
        'title_field' => 'title', 'subtitle_field' => 'role',
    ],
    'internship' => [
        'table' => 'internships', 'pk' => 'internship_id', 'label' => 'Internship',
        'title_field' => 'organization', 'subtitle_field' => 'position',
    ],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $type     = $_POST['record_type'] ?? '';
    $recordId = (int) ($_POST['record_id'] ?? 0);
    $decision = $_POST['decision'] ?? '';
    $reason   = clean_str($_POST['rejection_reason'] ?? '');

    if (!isset($typeConfig[$type])) {
        $errors[] = 'Invalid record type.';
    } else {
        $cfg = $typeConfig[$type];
        $stmt = $pdo->prepare(
            "SELECT t.*, s.user_id, s.full_name FROM {$cfg['table']} t
             JOIN students s ON s.student_id = t.student_id WHERE t.{$cfg['pk']} = ?"
        );
        $stmt->execute([$recordId]);
        $record = $stmt->fetch();

        if (!$record) {
            $errors[] = 'Record not found.';
        } elseif (!in_array($decision, ['verify', 'reject'], true)) {
            $errors[] = 'Invalid action.';
        } elseif ($decision === 'reject' && $reason === '') {
            $errors[] = 'A rejection reason is required so the student knows what to fix.';
        } else {
            $newStatus = $decision === 'verify' ? 'verified' : 'rejected';
            $upd = $pdo->prepare(
                "UPDATE {$cfg['table']} SET verification_status=?, rejection_reason=?, verified_by=?, verified_at=NOW() WHERE {$cfg['pk']}=?"
            );
            $upd->execute([$newStatus, $decision === 'reject' ? $reason : null, $adminId, $recordId]);

            $itemLabel = $record[$cfg['title_field']];
            if ($decision === 'verify') {
                notify((int) $record['user_id'], $cfg['label'] . ' Verified',
                    'Your ' . strtolower($cfg['label']) . ' "' . $itemLabel . '" has been verified.', 'verification_approved');
            } else {
                notify((int) $record['user_id'], $cfg['label'] . ' Rejected',
                    'Your ' . strtolower($cfg['label']) . ' "' . $itemLabel . '" was rejected. Reason: ' . $reason, 'verification_rejected');
            }

            log_activity((int) $_SESSION['user_id'], strtolower($cfg['label']) . '_' . $newStatus, "id=$recordId, student={$record['full_name']}");
            $success = $cfg['label'] . ' ' . $newStatus . ' successfully. The student has been notified.';
        }
    }
}

// Build the unified pending queue and recently-reviewed list generically from $typeConfig,
// instead of one hard-coded query block per type.
$pending = [];
$recent  = [];
foreach ($typeConfig as $typeKey => $cfg) {
    $rows = $pdo->query(
        "SELECT t.{$cfg['pk']} AS id, s.full_name, s.student_code, t.{$cfg['title_field']} AS title,
                t.{$cfg['subtitle_field']} AS subtitle, t.created_at
         FROM {$cfg['table']} t JOIN students s ON s.student_id = t.student_id
         WHERE t.verification_status = 'pending'"
    )->fetchAll();
    foreach ($rows as $row) { $row['record_type'] = $typeKey; $pending[] = $row; }

    $rrows = $pdo->query(
        "SELECT t.{$cfg['title_field']} AS title, t.verification_status, t.verified_at, s.full_name
         FROM {$cfg['table']} t JOIN students s ON s.student_id = t.student_id
         WHERE t.verification_status != 'pending'"
    )->fetchAll();
    foreach ($rrows as $row) { $row['record_type'] = $cfg['label']; $recent[] = $row; }
}
usort($pending, fn($a, $b) => strtotime($a['created_at']) <=> strtotime($b['created_at']));
usort($recent, fn($a, $b) => strtotime($b['verified_at'] ?? '') <=> strtotime($a['verified_at'] ?? ''));
$recent = array_slice($recent, 0, 10);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Verification Requests - <?= htmlspecialchars(APP_NAME) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
<div class="app-sidebar">
  <div class="brand">🛡️ Admin Panel</div>
  <nav class="mt-3">
    <a href="dashboard.php">📊 Dashboard</a>
    <a href="students.php">👥 Manage Students</a>
    <a href="verifications.php" class="active">✅ Verification Requests</a>
    <a href="trainings.php">📚 Training Catalog</a>
    <a href="performance_settings.php">⚖️ Performance Settings</a>
    <a href="leaderboard.php">🏆 Leaderboard</a>
    <a href="settings.php">⚙️ System Settings</a>
    <a href="../auth/logout.php" class="mt-3 text-danger">🚪 Logout</a>
  </nav>
</div>

<div class="app-main">
  <h3 class="fw-bold mb-4">Verification Requests</h3>
  

  <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>
  <?php if ($errors): ?>
    <div class="alert alert-danger"><ul class="mb-0"><?php foreach ($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?></ul></div>
  <?php endif; ?>

  <div class="card stat-card p-3 mb-4">
    <strong>Pending (<?= count($pending) ?>)</strong>
    <table class="table align-middle mt-2">
      <thead><tr><th>Type</th><th>Student</th><th>Item</th><th>Detail</th><th>Submitted</th><th style="width:280px;">Action</th></tr></thead>
      <tbody>
      <?php foreach ($pending as $r): $cfg = $typeConfig[$r['record_type']]; ?>
        <tr>
          <td><span class="badge bg-light text-dark"><?= htmlspecialchars($cfg['label']) ?></span></td>
          <td><?= htmlspecialchars($r['full_name']) ?><br><small class="text-muted"><?= htmlspecialchars($r['student_code']) ?></small></td>
          <td><?= htmlspecialchars($r['title']) ?></td>
          <td><?= htmlspecialchars($r['subtitle'] ?? '-') ?></td>
          <td><?= htmlspecialchars($r['created_at']) ?></td>
          <td>
            <form method="POST" class="d-inline" onsubmit="return confirm('Verify this record?');">
              <?= csrf_field() ?>
              <input type="hidden" name="record_type" value="<?= htmlspecialchars($r['record_type']) ?>">
              <input type="hidden" name="record_id" value="<?= $r['id'] ?>">
              <input type="hidden" name="decision" value="verify">
              <button class="btn btn-sm btn-success">Verify</button>
            </form>
            <button class="btn btn-sm btn-danger" data-bs-toggle="modal" data-bs-target="#rejectModal<?= $r['record_type'] ?>_<?= $r['id'] ?>">Reject</button>
          </td>
        </tr>

        <div class="modal fade" id="rejectModal<?= $r['record_type'] ?>_<?= $r['id'] ?>" tabindex="-1">
          <div class="modal-dialog">
            <div class="modal-content">
              <form method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="record_type" value="<?= htmlspecialchars($r['record_type']) ?>">
                <input type="hidden" name="record_id" value="<?= $r['id'] ?>">
                <input type="hidden" name="decision" value="reject">
                <div class="modal-header"><h5 class="modal-title">Reject <?= htmlspecialchars($cfg['label']) ?></h5>
                  <button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <div class="modal-body">
                  <p><?= htmlspecialchars($r['full_name']) ?> — <?= htmlspecialchars($r['title']) ?></p>
                  <label class="form-label">Reason for rejection (shown to student)</label>
                  <textarea name="rejection_reason" class="form-control" rows="3" required></textarea>
                </div>
                <div class="modal-footer">
                  <button type="submit" class="btn btn-danger">Reject</button>
                </div>
              </form>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
      <?php if (!$pending): ?><tr><td colspan="6" class="text-center text-muted py-3">No pending records. All caught up!</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>

  <div class="card stat-card p-3">
    <strong>Recently Reviewed</strong>
    <table class="table align-middle mt-2">
      <thead><tr><th>Type</th><th>Student</th><th>Item</th><th>Status</th><th>Reviewed</th></tr></thead>
      <tbody>
      <?php foreach ($recent as $r): ?>
        <tr>
          <td><span class="badge bg-light text-dark"><?= htmlspecialchars($r['record_type']) ?></span></td>
          <td><?= htmlspecialchars($r['full_name']) ?></td>
          <td><?= htmlspecialchars($r['title']) ?></td>
          <td><span class="badge <?= $r['verification_status'] === 'verified' ? 'badge-verified' : 'badge-rejected' ?>"><?= ucfirst($r['verification_status']) ?></span></td>
          <td><?= htmlspecialchars($r['verified_at'] ?? '-') ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$recent): ?><tr><td colspan="5" class="text-center text-muted py-3">No reviewed records yet.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
