<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/security.php';
require_student_login();

$pdo = get_db_connection();
$studentId = (int) $_SESSION['student_id'];
$errors = [];
$success = '';

function fetch_own_internship(PDO $pdo, int $id, int $studentId): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM internships WHERE internship_id = ? AND student_id = ?');
    $stmt->execute([$id, $studentId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'delete') {
        $id = (int) ($_POST['internship_id'] ?? 0);
        $existing = fetch_own_internship($pdo, $id, $studentId);
        if ($existing) {
            if (!empty($existing['document_file'])) @unlink(UPLOAD_BASE_PATH . $existing['document_file']);
            $pdo->prepare('DELETE FROM internships WHERE internship_id = ?')->execute([$id]);
            log_activity((int) $_SESSION['user_id'], 'internship_deleted', "internship_id=$id");
            $success = 'Internship deleted.';
        } else {
            $errors[] = 'Internship not found or you do not have permission to delete it.';
        }
    } elseif ($action === 'toggle_visibility') {
        $id = (int) ($_POST['internship_id'] ?? 0);
        if (fetch_own_internship($pdo, $id, $studentId)) {
            $pdo->prepare('UPDATE internships SET is_visible = NOT is_visible WHERE internship_id = ?')->execute([$id]);
            $success = 'Portfolio visibility updated.';
        }
    } else {
        $org             = clean_str($_POST['organization'] ?? '');
        $position        = clean_str($_POST['position'] ?? '');
        $description     = clean_str($_POST['description'] ?? '');
        $startDate       = clean_str($_POST['start_date'] ?? '');
        $endDate         = clean_str($_POST['end_date'] ?? '');
        $responsibilities = clean_str($_POST['responsibilities'] ?? '');
        $skillsGained    = clean_str($_POST['skills_gained'] ?? '');
        $id              = (int) ($_POST['internship_id'] ?? 0);

        if ($org === '')      $errors[] = 'Organization is required.';
        if ($position === '') $errors[] = 'Position is required.';
        if ($startDate !== '' && $endDate !== '' && $endDate < $startDate) {
            $errors[] = 'End date cannot be before the start date.';
        }

        $docPath = null;
        if (!empty($_FILES['document_file']['name'])) {
            $err = validate_upload($_FILES['document_file'], ALLOWED_DOC_TYPES);
            if ($err) $errors[] = $err; else $docPath = store_upload($_FILES['document_file'], 'internships');
        }

        if (empty($errors)) {
            if ($action === 'edit' && $id > 0) {
                $existing = fetch_own_internship($pdo, $id, $studentId);
                if (!$existing) {
                    $errors[] = 'Internship not found or you do not have permission to edit it.';
                } else {
                    $keepDoc = $docPath ?? $existing['document_file'];
                    if ($docPath && !empty($existing['document_file'])) @unlink(UPLOAD_BASE_PATH . $existing['document_file']);

                    $stmt = $pdo->prepare(
                        'UPDATE internships SET organization=?, position=?, description=?, start_date=?, end_date=?,
                         responsibilities=?, skills_gained=?, document_file=?, verification_status="pending",
                         rejection_reason=NULL, verified_by=NULL, verified_at=NULL WHERE internship_id=?'
                    );
                    $stmt->execute([
                        $org, $position, $description ?: null, $startDate ?: null, $endDate ?: null,
                        $responsibilities ?: null, $skillsGained ?: null, $keepDoc, $id,
                    ]);
                    log_activity((int) $_SESSION['user_id'], 'internship_updated', "internship_id=$id");
                    $success = 'Internship updated and resubmitted for verification.';
                }
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO internships (student_id, organization, position, description, start_date, end_date,
                     responsibilities, skills_gained, document_file, verification_status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, "pending")'
                );
                $stmt->execute([
                    $studentId, $org, $position, $description ?: null, $startDate ?: null, $endDate ?: null,
                    $responsibilities ?: null, $skillsGained ?: null, $docPath,
                ]);
                log_activity((int) $_SESSION['user_id'], 'internship_added', "$position at $org");
                $success = 'Internship added and submitted for verification.';
            }
        }
    }
}

$internships = $pdo->prepare('SELECT * FROM internships WHERE student_id = ? ORDER BY created_at DESC');
$internships->execute([$studentId]);
$internships = $internships->fetchAll();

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
<title>Internships - <?= htmlspecialchars(APP_NAME) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
<?php include __DIR__ . '/../includes/student_sidebar.php'; ?>

<div class="app-main">
  <div class="d-flex justify-content-between align-items-center mb-4">
    <h3 class="fw-bold mb-0">Internships</h3>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addModal">+ Add Internship</button>
  </div>

  <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>
  <?php if ($errors): ?>
    <div class="alert alert-danger"><ul class="mb-0"><?php foreach ($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?></ul></div>
  <?php endif; ?>

  <div class="card stat-card p-3">
    <table class="table align-middle">
      <thead><tr><th>Organization</th><th>Position</th><th>Duration</th><th>Status</th><th>Visibility</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($internships as $i): ?>
        <tr>
          <td><?= htmlspecialchars($i['organization']) ?></td>
          <td><?= htmlspecialchars($i['position']) ?></td>
          <td><?= htmlspecialchars($i['start_date'] ?? '-') ?> to <?= htmlspecialchars($i['end_date'] ?? 'Present') ?></td>
          <td><?= status_badge($i['verification_status'], $i['rejection_reason']) ?></td>
          <td><span class="badge <?= $i['is_visible'] ? 'bg-success' : 'bg-secondary' ?>"><?= $i['is_visible'] ? 'Visible' : 'Hidden' ?></span></td>
          <td class="text-nowrap">
            <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#editModal<?= $i['internship_id'] ?>">Edit</button>
            <form method="POST" class="d-inline">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="toggle_visibility">
              <input type="hidden" name="internship_id" value="<?= $i['internship_id'] ?>">
              <button class="btn btn-sm btn-outline-info"><?= $i['is_visible'] ? 'Hide' : 'Show' ?></button>
            </form>
            <form method="POST" class="d-inline" onsubmit="return confirm('Delete this internship?');">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="internship_id" value="<?= $i['internship_id'] ?>">
              <button class="btn btn-sm btn-outline-danger">Delete</button>
            </form>
          </td>
        </tr>

        <div class="modal fade" id="editModal<?= $i['internship_id'] ?>" tabindex="-1">
          <div class="modal-dialog modal-lg">
            <div class="modal-content">
              <form method="POST" enctype="multipart/form-data">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="internship_id" value="<?= $i['internship_id'] ?>">
                <div class="modal-header"><h5 class="modal-title">Edit Internship</h5>
                  <button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <div class="modal-body">
                  <div class="row">
                    <div class="col-md-6 mb-2"><label class="form-label">Organization</label>
                      <input type="text" name="organization" class="form-control" required value="<?= htmlspecialchars($i['organization']) ?>"></div>
                    <div class="col-md-6 mb-2"><label class="form-label">Position</label>
                      <input type="text" name="position" class="form-control" required value="<?= htmlspecialchars($i['position']) ?>"></div>
                  </div>
                  <div class="mb-2"><label class="form-label">Description</label>
                    <textarea name="description" class="form-control" rows="2"><?= htmlspecialchars($i['description'] ?? '') ?></textarea></div>
                  <div class="row">
                    <div class="col-md-6 mb-2"><label class="form-label">Start Date</label>
                      <input type="date" name="start_date" class="form-control" value="<?= htmlspecialchars($i['start_date'] ?? '') ?>"></div>
                    <div class="col-md-6 mb-2"><label class="form-label">End Date</label>
                      <input type="date" name="end_date" class="form-control" value="<?= htmlspecialchars($i['end_date'] ?? '') ?>"></div>
                  </div>
                  <div class="mb-2"><label class="form-label">Responsibilities</label>
                    <textarea name="responsibilities" class="form-control" rows="2"><?= htmlspecialchars($i['responsibilities'] ?? '') ?></textarea></div>
                  <div class="mb-2"><label class="form-label">Skills Gained (comma-separated)</label>
                    <input type="text" name="skills_gained" class="form-control" value="<?= htmlspecialchars($i['skills_gained'] ?? '') ?>"></div>
                  <div class="mb-2"><label class="form-label">Replace Certificate/Document</label>
                    <input type="file" name="document_file" class="form-control" accept=".pdf,.jpg,.jpeg,.png"></div>
                  <p class="small text-muted mb-0">Editing will reset this internship's status to "Pending" for re-verification.</p>
                </div>
                <div class="modal-footer"><button type="submit" class="btn btn-primary">Save Changes</button></div>
              </form>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
      <?php if (!$internships): ?><tr><td colspan="6" class="text-center text-muted py-4">No internships yet.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Add Modal -->
<div class="modal fade" id="addModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <form method="POST" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add">
        <div class="modal-header"><h5 class="modal-title">Add Internship</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
          <div class="row">
            <div class="col-md-6 mb-2"><label class="form-label">Organization</label>
              <input type="text" name="organization" class="form-control" required></div>
            <div class="col-md-6 mb-2"><label class="form-label">Position</label>
              <input type="text" name="position" class="form-control" required></div>
          </div>
          <div class="mb-2"><label class="form-label">Description</label>
            <textarea name="description" class="form-control" rows="2"></textarea></div>
          <div class="row">
            <div class="col-md-6 mb-2"><label class="form-label">Start Date</label>
              <input type="date" name="start_date" class="form-control"></div>
            <div class="col-md-6 mb-2"><label class="form-label">End Date</label>
              <input type="date" name="end_date" class="form-control">
              <div class="form-text">Leave blank if ongoing.</div></div>
          </div>
          <div class="mb-2"><label class="form-label">Responsibilities</label>
            <textarea name="responsibilities" class="form-control" rows="2"></textarea></div>
          <div class="mb-2"><label class="form-label">Skills Gained (comma-separated)</label>
            <input type="text" name="skills_gained" class="form-control" placeholder="Teamwork, Git, REST APIs"></div>
          <div class="mb-2"><label class="form-label">Certificate/Document</label>
            <input type="file" name="document_file" class="form-control" accept=".pdf,.jpg,.jpeg,.png">
            <div class="form-text">PDF, JPG, or PNG. Max 5MB.</div></div>
        </div>
        <div class="modal-footer"><button type="submit" class="btn btn-primary">Add Internship</button></div>
      </form>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
