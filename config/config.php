<?php
/**
 * Global application configuration.
 * Loads sensitive values from environment variables when available,
 * falling back to local XAMPP defaults for easy classroom setup.
 *
 * IMPORTANT: In a real deployment, set these as actual environment
 * variables (e.g. via Apache SetEnv, a .env loader, or system env)
 * instead of relying on the fallback values below.
 */

// ---- Database ----
define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
define('DB_NAME', getenv('DB_NAME') ?: 'student_portfolio_system');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') ?: '');       // default XAMPP MySQL root password is empty
define('DB_CHARSET', 'utf8mb4');

// ---- App ----
define('APP_NAME', 'Student Identity & Portfolio System');
define('APP_URL', getenv('APP_URL') ?: 'http://localhost/student-identity-portfolio');
define('APP_ENV', getenv('APP_ENV') ?: 'development'); // development | production

// ---- AI Service (Python Flask/FastAPI) ----
define('AI_SERVICE_URL', getenv('AI_SERVICE_URL') ?: 'http://127.0.0.1:5000');
define('AI_SERVICE_TIMEOUT', 4); // seconds; keep short so the PHP app never hangs if AI is down
// Never hard-code real API keys here. If the AI service itself calls an
// external LLM API, that key belongs in ai/.env (see ai/.env.example),
// not in this file.

// ---- Uploads ----
define('UPLOAD_BASE_PATH', __DIR__ . '/../uploads/');
define('MAX_UPLOAD_SIZE', 5 * 1024 * 1024); // 5 MB
define('ALLOWED_DOC_TYPES', ['pdf', 'jpg', 'jpeg', 'png']);
define('ALLOWED_IMAGE_TYPES', ['jpg', 'jpeg', 'png', 'webp']);

// ---- Session ----
define('SESSION_LIFETIME', 60 * 60 * 2); // 2 hours

// ---- Error display ----
if (APP_ENV === 'development') {
    ini_set('display_errors', 1);
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', 0);
    error_reporting(0);
}
