<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/security.php';
require_student_login();

$pdo = get_db_connection();
$studentId = (int) $_SESSION['student_id'];
$errors = [];
$success = '';

function fetch_own_project(PDO $pdo, int $projectId, int $studentId): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM projects WHERE project_id = ? AND student_id = ?');
    $stmt->execute([$projectId, $studentId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'delete') {
        $projectId = (int) ($_POST['project_id'] ?? 0);
        $existing = fetch_own_project($pdo, $projectId, $studentId);
        if ($existing) {
            if (!empty($existing['project_image'])) @unlink(UPLOAD_BASE_PATH . $existing['project_image']);
            if (!empty($existing['project_document'])) @unlink(UPLOAD_BASE_PATH . $existing['project_document']);
            $pdo->prepare('DELETE FROM projects WHERE project_id = ?')->execute([$projectId]);
            log_activity((int) $_SESSION['user_id'], 'project_deleted', "project_id=$projectId");
            $success = 'Project deleted.';
        } else {
            $errors[] = 'Project not found or you do not have permission to delete it.';
        }
    } elseif ($action === 'toggle_visibility') {
        $projectId = (int) ($_POST['project_id'] ?? 0);
        if (fetch_own_project($pdo, $projectId, $studentId)) {
            $pdo->prepare('UPDATE projects SET is_visible = NOT is_visible WHERE project_id = ?')->execute([$projectId]);
            $success = 'Portfolio visibility updated.';
        }
    } else {
        $title       = clean_str($_POST['title'] ?? '');
        $description = clean_str($_POST['description'] ?? '');
        $problem     = clean_str($_POST['problem_statement'] ?? '');
        $tech        = clean_str($_POST['technologies_used'] ?? '');
        $role        = clean_str($_POST['role'] ?? '');
        $startDate   = clean_str($_POST['start_date'] ?? '');
        $endDate     = clean_str($_POST['end_date'] ?? '');
        $githubUrl   = clean_str($_POST['github_url'] ?? '');
        $demoUrl     = clean_str($_POST['demo_url'] ?? '');
        $teamInfo    = clean_str($_POST['team_info'] ?? '');
        $projectId   = (int) ($_POST['project_id'] ?? 0);

        if ($title === '') $errors[] = 'Project title is required.';
        if ($startDate !== '' && $endDate !== '' && $endDate < $startDate) {
            $errors[] = 'End date cannot be before the start date.';
        }
        foreach (['GitHub' => $githubUrl, 'Demo' => $demoUrl] as $label => $url) {
            if ($url !== '' && !filter_var($url, FILTER_VALIDATE_URL)) {
                $errors[] = "$label URL is not valid.";
            }
        }

        $imagePath = null;
        if (!empty($_FILES['project_image']['name'])) {
            $err = validate_upload($_FILES['project_image'], ALLOWED_IMAGE_TYPES, 3 * 1024 * 1024);
            if ($err) $errors[] = $err; else $imagePath = store_upload($_FILES['project_image'], 'projects');
        }
        $docPath = null;
        if (!empty($_FILES['project_document']['name'])) {
            $err = validate_upload($_FILES['project_document'], ALLOWED_DOC_TYPES);
            if ($err) $errors[] = $err; else $docPath = store_upload($_FILES['project_document'], 'projects');
        }

        if (empty($errors)) {
            if ($action === 'edit' && $projectId > 0) {
                $existing = fetch_own_project($pdo, $projectId, $studentId);
                if (!$existing) {
                    $errors[] = 'Project not found or you do not have permission to edit it.';
                } else {
                    $keepImage = $imagePath ?? $existing['project_image'];
                    $keepDoc   = $docPath ?? $existing['project_document'];
                    if ($imagePath && !empty($existing['project_image'])) @unlink(UPLOAD_BASE_PATH . $existing['project_image']);
                    if ($docPath && !empty($existing['project_document'])) @unlink(UPLOAD_BASE_PATH . $existing['project_document']);

                    $stmt = $pdo->prepare(
                        'UPDATE projects SET title=?, description=?, problem_statement=?, technologies_used=?, role=?,
                         start_date=?, end_date=?, github_url=?, demo_url=?, project_image=?, project_document=?, team_info=?,
                         verification_status="pending", rejection_reason=NULL, verified_by=NULL, verified_at=NULL
                         WHERE project_id=?'
                    );
                    $stmt->execute([
                        $title, $description ?: null, $problem ?: null, $tech ?: null, $role ?: null,
                        $startDate ?: null, $endDate ?: null, $githubUrl ?: null, $demoUrl ?: null,
                        $keepImage, $keepDoc, $teamInfo ?: null, $projectId,
                    ]);
                    log_activity((int) $_SESSION['user_id'], 'project_updated', "project_id=$projectId");
                    $success = 'Project updated and resubmitted for verification.';
                }
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO projects (student_id, title, description, problem_statement, technologies_used, role,
                     start_date, end_date, github_url, demo_url, project_image, project_document, team_info, verification_status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, "pending")'
                );
                $stmt->execute([
                    $studentId, $title, $description ?: null, $problem ?: null, $tech ?: null, $role ?: null,
                    $startDate ?: null, $endDate ?: null, $githubUrl ?: null, $demoUrl ?: null,
                    $imagePath, $docPath, $teamInfo ?: null,
                ]);
                log_activity((int) $_SESSION['user_id'], 'project_added', $title);
                $success = 'Project added and submitted for verification.';
            }
        }
    }
}

$projects = $pdo->prepare('SELECT * FROM projects WHERE student_id = ? ORDER BY created_at DESC');
$projects->execute([$studentId]);
$projects = $projects->fetchAll();

function status_badge(string $status, ?string $reason = null): string
{
    $map = ['pending' => 'badge-pending', 'verified' => 'badge-verified', 'rejected' => 'badge-rejected'];
    $html = '<span class="badge ' . $map[$status] . '">' . ucfirst($status) . '</span>';
    if ($status === 'rejected' && $reason) {
        $html .= '<small class="text-danger d-block mt-1">Reason: ' . htmlspecialchars($reason) . '</small>';
    }
    return $html;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Projects - <?= htmlspecialchars(APP_NAME) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
<?php include __DIR__ . '/../includes/student_sidebar.php'; ?>

<div class="app-main">
  <div class="d-flex justify-content-between align-items-center mb-4">
    <h3 class="fw-bold mb-0">Projects</h3>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addModal">+ Add Project</button>
  </div>

  <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>
  <?php if ($errors): ?>
    <div class="alert alert-danger"><ul class="mb-0"><?php foreach ($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?></ul></div>
  <?php endif; ?>

  <div class="row g-3">
    <?php foreach ($projects as $p): ?>
      <div class="col-md-6 col-lg-4">
        <div class="card stat-card h-100">
          <?php if ($p['project_image']): ?>
            <img src="../uploads/<?= htmlspecialchars($p['project_image']) ?>" class="card-img-top" style="height:160px;object-fit:cover;">
          <?php else: ?>
            <div class="bg-light d-flex align-items-center justify-content-center" style="height:160px;">
              <span class="text-muted">No image</span>
            </div>
          <?php endif; ?>
          <div class="card-body d-flex flex-column">
            <h6 class="fw-bold mb-1"><?= htmlspecialchars($p['title']) ?></h6>
            <?php if ($p['role']): ?><p class="mb-1 small text-muted"><?= htmlspecialchars($p['role']) ?></p><?php endif; ?>
            <?php if ($p['description']): ?><p class="mb-2 small"><?= htmlspecialchars(mb_strimwidth($p['description'], 0, 100, '...')) ?></p><?php endif; ?>
            <?php if ($p['technologies_used']): ?>
              <p class="mb-2 small">
                <?php foreach (explode(',', $p['technologies_used']) as $t): ?>
                  <span class="badge bg-light text-dark border"><?= htmlspecialchars(trim($t)) ?></span>
                <?php endforeach; ?>
              </p>
            <?php endif; ?>
            <div class="mb-2"><?= status_badge($p['verification_status'], $p['rejection_reason']) ?>
              <span class="badge <?= $p['is_visible'] ? 'bg-success' : 'bg-secondary' ?>"><?= $p['is_visible'] ? 'Visible' : 'Hidden' ?></span>
            </div>
            <div class="mb-2 small">
              <?php if ($p['github_url']): ?><a href="<?= htmlspecialchars($p['github_url']) ?>" target="_blank">GitHub</a> <?php endif; ?>
              <?php if ($p['demo_url']): ?>· <a href="<?= htmlspecialchars($p['demo_url']) ?>" target="_blank">Live Demo</a><?php endif; ?>
              <?php if ($p['project_document']): ?>· <a href="../uploads/<?= htmlspecialchars($p['project_document']) ?>" target="_blank">Document</a><?php endif; ?>
            </div>
            <div class="mt-auto d-flex gap-1 flex-wrap">
              <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#editModal<?= $p['project_id'] ?>">Edit</button>
              <form method="POST" class="d-inline">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="toggle_visibility">
                <input type="hidden" name="project_id" value="<?= $p['project_id'] ?>">
                <button class="btn btn-sm btn-outline-info"><?= $p['is_visible'] ? 'Hide' : 'Show' ?></button>
              </form>
              <form method="POST" class="d-inline" onsubmit="return confirm('Delete this project?');">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="project_id" value="<?= $p['project_id'] ?>">
                <button class="btn btn-sm btn-outline-danger">Delete</button>
              </form>
            </div>
          </div>
        </div>
      </div>

      <!-- Edit Modal -->
      <div class="modal fade" id="editModal<?= $p['project_id'] ?>" tabindex="-1">
        <div class="modal-dialog modal-lg">
          <div class="modal-content">
            <form method="POST" enctype="multipart/form-data">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="edit">
              <input type="hidden" name="project_id" value="<?= $p['project_id'] ?>">
              <div class="modal-header"><h5 class="modal-title">Edit Project</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
              <div class="modal-body">
                <div class="mb-2"><label class="form-label">Title</label>
                  <input type="text" name="title" class="form-control" required value="<?= htmlspecialchars($p['title']) ?>"></div>
                <div class="mb-2"><label class="form-label">Description</label>
                  <textarea name="description" class="form-control" rows="2"><?= htmlspecialchars($p['description'] ?? '') ?></textarea></div>
                <div class="mb-2"><label class="form-label">Problem Statement</label>
                  <textarea name="problem_statement" class="form-control" rows="2"><?= htmlspecialchars($p['problem_statement'] ?? '') ?></textarea></div>
                <div class="row">
                  <div class="col-md-6 mb-2"><label class="form-label">Technologies Used (comma-separated)</label>
                    <input type="text" name="technologies_used" class="form-control" value="<?= htmlspecialchars($p['technologies_used'] ?? '') ?>"></div>
                  <div class="col-md-6 mb-2"><label class="form-label">Your Role</label>
                    <input type="text" name="role" class="form-control" value="<?= htmlspecialchars($p['role'] ?? '') ?>"></div>
                </div>
                <div class="row">
                  <div class="col-md-6 mb-2"><label class="form-label">Start Date</label>
                    <input type="date" name="start_date" class="form-control" value="<?= htmlspecialchars($p['start_date'] ?? '') ?>"></div>
                  <div class="col-md-6 mb-2"><label class="form-label">End Date</label>
                    <input type="date" name="end_date" class="form-control" value="<?= htmlspecialchars($p['end_date'] ?? '') ?>"></div>
                </div>
                <div class="row">
                  <div class="col-md-6 mb-2"><label class="form-label">GitHub URL</label>
                    <input type="url" name="github_url" class="form-control" value="<?= htmlspecialchars($p['github_url'] ?? '') ?>"></div>
                  <div class="col-md-6 mb-2"><label class="form-label">Demo URL</label>
                    <input type="url" name="demo_url" class="form-control" value="<?= htmlspecialchars($p['demo_url'] ?? '') ?>"></div>
                </div>
                <div class="mb-2"><label class="form-label">Team / Project Info</label>
                  <input type="text" name="team_info" class="form-control" value="<?= htmlspecialchars($p['team_info'] ?? '') ?>"></div>
                <div class="row">
                  <div class="col-md-6 mb-2"><label class="form-label">Replace Image</label>
                    <input type="file" name="project_image" class="form-control" accept=".jpg,.jpeg,.png,.webp"></div>
                  <div class="col-md-6 mb-2"><label class="form-label">Replace Document</label>
                    <input type="file" name="project_document" class="form-control" accept=".pdf,.jpg,.jpeg,.png"></div>
                </div>
                <p class="small text-muted mb-0">Editing will reset this project's status to "Pending" for re-verification.</p>
              </div>
              <div class="modal-footer"><button type="submit" class="btn btn-primary">Save Changes</button></div>
            </form>
          </div>
        </div>
      </div>
    <?php endforeach; ?>

    <?php if (!$projects): ?>
      <div class="col-12"><div class="card stat-card p-4 text-center text-muted">No projects yet. Click "Add Project" to get started.</div></div>
    <?php endif; ?>
  </div>
</div>

<!-- Add Modal -->
<div class="modal fade" id="addModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <form method="POST" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add">
        <div class="modal-header"><h5 class="modal-title">Add Project</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
          <div class="mb-2"><label class="form-label">Title</label>
            <input type="text" name="title" class="form-control" required></div>
          <div class="mb-2"><label class="form-label">Description</label>
            <textarea name="description" class="form-control" rows="2"></textarea></div>
          <div class="mb-2"><label class="form-label">Problem Statement</label>
            <textarea name="problem_statement" class="form-control" rows="2"></textarea></div>
          <div class="row">
            <div class="col-md-6 mb-2"><label class="form-label">Technologies Used (comma-separated)</label>
              <input type="text" name="technologies_used" class="form-control" placeholder="PHP, MySQL, Bootstrap"></div>
            <div class="col-md-6 mb-2"><label class="form-label">Your Role</label>
              <input type="text" name="role" class="form-control"></div>
          </div>
          <div class="row">
            <div class="col-md-6 mb-2"><label class="form-label">Start Date</label>
              <input type="date" name="start_date" class="form-control"></div>
            <div class="col-md-6 mb-2"><label class="form-label">End Date</label>
              <input type="date" name="end_date" class="form-control"></div>
          </div>
          <div class="row">
            <div class="col-md-6 mb-2"><label class="form-label">GitHub URL</label>
              <input type="url" name="github_url" class="form-control" placeholder="https://github.com/..."></div>
            <div class="col-md-6 mb-2"><label class="form-label">Demo URL</label>
              <input type="url" name="demo_url" class="form-control" placeholder="https://..."></div>
          </div>
          <div class="mb-2"><label class="form-label">Team / Project Info</label>
            <input type="text" name="team_info" class="form-control" placeholder="Solo project, or team of 3"></div>
          <div class="row">
            <div class="col-md-6 mb-2"><label class="form-label">Project Image</label>
              <input type="file" name="project_image" class="form-control" accept=".jpg,.jpeg,.png,.webp">
              <div class="form-text">Max 3MB.</div></div>
            <div class="col-md-6 mb-2"><label class="form-label">Project Document</label>
              <input type="file" name="project_document" class="form-control" accept=".pdf,.jpg,.jpeg,.png">
              <div class="form-text">Max 5MB.</div></div>
          </div>
        </div>
        <div class="modal-footer"><button type="submit" class="btn btn-primary">Add Project</button></div>
      </form>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
