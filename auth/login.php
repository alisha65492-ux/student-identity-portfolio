<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/security.php';

if (is_logged_in()) {
    header('Location: ' . (current_role() === 'admin' ? '../admin/dashboard.php' : '../student/dashboard.php'));
    exit;
}

$error = '';
$emailOld = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $email    = clean_str(strtolower(trim($_POST['email'] ?? '')));
    $password = $_POST['password'] ?? '';
    $emailOld = $email;

    // Simple brute-force throttle using the session.
    $_SESSION['login_attempts'] = $_SESSION['login_attempts'] ?? 0;
    $_SESSION['login_last_attempt'] = $_SESSION['login_last_attempt'] ?? 0;

    // ---- Required field validation (Section 1) — checked before the ----
    // ---- generic "invalid credentials" message so typos are obvious. ----
    if ($_SESSION['login_attempts'] >= 5 && (time() - $_SESSION['login_last_attempt']) < 60) {
        $error = 'Too many failed attempts. Please wait a minute before trying again.';
    } elseif ($email === '') {
        $error = 'Please enter your email address.';
    } elseif ($password === '') {
        $error = 'Please enter your password.';
    } elseif (!is_valid_email($email)) {
        // Deliberately generic — never confirm/deny whether an email is
        // registered via the format-check path (Section 5).
        $error = 'Invalid email or password.';
    } else {
        $pdo = get_db_connection();
        $stmt = $pdo->prepare(
            'SELECT u.user_id, u.password_hash, u.role, u.status,
                    s.student_id, s.full_name AS student_name,
                    a.admin_id, a.full_name AS admin_name
             FROM users u
             LEFT JOIN students s ON s.user_id = u.user_id
             LEFT JOIN admin a ON a.user_id = u.user_id
             WHERE u.email = ?'
        );
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && $user['status'] === 'active' && password_verify($password, $user['password_hash'])) {
            // Successful login.
            session_regenerate_id(true); // prevent session fixation
            $_SESSION['user_id'] = (int) $user['user_id'];
            $_SESSION['role']    = $user['role'];
            $_SESSION['name']    = $user['role'] === 'admin' ? $user['admin_name'] : $user['student_name'];
            if ($user['role'] === 'student') {
                $_SESSION['student_id'] = (int) $user['student_id'];
            } else {
                $_SESSION['admin_id'] = (int) $user['admin_id'];
            }
            $_SESSION['login_attempts'] = 0;

            $upd = $pdo->prepare('UPDATE users SET last_login = NOW() WHERE user_id = ?');
            $upd->execute([$user['user_id']]);
            log_activity((int) $user['user_id'], 'login', 'Successful login');

            header('Location: ' . ($user['role'] === 'admin' ? '../admin/dashboard.php' : '../student/dashboard.php'));
            exit;
        } else {
            $_SESSION['login_attempts']++;
            $_SESSION['login_last_attempt'] = time();
            $error = 'Invalid email or password.';
            log_activity(null, 'login_failed', 'Failed login attempt for: ' . $email);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Login - <?= htmlspecialchars(APP_NAME) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/style.css">
</head>
<body class="auth-page d-flex align-items-center">
<div class="container">
  <div class="row justify-content-center">
    <div class="col-md-5 col-lg-4">
      <div class="card shadow-sm border-0">
        <div class="card-body p-4">
          <h3 class="mb-1 fw-bold">Welcome Back</h3>
          <p class="text-muted mb-4"><a href="../index.php" class="text-muted text-decoration-none">← <?= htmlspecialchars(APP_NAME) ?></a></p>

          <?php if (!empty($_SESSION['flash_success'])): ?>
            <div class="alert alert-success"><?= htmlspecialchars($_SESSION['flash_success']) ?></div>
            <?php unset($_SESSION['flash_success']); ?>
          <?php endif; ?>
          <?php if ($error): ?>
            <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
          <?php endif; ?>

          <form method="POST" novalidate>
            <?= csrf_field() ?>
            <div class="mb-3">
              <label class="form-label">Email</label>
              <input type="email" name="email" class="form-control" required value="<?= htmlspecialchars($emailOld) ?>">
            </div>
            <div class="mb-3">
              <label class="form-label">Password</label>
              <input type="password" name="password" class="form-control" required>
            </div>
            <button type="submit" class="btn btn-primary w-100">Login</button>
          </form>
          <div class="d-flex justify-content-between mt-3">
            <a href="register.php">Create student account</a>
            <a href="forgot_password.php">Forgot password?</a>
          </div>

          <hr>
          
          </p>
        </div>
      </div>
    </div>
  </div>
</div>
</body>
</html>
