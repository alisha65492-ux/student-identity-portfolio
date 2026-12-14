<?php
require_once __DIR__ . '/includes/session.php';

// Logged-in users skip the landing page entirely.
if (is_logged_in()) {
    header('Location: ' . (current_role() === 'admin' ? 'admin/dashboard.php' : 'student/dashboard.php'));
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars(APP_NAME) ?> — One Verified Identity for Every Student</title>
<meta name="description" content="A secure digital identity and portfolio platform for students — academic records, skills, certifications, and projects, verified by your institution and shared on your terms.">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body>

<!-- Top nav -->
<nav class="landing-nav py-3 sticky-top">
  <div class="container d-flex justify-content-between align-items-center">
    <span class="fw-bold">🎓 <?= htmlspecialchars(APP_NAME) ?></span>
    <div class="d-flex gap-2">
      <a href="verification/verify.php" class="btn btn-outline-secondary btn-sm d-none d-sm-inline-block">Verify a Portfolio</a>
      <a href="auth/login.php" class="btn btn-outline-primary btn-sm">Login</a>
      <a href="auth/register.php" class="btn btn-primary btn-sm">Get Started</a>
    </div>
  </div>
</nav>

<!-- Hero -->
<header class="landing-hero py-5">
  <div class="container py-5">
    <div class="row align-items-center">
      <div class="col-lg-7">
        <span class="badge bg-light text-dark mb-3">For Students & Institutions</span>
        <h1 class="fw-bold display-5 mb-3">One verified identity for your whole academic journey.</h1>
        <p class="lead mb-4" style="opacity:0.9;">
          Stop scattering your records across a dozen documents and drives. Build a single,
          institution-verified profile — academic records, skills, certifications, projects, and
          internships — and share exactly what you choose, exactly when you choose to.
        </p>
        <div class="d-flex gap-2 flex-wrap">
          <a href="auth/register.php" class="btn btn-light btn-lg fw-semibold">Create Your Student Account</a>
          <a href="auth/login.php" class="btn btn-outline-light btn-lg">Login</a>
        </div>
      </div>
      <div class="col-lg-5 d-none d-lg-block text-center">
        <div style="font-size: 9rem; opacity: 0.9;">🎓</div>
      </div>
    </div>
  </div>
</header>

<!-- Features -->
<section class="py-5">
  <div class="container">
    <div class="text-center mb-5">
      <h2 class="fw-bold">Everything in one place, verified where it matters</h2>
      <p class="text-muted">Built for students who are tired of juggling transcripts, certificates, and portfolio links.</p>
    </div>
    <div class="row g-4">
      <div class="col-md-6 col-lg-4">
        <div class="feature-card p-4">
          <div class="feature-icon feature-icon-blue mb-3">🎓</div>
          <h5 class="fw-bold">Academic Records</h5>
          <p class="text-muted mb-0">Add your grades, programs, and semesters — reviewed and verified directly by your institution's admin team.</p>
        </div>
      </div>
      <div class="col-md-6 col-lg-4">
        <div class="feature-card p-4">
          <div class="feature-icon feature-icon-green mb-3">🛠️</div>
          <h5 class="fw-bold">Skills & Certifications</h5>
          <p class="text-muted mb-0">Track technical and soft skills with proficiency levels, and upload certificates with secure document verification.</p>
        </div>
      </div>
      <div class="col-md-6 col-lg-4">
        <div class="feature-card p-4">
          <div class="feature-icon feature-icon-orange mb-3">💼</div>
          <h5 class="fw-bold">Projects & Internships</h5>
          <p class="text-muted mb-0">Showcase real work with images, documents, GitHub and demo links — organized, verifiable, and easy to browse.</p>
        </div>
      </div>
      <div class="col-md-6 col-lg-4">
        <div class="feature-card p-4">
          <div class="feature-icon feature-icon-purple mb-3">🌐</div>
          <h5 class="fw-bold">Controlled Digital Portfolio</h5>
          <p class="text-muted mb-0">Choose exactly which sections are public. Nothing is shared unless you explicitly publish it.</p>
        </div>
      </div>
      <div class="col-md-6 col-lg-4">
        <div class="feature-card p-4">
          <div class="feature-icon feature-icon-cyan mb-3">📱</div>
          <h5 class="fw-bold">QR Code Verification</h5>
          <p class="text-muted mb-0">Generate a scannable QR code linked to your public, verified portfolio — perfect for resumes, business cards, or interviews.</p>
        </div>
      </div>
      <div class="col-md-6 col-lg-4">
        <div class="feature-card p-4">
          <div class="feature-icon feature-icon-pink mb-3">🤖</div>
          <h5 class="fw-bold">AI Skill Insights</h5>
          <p class="text-muted mb-0">Get a skill-gap analysis and personalized recommendations based on your career interests — a helpful guide, not a guarantee.</p>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- How it works -->
<section class="py-5 how-it-works-band border-top border-bottom">
  <div class="container">
    <div class="text-center mb-5">
      <h2 class="fw-bold">How it works</h2>
    </div>
    <div class="row g-4 text-center">
      <div class="col-md-3">
        <div class="step-number step-number-1">1</div>
        <h6 class="fw-bold">Build your profile</h6>
        <p class="text-muted small">Add your academic records, skills, certifications, and projects.</p>
      </div>
      <div class="col-md-3">
        <div class="step-number step-number-2">2</div>
        <h6 class="fw-bold">Get verified</h6>
        <p class="text-muted small">Your institution's admin reviews and verifies each record.</p>
      </div>
      <div class="col-md-3">
        <div class="step-number step-number-3">3</div>
        <h6 class="fw-bold">Publish your portfolio</h6>
        <p class="text-muted small">Choose what's visible, then publish a shareable link and QR code.</p>
      </div>
      <div class="col-md-3">
        <div class="step-number step-number-4">4</div>
        <h6 class="fw-bold">Share with confidence</h6>
        <p class="text-muted small">Anyone with your link sees a clean, verified snapshot — nothing more.</p>
      </div>
    </div>
  </div>
</section>

<!-- Roles -->
<section class="py-5">
  <div class="container">
    <div class="row g-4 justify-content-center">
      <div class="col-md-5">
        <div class="role-card role-card-student p-4 h-100">
          <h5 class="fw-bold">🧑‍🎓 I'm a Student</h5>
          <p class="text-muted">Create your account, build your profile, and share a portfolio that's actually yours to control.</p>
          <a href="auth/register.php" class="btn btn-primary">Create Student Account</a>
        </div>
      </div>
      <div class="col-md-5">
        <div class="role-card role-card-admin p-4 h-100">
          <h5 class="fw-bold">🛡️ I'm an Administrator</h5>
          <p class="text-muted">Review and verify student records, manage accounts, and monitor system activity.</p>
          <a href="auth/login.php" class="btn btn-outline-primary">Admin Login</a>
        </div>
      </div>
    </div>
    <p class="text-center text-muted small mt-4">
      There is no employer login. Employers or recruiters can only view a portfolio through a link
      or QR code a student has chosen to share.
    </p>
  </div>
</section>

<!-- Footer -->
<footer class="landing-footer py-4">
  <div class="container d-flex flex-column flex-md-row justify-content-between align-items-center gap-2">
    <span>🎓 <?= htmlspecialchars(APP_NAME) ?></span>
    <span class="small">Academic project · Built with PHP, MySQL, Bootstrap & Python</span>
  </div>
</footer>

</body>
</html>
