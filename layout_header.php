<?php
$user = $user ?? require_login();
$activePage = $activePage ?? 'dashboard';
$pageTitle = $pageTitle ?? 'Workspace';
$notifications = get_notifications(10);
$unreadNotifications = notification_count();
$navItems = [
    'dashboard' => ['Dashboard','layout-dashboard','dashboard.php'],
    'projects' => ['Projects Register','folder-kanban','projects.php'],
    'milestones' => ['Milestones','calendar-check','milestones.php'],
    'progress' => ['Progress Tracking','chart-no-axes-combined','progress.php'],
    'issues' => ['Project Health','activity','project_health.php'],
    'documents' => ['Documents & Evidence','files','documents.php'],
];
$currentTheme = $user['theme'] ?? 'light';
?>
<!doctype html>
<html lang="en" class="es-page-entering">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#17243c">
  <title><?= h($pageTitle) ?> | e-SPRINT</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/styles.css?v=2.5.0">
  <script>try{document.documentElement.dataset.theme=localStorage.getItem('esprint-theme')||<?= json_encode($currentTheme) ?>;}catch(e){}</script>
</head>
<body data-theme="<?= h($currentTheme) ?>">
<div class="app-shell">
  <aside class="sidebar" id="sidebar">
    <div class="brand-wrap">
      <div class="brand-mark brand-mark-image"><img src="assets/img/esprint-logo.png" alt="e-SPRINT logo"></div>
      <div class="brand-copy"><strong>e-SPRINT</strong><small>PROJECT OFFICE</small></div>
      <button class="icon-btn sidebar-close" id="sidebarClose" type="button" aria-label="Close navigation"><?= icon('x') ?></button>
    </div>
    <div class="workspace-label">WORKSPACE</div>
    <nav class="nav-list" aria-label="Main navigation">
      <a class="nav-item <?= $activePage==='dashboard'?'active':'' ?>" href="dashboard.php"><?= icon('layout-dashboard') ?><span>Dashboard</span></a>
      <div class="nav-section-label">PROJECT DELIVERY</div>
      <?php foreach ($navItems as $key => [$label,$ico,$href]): if ($key==='dashboard') continue; ?>
        <a class="nav-item <?= $activePage===$key?'active':'' ?>" href="<?= h($href) ?>"><?= icon($ico) ?><span><?= h($label) ?></span><?php if($key==='projects'): ?><b class="nav-count"><?= (int)count(visible_projects()) ?></b><?php elseif($key==='issues' && $unreadNotifications>0): ?><b class="nav-dot"></b><?php endif; ?></a>
      <?php endforeach; ?>
      <div class="nav-section-label admin-nav-label">ADMINISTRATION</div>
      <a class="nav-item <?= $activePage==='settings'?'active':'' ?>" href="settings.php"><?= icon('settings-2') ?><span>Settings</span></a>
    </nav>
    <div class="sidebar-bottom">
      <div class="sidebar-footer"><span class="online-indicator"></span> PMO Workspace <span class="footer-version">v2.5.0</span></div>
    </div>
  </aside>
  <div class="main-area">
    <header class="topbar">
      <div class="topbar-left">
        <button class="icon-btn mobile-menu" id="mobileMenu" type="button" aria-label="Open navigation"><?= icon('menu') ?></button>
        <div class="breadcrumb"><span>Workspace</span><?= icon('chevron-right') ?><strong><?= h($pageTitle) ?></strong></div>
      </div>
      <div class="topbar-actions">
        <form class="search-box" action="search.php" method="get"><?= icon('search') ?><input name="q" type="search" placeholder="Search anything..." autocomplete="off"><kbd>Ctrl K</kbd></form>
        <button class="icon-btn theme-toggle" id="themeToggle" type="button" aria-label="Toggle dark mode" title="Toggle dark mode"><?= icon($currentTheme==='dark'?'sun':'moon') ?></button>
        <div class="notification-wrap">
          <button class="icon-btn notification-btn" id="notificationBtn" type="button" aria-label="Notifications" aria-expanded="false" aria-controls="notificationPanel"><?= icon('bell') ?><span class="notification-count" id="notificationCount" style="<?= $unreadNotifications?'':'display:none' ?>"><?= (int)$unreadNotifications ?></span></button>
          <section class="notification-panel hidden" id="notificationPanel" aria-label="Notifications">
            <div class="notification-panel-head"><div><span class="notification-eyebrow">WORKSPACE UPDATES</span><h2>Notifications</h2><p><?= $unreadNotifications ? (int)$unreadNotifications . ' unread notification(s)' : 'You are all caught up.' ?></p></div>
              <form method="post" action="actions.php"><?= csrf_field() ?><input type="hidden" name="action" value="mark_all_notifications"><button class="notification-mark-read" type="submit">Mark all read</button></form>
            </div>
            <div class="notification-list">
              <?php if (!$notifications): ?><div class="notification-empty"><?= icon('bell-off') ?><strong>No notifications</strong><p>New project updates will appear here.</p></div><?php endif; ?>
              <?php foreach ($notifications as $notification): ?>
                <form method="post" action="actions.php" class="notification-item-form">
                  <?= csrf_field() ?><input type="hidden" name="action" value="open_notification"><input type="hidden" name="notification_id" value="<?= (int)$notification['id'] ?>"><input type="hidden" name="target_page" value="<?= h($notification['target_page']) ?>">
                  <button class="notification-item <?= !$notification['read_at']?'is-unread':'' ?>" type="submit"><span class="notification-item-icon <?= h($notification['type']) ?>"><?= icon(match($notification['type']){'issue'=>'alert-triangle','review'=>'clipboard-check','milestone'=>'calendar-check','document'=>'file-up','account'=>'user-plus',default=>'activity'}) ?></span><span class="notification-item-copy"><span class="notification-item-top"><strong><?= h($notification['title']) ?></strong><?php if(!$notification['read_at']): ?><i class="notification-unread-dot"></i><?php endif; ?></span><span class="notification-detail"><?= h($notification['message']) ?></span><span class="notification-item-meta"><?= h(date_display(substr($notification['created_at'],0,10), true)) ?> · <?= h(date('H:i',strtotime($notification['created_at']))) ?></span></span></button>
                </form>
              <?php endforeach; ?>
            </div>
            <div class="notification-panel-foot"><span>Based on your project access</span><a href="project_health.php">Open project health <?= icon('arrow-up-right') ?></a></div>
          </section>
        </div>
        <div class="topbar-divider"></div>
        <button class="profile-trigger" id="profileTrigger" type="button">
          <span class="avatar avatar-blue profile-avatar">
            <?php if (!empty($user['profile_photo_path'])): ?>
              <img src="profile_photo.php?user_id=<?= (int)$user['id'] ?>&amp;v=<?= h($user['profile_photo_path']) ?>" alt="<?= h($user['full_name']) ?>">
            <?php else: ?>
              <span><?= h(initials($user['full_name'])) ?></span>
            <?php endif; ?>
          </span>
          <span class="profile-meta"><strong><?= h($user['full_name']) ?></strong><small><?= h(role_label($user['role'])) ?></small></span>
          <?= icon('chevron-down') ?>
        </button>
        <div class="profile-menu hidden" id="profileMenu"><div class="profile-menu-heading">Signed in account</div><div class="profile-menu-note"><?= h($user['email']) ?></div><a href="settings.php?tab=profile"><?= icon('user-round') ?><span>My profile</span></a><a href="change_password.php"><?= icon('key-round') ?><span>Change password</span></a><form method="post" action="logout.php"><?= csrf_field() ?><button class="profile-logout" type="submit"><?= icon('log-out') ?><span>Sign out</span></button></form></div>
      </div>
    </header>
    <main class="content" id="mainContent" tabindex="-1">
      <?= render_flash() ?>
