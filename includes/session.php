<?php
/**
 * Session bootstrap + role-based access control (RBAC) guards.
 * Every protected PHP page should require_once this file, then call
 * require_student_login() or require_admin_login() as appropriate.
 */
require_once __DIR__ . '/../config/config.php';

if (session_status() === PHP_SESSION_NONE) {
    // Harden session cookie settings.
    session_set_cookie_params([
        'lifetime' => SESSION_LIFETIME,
        'path'     => '/',
        'httponly' => true,      // JS cannot read the session cookie (XSS mitigation)
        'samesite' => 'Lax',     // CSRF mitigation
        'secure'   => isset($_SERVER['HTTPS']),
    ]);
    session_start();
}

// Expire idle sessions server-side too, not just via cookie lifetime.
if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > SESSION_LIFETIME)) {
    session_unset();
    session_destroy();
    session_start();
}
$_SESSION['last_activity'] = time();

function is_logged_in(): bool
{
    return isset($_SESSION['user_id'], $_SESSION['role']);
}

function current_role(): ?string
{
    return $_SESSION['role'] ?? null;
}

/** Redirects a guest to login. Call at the top of any protected page. */
function require_login(): void
{
    if (!is_logged_in()) {
        header('Location: ' . APP_URL . '/auth/login.php');
        exit;
    }
}

/** Blocks anyone who is not role=student (also blocks guests). */
function require_student_login(): void
{
    require_login();
    if (current_role() !== 'student') {
        http_response_code(403);
        die('Access denied: this page is for students only.');
    }
}

/** Blocks anyone who is not role=admin (also blocks guests). */
function require_admin_login(): void
{
    require_login();
    if (current_role() !== 'admin') {
        http_response_code(403);
        die('Access denied: this page is for administrators only.');
    }
}

/**
 * Ensures a student can only ever touch their OWN records.
 * Call this whenever a student_id is read from a URL/query param,
 * comparing it against $_SESSION['student_id'].
 */
function require_owns_student_record(int $requestedStudentId): void
{
    require_student_login();
    if ($requestedStudentId !== (int) $_SESSION['student_id']) {
        http_response_code(403);
        die('Access denied: you cannot view or modify another student\'s records.');
    }
}
