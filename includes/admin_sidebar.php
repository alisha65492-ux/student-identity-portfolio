<?php
/**
 * Shared admin sidebar. Same look as the student sidebar.
 * To add/rename a menu item, edit the $nav list below:
 *   [ link to the page, icon, label, [page filenames that should highlight this item] ]
 * If a link below does not match your real file name, change the first value.
 */
$current = basename($_SERVER['PHP_SELF']);
$nav = [
    ['dashboard.php',            'bi-grid-1x2',     'Dashboard',            ['dashboard.php']],
    ['students.php',             'bi-people',       'Manage Students',      ['students.php', 'student_view.php']],
    ['verifications.php',        'bi-patch-check',  'Verification Requests',['verifications.php']],
    ['training_catalog.php',     'bi-journal-bookmark', 'Training Catalog', ['training_catalog.php']],
    ['performance_settings.php', 'bi-sliders',      'Performance Settings', ['performance_settings.php']],
    ['leaderboard.php',          'bi-trophy',       'Leaderboard',          ['leaderboard.php']],
    ['settings.php',             'bi-gear',         'System Settings',      ['settings.php']],
];
?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
<style>
.app-sidebar{width:256px;min-height:0;background:#162B45;color:#fff;position:fixed;top:0;left:0;bottom:0;display:flex;flex-direction:column;overflow-y:auto;z-index:1040;transition:transform .2s ease;font-family:'IBM Plex Sans','Segoe UI',system-ui,sans-serif}
.app-sidebar .brand{padding:1.25rem 1.25rem 1.1rem;border-bottom:1px solid rgba(255,255,255,.09);display:flex;align-items:center;gap:.75rem;font-weight:400}
.app-sidebar .brand-icon{width:36px;height:36px;border-radius:8px;background:rgba(255,255,255,.12);display:flex;align-items:center;justify-content:center;font-size:1.1rem;flex-shrink:0}
.app-sidebar .brand-title{font-weight:600;font-size:.98rem;line-height:1.2}
.app-sidebar .brand-sub{font-size:.74rem;color:rgba(255,255,255,.6)}
.app-sidebar nav{padding:.9rem .7rem;flex:1;margin:0}
.app-sidebar a{color:rgba(255,255,255,.72);display:flex;align-items:center;gap:.7rem;padding:.55rem .8rem;margin:0 0 2px;border-radius:6px;border-left:3px solid transparent;text-decoration:none;font-size:.92rem;transition:background .15s ease,color .15s ease}
.app-sidebar a i{width:1.15rem;text-align:center;font-size:1rem}
.app-sidebar a:hover{color:#fff;background:rgba(255,255,255,.07)}
.app-sidebar a.active{color:#fff;background:rgba(255,255,255,.11);border-left-color:#2E86AB;font-weight:500}
.app-sidebar .sidebar-footer{padding:.7rem;border-top:1px solid rgba(255,255,255,.09)}
.app-sidebar .sidebar-footer a{margin:0;color:#E8A39B}
.app-sidebar .sidebar-footer a:hover{background:rgba(179,70,60,.22);color:#fff}
.app-main{margin-left:256px;padding:2rem 2.25rem}
.sidebar-toggle,.sidebar-backdrop{display:none}
@media (max-width:991px){
  .app-sidebar{transform:translateX(-100%)}
  body.sidebar-open .app-sidebar{transform:translateX(0);box-shadow:0 0 30px rgba(0,0,0,.3)}
  .app-main{margin-left:0;padding:4.25rem 1.1rem 1.5rem}
  .sidebar-toggle{display:flex;align-items:center;justify-content:center;position:fixed;top:.75rem;left:.75rem;z-index:1030;width:40px;height:40px;background:#162B45;color:#fff;border:none;border-radius:8px;font-size:1.3rem}
  body.sidebar-open .sidebar-backdrop{display:block;position:fixed;inset:0;background:rgba(15,28,45,.45);z-index:1035}
}
</style>
<button class="sidebar-toggle" type="button" aria-label="Open menu" onclick="document.body.classList.toggle('sidebar-open')"><i class="bi bi-list"></i></button>
<div class="sidebar-backdrop" onclick="document.body.classList.remove('sidebar-open')"></div>
<aside class="app-sidebar">
  <div class="brand">
    <span class="brand-icon"><i class="bi bi-shield-check"></i></span>
    <div>
      <div class="brand-title">Student Portfolio</div>
      <div class="brand-sub">Admin Panel</div>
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
