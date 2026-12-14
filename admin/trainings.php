<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/security.php';
require_admin_login();

$pdo = get_db_connection();
$adminId = (int) $_SESSION['admin_id'];
$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'delete') {
        $id = (int) ($_POST['training_id'] ?? 0);
        $pdo->prepare('DELETE FROM trainings WHERE training_id = ?')->execute([$id]);
        log_activity((int) $_SESSION['user_id'], 'training_deleted', "training_id=$id");
        $success = 'Training removed from the catalog.';
    } elseif ($action === 'toggle_active') {
        $id = (int) ($_POST['training_id'] ?? 0);
        $pdo->prepare('UPDATE trainings SET is_active = NOT is_active WHERE training_id = ?')->execute([$id]);
        $success = 'Training status updated.';
    } else {
        $title       = clean_str($_POST['title'] ?? '');
        $skillTag    = strtolower(clean_str($_POST['skill_tag'] ?? ''));
        $description = clean_str($_POST['description'] ?? '');
        $provider    = clean_str($_POST['provider'] ?? '');
        $level       = $_POST['level'] ?? 'beginner';
        $duration    = clean_str($_POST['duration_estimate'] ?? '');
        $trainingId  = (int) ($_POST['training_id'] ?? 0);

        if ($title === '')    $errors[] = 'Training title is required.';
        if ($skillTag === '') $errors[] = 'Skill tag is required (this is what matches it to a student\'s skill gap).';
        if (!in_array($level, ['beginner', 'intermediate', 'advanced'], true)) $errors[] = 'Invalid level.';

        if (empty($errors)) {
            if ($action === 'edit' && $trainingId > 0) {
                $stmt = $pdo->prepare(
                    'UPDATE trainings SET title=?, skill_tag=?, description=?, provider=?, level=?, duration_estimate=? WHERE training_id=?'
                );
                $stmt->execute([$title, $skillTag, $description ?: null, $provider ?: null, $level, $duration ?: null, $trainingId]);
                log_activity((int) $_SESSION['user_id'], 'training_updated', "training_id=$trainingId");
                $success = 'Training updated.';
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO trainings (title, skill_tag, description, provider, level, duration_estimate, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([$title, $skillTag, $description ?: null, $provider ?: null, $level, $duration ?: null, $adminId]);
                log_activity((int) $_SESSION['user_id'], 'training_added', $title);
                $success = 'Training added to the catalog.';
            }
        }
    }
}

$trainings = $pdo->query('SELECT * FROM trainings ORDER BY skill_tag, level')->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Training Catalog - <?= htmlspecialchars(APP_NAME) ?></title>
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
    <a href="trainings.php" class="active">📚 Training Catalog</a>
    <a href="performance_settings.php">⚖️ Performance Settings</a>
    <a href="leaderboard.php">🏆 Leaderboard</a>
    <a href="settings.php">⚙️ System Settings</a>
    <a href="../auth/logout.php" class="mt-3 text-danger">🚪 Logout</a>
  </nav>
</div>

<div class="app-main">
  <div class="d-flex justify-content-between align-items-center mb-4">
    <h3 class="fw-bold mb-0">Training Catalog</h3>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addModal">+ Add Training</button>
  </div>

  

  <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>
  <?php if ($errors): ?>
    <div class="alert alert-danger"><ul class="mb-0"><?php foreach ($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?></ul></div>
  <?php endif; ?>

  <div class="card stat-card p-3">
    <table class="table align-middle">
      <thead><tr><th>Title</th><th>Skill Tag</th><th>Level</th><th>Duration</th><th>Provider</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($trainings as $t): ?>
        <tr>
          <td><?= htmlspecialchars($t['title']) ?></td>
          <td><code><?= htmlspecialchars($t['skill_tag']) ?></code></td>
          <td><?= ucfirst($t['level']) ?></td>
          <td><?= htmlspecialchars($t['duration_estimate'] ?? '-') ?></td>
          <td><?= htmlspecialchars($t['provider'] ?? '-') ?></td>
          <td><span class="badge <?= $t['is_active'] ? 'bg-success' : 'bg-secondary' ?>"><?= $t['is_active'] ? 'Active' : 'Inactive' ?></span></td>
          <td class="text-nowrap">
            <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#editModal<?= $t['training_id'] ?>">Edit</button>
            <form method="POST" class="d-inline">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="toggle_active">
              <input type="hidden" name="training_id" value="<?= $t['training_id'] ?>">
              <button class="btn btn-sm btn-outline-info"><?= $t['is_active'] ? 'Deactivate' : 'Activate' ?></button>
            </form>
            <form method="POST" class="d-inline" data-confirm="Delete this training permanently?">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="training_id" value="<?= $t['training_id'] ?>">
              <button class="btn btn-sm btn-outline-danger">Delete</button>
            </form>
          </td>
        </tr>

        <div class="modal fade" id="editModal<?= $t['training_id'] ?>" tabindex="-1">
          <div class="modal-dialog modal-lg">
            <div class="modal-content">
              <form method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="training_id" value="<?= $t['training_id'] ?>">
                <div class="modal-header"><h5 class="modal-title">Edit Training</h5>
                  <button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <div class="modal-body">
                  <div class="mb-2"><label class="form-label">Title</label>
                    <input type="text" name="title" class="form-control" required value="<?= htmlspecialchars($t['title']) ?>"></div>
                  <div class="mb-2"><label class="form-label">Skill Tag</label>
                    <input type="text" name="skill_tag" class="form-control" required value="<?= htmlspecialchars($t['skill_tag']) ?>">
                    <div class="form-text">Lowercase, matches the skill-gap name (e.g. "javascript", "rest api", "git").</div></div>
                  <div class="mb-2"><label class="form-label">Description</label>
                    <textarea name="description" class="form-control" rows="2"><?= htmlspecialchars($t['description'] ?? '') ?></textarea></div>
                  <div class="row">
                    <div class="col-md-4 mb-2"><label class="form-label">Level</label>
                      <select name="level" class="form-select">
                        <?php foreach (['beginner','intermediate','advanced'] as $l): ?>
                          <option value="<?= $l ?>" <?= $t['level'] === $l ? 'selected' : '' ?>><?= ucfirst($l) ?></option>
                        <?php endforeach; ?>
                      </select></div>
                    <div class="col-md-4 mb-2"><label class="form-label">Duration</label>
                      <input type="text" name="duration_estimate" class="form-control" value="<?= htmlspecialchars($t['duration_estimate'] ?? '') ?>"></div>
                    <div class="col-md-4 mb-2"><label class="form-label">Provider</label>
                      <input type="text" name="provider" class="form-control" value="<?= htmlspecialchars($t['provider'] ?? '') ?>"></div>
                  </div>
                </div>
                <div class="modal-footer"><button type="submit" class="btn btn-primary">Save Changes</button></div>
              </form>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
      <?php if (!$trainings): ?><tr><td colspan="7" class="text-center text-muted py-4">No trainings added yet.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="modal fade" id="addModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <form method="POST">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add">
        <div class="modal-header"><h5 class="modal-title">Add Training</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
          <div class="mb-2"><label class="form-label">Title</label>
            <input type="text" name="title" class="form-control" required placeholder="e.g. JavaScript Fundamentals"></div>
          <div class="mb-2"><label class="form-label">Skill Tag</label>
            <input type="text" name="skill_tag" class="form-control" required placeholder="e.g. javascript">
            <div class="form-text">Lowercase, matches the skill-gap name shown to students (e.g. "javascript", "rest api", "git", "python").</div></div>
          <div class="mb-2"><label class="form-label">Description</label>
            <textarea name="description" class="form-control" rows="2"></textarea></div>
          <div class="row">
            <div class="col-md-4 mb-2"><label class="form-label">Level</label>
              <select name="level" class="form-select">
                <option value="beginner">Beginner</option>
                <option value="intermediate">Intermediate</option>
                <option value="advanced">Advanced</option>
              </select></div>
            <div class="col-md-4 mb-2"><label class="form-label">Duration</label>
              <input type="text" name="duration_estimate" class="form-control" placeholder="e.g. 2 weeks"></div>
            <div class="col-md-4 mb-2"><label class="form-label">Provider</label>
              <input type="text" name="provider" class="form-control" placeholder="e.g. Institution Training Cell"></div>
          </div>
        </div>
        <div class="modal-footer"><button type="submit" class="btn btn-primary">Add Training</button></div>
      </form>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/main.js"></script>
</body>
</html>
