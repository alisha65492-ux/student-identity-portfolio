<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/security.php';
require_student_login();

$pdo = get_db_connection();
$studentId = (int) $_SESSION['student_id'];
$success = '';
$errors = [];

$pf = $pdo->prepare('SELECT * FROM portfolio WHERE student_id = ?');
$pf->execute([$studentId]);
$portfolio = $pf->fetch();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'update_visibility') {
        $visibility = $_POST['visibility'] ?? 'private';
        $publish    = isset($_POST['is_published']) ? 1 : 0;

        if (!in_array($visibility, ['private', 'public_link', 'public_qr'], true)) {
            $errors[] = 'Invalid visibility option.';
        } else {
            // Publishing while set to "private" makes no sense - force is_published off in that case.
            if ($visibility === 'private') $publish = 0;

            $publishedAt = $portfolio['published_at'];
            if ($publish && !$portfolio['is_published']) {
                $publishedAt = date('Y-m-d H:i:s'); // first time going live
            } elseif (!$publish) {
                $publishedAt = null;
            }

            $upd = $pdo->prepare('UPDATE portfolio SET visibility=?, is_published=?, published_at=? WHERE portfolio_id=?');
            $upd->execute([$visibility, $publish, $publishedAt, $portfolio['portfolio_id']]);
            log_activity((int) $_SESSION['user_id'], 'portfolio_visibility_updated', "visibility=$visibility, published=$publish");

            notify((int) $_SESSION['user_id'],
                $publish ? 'Portfolio Published' : 'Portfolio Unpublished',
                $publish ? 'Your portfolio is now live and can be shared.' : 'Your portfolio is now private.',
                'portfolio_status');

            $success = 'Portfolio settings updated.';
        }
    } elseif ($action === 'toggle_section') {
        $sectionName = $_POST['section_name'] ?? '';
        $stmt = $pdo->prepare('UPDATE portfolio_sections SET is_visible = NOT is_visible WHERE portfolio_id = ? AND section_name = ?');
        $stmt->execute([$portfolio['portfolio_id'], $sectionName]);
        $success = 'Section visibility updated.';
    } elseif ($action === 'regenerate_token') {
        // Invalidates the old public link/QR - anyone with the old link loses access.
        $newToken = bin2hex(random_bytes(24));
        $pdo->prepare('UPDATE portfolio SET public_token = ? WHERE portfolio_id = ?')->execute([$newToken, $portfolio['portfolio_id']]);
        $pdo->prepare('DELETE FROM qr_codes WHERE portfolio_id = ?')->execute([$portfolio['portfolio_id']]); // old QR now points to a dead link
        log_activity((int) $_SESSION['user_id'], 'portfolio_token_regenerated');
        $success = 'Your portfolio link has been reset. Old links and QR codes no longer work — generate a new QR below.';
    }

    // Refresh local copy after any change.
    $pf->execute([$studentId]);
    $portfolio = $pf->fetch();
}

$secStmt = $pdo->prepare('SELECT * FROM portfolio_sections WHERE portfolio_id = ? ORDER BY display_order');
$secStmt->execute([$portfolio['portfolio_id']]);
$sections = $secStmt->fetchAll();

$sectionLabels = [
    'about' => 'About Me', 'education' => 'Education', 'skills' => 'Skills',
    'certifications' => 'Certifications', 'projects' => 'Projects', 'internships' => 'Internships',
    'achievements' => 'Achievements', 'extracurricular' => 'Extracurricular Activities', 'contact' => 'Contact & Links',
];

$publicUrl = APP_URL . '/verify/student/' . $portfolio['public_token'];

$qrStmt = $pdo->prepare('SELECT * FROM qr_codes WHERE portfolio_id = ? ORDER BY generated_at DESC LIMIT 1');
$qrStmt->execute([$portfolio['portfolio_id']]);
$existingQr = $qrStmt->fetch();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>My Portfolio - <?= htmlspecialchars(APP_NAME) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
<?php include __DIR__ . '/../includes/student_sidebar.php'; ?>

<div class="app-main">
  <h3 class="fw-bold mb-4">My Portfolio</h3>

  <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>
  <?php if ($errors): ?>
    <div class="alert alert-danger"><ul class="mb-0"><?php foreach ($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?></ul></div>
  <?php endif; ?>

  <div class="row g-3">
    <!-- Visibility settings -->
    <div class="col-lg-6">
      <div class="card stat-card p-3 mb-3">
        <strong>Visibility Settings</strong>
        <form method="POST" class="mt-2">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="update_visibility">

          <div class="form-check mb-2">
            <input class="form-check-input" type="radio" name="visibility" value="private" id="vPrivate" <?= $portfolio['visibility'] === 'private' ? 'checked' : '' ?>>
            <label class="form-check-label" for="vPrivate"><strong>Private</strong> — only you can see your portfolio.</label>
          </div>
          <div class="form-check mb-2">
            <input class="form-check-input" type="radio" name="visibility" value="public_link" id="vLink" <?= $portfolio['visibility'] === 'public_link' ? 'checked' : '' ?>>
            <label class="form-check-label" for="vLink"><strong>Public via Link</strong> — anyone with the link can view.</label>
          </div>
          <div class="form-check mb-3">
            <input class="form-check-input" type="radio" name="visibility" value="public_qr" id="vQr" <?= $portfolio['visibility'] === 'public_qr' ? 'checked' : '' ?>>
            <label class="form-check-label" for="vQr"><strong>Public via QR / Link</strong> — shareable via link or scannable QR code.</label>
          </div>

          <div class="form-check form-switch mb-3">
            <input class="form-check-input" type="checkbox" name="is_published" id="isPublished" <?= $portfolio['is_published'] ? 'checked' : '' ?>>
            <label class="form-check-label" for="isPublished">Publish portfolio (must be on for anyone else to view it)</label>
          </div>

          <button type="submit" class="btn btn-primary">Save Settings</button>
        </form>
      </div>

      <div class="card stat-card p-3">
        <strong>Section Visibility</strong>
        <p class="small text-muted mb-2">Choose which sections appear on your public portfolio.</p>
        <?php foreach ($sections as $s): ?>
          <form method="POST" class="d-flex justify-content-between align-items-center border-bottom py-2">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="toggle_section">
            <input type="hidden" name="section_name" value="<?= htmlspecialchars($s['section_name']) ?>">
            <span><?= htmlspecialchars($sectionLabels[$s['section_name']] ?? $s['section_name']) ?></span>
            <button type="submit" class="btn btn-sm <?= $s['is_visible'] ? 'btn-success' : 'btn-outline-secondary' ?>">
              <?= $s['is_visible'] ? 'Visible' : 'Hidden' ?>
            </button>
          </form>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- Link + QR -->
    <div class="col-lg-6">
      <div class="card stat-card p-3 mb-3">
        <strong>Share Your Portfolio</strong>
        <?php if (!$portfolio['is_published']): ?>
          <p class="text-muted small mt-2 mb-0">Your portfolio is not published. Turn on "Publish portfolio" to activate this link and QR code.</p>
        <?php else: ?>
          <p class="small text-muted mt-2 mb-1">Public verification link:</p>
          <div class="input-group mb-2">
            <input type="text" class="form-control form-control-sm" id="portfolioLink" value="<?= htmlspecialchars($publicUrl) ?>" readonly>
            <button class="btn btn-sm btn-outline-secondary" type="button" onclick="copyLink()">Copy</button>
          </div>
          <a href="<?= htmlspecialchars($publicUrl) ?>" target="_blank" class="small">Open public portfolio in a new tab →</a>
          <p class="small text-muted mt-2 mb-0">
            If that link 404s, your Apache may not have mod_rewrite/.htaccess enabled — use this instead:
            <a href="<?= APP_URL ?>/verification/verify.php?token=<?= htmlspecialchars($portfolio['public_token']) ?>" target="_blank">
              verification/verify.php?token=<?= htmlspecialchars(substr($portfolio['public_token'], 0, 10)) ?>...</a>
          </p>
        <?php endif; ?>

        <hr>
        <form method="POST" onsubmit="return confirm('This invalidates your current link and QR code. Continue?');">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="regenerate_token">
          <button type="submit" class="btn btn-sm btn-outline-danger">Reset Link (invalidate old link/QR)</button>
        </form>
      </div>

      <?php if ($portfolio['is_published']): ?>
      <div class="card stat-card p-3 text-center">
        <strong>QR Code</strong>
        <div id="qrcode" class="d-flex justify-content-center my-3"></div>
        <div class="d-flex gap-2 justify-content-center flex-wrap">
          <button class="btn btn-sm btn-primary" onclick="downloadQr()">Download QR (PNG)</button>
          <button class="btn btn-sm btn-outline-primary" onclick="saveQrToAccount()">Save QR to My Account</button>
        </div>
        <?php if ($existingQr): ?>
          <p class="small text-muted mt-2 mb-0">Last saved: <?= htmlspecialchars($existingQr['generated_at']) ?></p>
        <?php endif; ?>
        <div id="qrSaveMsg" class="small mt-2"></div>
      </div>
      <?php endif; ?>
    </div>
  </div>

  <div class="mt-3">
    <a href="preview.php" class="btn btn-outline-secondary">Preview My Portfolio</a>
  </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
const publicUrl = <?= json_encode($publicUrl) ?>;
const csrfToken = <?= json_encode(csrf_token()) ?>;

<?php if ($portfolio['is_published']): ?>
const qr = new QRCode(document.getElementById("qrcode"), {
  text: publicUrl,
  width: 200,
  height: 200,
});

function copyLink() {
  const input = document.getElementById('portfolioLink');
  input.select();
  navigator.clipboard.writeText(input.value);
  event.target.textContent = 'Copied!';
  setTimeout(() => { event.target.textContent = 'Copy'; }, 1500);
}

function downloadQr() {
  const canvas = document.querySelector('#qrcode canvas');
  if (!canvas) return;
  const link = document.createElement('a');
  link.download = 'portfolio-qr.png';
  link.href = canvas.toDataURL('image/png');
  link.click();
}

async function saveQrToAccount() {
  const canvas = document.querySelector('#qrcode canvas');
  if (!canvas) return;
  const dataUrl = canvas.toDataURL('image/png');
  const msgEl = document.getElementById('qrSaveMsg');
  msgEl.textContent = 'Saving...';
  try {
    const res = await fetch('../api/save_qr.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ image: dataUrl, csrf_token: csrfToken }),
    });
    const data = await res.json();
    msgEl.textContent = data.success ? 'QR code saved to your account.' : ('Error: ' + (data.error || 'Could not save.'));
    msgEl.className = 'small mt-2 ' + (data.success ? 'text-success' : 'text-danger');
  } catch (e) {
    msgEl.textContent = 'Network error while saving QR code.';
    msgEl.className = 'small mt-2 text-danger';
  }
}
<?php endif; ?>
</script>
</body>
</html>
