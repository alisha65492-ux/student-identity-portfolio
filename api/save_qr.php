<?php
/**
 * Saves a QR code PNG (generated client-side as a data URL) into uploads/qr/
 * and records it in the qr_codes table. Student-only, CSRF-protected.
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/security.php';

header('Content-Type: application/json');

if (!is_logged_in() || current_role() !== 'student') {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Not authorized.']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$token = $input['csrf_token'] ?? '';
if (!$token || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
    http_response_code(419);
    echo json_encode(['success' => false, 'error' => 'Invalid session token. Please refresh the page.']);
    exit;
}

$dataUrl = $input['image'] ?? '';
if (!preg_match('/^data:image\/png;base64,(.+)$/', $dataUrl, $matches)) {
    echo json_encode(['success' => false, 'error' => 'Invalid image data.']);
    exit;
}

$binary = base64_decode($matches[1], true);
if ($binary === false || strlen($binary) > 1 * 1024 * 1024) { // 1MB sanity cap
    echo json_encode(['success' => false, 'error' => 'Image data invalid or too large.']);
    exit;
}

// Verify it's a genuine PNG by magic bytes, not just trusting the data URL prefix.
if (substr($binary, 0, 8) !== "\x89PNG\r\n\x1a\n") {
    echo json_encode(['success' => false, 'error' => 'File is not a valid PNG image.']);
    exit;
}

$pdo = get_db_connection();
$studentId = (int) $_SESSION['student_id'];

$pf = $pdo->prepare('SELECT portfolio_id FROM portfolio WHERE student_id = ?');
$pf->execute([$studentId]);
$portfolio = $pf->fetch();
if (!$portfolio) {
    echo json_encode(['success' => false, 'error' => 'Portfolio not found.']);
    exit;
}

$destDir = UPLOAD_BASE_PATH . 'qr/';
if (!is_dir($destDir)) mkdir($destDir, 0755, true);

$filename = bin2hex(random_bytes(16)) . '.png';
file_put_contents($destDir . $filename, $binary);

$qrToken = bin2hex(random_bytes(16));
$pdo->prepare('DELETE FROM qr_codes WHERE portfolio_id = ?')->execute([$portfolio['portfolio_id']]); // keep one active QR per portfolio
$pdo->prepare('INSERT INTO qr_codes (portfolio_id, qr_file_path, qr_token) VALUES (?, ?, ?)')
    ->execute([$portfolio['portfolio_id'], 'qr/' . $filename, $qrToken]);

log_activity((int) $_SESSION['user_id'], 'qr_code_saved');

echo json_encode(['success' => true]);
