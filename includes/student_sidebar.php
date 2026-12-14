<?php
$current = basename($_SERVER['PHP_SELF']);
$nav = [
    ['dashboard.php',        'bi-grid-1x2',     'Dashboard',         ['dashboard.php']],
    ['profile.php',          'bi-person',       'My Profile',        ['profile.php']],
    ['academic_records.php', 'bi-mortarboard',  'Academic Records',  ['academic_records.php']],
    ['skills.php',           'bi-tools',        'Skills',            ['skills.php']],
    ['certifications.php',   'bi-patch-check',  'Certifications',    ['certifications.php']],
    ['projects.php',         'bi-kanban',       'Projects',          ['projects.php']],
    ['internships.php',      'bi-building',     'Internships',       ['internships.php']],
    ['achievements.php',     'bi-trophy',       'Achievements',      ['achievements.php']],
    ['extracurricular.php',  'bi-people',       'Extracurricular',   ['extracurricular.php']],
    ['../portfolio/manage.php', 'bi-globe2',    'My Portfolio',      ['manage.php']],
    ['../ai/skill_gap.php',  'bi-graph-up-arrow','AI Skill Analysis', ['skill_gap.php', 'portfolio_suggestions.php']],
    ['settings.php',         'bi-gear',         'Settings',          ['settings.php']],
];
?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
<button class="sidebar-toggle" type="button" aria-label="Open menu" onclick="document.body.classList.toggle('sidebar-open')"><i class="bi bi-list"></i></button>
<div class="sidebar-backdrop" onclick="document.body.classList.remove('sidebar-open')"></div>
<aside class="app-sidebar">
  <div class="brand">
    <span class="brand-icon"><i class="bi bi-mortarboard-fill"></i></span>
    <div>
      <div class="brand-title">Student Portfolio</div>
      <div class="brand-sub">Student Panel</div>
    </div>
  </div>
  <nav>
    <?php foreach ($nav as [$href, $icon, $label, $matches]): ?>
      <a href="<?= $href ?>" class="<?= in_array($current, $matches, true) ? 'active' : '' ?>"><i class="bi <?= $icon ?>"></i> <?= $label ?></a>
    <?php endforeach; ?>
  </nav>
  <div class="sidebar-footer">
    <a href="../auth/logout.php"><i class="bi bi-box-arrow-right"></i> Logout</a>
  </div>
</aside>
