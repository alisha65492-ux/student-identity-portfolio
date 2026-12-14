<?php
/**
 * CSRF protection + shared server-side validation/sanitization helpers.
 */
require_once __DIR__ . '/session.php';

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $token = $_POST['csrf_token'] ?? '';
    if (!$token || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        http_response_code(419);
        die('Your session has expired or the request was invalid. Please go back and try again.');
    }
}

function clean_str(?string $value): string
{
    return htmlspecialchars(trim($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function is_valid_email(string $email): bool
{
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * Enforces a reasonably strong password:
 * min 8 chars, at least one letter and one number.
 */
function is_strong_password(string $password): bool
{
    return strlen($password) >= 8
        && strlen($password) <= 72
        && preg_match('/[A-Za-z]/', $password)
        && preg_match('/[0-9]/', $password);
}

/**
 * Returns a specific, user-friendly password error message, or null if the
 * password is valid. Used wherever we want a clearer message than the
 * generic is_strong_password() boolean gives us (Section 4 of the spec).
 * bcrypt (used by password_hash/PASSWORD_DEFAULT) silently ignores
 * anything past 72 bytes, so we cap the max length rather than let a
 * very long password be silently truncated.
 *
 * Requires: 8-72 characters, at least one letter, one number, AND one
 * special character - a genuinely "strong" password, not just the bare
 * minimum.
 */
function validate_password_strength(string $password): ?string
{
    if ($password === '') {
        return 'Please enter a password.';
    }
    if (strlen($password) < 8) {
        return 'Password must contain at least 8 characters.';
    }
    if (strlen($password) > 72) {
        return 'Password must not exceed 72 characters.';
    }
    if (!preg_match('/[A-Za-z]/', $password)) {
        return 'Password must contain at least one letter.';
    }
    if (!preg_match('/[0-9]/', $password)) {
        return 'Password must contain at least one number.';
    }
    if (!preg_match('/[^A-Za-z0-9]/', $password)) {
        return 'Password must contain at least one special character (e.g. ! @ # $ %).';
    }
    return null;
}

/**
 * Name validation (Section 2 of the spec).
 * Allows letters (including accented characters), spaces, apostrophes,
 * hyphens and periods (e.g. "Ram Kumar", "D'Souza", "Mary-Jane", "J. Rai").
 * Rejects names that are only digits/symbols, and enforces a sane length.
 */
function is_valid_name(string $name, int $minLength = 2, int $maxLength = 100): bool
{
    $name = trim($name);
    $len = mb_strlen($name);
    if ($len < $minLength || $len > $maxLength) {
        return false;
    }
    // Must contain at least one letter (rejects "12345", "@@@@", "----").
    if (!preg_match('/\p{L}/u', $name)) {
        return false;
    }
    // Only letters, spaces, apostrophes, hyphens, and periods allowed.
    return (bool) preg_match("/^[\p{L}\p{M}' .-]+$/u", $name);
}

/**
 * Returns a specific error message for an invalid name, or null if valid.
 */
function validate_name(string $name, string $fieldLabel = 'name'): ?string
{
    $trimmed = trim($name);
    if ($trimmed === '') {
        return "Please enter your {$fieldLabel}.";
    }
    if (mb_strlen($trimmed) < 2) {
        return ucfirst($fieldLabel) . ' must be at least 2 characters long.';
    }
    if (mb_strlen($trimmed) > 100) {
        return ucfirst($fieldLabel) . ' must not exceed 100 characters.';
    }
    if (!preg_match('/\p{L}/u', $trimmed)) {
        return ucfirst($fieldLabel) . ' cannot consist only of numbers or symbols.';
    }
    if (!preg_match("/^[\p{L}\p{M}' .-]+$/u", $trimmed)) {
        return ucfirst($fieldLabel) . ' can only contain letters, spaces, hyphens, and apostrophes.';
    }
    return null;
}

/**
 * Collapses repeated inner whitespace and trims a name/text field, without
 * HTML-escaping it (use clean_str()/htmlspecialchars() separately for
 * output — this is purely for normalizing the value before validation
 * and storage, e.g. turning "Ram    Kumar  " into "Ram Kumar").
 */
function normalize_whitespace(string $value): string
{
    return trim(preg_replace('/\s+/', ' ', $value));
}

/**
 * Checks whether an email is already registered, optionally excluding a
 * given user_id (useful when a user edits their own email and it hasn't
 * actually changed). Section 3 of the spec.
 */
function email_exists(PDO $pdo, string $email, ?int $excludeUserId = null): bool
{
    if ($excludeUserId !== null) {
        $stmt = $pdo->prepare('SELECT user_id FROM users WHERE email = ? AND user_id != ?');
        $stmt->execute([$email, $excludeUserId]);
    } else {
        $stmt = $pdo->prepare('SELECT user_id FROM users WHERE email = ?');
        $stmt->execute([$email]);
    }
    return (bool) $stmt->fetch();
}

/**
 * Standard semester options used across the profile and academic records
 * forms, so "Semester must be selected" can be enforced as a real
 * whitelist server-side, not just a free-text field.
 */
function get_semester_options(): array
{
    return [
        '1st Semester', '2nd Semester', '3rd Semester', '4th Semester',
        '5th Semester', '6th Semester', '7th Semester', '8th Semester',
    ];
}

function is_valid_semester(string $value): bool
{
    return in_array($value, get_semester_options(), true);
}

/**
 * Basic phone number validation: digits, spaces, +, - and () only,
 * reasonable length. Field is optional everywhere it's used, so an
 * empty string is considered valid (caller decides if it's required).
 */
function is_valid_phone(string $phone): bool
{
    $phone = trim($phone);
    if ($phone === '') {
        return true;
    }
    return (bool) preg_match('/^[0-9+\-\s()]{7,20}$/', $phone);
}

/**
 * Basic 4-digit academic year validation (e.g. "2024"). Optional field.
 */
function is_valid_academic_year(string $year): bool
{
    $year = trim($year);
    if ($year === '') {
        return true;
    }
    return (bool) preg_match('/^(19|20)\d{2}$/', $year);
}

/**
 * Validates an uploaded file against an allowed extension list and max size.
 * Returns an error string, or null if the file is valid.
 */
function validate_upload(array $file, array $allowedExtensions, int $maxBytes = MAX_UPLOAD_SIZE): ?string
{
    if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null; // optional file, nothing uploaded
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return 'File upload failed. Please try again.';
    }
    if ($file['size'] > $maxBytes) {
        return 'File is too large. Maximum allowed size is ' . round($maxBytes / 1024 / 1024) . 'MB.';
    }
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowedExtensions, true)) {
        return 'Invalid file type. Allowed types: ' . implode(', ', $allowedExtensions);
    }
    // Verify the file's real MIME type, not just its extension (basic anti-spoofing check).
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime  = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    $allowedMimes = [
        'pdf'  => 'application/pdf',
        'jpg'  => 'image/jpeg', 'jpeg' => 'image/jpeg',
        'png'  => 'image/png', 'webp' => 'image/webp',
    ];
    if (isset($allowedMimes[$ext]) && $mime !== $allowedMimes[$ext]) {
        return 'File content does not match its extension.';
    }
    return null;
}

/** Moves a validated upload into a target folder with a safe, unique filename. */
function store_upload(array $file, string $subfolder): string
{
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $safeName = bin2hex(random_bytes(16)) . '.' . $ext;
    $destDir = UPLOAD_BASE_PATH . trim($subfolder, '/') . '/';
    if (!is_dir($destDir)) {
        mkdir($destDir, 0755, true);
    }
    move_uploaded_file($file['tmp_name'], $destDir . $safeName);
    return trim($subfolder, '/') . '/' . $safeName;
}

/**
 * Creates a notification for a user (Section 24 of the spec).
 * $type must match the notifications.type ENUM in the database.
 */
function notify(int $userId, string $title, string $message, string $type = 'general'): void
{
    try {
        $pdo = get_db_connection();
        $stmt = $pdo->prepare(
            'INSERT INTO notifications (user_id, title, message, type) VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([$userId, $title, $message, $type]);
    } catch (Throwable $e) {
        error_log('Notification failed: ' . $e->getMessage());
    }
}

function log_activity(?int $userId, string $action, string $details = ''): void
{
    try {
        $pdo = get_db_connection();
        $stmt = $pdo->prepare(
            'INSERT INTO activity_logs (user_id, action, details, ip_address) VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([$userId, $action, $details, $_SERVER['REMOTE_ADDR'] ?? null]);
    } catch (Throwable $e) {
        error_log('Activity log failed: ' . $e->getMessage());
    }
}
