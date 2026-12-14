<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/security.php';
require_student_login();

$pdo = get_db_connection();
$studentId = (int) $_SESSION['student_id'];
$errors = [];
$success = '';

function fetch_own_record(PDO $pdo, int $recordId, int $studentId): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM academic_records WHERE record_id = ? AND student_id = ?');
    $stmt->execute([$recordId, $studentId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

// ---- Handle POST actions: add, edit, delete ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'delete') {
        $recordId = (int) ($_POST['record_id'] ?? 0);
        if (fetch_own_record($pdo, $recordId, $studentId)) {
            $pdo->prepare('DELETE FROM academic_records WHERE record_id = ?')->execute([$recordId]);
            log_activity((int) $_SESSION['user_id'], 'academic_record_deleted', "record_id=$recordId");
            $success = 'Academic record deleted.';
        } else {
            $errors[] = 'Record not found or you do not have permission to delete it.';
        }
    } else {
        // add or edit
        $institution   = clean_str(normalize_whitespace($_POST['institution'] ?? ''));
        $degreeProgram = clean_str(normalize_whitespace($_POST['degree_program'] ?? ''));
        $semester      = clean_str($_POST['semester'] ?? '');
        $subject       = clean_str(normalize_whitespace($_POST['subject'] ?? ''));
        $grade         = clean_str(trim($_POST['grade_gpa'] ?? ''));
        $year          = clean_str(trim($_POST['academic_year'] ?? ''));
        $recordId      = (int) ($_POST['record_id'] ?? 0);

        // ---- Required field validation (Section 1) ----
        if ($institution === '')   $errors[] = 'Please enter the institution name.';
        if ($degreeProgram === '') $errors[] = 'Please enter the degree/program.';
        if ($semester === '') {
            $errors[] = 'Please select the semester.';
        } elseif (!is_valid_semester($semester)) {
            $errors[] = 'Please select a valid semester from the list.';
        }
        if (!is_valid_academic_year($year)) {
            $errors[] = 'Academic year must be a valid 4-digit year (e.g. 2024).';
        }

        if (empty($errors)) {
            if ($action === 'edit' && $recordId > 0) {
                $existing = fetch_own_record($pdo, $recordId, $studentId);
                if (!$existing) {
                    $errors[] = 'Record not found or you do not have permission to edit it.';
                } else {
                    // Editing a previously verified/rejected record resets it to pending for re-review,
                    // preserving the integrity of the verification workflow (Section 8/23).
                    $stmt = $pdo->prepare(
                        'UPDATE academic_records SET institution=?, degree_program=?, semester=?, subject=?,
                         grade_gpa=?, academic_year=?, verification_status="pending", rejection_reason=NULL,
                         verified_by=NULL, verified_at=NULL WHERE record_id = ?'
                    );
                    $stmt->execute([$institution, $degreeProgram, $semester ?: null, $subject ?: null, $grade ?: null, $year ?: null, $recordId]);
                    log_activity((int) $_SESSION['user_id'], 'academic_record_updated', "record_id=$recordId");
                    $success = 'Record updated and resubmitted for verification.';
                }
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO academic_records (student_id, institution, degree_program, semester, subject, grade_gpa, academic_year, verification_status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, "pending")'
                );
                $stmt->execute([$studentId, $institution, $degreeProgram, $semester ?: null, $subject ?: null, $grade ?: null, $year ?: null]);
                log_activity((int) $_SESSION['user_id'], 'academic_record_added');
                $success = 'Academic record added and submitted for verification.';
            }
        }
    }
}

// Preserve what the user just typed in the "Add Record" modal if it failed
// validation, so re-opening the modal doesn't lose their input.
$stickyAdd = ['institution' => '', 'degree_program' => '', 'semester' => '', 'subject' => '', 'grade_gpa' => '', 'academic_year' => ''];
$reopenAddModal = false;
$stickyEditId = null;
if ($errors && ($_POST['action'] ?? '') === 'add') {
    $stickyAdd = [
        'institution' => $institution ?? '', 'degree_program' => $degreeProgram ?? '',
        'semester' => $semester ?? '', 'subject' => $subject ?? '',
        'grade_gpa' => $grade ?? '', 'academic_year' => $year ?? '',
    ];
    $reopenAddModal = true;
} elseif ($errors && ($_POST['action'] ?? '') === 'edit') {
    // Preserve what the user just typed in the specific "Edit Record" modal
    // that failed validation, and reopen that same modal on reload.
    $stickyEditId = (int) ($_POST['record_id'] ?? 0);
    $stickyEdit = [
        'institution' => $institution ?? '', 'degree_program' => $degreeProgram ?? '',
        'semester' => $semester ?? '', 'subject' => $subject ?? '',
        'grade_gpa' => $grade ?? '', 'academic_year' => $year ?? '',
    ];
}

$records = $pdo->prepare('SELECT * FROM academic_records WHERE student_id = ? ORDER BY created_at DESC');
$records->execute([$studentId]);
$records = $records->fetchAll();

function status_badge(string $status, ?string $reason = null): string
{
    $map = ['pending' => 'badge-pending', 'verified' => 'badge-verified', 'rejected' => 'badge-rejected'];
    $html = '<span class="badge ' . $map[$status] . '">' . ucfirst($status) . '</span>';
    if ($status === 'rejected' && $reason) {
        $html .= ' <small class="text-danger d-block mt-1">Reason: ' . htmlspecialchars($reason) . '</small>';
    }
    return $html;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Academic Records - <?= htmlspecialchars(APP_NAME) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
<?php include __DIR__ . '/../includes/student_sidebar.php'; ?>

<div class="app-main">
  <div class="d-flex justify-content-between align-items-center mb-4">
    <h3 class="fw-bold mb-0">Academic Records</h3>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addModal">+ Add Record</button>
  </div>

  <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>
  <?php if ($errors): ?>
    <div class="alert alert-danger"><ul class="mb-0"><?php foreach ($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?></ul></div>
  <?php endif; ?>

  <div class="card stat-card p-3">
    <table class="table align-middle">
      <thead>
        <tr><th>Institution</th><th>Program</th><th>Semester</th><th>Subject</th><th>Grade/GPA</th><th>Year</th><th>Status</th><th></th></tr>
      </thead>
      <tbody>
        <?php foreach ($records as $r): ?>
          <?php if ($stickyEditId && (int) $r['record_id'] === $stickyEditId): $r = array_merge($r, $stickyEdit); endif; ?>
          <tr>
            <td><?= htmlspecialchars($r['institution']) ?></td>
            <td><?= htmlspecialchars($r['degree_program']) ?></td>
            <td><?= htmlspecialchars($r['semester'] ?? '-') ?></td>
            <td><?= htmlspecialchars($r['subject'] ?? '-') ?></td>
            <td><?= htmlspecialchars($r['grade_gpa'] ?? '-') ?></td>
            <td><?= htmlspecialchars($r['academic_year'] ?? '-') ?></td>
            <td><?= status_badge($r['verification_status'], $r['rejection_reason']) ?></td>
            <td class="text-nowrap">
              <button class="btn btn-sm btn-outline-secondary"
                data-bs-toggle="modal" data-bs-target="#editModal<?= $r['record_id'] ?>">Edit</button>
              <form method="POST" class="d-inline" onsubmit="return confirm('Delete this record?');">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="record_id" value="<?= $r['record_id'] ?>">
                <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
              </form>
            </td>
          </tr>

          <!-- Edit modal for this record -->
          <div class="modal fade" id="editModal<?= $r['record_id'] ?>" tabindex="-1">
            <div class="modal-dialog">
              <div class="modal-content">
                <form method="POST">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="edit">
                  <input type="hidden" name="record_id" value="<?= $r['record_id'] ?>">
                  <div class="modal-header"><h5 class="modal-title">Edit Academic Record</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                  <div class="modal-body">
                    <div class="mb-2"><label class="form-label">Institution <span class="text-danger">*</span></label>
                      <input type="text" name="institution" class="form-control" required maxlength="150" value="<?= htmlspecialchars($r['institution']) ?>"></div>
                    <div class="mb-2"><label class="form-label">Degree/Program <span class="text-danger">*</span></label>
                      <input type="text" name="degree_program" class="form-control" required maxlength="150" value="<?= htmlspecialchars($r['degree_program']) ?>"></div>
                    <div class="row">
                      <div class="col-6 mb-2">
                        <label class="form-label">Semester <span class="text-danger">*</span></label>
                        <select name="semester" class="form-select" required>
                          <option value="" disabled <?= empty($r['semester']) ? 'selected' : '' ?>>Select semester</option>
                          <?php foreach (get_semester_options() as $opt): ?>
                            <option value="<?= htmlspecialchars($opt) ?>" <?= ($r['semester'] ?? '') === $opt ? 'selected' : '' ?>><?= htmlspecialchars($opt) ?></option>
                          <?php endforeach; ?>
                        </select>
                      </div>
                      <div class="col-6 mb-2"><label class="form-label">Academic Year</label>
                        <input type="text" name="academic_year" class="form-control" pattern="(19|20)\d{2}" title="4-digit year, e.g. 2024" value="<?= htmlspecialchars($r['academic_year'] ?? '') ?>"></div>
                    </div>
                    <div class="mb-2"><label class="form-label">Subject</label>
                      <input type="text" name="subject" class="form-control" maxlength="150" value="<?= htmlspecialchars($r['subject'] ?? '') ?>"></div>
                    <div class="mb-2"><label class="form-label">Grade/GPA</label>
                      <input type="text" name="grade_gpa" class="form-control" maxlength="20" value="<?= htmlspecialchars($r['grade_gpa'] ?? '') ?>"></div>
                    <p class="small text-muted mb-0">Editing will reset this record's status to "Pending" for re-verification.</p>
                  </div>
                  <div class="modal-footer">
                    <button type="submit" class="btn btn-primary">Save Changes</button>
                  </div>
                </form>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
        <?php if (!$records): ?>
          <tr><td colspan="8" class="text-center text-muted py-4">No academic records yet. Click "Add Record" to get started.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Add modal -->
<div class="modal fade" id="addModal" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <form method="POST">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add">
        <div class="modal-header"><h5 class="modal-title">Add Academic Record</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
          <div class="mb-2"><label class="form-label">Institution <span class="text-danger">*</span></label>
            <input type="text" name="institution" class="form-control" required maxlength="150" value="<?= htmlspecialchars($stickyAdd['institution']) ?>"></div>
          <div class="mb-2"><label class="form-label">Degree/Program <span class="text-danger">*</span></label>
            <input type="text" name="degree_program" class="form-control" required maxlength="150" value="<?= htmlspecialchars($stickyAdd['degree_program']) ?>"></div>
          <div class="row">
            <div class="col-6 mb-2">
              <label class="form-label">Semester <span class="text-danger">*</span></label>
              <select name="semester" class="form-select" required>
                <option value="" disabled <?= $stickyAdd['semester'] === '' ? 'selected' : '' ?>>Select semester</option>
                <?php foreach (get_semester_options() as $opt): ?>
                  <option value="<?= htmlspecialchars($opt) ?>" <?= $stickyAdd['semester'] === $opt ? 'selected' : '' ?>><?= htmlspecialchars($opt) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-6 mb-2"><label class="form-label">Academic Year</label>
              <input type="text" name="academic_year" class="form-control" placeholder="e.g. 2024" pattern="(19|20)\d{2}" title="4-digit year, e.g. 2024" value="<?= htmlspecialchars($stickyAdd['academic_year']) ?>"></div>
          </div>
          <div class="mb-2"><label class="form-label">Subject</label>
            <input type="text" name="subject" class="form-control" maxlength="150" value="<?= htmlspecialchars($stickyAdd['subject']) ?>"></div>
          <div class="mb-2"><label class="form-label">Grade/GPA</label>
            <input type="text" name="grade_gpa" class="form-control" maxlength="20" value="<?= htmlspecialchars($stickyAdd['grade_gpa']) ?>"></div>
        </div>
        <div class="modal-footer">
          <button type="submit" class="btn btn-primary">Add Record</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?php if ($reopenAddModal): ?>
<script>
  // Re-open the "Add Record" modal automatically so the user sees their
  // validation errors and preserved input, instead of it looking like the
  // form was silently cleared.
  document.addEventListener('DOMContentLoaded', function () {
    new bootstrap.Modal(document.getElementById('addModal')).show();
  });
</script>
<?php elseif ($stickyEditId): ?>
<script>
  document.addEventListener('DOMContentLoaded', function () {
    var el = document.getElementById('editModal<?= (int) $stickyEditId ?>');
    if (el) new bootstrap.Modal(el).show();
  });
</script>
<?php endif; ?>
</body>
</html>
