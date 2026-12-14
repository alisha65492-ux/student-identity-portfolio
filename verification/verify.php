<?php
/**
 * Public verification page. NO LOGIN REQUIRED - this is the page a QR code
 * or shared link points to. Access is controlled entirely by knowledge of
 * the random public_token (Section 17 of the spec), never by a database ID.
 *
 * Reachable as:
 *   /verification/verify.php?token=xxxx   (always works)
 *   /verify/student/xxxx                  (pretty URL, needs the .htaccess rewrite rule)
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/portfolio_renderer.php';

$token = trim($_GET['token'] ?? '');
$pdo = get_db_connection();

$valid = false;
$html = '';
$studentName = '';
$studentCode = '';
$institution = '';

if ($token !== '') {
    $stmt = $pdo->prepare(
        'SELECT p.*, s.student_id, s.full_name, s.student_code, s.college
         FROM portfolio p JOIN students s ON s.student_id = p.student_id
         WHERE p.public_token = ?'
    );
    $stmt->execute([$token]);
    $portfolio = $stmt->fetch();

    // Only expose the portfolio if it is BOTH published AND set to a public visibility mode.
    // A private or unpublished portfolio must behave exactly like an unknown token -
    // no distinguishing error message, to avoid leaking whether a token exists.
    if ($portfolio && $portfolio['is_published'] && in_array($portfolio['visibility'], ['public_link', 'public_qr'], true)) {
        $valid = true;
        $studentName = $portfolio['full_name'];
        $studentCode = $portfolio['student_code'];
        $institution = $portfolio['college'];
        $html = render_portfolio_html($pdo, (int) $portfolio['student_id'], false);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= $valid ? htmlspecialchars($studentName) . ' - Verified Portfolio' : 'Portfolio Verification' ?> - <?= htmlspecialchars(APP_NAME) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/style.css">
</head>
<body class="bg-light">
<div class="container py-4">
  <div class="text-center mb-4">
    <h6 class="text-muted text-uppercase small">Student Identity & Portfolio System</h6>
    <h4 class="fw-bold">Portfolio Verification</h4>
  </div>

  <?php if ($valid): ?>
    <div class="alert alert-success d-flex justify-content-between align-items-center">
      <span>✅ This is a verified, authentic student portfolio.</span>
      <span class="small">Student ID: <?= htmlspecialchars($studentCode) ?></span>
    </div>
    <div class="card shadow-sm border-0 mx-auto" style="max-width: 800px;">
      <div class="card-body p-4 p-md-5">
        <?= $html ?>
      </div>
    </div>
    <p class="text-center text-muted small mt-3">
      This page shows only information the student has explicitly chosen to make public.
      No private records, personal contact details beyond what's shown, or documents are exposed.
    </p>
  <?php else: ?>
    <div class="card shadow-sm border-0 mx-auto text-center p-5" style="max-width: 500px;">
      <div class="card-body">
        <h5 class="mb-2">⚠️ Portfolio Not Available</h5>
        <p class="text-muted mb-0">
          This link is invalid, expired, or the student has not made this portfolio public.
          If you were given this link by a student, please ask them to confirm it's current.
        </p>
      </div>
    </div>
  <?php endif; ?>
</div>
</body>
</html>
