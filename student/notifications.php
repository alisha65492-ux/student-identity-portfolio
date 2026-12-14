<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/security.php';
require_student_login();

$pdo = get_db_connection();
$userId = (int) $_SESSION['user_id'];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'mark_read') {
        $notifId = (int) ($_POST['notification_id'] ?? 0);
        $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE notification_id = ? AND user_id = ?')
            ->execute([$notifId, $userId]);
    } elseif ($action === 'mark_all_read') {
        $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0')->execute([$userId]);
        $success = 'All notifications marked as read.';
    } elseif ($action === 'delete') {
        $notifId = (int) ($_POST['notification_id'] ?? 0);
        $pdo->prepare('DELETE FROM notifications WHERE notification_id = ? AND user_id = ?')->execute([$notifId, $userId]);
        $success = 'Notification deleted.';
    }
}

$filter = $_GET['filter'] ?? 'all'; // all | unread
$sql = 'SELECT * FROM notifications WHERE user_id = ?' . ($filter === 'unread' ? ' AND is_read = 0' : '') . ' ORDER BY created_at DESC';
$stmt = $pdo->prepare($sql);
$stmt->execute([$userId]);
$notifications = $stmt->fetchAll();

$typeIcons = [
    'verification_approved' => '✅', 'verification_rejected' => '❌', 'recommendation' => '🤖',
    'profile_reminder' => '📝', 'portfolio_status' => '🌐', 'general' => '🔔',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Notifications - <?= htmlspecialchars(APP_NAME) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
<?php include __DIR__ . '/../includes/student_sidebar.php'; ?>

<div class="app-main">
  <div class="d-flex justify-content-between align-items-center mb-4">
    <h3 class="fw-bold mb-0">Notifications</h3>
    <form method="POST">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="mark_all_read">
      <button type="submit" class="btn btn-sm btn-outline-secondary">Mark All as Read</button>
    </form>
  </div>

  <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>

  <ul class="nav nav-pills mb-3">
    <li class="nav-item"><a class="nav-link <?= $filter === 'all' ? 'active' : '' ?>" href="?filter=all">All</a></li>
    <li class="nav-item"><a class="nav-link <?= $filter === 'unread' ? 'active' : '' ?>" href="?filter=unread">Unread</a></li>
  </ul>

  <div class="card stat-card p-0">
    <ul class="list-group list-group-flush">
      <?php foreach ($notifications as $n): ?>
        <li class="list-group-item d-flex justify-content-between align-items-start gap-3 <?= $n['is_read'] ? '' : 'bg-light' ?>">
          <div class="d-flex gap-2">
            <span><?= $typeIcons[$n['type']] ?? '🔔' ?></span>
            <div>
              <div>
                <strong><?= htmlspecialchars($n['title']) ?></strong>
                <?php if (!$n['is_read']): ?><span class="badge bg-primary ms-1">New</span><?php endif; ?>
              </div>
              <div class="small text-muted"><?= htmlspecialchars($n['message']) ?></div>
              <div class="small text-muted"><?= htmlspecialchars($n['created_at']) ?></div>
            </div>
          </div>
          <div class="d-flex gap-1 flex-shrink-0">
            <?php if (!$n['is_read']): ?>
              <form method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="mark_read">
                <input type="hidden" name="notification_id" value="<?= $n['notification_id'] ?>">
                <button type="submit" class="btn btn-sm btn-outline-primary">Mark Read</button>
              </form>
            <?php endif; ?>
            <form method="POST" data-confirm="Delete this notification?">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="notification_id" value="<?= $n['notification_id'] ?>">
              <button type="submit" class="btn btn-sm btn-outline-danger">✕</button>
            </form>
          </div>
        </li>
      <?php endforeach; ?>
      <?php if (!$notifications): ?>
        <li class="list-group-item text-center text-muted py-4">
          <?= $filter === 'unread' ? "You're all caught up — no unread notifications." : 'No notifications yet.' ?>
        </li>
      <?php endif; ?>
    </ul>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/main.js"></script>
</body>
</html>
