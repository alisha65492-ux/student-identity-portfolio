<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/security.php';

if (is_logged_in()) {
    header('Location: ' . (current_role() === 'admin' ? '../admin/dashboard.php' : '../student/dashboard.php'));
    exit;
}

$errors = [];
$old = ['full_name' => '', 'email' => '', 'student_code' => '', 'college' => '', 'program' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    // Normalize first (collapse extra inner spaces, trim), then sanitize for
    // safe re-display/storage. Applied before validation so "Ram   Kumar  "
    // is correctly judged as the valid name "Ram Kumar".
    $old['full_name']    = clean_str(normalize_whitespace($_POST['full_name'] ?? ''));
    $old['email']        = clean_str(strtolower(trim($_POST['email'] ?? '')));
    $old['student_code'] = clean_str(trim($_POST['student_code'] ?? ''));
    $old['college']      = clean_str(normalize_whitespace($_POST['college'] ?? ''));
    $old['program']      = clean_str(normalize_whitespace($_POST['program'] ?? ''));
    $password             = $_POST['password'] ?? '';
    $confirmPassword      = $_POST['confirm_password'] ?? '';

    // ---- Required field validation (Section 1) ----
    if ($old['full_name'] === '') {
        $errors[] = 'Please enter your full name.';
    } else {
        // ---- Name validation (Section 2) ----
        $nameError = validate_name($old['full_name'], 'full name');
        if ($nameError) $errors[] = $nameError;
    }

    if ($old['email'] === '') {
        $errors[] = 'Please enter your email address.';
    } elseif (!is_valid_email($old['email'])) {
        // ---- Email validation (Section 3) ----
        $errors[] = 'Please enter a valid email address.';
    }

    if ($old['student_code'] === '') {
        $errors[] = 'Please enter your student ID.';
    }

    // ---- Password validation (Section 4) ----
    $passwordError = validate_password_strength($password);
    if ($passwordError) {
        $errors[] = $passwordError;
    } elseif ($password !== $confirmPassword) {
        $errors[] = 'Password and confirm password do not match.';
    }

    if (empty($errors)) {
        $pdo = get_db_connection();

        // ---- Duplicate email check (Section 3) ----
        if (email_exists($pdo, $old['email'])) {
            $errors[] = 'This email address is already registered.';
        }

        $check2 = $pdo->prepare('SELECT student_id FROM students WHERE student_code = ?');
        $check2->execute([$old['student_code']]);
        if ($check2->fetch()) {
            $errors[] = 'This Student ID is already registered.';
        }
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare('INSERT INTO users (email, password_hash, role) VALUES (?, ?, "student")');
            $stmt->execute([$old['email'], $hash]);
            $userId = (int) $pdo->lastInsertId();

            $stmt = $pdo->prepare(
                'INSERT INTO students (user_id, student_code, full_name, college, program) VALUES (?, ?, ?, ?, ?)'
            );
            $stmt->execute([$userId, $old['student_code'], $old['full_name'], $old['college'], $old['program']]);
            $studentId = (int) $pdo->lastInsertId();

            // Every student gets a portfolio row with a unique public token (unpublished/private by default).
            $token = bin2hex(random_bytes(24));
            $stmt = $pdo->prepare(
                'INSERT INTO portfolio (student_id, visibility, public_token, is_published) VALUES (?, "private", ?, 0)'
            );
            $stmt->execute([$studentId, $token]);
            $portfolioId = (int) $pdo->lastInsertId();

            $sections = ['about','education','skills','certifications','projects','internships','achievements','extracurricular','contact'];
            $ins = $pdo->prepare('INSERT INTO portfolio_sections (portfolio_id, section_name, is_visible, display_order) VALUES (?,?,1,?)');
            foreach ($sections as $i => $s) {
                $ins->execute([$portfolioId, $s, $i + 1]);
            }

            $pdo->commit();
            log_activity($userId, 'register', 'New student account created');

            $_SESSION['flash_success'] = 'Account created successfully. Please log in.';
            header('Location: login.php');
            exit;
        } catch (Throwable $e) {
            $pdo->rollBack();
            error_log('Registration failed: ' . $e->getMessage());
            $errors[] = 'Registration failed due to a server error. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Register - <?= htmlspecialchars(APP_NAME) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/style.css">
</head>
<body class="auth-page d-flex align-items-center">
<div class="container">
  <div class="row justify-content-center">
    <div class="col-md-6 col-lg-5">
      <div class="card shadow-sm border-0">
        <div class="card-body p-4">
          <h3 class="mb-1 fw-bold">Create Student Account</h3>
          <p class="text-muted mb-4"><a href="../index.php" class="text-muted text-decoration-none">← <?= htmlspecialchars(APP_NAME) ?></a></p>

          <?php if ($errors): ?>
            <div class="alert alert-danger">
              <ul class="mb-0">
                <?php foreach ($errors as $err): ?><li><?= htmlspecialchars($err) ?></li><?php endforeach; ?>
              </ul>
            </div>
          <?php endif; ?>

          <form method="POST" novalidate>
            <?= csrf_field() ?>
            <div class="mb-3">
              <label class="form-label">Full Name</label>
              <input type="text" name="full_name" class="form-control" required minlength="2" maxlength="100"
                     pattern="[A-Za-zÀ-ÖØ-öø-ÿ' .-]+" title="Letters, spaces, hyphens, and apostrophes only"
                     data-validate="name" value="<?= htmlspecialchars($old['full_name']) ?>">
              <div class="form-text">Letters and spaces only, e.g. "Alisha Rai".</div>
            </div>
            <div class="mb-3">
              <label class="form-label">Student ID</label>
              <input type="text" name="student_code" class="form-control" required maxlength="30" value="<?= htmlspecialchars($old['student_code']) ?>">
            </div>
            <div class="mb-3">
              <label class="form-label">Email</label>
              <input type="email" name="email" class="form-control" required maxlength="150" data-validate="email" value="<?= htmlspecialchars($old['email']) ?>">
            </div>
            <div class="row">
              <div class="col-md-6 mb-3">
                <label class="form-label">College</label>
                <input type="text" name="college" class="form-control" value="<?= htmlspecialchars($old['college']) ?>">
              </div>
              <div class="col-md-6 mb-3">
                <label class="form-label">Program</label>
                <input type="text" name="program" class="form-control" value="<?= htmlspecialchars($old['program']) ?>">
              </div>
            </div>
            <div class="mb-3">
              <label class="form-label">Password</label>
              <input type="password" name="password" id="reg_password" class="form-control" required minlength="8" maxlength="72" data-password-match="register" data-validate="password">
              <div class="form-text">8-72 characters, with at least one letter, one number, and one special character (e.g. ! @ # $ %).</div>
            </div>
            <div class="mb-3">
              <label class="form-label">Confirm Password</label>
              <input type="password" name="confirm_password" class="form-control" required minlength="8" maxlength="72" data-password-match="register">
              <div class="d-none text-danger small mt-1" data-password-match-error="register">Password and confirm password do not match.</div>
            </div>
            <button type="submit" class="btn btn-primary w-100">Register</button>
          </form>
          <p class="text-center mt-3 mb-0">Already have an account? <a href="login.php">Login</a></p>
        </div>
      </div>
    </div>
  </div>
</div>
<script src="../assets/js/main.js"></script>
</body>
</html>
