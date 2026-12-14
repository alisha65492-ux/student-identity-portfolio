<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/security.php';
require_student_login();

$pdo = get_db_connection();
$studentId = (int) $_SESSION['student_id'];
$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'delete') {
        $studentSkillId = (int) ($_POST['student_skill_id'] ?? 0);
        $stmt = $pdo->prepare('DELETE FROM student_skills WHERE student_skill_id = ? AND student_id = ?');
        $stmt->execute([$studentSkillId, $studentId]);
        log_activity((int) $_SESSION['user_id'], 'skill_removed', "student_skill_id=$studentSkillId");
        $success = 'Skill removed.';
    } elseif ($action === 'update_proficiency') {
        $studentSkillId = (int) ($_POST['student_skill_id'] ?? 0);
        $proficiency = $_POST['proficiency'] ?? '';
        if (in_array($proficiency, ['beginner', 'intermediate', 'advanced'], true)) {
            $stmt = $pdo->prepare('UPDATE student_skills SET proficiency = ? WHERE student_skill_id = ? AND student_id = ?');
            $stmt->execute([$proficiency, $studentSkillId, $studentId]);
            $success = 'Proficiency level updated.';
        } else {
            $errors[] = 'Invalid proficiency level.';
        }
    } elseif ($action === 'add') {
        $skillName   = clean_str($_POST['skill_name'] ?? '');
        $skillType   = $_POST['skill_type'] ?? 'technical';
        $proficiency = $_POST['proficiency'] ?? 'beginner';

        if ($skillName === '') {
            $errors[] = 'Skill name is required.';
        }
        if (!in_array($skillType, ['technical', 'soft'], true)) {
            $errors[] = 'Invalid skill type.';
        }
        if (!in_array($proficiency, ['beginner', 'intermediate', 'advanced'], true)) {
            $errors[] = 'Invalid proficiency level.';
        }

        if (empty($errors)) {
            // Reuse an existing master skill row (case-insensitive match) or create a new one.
            $find = $pdo->prepare('SELECT skill_id FROM skills WHERE LOWER(skill_name) = LOWER(?)');
            $find->execute([$skillName]);
            $skillRow = $find->fetch();

            if ($skillRow) {
                $skillId = (int) $skillRow['skill_id'];
            } else {
                $ins = $pdo->prepare('INSERT INTO skills (skill_name, skill_type) VALUES (?, ?)');
                $ins->execute([$skillName, $skillType]);
                $skillId = (int) $pdo->lastInsertId();
            }

            // Prevent duplicate skill for the same student.
            $dupe = $pdo->prepare('SELECT student_skill_id FROM student_skills WHERE student_id = ? AND skill_id = ?');
            $dupe->execute([$studentId, $skillId]);
            if ($dupe->fetch()) {
                $errors[] = 'You have already added this skill. You can edit its proficiency level instead.';
            } else {
                $stmt = $pdo->prepare('INSERT INTO student_skills (student_id, skill_id, proficiency) VALUES (?, ?, ?)');
                $stmt->execute([$studentId, $skillId, $proficiency]);
                log_activity((int) $_SESSION['user_id'], 'skill_added', $skillName);
                $success = 'Skill added successfully.';
            }
        }
    }
}

$skillsStmt = $pdo->prepare(
    'SELECT ss.student_skill_id, ss.proficiency, sk.skill_id, sk.skill_name, sk.skill_type
     FROM student_skills ss JOIN skills sk ON sk.skill_id = ss.skill_id
     WHERE ss.student_id = ? ORDER BY sk.skill_type, sk.skill_name'
);
$skillsStmt->execute([$studentId]);
$allSkills = $skillsStmt->fetchAll();
$technical = array_filter($allSkills, fn($s) => $s['skill_type'] === 'technical');
$soft      = array_filter($allSkills, fn($s) => $s['skill_type'] === 'soft');

function proficiency_badge(string $level): string
{
    $map = ['beginner' => 'bg-secondary', 'intermediate' => 'bg-info text-dark', 'advanced' => 'bg-success'];
    return '<span class="badge ' . $map[$level] . '">' . ucfirst($level) . '</span>';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Skills - <?= htmlspecialchars(APP_NAME) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
<?php include __DIR__ . '/../includes/student_sidebar.php'; ?>

<div class="app-main">
  <div class="d-flex justify-content-between align-items-center mb-4">
    <h3 class="fw-bold mb-0">My Skills</h3>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addModal">+ Add Skill</button>
  </div>

  <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>
  <?php if ($errors): ?>
    <div class="alert alert-danger"><ul class="mb-0"><?php foreach ($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?></ul></div>
  <?php endif; ?>

  <div class="row g-3">
    <div class="col-md-6">
      <div class="card stat-card p-3">
        <strong>Technical Skills</strong>
        <table class="table align-middle mt-2">
          <tbody>
          <?php foreach ($technical as $s): ?>
            <tr>
              <td><?= htmlspecialchars($s['skill_name']) ?></td>
              <td style="width:150px;">
                <form method="POST" class="d-flex gap-1">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="update_proficiency">
                  <input type="hidden" name="student_skill_id" value="<?= $s['student_skill_id'] ?>">
                  <select name="proficiency" class="form-select form-select-sm" onchange="this.form.submit()">
                    <?php foreach (['beginner','intermediate','advanced'] as $lvl): ?>
                      <option value="<?= $lvl ?>" <?= $s['proficiency'] === $lvl ? 'selected' : '' ?>><?= ucfirst($lvl) ?></option>
                    <?php endforeach; ?>
                  </select>
                </form>
              </td>
              <td style="width:40px;">
                <form method="POST" onsubmit="return confirm('Remove this skill?');">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="student_skill_id" value="<?= $s['student_skill_id'] ?>">
                  <button class="btn btn-sm btn-outline-danger">✕</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$technical): ?><tr><td class="text-muted">No technical skills added yet.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <div class="col-md-6">
      <div class="card stat-card p-3">
        <strong>Soft Skills</strong>
        <table class="table align-middle mt-2">
          <tbody>
          <?php foreach ($soft as $s): ?>
            <tr>
              <td><?= htmlspecialchars($s['skill_name']) ?></td>
              <td style="width:150px;">
                <form method="POST" class="d-flex gap-1">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="update_proficiency">
                  <input type="hidden" name="student_skill_id" value="<?= $s['student_skill_id'] ?>">
                  <select name="proficiency" class="form-select form-select-sm" onchange="this.form.submit()">
                    <?php foreach (['beginner','intermediate','advanced'] as $lvl): ?>
                      <option value="<?= $lvl ?>" <?= $s['proficiency'] === $lvl ? 'selected' : '' ?>><?= ucfirst($lvl) ?></option>
                    <?php endforeach; ?>
                  </select>
                </form>
              </td>
              <td style="width:40px;">
                <form method="POST" onsubmit="return confirm('Remove this skill?');">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="student_skill_id" value="<?= $s['student_skill_id'] ?>">
                  <button class="btn btn-sm btn-outline-danger">✕</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$soft): ?><tr><td class="text-muted">No soft skills added yet.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<!-- Add Skill Modal -->
<div class="modal fade" id="addModal" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <form method="POST">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add">
        <div class="modal-header"><h5 class="modal-title">Add Skill</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
          <div class="mb-2">
            <label class="form-label">Skill Name</label>
            <input type="text" name="skill_name" class="form-control" list="skillSuggestions" required placeholder="e.g. Python, Communication">
            <datalist id="skillSuggestions">
              <option value="Python"><option value="Java"><option value="PHP"><option value="MySQL">
              <option value="HTML"><option value="CSS"><option value="JavaScript">
              <option value="Communication"><option value="Leadership"><option value="Teamwork">
              <option value="Problem Solving"><option value="Time Management">
            </datalist>
          </div>
          <div class="mb-2">
            <label class="form-label">Skill Type</label>
            <select name="skill_type" class="form-select">
              <option value="technical">Technical</option>
              <option value="soft">Soft Skill</option>
            </select>
          </div>
          <div class="mb-2">
            <label class="form-label">Proficiency Level</label>
            <select name="proficiency" class="form-select">
              <option value="beginner">Beginner</option>
              <option value="intermediate">Intermediate</option>
              <option value="advanced">Advanced</option>
            </select>
          </div>
        </div>
        <div class="modal-footer">
          <button type="submit" class="btn btn-primary">Add Skill</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
