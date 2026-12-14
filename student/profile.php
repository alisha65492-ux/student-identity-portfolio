<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/security.php';
require_student_login();

$pdo = get_db_connection();
$studentId = (int) $_SESSION['student_id'];

$stmt = $pdo->prepare('SELECT s.*, u.email FROM students s JOIN users u ON u.user_id = s.user_id WHERE s.student_id = ?');
$stmt->execute([$studentId]);
$student = $stmt->fetch();

$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $fullName       = clean_str(normalize_whitespace($_POST['full_name'] ?? ''));
    $phone          = clean_str(trim($_POST['phone'] ?? ''));
    $address        = clean_str($_POST['address'] ?? '');
    $dob            = clean_str($_POST['date_of_birth'] ?? '');
    $gender         = clean_str($_POST['gender'] ?? '');
    $college        = clean_str(normalize_whitespace($_POST['college'] ?? ''));
    $program        = clean_str(normalize_whitespace($_POST['program'] ?? ''));
    $semester       = clean_str($_POST['semester'] ?? '');
    $bio            = clean_str($_POST['bio'] ?? '');
    $careerInterest = clean_str($_POST['career_interest'] ?? '');
    $linkedin       = clean_str($_POST['linkedin_url'] ?? '');
    $github         = clean_str($_POST['github_url'] ?? '');
    $website        = clean_str($_POST['website_url'] ?? '');

    // ---- Required field validation (Section 1) + Name validation (Section 2) ----
    if ($fullName === '') {
        $errors[] = 'Please enter your full name.';
    } else {
        $nameError = validate_name($fullName, 'full name');
        if ($nameError) $errors[] = $nameError;
    }
    if ($program === '') {
        $errors[] = 'Please enter your faculty/program.';
    }
    if ($semester === '') {
        $errors[] = 'Please select your semester.';
    } elseif (!is_valid_semester($semester)) {
        $errors[] = 'Please select a valid semester from the list.';
    }
    if ($phone !== '' && !is_valid_phone($phone)) {
        $errors[] = 'Please enter a valid phone number.';
    }
    if ($dob !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dob)) {
        $errors[] = 'Date of birth must be a valid date.';
    }
    foreach (['linkedin_url' => $linkedin, 'github_url' => $github, 'website_url' => $website] as $label => $url) {
        if ($url !== '' && !filter_var($url, FILTER_VALIDATE_URL)) {
            $errors[] = ucfirst(str_replace('_url', '', $label)) . ' link is not a valid URL.';
        }
    }

    $photoPath = $student['profile_photo']; // keep existing unless a new valid one is uploaded
    if (!empty($_FILES['profile_photo']['name'])) {
        $uploadError = validate_upload($_FILES['profile_photo'], ALLOWED_IMAGE_TYPES, 2 * 1024 * 1024);
        if ($uploadError) {
            $errors[] = $uploadError;
        } else {
            $photoPath = store_upload($_FILES['profile_photo'], 'profile_photos');
        }
    }

    if (empty($errors)) {
        $upd = $pdo->prepare(
            'UPDATE students SET full_name=?, phone=?, address=?, date_of_birth=?, gender=?, college=?, program=?,
             semester=?, bio=?, career_interest=?, linkedin_url=?, github_url=?, website_url=?, profile_photo=?
             WHERE student_id = ?'
        );
        $upd->execute([
            $fullName, $phone ?: null, $address ?: null, $dob ?: null, $gender ?: null,
            $college ?: null, $program ?: null, $semester ?: null, $bio ?: null, $careerInterest ?: null,
            $linkedin ?: null, $github ?: null, $website ?: null, $photoPath, $studentId,
        ]);
        log_activity((int) $_SESSION['user_id'], 'profile_updated');
        $success = 'Profile updated successfully.';

        // refresh local copy for the form
        $stmt->execute([$studentId]);
        $student = $stmt->fetch();
    } else {
        // Preserve what the user just typed so the form doesn't clear on
        // a validation error (Section: "preserve previously entered form
        // data when validation fails"). The profile photo on disk is left
        // untouched — only the DB row values are what's redisplayed here.
        $student = array_merge($student, [
            'full_name' => $fullName, 'phone' => $phone, 'address' => $address,
            'date_of_birth' => $dob, 'gender' => $gender, 'college' => $college,
            'program' => $program, 'semester' => $semester, 'bio' => $bio,
            'career_interest' => $careerInterest, 'linkedin_url' => $linkedin,
            'github_url' => $github, 'website_url' => $website,
        ]);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>My Profile - <?= htmlspecialchars(APP_NAME) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
<?php include __DIR__ . '/../includes/student_sidebar.php'; ?>

<div class="app-main">
  <h3 class="fw-bold mb-4">My Profile</h3>

  <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>
  <?php if ($errors): ?>
    <div class="alert alert-danger"><ul class="mb-0"><?php foreach ($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?></ul></div>
  <?php endif; ?>

  <div class="card stat-card p-4">
    <form method="POST" enctype="multipart/form-data" novalidate>
      <?= csrf_field() ?>

      <div class="row mb-4 align-items-center">
        <div class="col-auto">
          <?php if (!empty($student['profile_photo'])): ?>
            <img src="../uploads/<?= htmlspecialchars($student['profile_photo']) ?>" class="rounded-circle" width="80" height="80" style="object-fit:cover;">
          <?php else: ?>
            <div class="rounded-circle bg-secondary d-flex align-items-center justify-content-center text-white" style="width:80px;height:80px;font-size:1.5rem;">
              <?= htmlspecialchars(strtoupper(substr($student['full_name'], 0, 1))) ?>
            </div>
          <?php endif; ?>
        </div>
        <div class="col">
          <label class="form-label">Profile Photo</label>
          <input type="file" name="profile_photo" class="form-control" accept=".jpg,.jpeg,.png,.webp">
          <div class="form-text">JPG, PNG, or WEBP. Max 2MB.</div>
        </div>
      </div>

      <div class="row">
        <div class="col-md-6 mb-3">
          <label class="form-label">Full Name</label>
          <input type="text" name="full_name" class="form-control" required minlength="2" maxlength="100"
                 pattern="[A-Za-zÀ-ÖØ-öø-ÿ' .-]+" title="Letters, spaces, hyphens, and apostrophes only"
                 data-validate="name" value="<?= htmlspecialchars($student['full_name']) ?>">
        </div>
        <div class="col-md-6 mb-3">
          <label class="form-label">Student ID</label>
          <input type="text" class="form-control" value="<?= htmlspecialchars($student['student_code']) ?>" disabled>
          <div class="form-text">Student ID cannot be changed. Contact admin if this is incorrect.</div>
        </div>
        <div class="col-md-6 mb-3">
          <label class="form-label">Email</label>
          <input type="email" class="form-control" value="<?= htmlspecialchars($student['email']) ?>" disabled>
        </div>
        <div class="col-md-6 mb-3">
          <label class="form-label">Phone</label>
          <input type="text" name="phone" class="form-control" pattern="[0-9+\-\s()]{7,20}"
                 title="7-20 digits, spaces, +, -, or () only" value="<?= htmlspecialchars($student['phone'] ?? '') ?>">
        </div>
        <div class="col-md-6 mb-3">
          <label class="form-label">Date of Birth</label>
          <input type="date" name="date_of_birth" class="form-control" value="<?= htmlspecialchars($student['date_of_birth'] ?? '') ?>">
        </div>
        <div class="col-md-6 mb-3">
          <label class="form-label">Gender</label>
          <select name="gender" class="form-select">
            <option value="">Prefer not to say</option>
            <?php foreach (['male','female','other','prefer_not_to_say'] as $g): ?>
              <option value="<?= $g ?>" <?= ($student['gender'] ?? '') === $g ? 'selected' : '' ?>><?= ucfirst(str_replace('_',' ',$g)) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-12 mb-3">
          <label class="form-label">Address</label>
          <input type="text" name="address" class="form-control" value="<?= htmlspecialchars($student['address'] ?? '') ?>">
        </div>
        <div class="col-md-6 mb-3">
          <label class="form-label">College</label>
          <input type="text" name="college" class="form-control" value="<?= htmlspecialchars($student['college'] ?? '') ?>">
        </div>
        <div class="col-md-3 mb-3">
          <label class="form-label">Faculty / Program <span class="text-danger">*</span></label>
          <input type="text" name="program" class="form-control" required maxlength="100" value="<?= htmlspecialchars($student['program'] ?? '') ?>">
        </div>
        <div class="col-md-3 mb-3">
          <label class="form-label">Semester <span class="text-danger">*</span></label>
          <select name="semester" class="form-select" required>
            <option value="" disabled <?= empty($student['semester']) ? 'selected' : '' ?>>Select semester</option>
            <?php foreach (get_semester_options() as $opt): ?>
              <option value="<?= htmlspecialchars($opt) ?>" <?= ($student['semester'] ?? '') === $opt ? 'selected' : '' ?>><?= htmlspecialchars($opt) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-12 mb-3">
          <label class="form-label">Short Biography</label>
          <textarea name="bio" class="form-control" rows="3" maxlength="500" data-char-counter><?= htmlspecialchars($student['bio'] ?? '') ?></textarea>
        </div>
        <div class="col-md-6 mb-3">
          <label class="form-label">Career Interest</label>
          <input type="text" name="career_interest" class="form-control" value="<?= htmlspecialchars($student['career_interest'] ?? '') ?>" placeholder="e.g. Web Development">
        </div>
        <div class="col-md-6 mb-3">
          <label class="form-label">LinkedIn URL</label>
          <input type="url" name="linkedin_url" class="form-control" value="<?= htmlspecialchars($student['linkedin_url'] ?? '') ?>">
        </div>
        <div class="col-md-6 mb-3">
          <label class="form-label">GitHub URL</label>
          <input type="url" name="github_url" class="form-control" value="<?= htmlspecialchars($student['github_url'] ?? '') ?>">
        </div>
        <div class="col-md-6 mb-3">
          <label class="form-label">Personal Website</label>
          <input type="url" name="website_url" class="form-control" value="<?= htmlspecialchars($student['website_url'] ?? '') ?>">
        </div>
      </div>

      <button type="submit" class="btn btn-primary">Save Changes</button>
    </form>
  </div>
</div>
<script src="../assets/js/main.js"></script>
</body>
</html>
