<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/security.php';
require_student_login();

$pdo = get_db_connection();
$studentId = (int) $_SESSION['student_id'];
$errors = [];
$success = '';

function fetch_own_cert(PDO $pdo, int $certId, int $studentId): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM certifications WHERE certification_id = ? AND student_id = ?');
    $stmt->execute([$certId, $studentId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'delete') {
        $certId = (int) ($_POST['certification_id'] ?? 0);
        $existing = fetch_own_cert($pdo, $certId, $studentId);
        if ($existing) {
            if (!empty($existing['certificate_file'])) {
                @unlink(UPLOAD_BASE_PATH . $existing['certificate_file']);
            }
            $pdo->prepare('DELETE FROM certifications WHERE certification_id = ?')->execute([$certId]);
            log_activity((int) $_SESSION['user_id'], 'certification_deleted', "certification_id=$certId");
            $success = 'Certification deleted.';
        } else {
            $errors[] = 'Certification not found or you do not have permission to delete it.';
        }
    } elseif ($action === 'toggle_visibility') {
        $certId = (int) ($_POST['certification_id'] ?? 0);
        if (fetch_own_cert($pdo, $certId, $studentId)) {
            $pdo->prepare('UPDATE certifications SET is_visible = NOT is_visible WHERE certification_id = ?')->execute([$certId]);
            $success = 'Portfolio visibility updated.';
        }
    } else {
        $certName    = clean_str($_POST['certificate_name'] ?? '');
        $issuer      = clean_str($_POST['issuing_organization'] ?? '');
        $issueDate   = clean_str($_POST['issue_date'] ?? '');
        $expiryDate  = clean_str($_POST['expiry_date'] ?? '');
        $credentialId = clean_str($_POST['credential_id'] ?? '');
        $certUrl     = clean_str($_POST['certificate_url'] ?? '');
        $certId      = (int) ($_POST['certification_id'] ?? 0);

        if ($certName === '') $errors[] = 'Certificate name is required.';
        if ($issuer === '')   $errors[] = 'Issuing organization is required.';
        if ($certUrl !== '' && !filter_var($certUrl, FILTER_VALIDATE_URL)) {
            $errors[] = 'Certificate URL is not valid.';
        }
        if ($issueDate !== '' && $expiryDate !== '' && $expiryDate < $issueDate) {
            $errors[] = 'Expiry date cannot be before the issue date.';
        }

        $filePath = null;
        if (!empty($_FILES['certificate_file']['name'])) {
            $uploadError = validate_upload($_FILES['certificate_file'], ALLOWED_DOC_TYPES);
            if ($uploadError) {
                $errors[] = $uploadError;
            } else {
                $filePath = store_upload($_FILES['certificate_file'], 'certificates');
            }
        }

        if (empty($errors)) {
            if ($action === 'edit' && $certId > 0) {
                $existing = fetch_own_cert($pdo, $certId, $studentId);
                if (!$existing) {
                    $errors[] = 'Certification not found or you do not have permission to edit it.';
                } else {
                    $keepFile = $filePath ?? $existing['certificate_file'];
                    if ($filePath && !empty($existing['certificate_file'])) {
                        @unlink(UPLOAD_BASE_PATH . $existing['certificate_file']); // replace old file
                    }
                    // Editing resets status to pending for re-verification, same rule as academic records.
                    $stmt = $pdo->prepare(
                        'UPDATE certifications SET certificate_name=?, issuing_organization=?, issue_date=?, expiry_date=?,
                         credential_id=?, certificate_file=?, certificate_url=?, verification_status="pending",
                         rejection_reason=NULL, verified_by=NULL, verified_at=NULL WHERE certification_id=?'
                    );
                    $stmt->execute([
                        $certName, $issuer, $issueDate ?: null, $expiryDate ?: null,
                        $credentialId ?: null, $keepFile, $certUrl ?: null, $certId,
                    ]);
                    log_activity((int) $_SESSION['user_id'], 'certification_updated', "certification_id=$certId");
                    $success = 'Certification updated and resubmitted for verification.';
                }
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO certifications (student_id, certificate_name, issuing_organization, issue_date, expiry_date,
                     credential_id, certificate_file, certificate_url, verification_status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, "pending")'
                );
                $stmt->execute([$studentId, $certName, $issuer, $issueDate ?: null, $expiryDate ?: null, $credentialId ?: null, $filePath, $certUrl ?: null]);
                log_activity((int) $_SESSION['user_id'], 'certification_added', $certName);
                $success = 'Certification added and submitted for verification.';
            }
        }
    }
}

$certs = $pdo->prepare('SELECT * FROM certifications WHERE student_id = ? ORDER BY created_at DESC');
$certs->execute([$studentId]);
$certs = $certs->fetchAll();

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
<title>Certifications - <?= htmlspecialchars(APP_NAME) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
<?php include __DIR__ . '/../includes/student_sidebar.php'; ?>

<div class="app-main">
  <div class="d-flex justify-content-between align-items-center mb-4">
    <h3 class="fw-bold mb-0">Certifications</h3>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addModal">+ Add Certification</button>
  </div>

  <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>
  <?php if ($errors): ?>
    <div class="alert alert-danger"><ul class="mb-0"><?php foreach ($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?></ul></div>
  <?php endif; ?>

  <div class="row g-3">
    <?php foreach ($certs as $c): ?>
      <div class="col-md-6 col-lg-4">
        <div class="card stat-card p-3 h-100">
          <div class="d-flex justify-content-between">
            <h6 class="fw-bold mb-1"><?= htmlspecialchars($c['certificate_name']) ?></h6>
          </div>
          <p class="mb-1 small text-muted"><?= htmlspecialchars($c['issuing_organization']) ?></p>
          <p class="mb-1 small">
            Issued: <?= htmlspecialchars($c['issue_date'] ?? '-') ?>
            <?php if ($c['expiry_date']): ?> · Expires: <?= htmlspecialchars($c['expiry_date']) ?><?php endif; ?>
          </p>
          <?php if ($c['credential_id']): ?><p class="mb-1 small">Credential ID: <?= htmlspecialchars($c['credential_id']) ?></p><?php endif; ?>
          <div class="mb-2"><?= status_badge($c['verification_status'], $c['rejection_reason']) ?></div>

          <div class="mb-2">
            <?php if ($c['certificate_file']): ?>
              <a href="../uploads/<?= htmlspecialchars($c['certificate_file']) ?>" target="_blank" class="small">📎 View uploaded file</a><br>
            <?php endif; ?>
            <?php if ($c['certificate_url']): ?>
              <a href="<?= htmlspecialchars($c['certificate_url']) ?>" target="_blank" class="small">🔗 Verify online</a>
            <?php endif; ?>
          </div>

          <div class="mt-auto d-flex gap-1 flex-wrap">
            <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#editModal<?= $c['certification_id'] ?>">Edit</button>
            <form method="POST" class="d-inline">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="toggle_visibility">
              <input type="hidden" name="certification_id" value="<?= $c['certification_id'] ?>">
              <button class="btn btn-sm btn-outline-info"><?= $c['is_visible'] ? 'Hide from Portfolio' : 'Show in Portfolio' ?></button>
            </form>
            <form method="POST" class="d-inline" onsubmit="return confirm('Delete this certification?');">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="certification_id" value="<?= $c['certification_id'] ?>">
              <button class="btn btn-sm btn-outline-danger">Delete</button>
            </form>
          </div>
        </div>
      </div>

      <!-- Edit Modal -->
      <div class="modal fade" id="editModal<?= $c['certification_id'] ?>" tabindex="-1">
        <div class="modal-dialog">
          <div class="modal-content">
            <form method="POST" enctype="multipart/form-data">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="edit">
              <input type="hidden" name="certification_id" value="<?= $c['certification_id'] ?>">
              <div class="modal-header"><h5 class="modal-title">Edit Certification</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
              <div class="modal-body">
                <div class="mb-2"><label class="form-label">Certificate Name</label>
                  <input type="text" name="certificate_name" class="form-control" required value="<?= htmlspecialchars($c['certificate_name']) ?>"></div>
                <div class="mb-2"><label class="form-label">Issuing Organization</label>
                  <input type="text" name="issuing_organization" class="form-control" required value="<?= htmlspecialchars($c['issuing_organization']) ?>"></div>
                <div class="row">
                  <div class="col-6 mb-2"><label class="form-label">Issue Date</label>
                    <input type="date" name="issue_date" class="form-control" value="<?= htmlspecialchars($c['issue_date'] ?? '') ?>"></div>
                  <div class="col-6 mb-2"><label class="form-label">Expiry Date</label>
                    <input type="date" name="expiry_date" class="form-control" value="<?= htmlspecialchars($c['expiry_date'] ?? '') ?>"></div>
                </div>
                <div class="mb-2"><label class="form-label">Credential ID</label>
                  <input type="text" name="credential_id" class="form-control" value="<?= htmlspecialchars($c['credential_id'] ?? '') ?>"></div>
                <div class="mb-2"><label class="form-label">Certificate URL</label>
                  <input type="url" name="certificate_url" class="form-control" value="<?= htmlspecialchars($c['certificate_url'] ?? '') ?>"></div>
                <div class="mb-2"><label class="form-label">Replace File (optional)</label>
                  <input type="file" name="certificate_file" class="form-control" accept=".pdf,.jpg,.jpeg,.png">
                  <div class="form-text">PDF, JPG, or PNG. Max 5MB. Leave empty to keep the current file.</div>
                </div>
                <p class="small text-muted mb-0">Editing will reset this certification's status to "Pending" for re-verification.</p>
              </div>
              <div class="modal-footer"><button type="submit" class="btn btn-primary">Save Changes</button></div>
            </form>
          </div>
        </div>
      </div>
    <?php endforeach; ?>

    <?php if (!$certs): ?>
      <div class="col-12"><div class="card stat-card p-4 text-center text-muted">No certifications yet. Click "Add Certification" to get started.</div></div>
    <?php endif; ?>
  </div>
</div>

<!-- Add Modal -->
<div class="modal fade" id="addModal" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <form method="POST" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add">
        <div class="modal-header"><h5 class="modal-title">Add Certification</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
          <div class="mb-2"><label class="form-label">Certificate Name</label>
            <input type="text" name="certificate_name" class="form-control" required></div>
          <div class="mb-2"><label class="form-label">Issuing Organization</label>
            <input type="text" name="issuing_organization" class="form-control" required></div>
          <div class="row">
            <div class="col-6 mb-2"><label class="form-label">Issue Date</label>
              <input type="date" name="issue_date" class="form-control"></div>
            <div class="col-6 mb-2"><label class="form-label">Expiry Date</label>
              <input type="date" name="expiry_date" class="form-control"></div>
          </div>
          <div class="mb-2"><label class="form-label">Credential ID</label>
            <input type="text" name="credential_id" class="form-control"></div>
          <div class="mb-2"><label class="form-label">Certificate URL</label>
            <input type="url" name="certificate_url" class="form-control" placeholder="https://..."></div>
          <div class="mb-2"><label class="form-label">Upload Certificate File</label>
            <input type="file" name="certificate_file" class="form-control" accept=".pdf,.jpg,.jpeg,.png">
            <div class="form-text">PDF, JPG, or PNG. Max 5MB.</div>
          </div>
        </div>
        <div class="modal-footer"><button type="submit" class="btn btn-primary">Add Certification</button></div>
      </form>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
