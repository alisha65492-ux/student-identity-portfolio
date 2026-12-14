<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/performance_engine.php';
require_admin_login();

$pdo = get_db_connection();
$success = '';
$errors = [];

$editableKeys = [
    'weight_academic' => 'Academic weight (top-level)',
    'weight_nonacademic' => 'Non-Academic weight (top-level)',
    'weight_certifications' => 'Certifications weight (within Non-Academic)',
    'weight_projects' => 'Projects weight (within Non-Academic)',
    'weight_internships' => 'Internships weight (within Non-Academic)',
    'weight_trainings' => 'Trainings weight (within Non-Academic)',
    'weight_achievements' => 'Achievements weight (within Non-Academic)',
    'weight_extracurricular' => 'Extracurricular weight (within Non-Academic)',
    'cap_certifications' => 'Certifications needed for a full (100%) score',
    'cap_projects' => 'Projects needed for a full (100%) score',
    'cap_internships' => 'Internships needed for a full (100%) score',
    'cap_trainings' => 'Trainings needed for a full (100%) score',
    'cap_achievements' => 'Achievements needed for a full (100%) score',
    'cap_extracurricular' => 'Extracurricular activities needed for a full (100%) score',
    'max_gpa_scale' => 'Maximum GPA scale (e.g. 4.0, or 100 for percentage grading)',
    'improvement_threshold' => 'Grade below which a subject is flagged as an improvement area',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $upd = $pdo->prepare('UPDATE performance_config SET config_value = ? WHERE config_key = ?');

    foreach ($editableKeys as $key => $label) {
        $value = $_POST[$key] ?? '';
        if (!is_numeric($value) || (float) $value < 0) {
            $errors[] = "$label must be a non-negative number.";
            continue;
        }
        $upd->execute([$value, $key]);
    }

    if (empty($errors)) {
        log_activity((int) $_SESSION['user_id'], 'performance_config_updated');
        $success = 'Performance scoring settings updated. Changes apply immediately across all students.';
    }
}

$config = get_performance_config($pdo);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Performance Settings - <?= htmlspecialchars(APP_NAME) ?></title>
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
    <a href="performance_settings.php" class="active">⚖️ Performance Settings</a>
    <a href="leaderboard.php">🏆 Leaderboard</a>
    <a href="../auth/logout.php" class="mt-3 text-danger">🚪 Logout</a>
  </nav>
</div>

<div class="app-main">
  <h3 class="fw-bold mb-2">Performance Scoring Settings</h3>
  

  <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>
  <?php if ($errors): ?>
    <div class="alert alert-danger"><ul class="mb-0"><?php foreach ($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?></ul></div>
  <?php endif; ?>

  <form method="POST">
    <?= csrf_field() ?>

    <div class="card stat-card p-3 mb-3">
      <strong>Top-Level Split</strong>
      <p class="small text-muted">How much Academic vs. Non-Academic performance counts toward the Overall Score.</p>
      <div class="row">
        <div class="col-md-6 mb-2">
          <label class="form-label small"><?= $editableKeys['weight_academic'] ?></label>
          <input type="number" step="0.1" min="0" name="weight_academic" class="form-control" value="<?= htmlspecialchars($config['weight_academic']) ?>">
        </div>
        <div class="col-md-6 mb-2">
          <label class="form-label small"><?= $editableKeys['weight_nonacademic'] ?></label>
          <input type="number" step="0.1" min="0" name="weight_nonacademic" class="form-control" value="<?= htmlspecialchars($config['weight_nonacademic']) ?>">
        </div>
      </div>
    </div>

    <div class="card stat-card p-3 mb-3">
      <strong>Non-Academic Category Weights</strong>
      <p class="small text-muted">How much each activity type counts within the Non-Academic score.</p>
      <div class="row">
        <?php foreach (['weight_certifications','weight_projects','weight_internships','weight_trainings','weight_achievements','weight_extracurricular'] as $key): ?>
          <div class="col-md-4 mb-2">
            <label class="form-label small"><?= $editableKeys[$key] ?></label>
            <input type="number" step="0.1" min="0" name="<?= $key ?>" class="form-control" value="<?= htmlspecialchars($config[$key]) ?>">
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="card stat-card p-3 mb-3">
      <strong>Category Caps</strong>
      <p class="small text-muted">How many recorded items in a category count as a "full" (100%) score for that category.</p>
      <div class="row">
        <?php foreach (['cap_certifications','cap_projects','cap_internships','cap_trainings','cap_achievements','cap_extracurricular'] as $key): ?>
          <div class="col-md-4 mb-2">
            <label class="form-label small"><?= $editableKeys[$key] ?></label>
            <input type="number" step="1" min="1" name="<?= $key ?>" class="form-control" value="<?= htmlspecialchars($config[$key]) ?>">
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="card stat-card p-3 mb-3">
      <strong>Grading Scale</strong>
      <div class="row">
        <div class="col-md-6 mb-2">
          <label class="form-label small"><?= $editableKeys['max_gpa_scale'] ?></label>
          <input type="number" step="0.1" min="1" name="max_gpa_scale" class="form-control" value="<?= htmlspecialchars($config['max_gpa_scale']) ?>">
        </div>
        <div class="col-md-6 mb-2">
          <label class="form-label small"><?= $editableKeys['improvement_threshold'] ?></label>
          <input type="number" step="0.1" min="0" name="improvement_threshold" class="form-control" value="<?= htmlspecialchars($config['improvement_threshold']) ?>">
        </div>
      </div>
    </div>

    <button type="submit" class="btn btn-primary">Save Settings</button>
  </form>
</div>
</body>
</html>
