<?php
/**
 * Builds the public-facing portfolio HTML for a student.
 * Used by BOTH:
 *   - verification/verify.php (public, unauthenticated)
 *   - portfolio/preview.php   (student previewing their own, while logged in)
 *
 * IMPORTANT PRIVACY RULES (Section 16 of the spec) enforced here:
 *   - Only sections the student marked visible in portfolio_sections are shown.
 *   - Certifications/Projects/Internships only show if is_visible=1 AND verification_status='verified'.
 *     (Pending/rejected items are never shown publicly - they are not "approved information".)
 *   - Achievements/Extracurricular only show if is_visible=1 (no verification concept for these,
 *     per the spec - they are self-reported).
 *   - Private student data (address, DOB, phone, uploaded documents, admin-only info) is NEVER
 *     included in this renderer, regardless of section visibility.
 */
require_once __DIR__ . '/../config/db.php';

function render_portfolio_html(PDO $pdo, int $studentId, bool $isPreview = false): string
{
    $stmt = $pdo->prepare('SELECT * FROM students WHERE student_id = ?');
    $stmt->execute([$studentId]);
    $student = $stmt->fetch();
    if (!$student) {
        return '<div class="alert alert-warning">Student not found.</div>';
    }

    $pf = $pdo->prepare('SELECT * FROM portfolio WHERE student_id = ?');
    $pf->execute([$studentId]);
    $portfolio = $pf->fetch();

    $secStmt = $pdo->prepare('SELECT section_name, is_visible FROM portfolio_sections WHERE portfolio_id = ?');
    $secStmt->execute([$portfolio['portfolio_id']]);
    $sections = [];
    foreach ($secStmt->fetchAll() as $row) {
        $sections[$row['section_name']] = (bool) $row['is_visible'];
    }
    $show = fn(string $name) => $sections[$name] ?? false;

    ob_start();
    ?>
    <div class="portfolio-header text-center mb-4">
      <?php if (!empty($student['profile_photo'])): ?>
        <img src="<?= APP_URL ?>/uploads/<?= htmlspecialchars($student['profile_photo']) ?>" class="rounded-circle mb-3" width="110" height="110" style="object-fit:cover;">
      <?php else: ?>
        <div class="rounded-circle bg-secondary text-white d-inline-flex align-items-center justify-content-center mb-3" style="width:110px;height:110px;font-size:2rem;">
          <?= htmlspecialchars(strtoupper(substr($student['full_name'], 0, 1))) ?>
        </div>
      <?php endif; ?>
      <h2 class="fw-bold mb-0"><?= htmlspecialchars($student['full_name']) ?></h2>
      <?php if ($student['program']): ?><p class="text-muted mb-0"><?= htmlspecialchars($student['program']) ?><?= $student['college'] ? ' · ' . htmlspecialchars($student['college']) : '' ?></p><?php endif; ?>
      <?php if ($student['career_interest']): ?><span class="badge bg-primary mt-2">Interested in <?= htmlspecialchars($student['career_interest']) ?></span><?php endif; ?>
    </div>

    <?php if ($show('about') && $student['bio']): ?>
      <section class="portfolio-section mb-4">
        <h5 class="fw-bold">About</h5>
        <p><?= nl2br(htmlspecialchars($student['bio'])) ?></p>
      </section>
    <?php endif; ?>

    <?php if ($show('education')):
        $edu = $pdo->prepare("SELECT * FROM academic_records WHERE student_id = ? AND verification_status = 'verified' ORDER BY academic_year DESC");
        $edu->execute([$studentId]); $edu = $edu->fetchAll();
        if ($edu): ?>
      <section class="portfolio-section mb-4">
        <h5 class="fw-bold">Education <span class="badge badge-verified">Verified</span></h5>
        <?php foreach ($edu as $e): ?>
          <div class="mb-2">
            <strong><?= htmlspecialchars($e['degree_program']) ?></strong> — <?= htmlspecialchars($e['institution']) ?>
            <div class="small text-muted">
              <?= htmlspecialchars($e['academic_year'] ?? '') ?>
              <?= $e['semester'] ? '· Semester ' . htmlspecialchars($e['semester']) : '' ?>
              <?= $e['grade_gpa'] ? '· Grade/GPA: ' . htmlspecialchars($e['grade_gpa']) : '' ?>
            </div>
          </div>
        <?php endforeach; ?>
      </section>
    <?php endif; endif; ?>

    <?php if ($show('skills')):
        $sk = $pdo->prepare('SELECT sk.skill_name, sk.skill_type, ss.proficiency FROM student_skills ss JOIN skills sk ON sk.skill_id = ss.skill_id WHERE ss.student_id = ?');
        $sk->execute([$studentId]); $sk = $sk->fetchAll();
        if ($sk): ?>
      <section class="portfolio-section mb-4">
        <h5 class="fw-bold">Skills</h5>
        <?php foreach ($sk as $s): ?>
          <span class="badge bg-light text-dark border me-1 mb-1"><?= htmlspecialchars($s['skill_name']) ?> · <?= ucfirst($s['proficiency']) ?></span>
        <?php endforeach; ?>
      </section>
    <?php endif; endif; ?>

    <?php if ($show('certifications')):
        $c = $pdo->prepare("SELECT * FROM certifications WHERE student_id = ? AND is_visible = 1 AND verification_status = 'verified' ORDER BY issue_date DESC");
        $c->execute([$studentId]); $c = $c->fetchAll();
        if ($c): ?>
      <section class="portfolio-section mb-4">
        <h5 class="fw-bold">Certifications <span class="badge badge-verified">Verified</span></h5>
        <div class="row g-2">
          <?php foreach ($c as $cert): ?>
            <div class="col-md-6">
              <div class="border rounded p-2">
                <strong><?= htmlspecialchars($cert['certificate_name']) ?></strong><br>
                <span class="small text-muted"><?= htmlspecialchars($cert['issuing_organization']) ?> <?= $cert['issue_date'] ? '· ' . htmlspecialchars($cert['issue_date']) : '' ?></span>
                <?php if ($cert['certificate_url']): ?><br><a href="<?= htmlspecialchars($cert['certificate_url']) ?>" target="_blank" class="small">Verify online</a><?php endif; ?>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </section>
    <?php endif; endif; ?>

    <?php if ($show('projects')):
        $p = $pdo->prepare("SELECT * FROM projects WHERE student_id = ? AND is_visible = 1 AND verification_status = 'verified' ORDER BY start_date DESC");
        $p->execute([$studentId]); $p = $p->fetchAll();
        if ($p): ?>
      <section class="portfolio-section mb-4">
        <h5 class="fw-bold">Projects <span class="badge badge-verified">Verified</span></h5>
        <div class="row g-3">
          <?php foreach ($p as $proj): ?>
            <div class="col-md-6">
              <div class="border rounded p-3 h-100">
                <?php if ($proj['project_image']): ?>
                  <img src="<?= APP_URL ?>/uploads/<?= htmlspecialchars($proj['project_image']) ?>" class="img-fluid rounded mb-2" style="max-height:140px;object-fit:cover;width:100%;">
                <?php endif; ?>
                <strong><?= htmlspecialchars($proj['title']) ?></strong>
                <?php if ($proj['description']): ?><p class="small mb-1"><?= htmlspecialchars($proj['description']) ?></p><?php endif; ?>
                <?php if ($proj['technologies_used']): ?>
                  <div class="mb-1">
                    <?php foreach (explode(',', $proj['technologies_used']) as $t): ?>
                      <span class="badge bg-light text-dark border"><?= htmlspecialchars(trim($t)) ?></span>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>
                <div class="small">
                  <?php if ($proj['github_url']): ?><a href="<?= htmlspecialchars($proj['github_url']) ?>" target="_blank">GitHub</a><?php endif; ?>
                  <?php if ($proj['demo_url']): ?> · <a href="<?= htmlspecialchars($proj['demo_url']) ?>" target="_blank">Live Demo</a><?php endif; ?>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </section>
    <?php endif; endif; ?>

    <?php if ($show('internships')):
        $i = $pdo->prepare("SELECT * FROM internships WHERE student_id = ? AND is_visible = 1 AND verification_status = 'verified' ORDER BY start_date DESC");
        $i->execute([$studentId]); $i = $i->fetchAll();
        if ($i): ?>
      <section class="portfolio-section mb-4">
        <h5 class="fw-bold">Internships <span class="badge badge-verified">Verified</span></h5>
        <?php foreach ($i as $intern): ?>
          <div class="mb-2">
            <strong><?= htmlspecialchars($intern['position']) ?></strong> — <?= htmlspecialchars($intern['organization']) ?>
            <div class="small text-muted"><?= htmlspecialchars($intern['start_date'] ?? '') ?> to <?= htmlspecialchars($intern['end_date'] ?? 'Present') ?></div>
            <?php if ($intern['skills_gained']): ?><div class="small">Skills gained: <?= htmlspecialchars($intern['skills_gained']) ?></div><?php endif; ?>
          </div>
        <?php endforeach; ?>
      </section>
    <?php endif; endif; ?>

    <?php if ($show('achievements')):
        $a = $pdo->prepare('SELECT * FROM achievements WHERE student_id = ? AND is_visible = 1 ORDER BY achievement_date DESC');
        $a->execute([$studentId]); $a = $a->fetchAll();
        if ($a): ?>
      <section class="portfolio-section mb-4">
        <h5 class="fw-bold">Achievements</h5>
        <?php foreach ($a as $ach): ?>
          <div class="mb-2">
            <strong><?= htmlspecialchars($ach['title']) ?></strong>
            <span class="badge bg-light text-dark border"><?= ucfirst($ach['category']) ?></span>
            <?php if ($ach['achievement_date']): ?><span class="small text-muted"> · <?= htmlspecialchars($ach['achievement_date']) ?></span><?php endif; ?>
            <?php if ($ach['description']): ?><div class="small"><?= htmlspecialchars($ach['description']) ?></div><?php endif; ?>
          </div>
        <?php endforeach; ?>
      </section>
    <?php endif; endif; ?>

    <?php if ($show('extracurricular')):
        $ex = $pdo->prepare('SELECT * FROM extracurricular_activities WHERE student_id = ? AND is_visible = 1 ORDER BY activity_date DESC');
        $ex->execute([$studentId]); $ex = $ex->fetchAll();
        if ($ex): ?>
      <section class="portfolio-section mb-4">
        <h5 class="fw-bold">Extracurricular Activities</h5>
        <?php foreach ($ex as $act): ?>
          <div class="mb-1"><strong><?= htmlspecialchars($act['activity_name']) ?></strong> <span class="small text-muted">(<?= ucfirst($act['activity_type']) ?>)</span></div>
        <?php endforeach; ?>
      </section>
    <?php endif; endif; ?>

    <?php if ($show('contact')): ?>
      <section class="portfolio-section mb-2">
        <h5 class="fw-bold">Contact & Links</h5>
        <div class="small">
          <?php if ($student['linkedin_url']): ?><a href="<?= htmlspecialchars($student['linkedin_url']) ?>" target="_blank" class="me-3">LinkedIn</a><?php endif; ?>
          <?php if ($student['github_url']): ?><a href="<?= htmlspecialchars($student['github_url']) ?>" target="_blank" class="me-3">GitHub</a><?php endif; ?>
          <?php if ($student['website_url']): ?><a href="<?= htmlspecialchars($student['website_url']) ?>" target="_blank">Website</a><?php endif; ?>
        </div>
      </section>
    <?php endif; ?>

    <?php if (!empty($portfolio['published_at'])): ?>
      <p class="text-center text-muted small mt-4 mb-0">
        Portfolio published <?= htmlspecialchars($portfolio['published_at']) ?>
        <?php if ($isPreview): ?><br><strong>Preview mode</strong> — this is what visitors with your link/QR will see.<?php endif; ?>
      </p>
    <?php endif; ?>
    <?php
    return ob_get_clean();
}
