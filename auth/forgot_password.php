<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/security.php';

$message = '';
$resetLink = ''; // shown on-screen for local/demo use since no mail server is configured

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = clean_str(strtolower(trim($_POST['email'] ?? '')));

    if ($email === '') {
        $message = 'Please enter your email address.';
    } elseif (is_valid_email($email)) {
        $pdo = get_db_connection();
        $stmt = $pdo->prepare('SELECT user_id FROM users WHERE email = ?');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        // Always show the same message whether or not the email exists,
        // so the form can't be used to enumerate registered accounts.
        $message = 'If an account with that email exists, a password reset link has been generated.';

        if ($user) {
            $token = bin2hex(random_bytes(32));
            $expires = date('Y-m-d H:i:s', time() + 3600); // 1 hour
            $upd = $pdo->prepare('UPDATE users SET reset_token = ?, reset_token_expires = ? WHERE user_id = ?');
            $upd->execute([$token, $expires, $user['user_id']]);
            log_activity((int) $user['user_id'], 'password_reset_requested');

            // In production this link would be emailed, never shown on-screen.
            $resetLink = APP_URL . '/auth/reset_password.php?token=' . $token;
        }
    } else {
        $message = 'Please enter a valid email address.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Forgot Password - <?= htmlspecialchars(APP_NAME) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/style.css">
</head>
<body class="auth-page d-flex align-items-center">
<div class="container">
  <div class="row justify-content-center">
    <div class="col-md-5 col-lg-4">
      <div class="card shadow-sm border-0">
        <div class="card-body p-4">
          <h3 class="mb-1 fw-bold">Reset Password</h3>
          <p class="text-muted mb-4">Enter your account email to receive a reset link.</p>

          <?php if ($message): ?><div class="alert alert-info"><?= htmlspecialchars($message) ?></div><?php endif; ?>
          <?php if ($resetLink): ?>
            <div class="alert alert-warning small">
              <strong>Demo mode (no mail server configured):</strong><br>
              <a href="<?= htmlspecialchars($resetLink) ?>"><?= htmlspecialchars($resetLink) ?></a>
            </div>
          <?php endif; ?>

          <form method="POST" novalidate>
            <?= csrf_field() ?>
            <div class="mb-3">
              <label class="form-label">Email</label>
              <input type="email" name="email" class="form-control" required>
            </div>
            <button type="submit" class="btn btn-primary w-100">Send Reset Link</button>
          </form>
          <p class="text-center mt-3 mb-0"><a href="login.php">Back to login</a></p>
        </div>
      </div>
    </div>
  </div>
</div>
</body>
</html>
