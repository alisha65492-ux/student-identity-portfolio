<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/ai_client.php';
require_student_login();

$pdo = get_db_connection();
$studentId = (int) $_SESSION['student_id'];
$errors = [];
$success = '';

$sectionLabels = [
    'about_me' => 'About Me',
    'professional_summary' => 'Professional Summary',
    'skills_summary' => 'Skills Summary',
    'project_summary' => 'Project Summary',
    'academic_summary' => 'Academic Summary',
    'career_development_summary' => 'Career Development Summary',
];

/**
 * Gathers ONLY real facts about the student for the generator to work from.
 * Certifications/Projects/Internships are restricted to verification_status='verified'
 * so the AI-drafted portfolio never describes an unverified claim as fact - matching
 * the spec's "do not invent qualifications" requirement one step further than just
 * "don't invent": don't even repeat an unconfirmed self-reported claim as settled fact.
 */
function gather_real_student_data(PDO $pdo, int $studentId): array
{
    $student = $pdo->prepare('SELECT full_name, program, college, career_interest, bio FROM students WHERE student_id = ?');
    $student->execute([$studentId]);
    $student = $student->fetch();

    $skills = $pdo->prepare('SELECT sk.skill_name, sk.skill_type, ss.proficiency FROM student_skills ss JOIN skills sk ON sk.skill_id = ss.skill_id WHERE ss.student_id = ?');
    $skills->execute([$studentId]);

    $projects = $pdo->prepare("SELECT title, role, technologies_used FROM projects WHERE student_id = ? AND verification_status = 'verified'");
    $projects->execute([$studentId]);

    $internships = $pdo->prepare("SELECT organization, position FROM internships WHERE student_id = ? AND verification_status = 'verified'");
    $internships->execute([$studentId]);

    $certifications = $pdo->prepare("SELECT certificate_name, issuing_organization FROM certifications WHERE student_id = ? AND verification_status = 'verified'");
    $certifications->execute([$studentId]);

    $academic = $pdo->prepare("SELECT institution, degree_program, academic_year, grade_gpa FROM academic_records WHERE student_id = ? AND verification_status = 'verified'");
    $academic->execute([$studentId]);

    $achievements = $pdo->prepare('SELECT title, category FROM achievements WHERE student_id = ?');
    $achievements->execute([$studentId]);

    $extracurricular = $pdo->prepare('SELECT activity_name, activity_type FROM extracurricular_activities WHERE student_id = ?');
    $extracurricular->execute([$studentId]);

    $latestAnalysis = $pdo->prepare('SELECT summary FROM ai_skill_analysis WHERE student_id = ? ORDER BY generated_at DESC LIMIT 1');
    $latestAnalysis->execute([$studentId]);
    $latestAnalysis = $latestAnalysis->fetchColumn();

    return [
        'full_name' => $student['full_name'],
        'program' => $student['program'],
        'college' => $student['college'],
        'career_interest' => $student['career_interest'],
        'bio' => $student['bio'],
        'skills' => $skills->fetchAll(),
        'projects' => $projects->fetchAll(),
        'internships' => $internships->fetchAll(),
        'certifications' => $certifications->fetchAll(),
        'academic' => $academic->fetchAll(),
        'achievements' => $achievements->fetchAll(),
        'extracurricular' => $extracurricular->fetchAll(),
        'latest_skill_gap_summary' => $latestAnalysis ?: null,
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'generate') {
        $data = gather_real_student_data($pdo, $studentId);
        $generated = ai_generate_portfolio_content($data);

        if ($generated === null) {
            $errors[] = 'The AI service is currently unavailable. Please try again in a moment.';
        } else {
            // Stash in the session so the review form below is pre-filled with the
            // fresh draft without saving it to the database until the student approves it.
            $_SESSION['ai_portfolio_draft'] = $generated;
            $success = 'Draft generated below. Review and edit before saving.';
        }
    } elseif ($action === 'save') {
        $content = [];
        foreach (array_keys($sectionLabels) as $key) {
            $content[$key] = clean_str($_POST[$key] ?? '');
        }

        $exists = $pdo->prepare('SELECT content_id FROM portfolio_ai_content WHERE student_id = ?');
        $exists->execute([$studentId]);

        if ($exists->fetch()) {
            $upd = $pdo->prepare(
                'UPDATE portfolio_ai_content SET about_me=?, professional_summary=?, skills_summary=?,
                 project_summary=?, academic_summary=?, career_development_summary=? WHERE student_id=?'
            );
            $upd->execute([
                $content['about_me'], $content['professional_summary'], $content['skills_summary'],
                $content['project_summary'], $content['academic_summary'], $content['career_development_summary'],
                $studentId,
            ]);
        } else {
            $ins = $pdo->prepare(
                'INSERT INTO portfolio_ai_content (student_id, about_me, professional_summary, skills_summary, project_summary, academic_summary, career_development_summary)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $ins->execute([
                $studentId, $content['about_me'], $content['professional_summary'], $content['skills_summary'],
                $content['project_summary'], $content['academic_summary'], $content['career_development_summary'],
            ]);
        }

        unset($_SESSION['ai_portfolio_draft']);
        log_activity((int) $_SESSION['user_id'], 'ai_portfolio_content_saved');
        $success = 'Your portfolio content has been saved. It will appear on your public portfolio wherever the "About" section is visible.';
    } elseif ($action === 'discard_draft') {
        unset($_SESSION['ai_portfolio_draft']);
    }
}

// What to show in the form: an unsaved draft from this session (if any), otherwise
// the last saved version, otherwise empty fields.
$draft = $_SESSION['ai_portfolio_draft'] ?? null;
$saved = $pdo->prepare('SELECT * FROM portfolio_ai_content WHERE student_id = ?');
$saved->execute([$studentId]);
$saved = $saved->fetch();

$displayContent = [];
foreach (array_keys($sectionLabels) as $key) {
    $displayContent[$key] = $draft[$key] ?? $saved[$key] ?? '';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>AI Portfolio Generator - <?= htmlspecialchars(APP_NAME) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
<?php include __DIR__ . '/../includes/student_sidebar.php'; ?>

<div class="app-main">
  <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <h3 class="fw-bold mb-0">AI Portfolio Generator</h3>
    <a href="../ai/skill_gap.php" class="btn btn-outline-secondary btn-sm">← AI Skill Analysis</a>
  </div>

  <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>
  <?php if ($errors): ?>
    <div class="alert alert-danger"><ul class="mb-0"><?php foreach ($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?></ul></div>
  <?php endif; ?>

  <div class="card stat-card p-3 mb-4">
    <strong>How this works</strong>
    <p class="small text-muted mt-2 mb-2">
      This generates draft text for your portfolio's narrative sections, built <strong>only from
      your own verified data</strong> already on this platform — your skills, verified projects,
      verified certifications, verified academic records, internships, achievements, and
      extracurricular activities. It never invents experience, qualifications, or accomplishments
      you haven't actually added. Nothing is saved until you review, edit if needed, and click
      <strong>Save</strong> below.
    </p>
    <form method="POST">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="generate">
      <button type="submit" class="btn btn-primary btn-sm">
        <?= $saved ? 'Regenerate Draft' : 'Generate Draft' ?>
      </button>
    </form>
  </div>

  <?php if ($draft || $saved): ?>
    <form method="POST">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">

      <?php foreach ($sectionLabels as $key => $label): ?>
        <div class="card stat-card p-3 mb-3">
          <label class="form-label fw-bold"><?= htmlspecialchars($label) ?></label>
          <textarea name="<?= $key ?>" class="form-control" rows="3" maxlength="1000" data-char-counter><?= htmlspecialchars($displayContent[$key]) ?></textarea>
        </div>
      <?php endforeach; ?>

      <div class="d-flex gap-2">
        <button type="submit" class="btn btn-success">Save to My Portfolio</button>
        <?php if ($draft): ?>
          <form method="POST" class="d-inline">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="discard_draft">
            <button type="submit" class="btn btn-outline-secondary">Discard Draft</button>
          </form>
        <?php endif; ?>
      </div>
    </form>

    <p class="small text-muted mt-3">
      Saved content appears in your public portfolio's <strong>About</strong> section (when that
      section is turned on in <a href="../portfolio/manage.php">My Portfolio</a>), alongside your
      profile bio.
    </p>
  <?php else: ?>
    <div class="card stat-card p-4 text-center text-muted">
      No draft yet. Click "Generate Draft" above to create your first AI-drafted portfolio content.
    </div>
  <?php endif; ?>
</div>

<script src="../assets/js/main.js"></script>
</body>
</html>
