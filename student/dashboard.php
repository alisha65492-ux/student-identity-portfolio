<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/security.php';
require_student_login();

$pdo = get_db_connection();
$studentId = (int) $_SESSION['student_id'];

$student = $pdo->prepare('SELECT * FROM students WHERE student_id = ?');
$student->execute([$studentId]);
$student = $student->fetch();

// ---- Live counts (no fake numbers) ----
function count_for($pdo, $table, $studentId) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM $table WHERE student_id = ?");
    $stmt->execute([$studentId]);
    return (int) $stmt->fetchColumn();
}
$skillCount   = count_for($pdo, 'student_skills', $studentId);
$projectCount = count_for($pdo, 'projects', $studentId);
$certCount    = count_for($pdo, 'certifications', $studentId);
$internCount  = count_for($pdo, 'internships', $studentId);
$achieveCount = count_for($pdo, 'achievements', $studentId);

// ---- Verification status summary across all verifiable modules ----
$verifStmt = $pdo->prepare("
    SELECT verification_status, COUNT(*) as cnt FROM (
        SELECT verification_status FROM academic_records WHERE student_id = ?
        UNION ALL SELECT verification_status FROM certifications WHERE student_id = ?
        UNION ALL SELECT verification_status FROM projects WHERE student_id = ?
        UNION ALL SELECT verification_status FROM internships WHERE student_id = ?
    ) t GROUP BY verification_status
");
$verifStmt->execute([$studentId, $studentId, $studentId, $studentId]);
$verifCounts = ['pending' => 0, 'verified' => 0, 'rejected' => 0];
foreach ($verifStmt->fetchAll() as $row) {
    $verifCounts[$row['verification_status']] = (int) $row['cnt'];
}

// ---- Profile completion percentage (based on filled profile fields) ----
$fields = ['phone','address','date_of_birth','profile_photo','college','program','semester','bio','career_interest'];
$filled = 0;
foreach ($fields as $f) {
    if (!empty($student[$f])) $filled++;
}
$hasAnySkill = $skillCount > 0 ? 1 : 0;
$hasAnyProject = $projectCount > 0 ? 1 : 0;
$totalChecks = count($fields) + 2;
$profileCompletion = (int) round((($filled + $hasAnySkill + $hasAnyProject) / $totalChecks) * 100);

// ---- Portfolio status ----
$portfolio = $pdo->prepare('SELECT * FROM portfolio WHERE student_id = ?');
$portfolio->execute([$studentId]);
$portfolio = $portfolio->fetch();

// ---- Latest AI recommendations (if any have been generated before) ----
$recStmt = $pdo->prepare('SELECT * FROM skill_recommendations WHERE student_id = ? ORDER BY generated_at DESC LIMIT 3');
$recStmt->execute([$studentId]);
$recommendations = $recStmt->fetchAll();

$analysisStmt = $pdo->prepare('SELECT * FROM ai_skill_analysis WHERE student_id = ? ORDER BY generated_at DESC LIMIT 1');
$analysisStmt->execute([$studentId]);
$latestAnalysis = $analysisStmt->fetch();

// ---- Notifications ----
$notifStmt = $pdo->prepare('SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 5');
$notifStmt->execute([(int) $_SESSION['user_id']]);
$notifications = $notifStmt->fetchAll();

$unreadCount = 0;
foreach ($notifications as $n) if (!$n['is_read']) $unreadCount++;

// ---- Skills and recent projects for the dashboard panels (read-only) ----
$skillsStmt = $pdo->prepare('SELECT sk.skill_name, ss.proficiency FROM student_skills ss
                             JOIN skills sk ON sk.skill_id = ss.skill_id
                             WHERE ss.student_id = ? ORDER BY ss.created_at DESC LIMIT 10');
$skillsStmt->execute([$studentId]);
$dashSkills = $skillsStmt->fetchAll();

$projStmt = $pdo->prepare('SELECT title, technologies_used, verification_status FROM projects
                           WHERE student_id = ? ORDER BY created_at DESC LIMIT 3');
$projStmt->execute([$studentId]);
$dashProjects = $projStmt->fetchAll();

/* ---------------------------------------------------------------------
 * Presentation-only helpers for the redesigned dashboard. These do not
 * touch the database, auth, or any other module — purely formatting
 * values already fetched above. Named with a dash2_ prefix so they can
 * never collide with functions defined elsewhere in the app.
 * --------------------------------------------------------------------- */
function dash2_initials($fullName) {
    $parts = preg_split('/\s+/', trim($fullName));
    $initials = '';
    foreach (array_slice($parts, 0, 2) as $p) {
        if ($p !== '') $initials .= mb_strtoupper(mb_substr($p, 0, 1));
    }
    return $initials ?: '?';
}

function dash2_time_ago($datetime) {
    $diff = time() - strtotime($datetime);
    if ($diff < 60) return 'just now';
    if ($diff < 3600) return floor($diff / 60) . 'm ago';
    if ($diff < 86400) return floor($diff / 3600) . 'h ago';
    if ($diff < 2592000) return floor($diff / 86400) . 'd ago';
    return date('d M Y', strtotime($datetime));
}

function dash2_priority_class($priority) {
    $p = strtolower(trim((string) $priority));
    if (strpos($p, 'high') !== false) return 'pr-high';
    if (strpos($p, 'low') !== false) return 'pr-low';
    return 'pr-medium';
}

// Verification percentages (guarded against a zero total).
$verifTotal = array_sum($verifCounts);
$verifPct = ['verified' => 0, 'pending' => 0, 'rejected' => 0];
if ($verifTotal > 0) {
    foreach ($verifPct as $k => $v) {
        $verifPct[$k] = round(($verifCounts[$k] / $verifTotal) * 100);
    }
}
$statusLabel = ['verified' => 'Verified', 'pending' => 'Pending', 'rejected' => 'Rejected'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Dashboard - <?= htmlspecialchars(APP_NAME) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
<link rel="stylesheet" href="../assets/css/style.css">
<style>
/* =====================================================================
   Student Identity & Portfolio System — shared stylesheet
   One palette and one component language for the landing page, the
   student panel and the admin panel.
   ===================================================================== */

@import url('https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600&family=Source+Serif+4:opsz,wght@8..60,500;8..60,600&display=swap');

:root {
  /* Palette */
  --navy:        #1E3A5F;   /* primary brand */
  --navy-dark:   #162B45;   /* sidebar, footer, hero */
  --accent:      #2E86AB;   /* links, active markers, highlights */
  --success:     #3B7A57;   /* verified */
  --warning:     #B7791F;   /* pending */
  --danger:      #B3463C;   /* rejected */
  --bg:          #F4F6F9;   /* page background */
  --surface:     #FFFFFF;   /* cards */
  --border:      #E3E8EF;
  --text:        #1F2933;
  --text-muted:  #5B6B79;

  /* legacy names kept so existing pages keep working */
  --ink: var(--navy);
  --ink-soft: var(--text-muted);
  --paper: var(--bg);
  --panel: var(--surface);
  --rule: var(--border);
  --brand-primary: var(--navy);
  --brand-dark: var(--navy-dark);

  --sidebar-width: 256px;
  --radius: 10px;
  --shadow-sm: 0 1px 2px rgba(22, 43, 69, 0.06), 0 1px 3px rgba(22, 43, 69, 0.04);
  --font-body: 'IBM Plex Sans', system-ui, -apple-system, 'Segoe UI', sans-serif;
  --font-heading: 'Source Serif 4', Georgia, serif;
}

/* Bootstrap theme variables, so every existing page picks up the palette */
:root {
  --bs-primary: #1E3A5F;       --bs-primary-rgb: 30, 58, 95;
  --bs-secondary: #5B6B79;     --bs-secondary-rgb: 91, 107, 121;
  --bs-success: #3B7A57;       --bs-success-rgb: 59, 122, 87;
  --bs-warning: #B7791F;       --bs-warning-rgb: 183, 121, 31;
  --bs-danger: #B3463C;        --bs-danger-rgb: 179, 70, 60;
  --bs-info: #2E86AB;          --bs-info-rgb: 46, 134, 171;
  --bs-body-color: #1F2933;
  --bs-body-bg: #F4F6F9;
  --bs-border-color: #E3E8EF;
  --bs-link-color: #1E3A5F;
  --bs-link-hover-color: #2E86AB;
  --bs-border-radius: 6px;
}

body {
  background: #F4F6F9;
  color: #1F2933;
  font-family: 'IBM Plex Sans', system-ui, -apple-system, 'Segoe UI', sans-serif;
}
h1, h2, h3, h4 { font-family: 'Source Serif 4', Georgia, serif; font-weight: 600; letter-spacing: -0.005em; }
a { color: #1E3A5F; }
a:hover { color: #2E86AB; }

.btn { font-weight: 500; border-radius: 6px; }
.btn-primary {
  --bs-btn-bg: #1E3A5F; --bs-btn-border-color: #1E3A5F;
  --bs-btn-hover-bg: #142C49; --bs-btn-hover-border-color: #142C49;
  --bs-btn-active-bg: #102338; --bs-btn-active-border-color: #102338;
}
.btn-outline-primary {
  --bs-btn-color: #1E3A5F; --bs-btn-border-color: #1E3A5F;
  --bs-btn-hover-bg: #1E3A5F; --bs-btn-hover-border-color: #1E3A5F;
  --bs-btn-active-bg: #1E3A5F;
}
.form-control:focus, .form-select:focus {
  border-color: #2E86AB;
  box-shadow: 0 0 0 3px rgba(46, 134, 171, 0.18);
}

/* ---------- Cards, badges, progress (used across both panels) ---------- */
.stat-card {
  background: #FFFFFF;
  border: 1px solid #E3E8EF;
  border-radius: 10px;
  box-shadow: 0 1px 2px rgba(22, 43, 69, 0.06), 0 1px 3px rgba(22, 43, 69, 0.04);
}
.badge-verified, .badge-pending, .badge-rejected {
  font-weight: 500; border-radius: 4px; padding: 0.35em 0.6em;
}
.badge-verified { background-color: #3B7A57; }
.badge-pending  { background-color: #B7791F; }
.badge-rejected { background-color: #B3463C; }
.progress { background-color: #E3E8EF; border-radius: 4px; }
.progress-bar { background-color: #1E3A5F; }
.table > :not(caption) > * > * { border-color: #E3E8EF; }
.table thead th { color: #5B6B79; font-weight: 500; font-size: 0.85rem; }

/* ---------- Auth pages ---------- */
.auth-page { min-height: 100vh; background: #162B45; }
.auth-page .card { border: none; border-radius: 10px; box-shadow: 0 10px 30px rgba(0,0,0,0.25); }

/* =====================================================================
   App shell — SAME sidebar for student and admin
   ===================================================================== */
.app-sidebar {
  width: 256px;
  background: #162B45;
  color: #fff;
  position: fixed; top: 0; left: 0; bottom: 0;
  display: flex; flex-direction: column;
  overflow-y: auto;
  z-index: 1040;
  transition: transform 0.2s ease;
}
.app-sidebar .brand {
  padding: 1.25rem 1.25rem 1.1rem;
  border-bottom: 1px solid rgba(255,255,255,0.09);
  display: flex; align-items: center; gap: 0.75rem;
}
.app-sidebar .brand-icon {
  width: 36px; height: 36px; border-radius: 8px;
  background: rgba(255,255,255,0.12);
  display: flex; align-items: center; justify-content: center;
  font-size: 1.1rem; flex-shrink: 0;
}
.app-sidebar .brand-title { font-weight: 600; font-size: 0.98rem; line-height: 1.2; }
.app-sidebar .brand-sub { font-size: 0.74rem; color: rgba(255,255,255,0.6); }
.app-sidebar nav { padding: 0.9rem 0.7rem; flex: 1; }
.app-sidebar a {
  color: rgba(255,255,255,0.72);
  display: flex; align-items: center; gap: 0.7rem;
  padding: 0.55rem 0.8rem;
  margin-bottom: 2px;
  border-radius: 6px;
  border-left: 3px solid transparent;
  text-decoration: none;
  font-size: 0.92rem;
  transition: background 0.15s ease, color 0.15s ease;
}
.app-sidebar a i { width: 1.15rem; text-align: center; font-size: 1rem; }
.app-sidebar a:hover { color: #fff; background: rgba(255,255,255,0.07); }
.app-sidebar a.active {
  color: #fff;
  background: rgba(255,255,255,0.11);
  border-left-color: #2E86AB;
  font-weight: 500;
}
.app-sidebar .sidebar-footer { padding: 0.7rem; border-top: 1px solid rgba(255,255,255,0.09); }
.app-sidebar .sidebar-footer a { margin: 0; color: #E8A39B; }
.app-sidebar .sidebar-footer a:hover { background: rgba(179,70,60,0.22); color: #fff; }

.app-main { margin-left: 256px; padding: 2rem 2.25rem; max-width: 1240px; }

.sidebar-toggle, .sidebar-backdrop { display: none; }
@media (max-width: 991px) {
  .app-sidebar { transform: translateX(-100%); }
  body.sidebar-open .app-sidebar { transform: translateX(0); box-shadow: 0 0 30px rgba(0,0,0,0.3); }
  .app-main { margin-left: 0; padding: 4.25rem 1.1rem 1.5rem; }
  .sidebar-toggle {
    display: flex; align-items: center; justify-content: center;
    position: fixed; top: 0.75rem; left: 0.75rem; z-index: 1030;
    width: 40px; height: 40px;
    background: #162B45; color: #fff;
    border: none; border-radius: 8px; font-size: 1.3rem;
  }
  body.sidebar-open .sidebar-backdrop {
    display: block; position: fixed; inset: 0;
    background: rgba(15, 28, 45, 0.45); z-index: 1035;
  }
}

/* =====================================================================
   Landing page
   ===================================================================== */
.landing-nav {
  background: #FFFFFF;
  border-bottom: 1px solid #E3E8EF;
}
.landing-nav .navbar-brand {
  font-family: 'Source Serif 4', Georgia, serif; font-weight: 600; color: #1E3A5F;
  display: flex; align-items: center; gap: 0.6rem;
}
.landing-nav .brand-mark {
  width: 34px; height: 34px; border-radius: 8px; background: #1E3A5F;
  color: #fff; display: inline-flex; align-items: center; justify-content: center; font-size: 1rem;
}
.landing-nav .nav-link { color: #5B6B79; font-weight: 500; font-size: 0.93rem; }
.landing-nav .nav-link:hover { color: #1E3A5F; }

.landing-hero {
  background: #162B45;
  color: #fff;
  position: relative;
  overflow: hidden;
}
.landing-hero::before {            /* faint grid, a nod to ruled academic paper */
  content: ''; position: absolute; inset: 0;
  background-image:
    linear-gradient(rgba(255,255,255,0.045) 1px, transparent 1px),
    linear-gradient(90deg, rgba(255,255,255,0.045) 1px, transparent 1px);
  background-size: 44px 44px;
}
.landing-hero .container { position: relative; }
.landing-hero h1 { color: #fff; line-height: 1.15; }
.landing-hero .lead { color: rgba(255,255,255,0.8); }
.hero-eyebrow {
  display: inline-block; font-size: 0.82rem; font-weight: 500;
  color: #BFD9E6; border: 1px solid rgba(255,255,255,0.22);
  padding: 0.25rem 0.75rem; border-radius: 20px; margin-bottom: 1.1rem;
}
.btn-hero { background: #fff; color: #1E3A5F; border: 1px solid #fff; padding: 0.7rem 1.4rem; }
.btn-hero:hover { background: #E9EFF5; color: #1E3A5F; }
.btn-hero-outline { color: #fff; border: 1px solid rgba(255,255,255,0.45); padding: 0.7rem 1.4rem; }
.btn-hero-outline:hover { background: rgba(255,255,255,0.1); color: #fff; border-color: #fff; }

/* Static preview card shown in the hero (illustrative, uses no user data) */
.hero-preview {
  background: #FFFFFF; color: #1F2933;
  border-radius: 12px; padding: 1.25rem;
  box-shadow: 0 18px 40px rgba(0,0,0,0.3);
}
.hero-preview .pv-head { display: flex; align-items: center; gap: 0.75rem; margin-bottom: 1rem; }
.hero-preview .pv-avatar {
  width: 44px; height: 44px; border-radius: 50%; background: #DCE6F0; color: #1E3A5F;
  display: flex; align-items: center; justify-content: center; font-weight: 600;
}
.hero-preview .pv-line { height: 8px; border-radius: 4px; background: #E3E8EF; margin-bottom: 0.5rem; }
.hero-preview .pv-chip {
  display: inline-block; font-size: 0.75rem; padding: 0.2rem 0.55rem; border-radius: 4px;
  background: #EAF1F7; color: #1E3A5F; margin: 0 0.3rem 0.3rem 0;
}
.hero-preview .pv-verified { font-size: 0.78rem; color: #3B7A57; font-weight: 500; }

.section-title { color: #1E3A5F; }
.section-kicker {
  color: #2E86AB; font-weight: 600; font-size: 0.82rem; margin-bottom: 0.4rem;
}

.feature-card {
  background: #FFFFFF; border: 1px solid #E3E8EF;
  border-radius: 10px; padding: 1.35rem; height: 100%;
  transition: box-shadow 0.15s ease, border-color 0.15s ease;
}
.feature-card:hover { box-shadow: 0 6px 18px rgba(22,43,69,0.08); border-color: #CBD6E2; }
.feature-icon {
  width: 42px; height: 42px; border-radius: 9px;
  background: #E8EFF6; color: #1E3A5F;
  display: flex; align-items: center; justify-content: center;
  font-size: 1.15rem; margin-bottom: 0.9rem;
}
.feature-card h3 { font-family: 'IBM Plex Sans', system-ui, -apple-system, 'Segoe UI', sans-serif; font-size: 1.02rem; font-weight: 600; margin-bottom: 0.35rem; }
.feature-card p { color: #5B6B79; font-size: 0.9rem; margin: 0; }

.how-it-works-band { background: #FFFFFF; border-top: 1px solid #E3E8EF; border-bottom: 1px solid #E3E8EF; }
.step-number {
  width: 44px; height: 44px; border-radius: 50%;
  background: #1E3A5F; color: #fff; font-weight: 600;
  display: flex; align-items: center; justify-content: center; margin-bottom: 0.9rem;
}
.step-card { position: relative; }
@media (min-width: 768px) {
  .step-card:not(:last-child)::after {
    content: ''; position: absolute; top: 22px; left: 60px; right: -20px;
    border-top: 2px dashed #CBD6E2;
  }
}

.about-panel {
  background: #FFFFFF; border: 1px solid #E3E8EF;
  border-radius: 12px; padding: 2rem;
}
.about-point { display: flex; gap: 0.75rem; margin-bottom: 1rem; }
.about-point i { color: #2E86AB; font-size: 1.1rem; margin-top: 0.15rem; }

.cta-band { background: #1E3A5F; color: #fff; border-radius: 12px; }
.cta-band h2 { color: #fff; }

.landing-footer { background: #162B45; color: rgba(255,255,255,0.7); }
.landing-footer a { color: rgba(255,255,255,0.7); text-decoration: none; }
.landing-footer a:hover { color: #fff; }
.landing-footer h6 { color: #fff; font-family: 'IBM Plex Sans', system-ui, -apple-system, 'Segoe UI', sans-serif; font-weight: 600; font-size: 0.9rem; }

html { scroll-behavior: smooth; scroll-padding-top: 70px; }

/* Used by assets/js/main.js initAutoDismissAlerts() */
.alert.fade-out { opacity: 0; transition: opacity 0.4s ease; }

/* Student dashboard — loaded only by student/dashboard.php.
   Uses the palette variables from style.css. */

.dash { display: flex; flex-direction: column; gap: 1.25rem; }

/* ---- Welcome panel ---- */
.welcome {
  background: #1E3A5F;
  color: #fff;
  border-radius: 12px;
  padding: 1.5rem 1.75rem;
  display: flex; align-items: center; justify-content: space-between;
  flex-wrap: wrap; gap: 1rem;
}
.welcome-id { display: flex; align-items: center; gap: 1.1rem; min-width: 0; }
.avatar {
  width: 64px; height: 64px; border-radius: 50%; flex-shrink: 0;
  background: #DCE6F0; color: #1E3A5F;
  border: 3px solid rgba(255,255,255,0.35);
  overflow: hidden;
  display: flex; align-items: center; justify-content: center;
  font-weight: 600; font-size: 1.3rem;
}
.avatar img { width: 100%; height: 100%; object-fit: cover; }
.avatar-fallback { display: flex; align-items: center; justify-content: center; width: 100%; height: 100%; }
.welcome h1 { color: #fff; font-size: 1.5rem; margin: 0 0 0.35rem; }
.welcome-meta {
  list-style: none; margin: 0; padding: 0;
  display: flex; flex-wrap: wrap; gap: 0.25rem 1.25rem;
  color: #D5E2EE; font-size: 0.9rem;
}
.welcome-meta i { margin-right: 0.35rem; opacity: 0.85; }
.welcome-actions { display: flex; gap: 0.6rem; flex-wrap: wrap; }
.btn-ghost, .btn-solid {
  display: inline-flex; align-items: center; gap: 0.45rem;
  padding: 0.5rem 0.95rem; border-radius: 6px;
  font-size: 0.9rem; font-weight: 500; text-decoration: none;
  transition: background 0.15s ease;
}
.btn-ghost { color: #fff; border: 1px solid rgba(255,255,255,0.4); }
.btn-ghost:hover { background: rgba(255,255,255,0.12); color: #fff; }
.btn-solid { background: #fff; color: #1E3A5F; border: 1px solid #fff; }
.btn-solid:hover { background: #E9EFF5; color: #1E3A5F; }

/* ---- Summary counts ---- */
.stats { display: grid; grid-template-columns: repeat(4, 1fr); gap: 1rem; }
.stat {
  background: #FFFFFF; border: 1px solid #E3E8EF;
  border-radius: 10px; box-shadow: 0 1px 2px rgba(22, 43, 69, 0.06), 0 1px 3px rgba(22, 43, 69, 0.04);
  padding: 1rem 1.15rem;
  display: flex; align-items: center; gap: 0.9rem;
  text-decoration: none; color: #1F2933;
  transition: border-color 0.15s ease, box-shadow 0.15s ease;
}
.stat:hover { border-color: #C5D3E1; box-shadow: 0 4px 14px rgba(22,43,69,0.08); color: #1F2933; }
.stat-icon {
  width: 42px; height: 42px; border-radius: 9px; flex-shrink: 0;
  background: #E8EFF6; color: #1E3A5F;
  display: flex; align-items: center; justify-content: center; font-size: 1.15rem;
}
.stat-num { display: block; font-size: 1.6rem; font-weight: 600; line-height: 1.1; }
.stat-label { display: block; font-size: 0.82rem; color: #5B6B79; }

/* ---- Card grids (equal heights) ---- */
.grid-3 { display: grid; grid-template-columns: repeat(3, 1fr); gap: 1rem; }
.grid-2 { display: grid; grid-template-columns: repeat(2, 1fr); gap: 1rem; }
.card-box {
  background: #FFFFFF; border: 1px solid #E3E8EF;
  border-radius: 10px; box-shadow: 0 1px 2px rgba(22, 43, 69, 0.06), 0 1px 3px rgba(22, 43, 69, 0.04);
  padding: 1.2rem 1.3rem;
  display: flex; flex-direction: column;
  min-width: 0;
}
.card-title {
  font-family: 'IBM Plex Sans', system-ui, -apple-system, 'Segoe UI', sans-serif; font-size: 0.98rem; font-weight: 600;
  margin: 0 0 0.9rem; display: flex; align-items: center; gap: 0.5rem; color: #1F2933;
}
.card-title i { color: #2E86AB; }
.card-head { display: flex; justify-content: space-between; align-items: baseline; margin-bottom: 0.9rem; }
.card-head .card-title { margin: 0; }
.card-link { font-size: 0.85rem; text-decoration: none; color: #2E86AB; font-weight: 500; }
.card-link:hover { text-decoration: underline; }
.card-note { color: #5B6B79; font-size: 0.87rem; margin: 0.7rem 0 0; }
.card-note a { color: #2E86AB; font-weight: 500; }

/* ---- Profile completion ---- */
.big-figure { font-size: 2.1rem; font-weight: 600; line-height: 1; margin-bottom: 0.7rem; }
.meter { height: 8px; background: #E3E8EF; border-radius: 4px; overflow: hidden; }
.meter-fill { height: 100%; background: #1E3A5F; border-radius: 4px; }

/* ---- Verification ---- */
.stack-bar { display: flex; height: 8px; background: #E3E8EF; border-radius: 4px; overflow: hidden; margin-bottom: 0.9rem; }
.seg-verified { background: #3B7A57; }
.seg-pending  { background: #B7791F; }
.seg-rejected { background: #B3463C; }
.legend { list-style: none; margin: 0; padding: 0; font-size: 0.9rem; }
.legend li { display: flex; align-items: center; gap: 0.55rem; padding: 0.3rem 0; }
.legend b { margin-left: auto; font-weight: 600; }
.dot { width: 9px; height: 9px; border-radius: 50%; display: inline-block; }

/* ---- Key/value rows & tags ---- */
.kv { display: grid; grid-template-columns: auto 1fr; gap: 0.6rem 1rem; margin: 0 0 1rem; font-size: 0.9rem; }
.kv dt { color: #5B6B79; font-weight: 400; }
.kv dd { margin: 0; font-weight: 500; text-align: right; }
.tag { display: inline-block; font-size: 0.76rem; font-weight: 500; padding: 0.15rem 0.55rem; border-radius: 4px; }
.tag-ok, .tag-verified { background: #E3F0E8; color: #3B7A57; }
.tag-off { background: #ECEFF3; color: #5B6B79; }
.tag-pending { background: #F8EEDB; color: #8A5A12; }
.tag-rejected { background: #F6E3E0; color: #B3463C; }

/* ---- Skills ---- */
.skill-list { list-style: none; margin: 0; padding: 0; }
.skill-list li {
  display: flex; justify-content: space-between; align-items: center;
  padding: 0.5rem 0; border-bottom: 1px solid #E3E8EF; font-size: 0.92rem;
}
.skill-list li:last-child { border-bottom: none; }
.level { font-size: 0.76rem; font-weight: 500; padding: 0.15rem 0.55rem; border-radius: 4px; background: #ECEFF3; color: #5B6B79; }
.level-intermediate { background: #E1EEF5; color: #1F6A8A; }
.level-advanced { background: #E3F0E8; color: #3B7A57; }

/* ---- Projects ---- */
.project-list { list-style: none; margin: 0; padding: 0; }
.project-list li {
  display: flex; justify-content: space-between; align-items: flex-start; gap: 0.75rem;
  padding: 0.65rem 0; border-bottom: 1px solid #E3E8EF;
}
.project-list li:last-child { border-bottom: none; }
.project-title { font-weight: 500; font-size: 0.93rem; }
.project-tech { color: #5B6B79; font-size: 0.83rem; }

/* ---- AI insights ---- */
.rec-label { font-size: 0.82rem; color: #5B6B79; margin: 0.4rem 0 0.5rem; }
.rec-chip {
  display: inline-flex; align-items: center; gap: 0.4rem;
  border: 1px solid #E3E8EF; background: #F8FAFC;
  border-radius: 20px; padding: 0.25rem 0.7rem; font-size: 0.84rem; margin: 0 0.4rem 0.4rem 0;
}
.rec-chip small { color: #5B6B79; font-size: 0.75rem; }
.rec-chip .pdot { width: 8px; height: 8px; border-radius: 50%; }
.pr-high .pdot { background: #B3463C; }
.pr-medium .pdot { background: #B7791F; }
.pr-low .pdot { background: #3B7A57; }

/* ---- Activity ---- */
.activity { list-style: none; margin: 0; padding: 0; max-height: 260px; overflow-y: auto; }
.activity li { padding: 0.6rem 0 0.6rem 0.9rem; border-bottom: 1px solid #E3E8EF; border-left: 3px solid transparent; }
.activity li:last-child { border-bottom: none; }
.activity li.unread { border-left-color: #2E86AB; }
.act-title { font-weight: 500; font-size: 0.91rem; }
.act-msg { font-size: 0.85rem; color: #5B6B79; }
.act-time { font-size: 0.76rem; color: #8896A3; margin-top: 0.1rem; }

/* ---- Responsive ---- */
@media (max-width: 1100px) { .grid-3 { grid-template-columns: repeat(2, 1fr); } }
@media (max-width: 900px)  { .stats { grid-template-columns: repeat(2, 1fr); } }
@media (max-width: 700px)  { .grid-2, .grid-3 { grid-template-columns: 1fr; } .welcome { padding: 1.25rem; } }
@media (max-width: 420px)  { .stats { grid-template-columns: 1fr; } }

</style>
</head>
<body>
<?php include __DIR__ . '/../includes/student_sidebar.php'; ?>

<main class="app-main">
<div class="dash">

  <!-- Welcome -->
  <section class="welcome">
    <div class="welcome-id">
      <div class="avatar">
        <?php if (!empty($student['profile_photo'])): ?>
          <img src="../uploads/<?= htmlspecialchars($student['profile_photo']) ?>" alt=""
               onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
          <span class="avatar-fallback" style="display:none;"><?= htmlspecialchars(dash2_initials($student['full_name'])) ?></span>
        <?php else: ?>
          <span class="avatar-fallback"><?= htmlspecialchars(dash2_initials($student['full_name'])) ?></span>
        <?php endif; ?>
      </div>
      <div>
        <h1>Welcome back, <?= htmlspecialchars($student['full_name']) ?></h1>
        <ul class="welcome-meta">
          <li><i class="bi bi-mortarboard"></i> <?= htmlspecialchars($student['program'] ?: 'Program not set') ?><?php if (!empty($student['semester'])): ?>, <?= htmlspecialchars($student['semester']) ?><?php endif; ?></li>
          <?php if (!empty($student['student_code'])): ?><li><i class="bi bi-person-badge"></i> ID <?= htmlspecialchars($student['student_code']) ?></li><?php endif; ?>
          <?php if (!empty($student['college'])): ?><li><i class="bi bi-building"></i> <?= htmlspecialchars($student['college']) ?></li><?php endif; ?>
        </ul>
      </div>
    </div>
    <div class="welcome-actions">
      <a href="#recent-activity" class="btn-ghost" title="Recent activity">
        <i class="bi bi-bell"></i> <?= $unreadCount ?> unread
      </a>
      <a href="../portfolio/manage.php" class="btn-solid"><i class="bi bi-globe2"></i> My Portfolio</a>
    </div>
  </section>

  <!-- Summary counts -->
  <section class="stats">
    <a href="skills.php" class="stat"><span class="stat-icon"><i class="bi bi-tools"></i></span>
      <span><span class="stat-num"><?= $skillCount ?></span><span class="stat-label">Skills</span></span></a>
    <a href="projects.php" class="stat"><span class="stat-icon"><i class="bi bi-kanban"></i></span>
      <span><span class="stat-num"><?= $projectCount ?></span><span class="stat-label">Projects</span></span></a>
    <a href="certifications.php" class="stat"><span class="stat-icon"><i class="bi bi-patch-check"></i></span>
      <span><span class="stat-num"><?= $certCount ?></span><span class="stat-label">Certifications</span></span></a>
    <a href="internships.php" class="stat"><span class="stat-icon"><i class="bi bi-building"></i></span>
      <span><span class="stat-num"><?= $internCount ?></span><span class="stat-label">Internships</span></span></a>
  </section>

  <!-- Profile / verification / portfolio -->
  <section class="grid-3">
    <div class="card-box">
      <h2 class="card-title"><i class="bi bi-person-check"></i> Profile completion</h2>
      <div class="big-figure"><?= $profileCompletion ?>%</div>
      <div class="meter"><div class="meter-fill" style="width: <?= (int) $profileCompletion ?>%"></div></div>
      <p class="card-note">
        <?php if ($profileCompletion >= 100): ?>Your profile is complete.
        <?php else: ?>A complete profile makes your portfolio more useful. <a href="profile.php">Update profile</a><?php endif; ?>
      </p>
    </div>

    <div class="card-box">
      <h2 class="card-title"><i class="bi bi-shield-check"></i> Verification status</h2>
      <?php if ($verifTotal > 0): ?>
        <div class="stack-bar" role="img" aria-label="Verification breakdown">
          <span class="seg seg-verified" style="width: <?= $verifPct['verified'] ?>%"></span>
          <span class="seg seg-pending"  style="width: <?= $verifPct['pending'] ?>%"></span>
          <span class="seg seg-rejected" style="width: <?= $verifPct['rejected'] ?>%"></span>
        </div>
      <?php endif; ?>
      <ul class="legend">
        <li><span class="dot seg-verified"></span> Verified <b><?= $verifCounts['verified'] ?></b></li>
        <li><span class="dot seg-pending"></span> Pending <b><?= $verifCounts['pending'] ?></b></li>
        <li><span class="dot seg-rejected"></span> Rejected <b><?= $verifCounts['rejected'] ?></b></li>
      </ul>
      <?php if ($verifTotal === 0): ?><p class="card-note">No records have been submitted for verification yet.</p><?php endif; ?>
    </div>

    <div class="card-box">
      <h2 class="card-title"><i class="bi bi-globe2"></i> Portfolio status</h2>
      <dl class="kv">
        <dt>Visibility</dt><dd><?= htmlspecialchars(str_replace('_', ' ', ucfirst($portfolio['visibility']))) ?></dd>
        <dt>Published</dt>
        <dd><span class="tag <?= $portfolio['is_published'] ? 'tag-ok' : 'tag-off' ?>"><?= $portfolio['is_published'] ? 'Yes' : 'No' ?></span></dd>
      </dl>
      <a href="../portfolio/manage.php" class="btn btn-sm btn-primary mt-auto align-self-start">Manage portfolio</a>
    </div>
  </section>

  <!-- Skills / projects -->
  <section class="grid-2">
    <div class="card-box">
      <div class="card-head">
        <h2 class="card-title"><i class="bi bi-tools"></i> Skills</h2>
        <a href="skills.php" class="card-link">Manage</a>
      </div>
      <?php if ($dashSkills): ?>
        <ul class="skill-list">
          <?php foreach ($dashSkills as $sk): ?>
            <li><span><?= htmlspecialchars($sk['skill_name']) ?></span>
              <span class="level level-<?= htmlspecialchars($sk['proficiency']) ?>"><?= htmlspecialchars(ucfirst($sk['proficiency'])) ?></span></li>
          <?php endforeach; ?>
        </ul>
        <?php if ($skillCount > count($dashSkills)): ?><p class="card-note mb-0">Showing <?= count($dashSkills) ?> of <?= $skillCount ?> skills.</p><?php endif; ?>
      <?php else: ?>
        <p class="card-note mb-0">No skills added yet. <a href="skills.php">Add your first skill</a>.</p>
      <?php endif; ?>
    </div>

    <div class="card-box">
      <div class="card-head">
        <h2 class="card-title"><i class="bi bi-kanban"></i> Recent projects</h2>
        <a href="projects.php" class="card-link">View all</a>
      </div>
      <?php if ($dashProjects): ?>
        <ul class="project-list">
          <?php foreach ($dashProjects as $pr): ?>
            <li>
              <div>
                <div class="project-title"><?= htmlspecialchars($pr['title']) ?></div>
                <div class="project-tech"><?= htmlspecialchars($pr['technologies_used'] ?: 'No technologies listed') ?></div>
              </div>
              <span class="tag tag-<?= htmlspecialchars($pr['verification_status']) ?>"><?= $statusLabel[$pr['verification_status']] ?? htmlspecialchars($pr['verification_status']) ?></span>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php else: ?>
        <p class="card-note mb-0">No projects yet. <a href="projects.php">Add a project</a>.</p>
      <?php endif; ?>
    </div>
  </section>

  <!-- AI insights / activity -->
  <section class="grid-2">
    <div class="card-box">
      <div class="card-head">
        <h2 class="card-title"><i class="bi bi-graph-up-arrow"></i> AI skill insights</h2>
        <a href="../ai/skill_gap.php" class="card-link">Open</a>
      </div>
      <?php if ($latestAnalysis): ?>
        <p class="mb-2"><?= htmlspecialchars($latestAnalysis['summary']) ?></p>
        <p class="card-note">Generated <?= htmlspecialchars(dash2_time_ago($latestAnalysis['generated_at'])) ?></p>
      <?php else: ?>
        <p class="card-note">No analysis yet. <a href="../ai/skill_gap.php">Run the skill-gap analysis</a>.</p>
      <?php endif; ?>
      <?php if ($recommendations): ?>
        <div class="rec-label">Recommended skills</div>
        <div>
          <?php foreach ($recommendations as $r): ?>
            <span class="rec-chip <?= dash2_priority_class($r['priority']) ?>"><span class="pdot"></span><?= htmlspecialchars($r['skill_name']) ?><small><?= htmlspecialchars($r['priority']) ?></small></span>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <div class="card-box" id="recent-activity">
      <h2 class="card-title"><i class="bi bi-clock-history"></i> Recent activity</h2>
      <?php if ($notifications): ?>
        <ul class="activity">
          <?php foreach ($notifications as $n): ?>
            <li class="<?= $n['is_read'] ? '' : 'unread' ?>">
              <div class="act-title"><?= htmlspecialchars($n['title']) ?></div>
              <div class="act-msg"><?= htmlspecialchars($n['message']) ?></div>
              <div class="act-time"><?= htmlspecialchars(dash2_time_ago($n['created_at'])) ?></div>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php else: ?>
        <p class="card-note mb-0">No notifications yet.</p>
      <?php endif; ?>
    </div>
  </section>

</div>
</main>
</body>
</html>
