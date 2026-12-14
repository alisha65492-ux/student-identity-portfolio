<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/security.php';
require_student_login();

$pdo = get_db_connection();
$studentId = (int) $_SESSION['student_id'];
$errors = [];
$success = '';
$types = ['club','sport','event','volunteering','leadership','community'];

function fetch_own_activity(PDO $pdo, int $id, int $studentId): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM extracurricular_activities WHERE activity_id = ? AND student_id = ?');
    $stmt->execute([$id, $studentId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'delete') {
        $id = (int) ($_POST['activity_id'] ?? 0);
        if (fetch_own_activity($pdo, $id, $studentId)) {
            $pdo->prepare('DELETE FROM extracurricular_activities WHERE activity_id = ?')->execute([$id]);
            log_activity((int) $_SESSION['user_id'], 'extracurricular_deleted', "activity_id=$id");
            $success = 'Activity deleted.';
        } else {
            $errors[] = 'Activity not found or you do not have permission to delete it.';
        }
    } elseif ($action === 'toggle_visibility') {
        $id = (int) ($_POST['activity_id'] ?? 0);
        if (fetch_own_activity($pdo, $id, $studentId)) {
            $pdo->prepare('UPDATE extracurricular_activities SET is_visible = NOT is_visible WHERE activity_id = ?')->execute([$id]);
            $success = 'Portfolio visibility updated.';
        }
    } else {
        $name        = clean_str($_POST['activity_name'] ?? '');
        $type        = $_POST['activity_type'] ?? 'club';
        $description = clean_str($_POST['description'] ?? '');
        $date        = clean_str($_POST['activity_date'] ?? '');
        $id          = (int) ($_POST['activity_id'] ?? 0);

        if ($name === '') $errors[] = 'Activity name is required.';
        if (!in_array($type, $types, true)) $errors[] = 'Invalid activity type.';

        if (empty($errors)) {
            if ($action === 'edit' && $id > 0) {
                $existing = fetch_own_activity($pdo, $id, $studentId);
                if (!$existing) {
                    $errors[] = 'Activity not found or you do not have permission to edit it.';
                } else {
                    $stmt = $pdo->prepare(
                        'UPDATE extracurricular_activities SET activity_name=?, activity_type=?, description=?, activity_date=? WHERE activity_id=?'
                    );
                    $stmt->execute([$name, $type, $description ?: null, $date ?: null, $id]);
                    log_activity((int) $_SESSION['user_id'], 'extracurricular_updated', "activity_id=$id");
                    $success = 'Activity updated.';
                }
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO extracurricular_activities (student_id, activity_name, activity_type, description, activity_date) VALUES (?, ?, ?, ?, ?)'
                );
                $stmt->execute([$studentId, $name, $type, $description ?: null, $date ?: null]);
                log_activity((int) $_SESSION['user_id'], 'extracurricular_added', $name);
                $success = 'Activity added.';
            }
        }
    }
}

$activities = $pdo->prepare('SELECT * FROM extracurricular_activities WHERE student_id = ? ORDER BY activity_date DESC, created_at DESC');
$activities->execute([$studentId]);
$activities = $activities->fetchAll();

$typeIcons = ['club' => '🎭', 'sport' => '⚽', 'event' => '🎪', 'volunteering' => '🤲', 'leadership' => '🧭', 'community' => '🏘️'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Extracurricular Activities - <?= htmlspecialchars(APP_NAME) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
<?php include __DIR__ . '/../includes/student_sidebar.php'; ?>

<div class="app-main">
  <div class="d-flex justify-content-between align-items-center mb-4">
    <h3 class="fw-bold mb-0">Extracurricular Activities</h3>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addModal">+ Add Activity</button>
  </div>

  <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>
  <?php if ($errors): ?>
    <div class="alert alert-danger"><ul class="mb-0"><?php foreach ($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?></ul></div>
  <?php endif; ?>

  <div class="card stat-card p-3">
    <table class="table align-middle">
      <thead><tr><th>Activity</th><th>Type</th><th>Date</th><th>Visibility</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($activities as $a): ?>
        <tr>
          <td><?= $typeIcons[$a['activity_type']] ?> <?= htmlspecialchars($a['activity_name']) ?>
            <?php if ($a['description']): ?><br><small class="text-muted"><?= htmlspecialchars(mb_strimwidth($a['description'], 0, 80, '...')) ?></small><?php endif; ?>
          </td>
          <td><?= ucfirst($a['activity_type']) ?></td>
          <td><?= htmlspecialchars($a['activity_date'] ?? '-') ?></td>
          <td><span class="badge <?= $a['is_visible'] ? 'bg-success' : 'bg-secondary' ?>"><?= $a['is_visible'] ? 'Visible' : 'Hidden' ?></span></td>
          <td class="text-nowrap">
            <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#editModal<?= $a['activity_id'] ?>">Edit</button>
            <form method="POST" class="d-inline">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="toggle_visibility">
              <input type="hidden" name="activity_id" value="<?= $a['activity_id'] ?>">
              <button class="btn btn-sm btn-outline-info"><?= $a['is_visible'] ? 'Hide' : 'Show' ?></button>
            </form>
            <form method="POST" class="d-inline" onsubmit="return confirm('Delete this activity?');">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="activity_id" value="<?= $a['activity_id'] ?>">
              <button class="btn btn-sm btn-outline-danger">Delete</button>
            </form>
          </td>
        </tr>

        <div class="modal fade" id="editModal<?= $a['activity_id'] ?>" tabindex="-1">
          <div class="modal-dialog">
            <div class="modal-content">
              <form method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="activity_id" value="<?= $a['activity_id'] ?>">
                <div class="modal-header"><h5 class="modal-title">Edit Activity</h5>
                  <button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <div class="modal-body">
                  <div class="mb-2"><label class="form-label">Activity Name</label>
                    <input type="text" name="activity_name" class="form-control" required value="<?= htmlspecialchars($a['activity_name']) ?>"></div>
                  <div class="mb-2"><label class="form-label">Type</label>
                    <select name="activity_type" class="form-select">
                      <?php foreach ($types as $t): ?><option value="<?= $t ?>" <?= $a['activity_type'] === $t ? 'selected' : '' ?>><?= ucfirst($t) ?></option><?php endforeach; ?>
                    </select></div>
                  <div class="mb-2"><label class="form-label">Date</label>
                    <input type="date" name="activity_date" class="form-control" value="<?= htmlspecialchars($a['activity_date'] ?? '') ?>"></div>
                  <div class="mb-2"><label class="form-label">Description</label>
                    <textarea name="description" class="form-control" rows="2"><?= htmlspecialchars($a['description'] ?? '') ?></textarea></div>
                </div>
                <div class="modal-footer"><button type="submit" class="btn btn-primary">Save Changes</button></div>
              </form>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
      <?php if (!$activities): ?><tr><td colspan="5" class="text-center text-muted py-4">No extracurricular activities yet.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="modal fade" id="addModal" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <form method="POST">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add">
        <div class="modal-header"><h5 class="modal-title">Add Activity</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
          <div class="mb-2"><label class="form-label">Activity Name</label>
            <input type="text" name="activity_name" class="form-control" required placeholder="e.g. Robotics Club"></div>
          <div class="mb-2"><label class="form-label">Type</label>
            <select name="activity_type" class="form-select">
              <?php foreach ($types as $t): ?><option value="<?= $t ?>"><?= ucfirst($t) ?></option><?php endforeach; ?>
            </select></div>
          <div class="mb-2"><label class="form-label">Date</label>
            <input type="date" name="activity_date" class="form-control"></div>
          <div class="mb-2"><label class="form-label">Description</label>
            <textarea name="description" class="form-control" rows="2"></textarea></div>
        </div>
        <div class="modal-footer"><button type="submit" class="btn btn-primary">Add Activity</button></div>
      </form>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
