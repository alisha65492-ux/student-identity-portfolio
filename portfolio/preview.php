<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/portfolio_renderer.php';
require_student_login();

$studentId = (int) $_SESSION['student_id'];
$pdo = get_db_connection();
$html = render_portfolio_html($pdo, $studentId, true);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Portfolio Preview - <?= htmlspecialchars(APP_NAME) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/style.css">
</head>
<body class="bg-light">
<div class="container py-4">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <a href="manage.php" class="btn btn-sm btn-outline-secondary">← Back to Portfolio Settings</a>
    <span class="badge bg-warning text-dark">Preview Mode — only you can see this view</span>
  </div>
  <div class="card shadow-sm border-0">
    <div class="card-body p-4 p-md-5">
      <?= $html ?>
    </div>
  </div>
</div>
</body>
</html>
