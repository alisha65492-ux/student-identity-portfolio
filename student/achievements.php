<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/security.php';
require_student_login();

$pdo = get_db_connection();
$studentId = (int) $_SESSION['student_id'];
$errors = [];
$success = '';
$categories = ['award','competition','hackathon','leadership','volunteer','academic','other'];

function fetch_own_achievement(PDO $pdo, int $id, int $studentId): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM achievements WHERE achievement_id = ? AND student_id = ?');
    $stmt->execute([$id, $studentId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'delete') {
        $id = (int) ($_POST['achievement_id'] ?? 0);
        $existing = fetch_own_achievement($pdo, $id, $studentId);
        if ($existing) {
            if (!empty($existing['document_file'])) @unlink(UPLOAD_BASE_PATH . $existing['document_file']);
            $pdo->prepare('DELETE FROM achievements WHERE achievement_id = ?')->execute([$id]);
            log_activity((int) $_SESSION['user_id'], 'achievement_deleted', "achievement_id=$id");
            $success = 'Achievement deleted.';
        } else {
            $errors[] = 'Achievement not found or you do not have permission to delete it.';
        }
    } elseif ($action === 'toggle_visibility') {
        $id = (int) ($_POST['achievement_id'] ?? 0);
        if (fetch_own_achievement($pdo, $id, $studentId)) {
            $pdo->prepare('UPDATE achievements SET is_visible = NOT is_visible WHERE achievement_id = ?')->execute([$id]);
            $success = 'Portfolio visibility updated.';
        }
    } else {
        $title       = clean_str($_POST['title'] ?? '');
        $category    = $_POST['category'] ?? 'other';
        $description = clean_str($_POST['description'] ?? '');
        $date        = clean_str($_POST['achievement_date'] ?? '');
        $id          = (int) ($_POST['achievement_id'] ?? 0);

        if ($title === '') $errors[] = 'Title is required.';
        if (!in_array($category, $categories, true)) $errors[] = 'Invalid category.';

        $docPath = null;
        if (!empty($_FILES['document_file']['name'])) {
            $err = validate_upload($_FILES['document_file'], ALLOWED_DOC_TYPES);
            if ($err) $errors[] = $err; else $docPath = store_upload($_FILES['document_file'], 'achievements');
        }

        if (empty($errors)) {
            if ($action === 'edit' && $id > 0) {
                $existing = fetch_own_achievement($pdo, $id, $studentId);
                if (!$existing) {
                    $errors[] = 'Achievement not found or you do not have permission to edit it.';
                } else {
                    $keepDoc = $docPath ?? $existing['document_file'];
                    if ($docPath && !empty($existing['document_file'])) @unlink(UPLOAD_BASE_PATH . $existing['document_file']);
                    $stmt = $pdo->prepare(
                        'UPDATE achievements SET title=?, category=?, description=?, achievement_date=?, document_file=? WHERE achievement_id=?'
                    );
                    $stmt->execute([$title, $category, $description ?: null, $date ?: null, $keepDoc, $id]);
                    log_activity((int) $_SESSION['user_id'], 'achievement_updated', "achievement_id=$id");
                    $success = 'Achievement updated.';
                }
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO achievements (student_id, title, category, description, achievement_date, document_file) VALUES (?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([$studentId, $title, $category, $description ?: null, $date ?: null, $docPath]);
                log_activity((int) $_SESSION['user_id'], 'achievement_added', $title);
                $success = 'Achievement added.';
            }
        }
    }
}

$achievements = $pdo->prepare('SELECT * FROM achievements WHERE student_id = ? ORDER BY achievement_date DESC, created_at DESC');
$achievements->execute([$studentId]);
$achievements = $achievements->fetchAll();

$categoryIcons = ['award' => '🏅', 'competition' => '🥇', 'hackathon' => '💻', 'leadership' => '🧭', 'volunteer' => '🤝', 'academic' => '🎓', 'other' => '⭐'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Achievements - <?= htmlspecialchars(APP_NAME) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
<?php include __DIR__ . '/../includes/student_sidebar.php'; ?>

<div class="app-main">
  <div class="d-flex justify-content-between align-items-center mb-4">
    <h3 class="fw-bold mb-0">Achievements</h3>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addModal">+ Add Achievement</button>
  </div>

  <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>
  <?php if ($errors): ?>
    <div class="alert alert-danger"><ul class="mb-0"><?php foreach ($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?></ul></div>
  <?php endif; ?>

  <div class="row g-3">
    <?php foreach ($achievements as $a): ?>
      <div class="col-md-6 col-lg-4">
        <div class="card stat-card p-3 h-100">
          <div class="d-flex justify-content-between">
            <h6 class="fw-bold mb-1"><?= $categoryIcons[$a['category']] ?> <?= htmlspecialchars($a['title']) ?></h6>
          </div>
          <p class="mb-1 small text-muted"><?= ucfirst($a['category']) ?> <?= $a['achievement_date'] ? '· ' . htmlspecialchars($a['achievement_date']) : '' ?></p>
          <?php if ($a['description']): ?><p class="mb-2 small"><?= htmlspecialchars($a['description']) ?></p><?php endif; ?>
          <?php if ($a['document_file']): ?><a href="../uploads/<?= htmlspecialchars($a['document_file']) ?>" target="_blank" class="small d-block mb-2">📎 View document</a><?php endif; ?>
          <span class="badge <?= $a['is_visible'] ? 'bg-success' : 'bg-secondary' ?> mb-2" style="width:fit-content;"><?= $a['is_visible'] ? 'Visible in Portfolio' : 'Hidden' ?></span>
          <div class="mt-auto d-flex gap-1 flex-wrap">
            <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#editModal<?= $a['achievement_id'] ?>">Edit</button>
            <form method="POST" class="d-inline">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="toggle_visibility">
              <input type="hidden" name="achievement_id" value="<?= $a['achievement_id'] ?>">
              <button class="btn btn-sm btn-outline-info"><?= $a['is_visible'] ? 'Hide' : 'Show' ?></button>
            </form>
            <form method="POST" class="d-inline" onsubmit="return confirm('Delete this achievement?');">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="achievement_id" value="<?= $a['achievement_id'] ?>">
              <button class="btn btn-sm btn-outline-danger">Delete</button>
            </form>
          </div>
        </div>
      </div>

      <div class="modal fade" id="editModal<?= $a['achievement_id'] ?>" tabindex="-1">
        <div class="modal-dialog">
          <div class="modal-content">
            <form method="POST" enctype="multipart/form-data">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="edit">
              <input type="hidden" name="achievement_id" value="<?= $a['achievement_id'] ?>">
              <div class="modal-header"><h5 class="modal-title">Edit Achievement</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
              <div class="modal-body">
                <div class="mb-2"><label class="form-label">Title</label>
                  <input type="text" name="title" class="form-control" required value="<?= htmlspecialchars($a['title']) ?>"></div>
                <div class="mb-2"><label class="form-label">Category</label>
                  <select name="category" class="form-select">
                    <?php foreach ($categories as $c): ?>
                      <option value="<?= $c ?>" <?= $a['category'] === $c ? 'selected' : '' ?>><?= ucfirst($c) ?></option>
                    <?php endforeach; ?>
                  </select></div>
                <div class="mb-2"><label class="form-label">Date</label>
                  <input type="date" name="achievement_date" class="form-control" value="<?= htmlspecialchars($a['achievement_date'] ?? '') ?>"></div>
                <div class="mb-2"><label class="form-label">Description</label>
                  <textarea name="description" class="form-control" rows="2"><?= htmlspecialchars($a['description'] ?? '') ?></textarea></div>
                <div class="mb-2"><label class="form-label">Replace Document</label>
                  <input type="file" name="document_file" class="form-control" accept=".pdf,.jpg,.jpeg,.png"></div>
              </div>
              <div class="modal-footer"><button type="submit" class="btn btn-primary">Save Changes</button></div>
            </form>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
    <?php if (!$achievements): ?>
      <div class="col-12"><div class="card stat-card p-4 text-center text-muted">No achievements yet. Click "Add Achievement" to get started.</div></div>
    <?php endif; ?>
  </div>
</div>

<div class="modal fade" id="addModal" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <form method="POST" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add">
        <div class="modal-header"><h5 class="modal-title">Add Achievement</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
          <div class="mb-2"><label class="form-label">Title</label>
            <input type="text" name="title" class="form-control" required placeholder="e.g. 1st Place, National Hackathon"></div>
          <div class="mb-2"><label class="form-label">Category</label>
            <select name="category" class="form-select">
              <?php foreach ($categories as $c): ?><option value="<?= $c ?>"><?= ucfirst($c) ?></option><?php endforeach; ?>
            </select></div>
          <div class="mb-2"><label class="form-label">Date</label>
            <input type="date" name="achievement_date" class="form-control"></div>
          <div class="mb-2"><label class="form-label">Description</label>
            <textarea name="description" class="form-control" rows="2"></textarea></div>
          <div class="mb-2"><label class="form-label">Supporting Document</label>
            <input type="file" name="document_file" class="form-control" accept=".pdf,.jpg,.jpeg,.png">
            <div class="form-text">Optional. PDF, JPG, or PNG. Max 5MB.</div></div>
        </div>
        <div class="modal-footer"><button type="submit" class="btn btn-primary">Add Achievement</button></div>
      </form>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
