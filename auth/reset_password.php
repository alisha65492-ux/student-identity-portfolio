<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/security.php';

$token = clean_str($_GET['token'] ?? $_POST['token'] ?? '');
$error = '';
$success = false;
$pdo = get_db_connection();

$stmt = $pdo->prepare('SELECT user_id, reset_token_expires FROM users WHERE reset_token = ?');
$stmt->execute([$token]);
$user = $stmt->fetch();

$validToken = $user && strtotime($user['reset_token_expires']) > time();

if (!$validToken && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $error = 'This password reset link is invalid or has expired. Please request a new one.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (!$validToken) {
        $error = 'This password reset link is invalid or has expired.';
    } else {
        $password = $_POST['password'] ?? '';
        $confirm  = $_POST['confirm_password'] ?? '';
        $passwordError = validate_password_strength($password);
        if ($passwordError) {
            $error = $passwordError;
        } elseif ($password !== $confirm) {
            $error = 'Password and confirm password do not match.';
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $upd = $pdo->prepare('UPDATE users SET password_hash = ?, reset_token = NULL, reset_token_expires = NULL WHERE user_id = ?');
            $upd->execute([$hash, $user['user_id']]);
            log_activity((int) $user['user_id'], 'password_reset_completed');
            $success = true;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Reset Password - <?= htmlspecialchars(APP_NAME) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/style.css">
</head>
<body class="auth-page d-flex align-items-center">
<div class="container">
  <div class="row justify-content-center">
    <div class="col-md-5 col-lg-4">
      <div class="card shadow-sm border-0">
        <div class="card-body p-4">
          <h3 class="mb-3 fw-bold">Set a New Password</h3>

          <?php if ($success): ?>
            <div class="alert alert-success">Your password has been updated. You can now log in.</div>
            <a href="login.php" class="btn btn-primary w-100">Go to Login</a>
          <?php else: ?>
            <?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>
            <?php if ($validToken): ?>
              <form method="POST" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">
                <div class="mb-3">
                  <label class="form-label">New Password</label>
                  <input type="password" name="password" class="form-control" required minlength="8" maxlength="72" data-password-match="reset" data-validate="password">
                  <div class="form-text">8-72 characters, with at least one letter, one number, and one special character.</div>
                </div>
                <div class="mb-3">
                  <label class="form-label">Confirm New Password</label>
                  <input type="password" name="confirm_password" class="form-control" required minlength="8" maxlength="72" data-password-match="reset">
                  <div class="d-none text-danger small mt-1" data-password-match-error="reset">Password and confirm password do not match.</div>
                </div>
                <button type="submit" class="btn btn-primary w-100">Update Password</button>
              </form>
            <?php endif; ?>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</div>
<script src="../assets/js/main.js"></script>
</body>
</html>
