<?php
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/project_lifecycle.php';
$user = require_login();
$role = (string)($user['role'] ?? 'exec');
$projects = visible_projects();
$projectIds = array_map('intval', array_column($projects, 'id'));
$ids = $projectIds ? implode(',', $projectIds) : '0';
$projectCount = count($projects);
$completed = count(array_filter($projects, static fn($p) => ($p['status'] ?? '') === 'Completed'));
$active = count(array_filter($projects, static fn($p) => ($p['status'] ?? '') === 'Active'));

// Calculate each accessible project's approved performance once and reuse it below.
$portfolioRows = [];
$needsIntervention = 0;
$atRiskProjects = 0;
$actualProgressTotal = 0.0;
foreach ($projects as $project) {
    $snapshot = lifecycle_project_performance_snapshot((int)$project['id']);
    $portfolioRows[] = array_merge($project, $snapshot);
    $actualProgressTotal += (float)($snapshot['actual_progress'] ?? 0);
    if (($snapshot['health'] ?? '') === 'Needs intervention') $needsIntervention++;
    if (($snapshot['health'] ?? '') === 'At risk') $atRiskProjects++;
}
$average = $projectCount ? (int)round($actualProgressTotal / $projectCount) : 0;
usort($portfolioRows, static function($a, $b) {
    $rank = ['Needs intervention'=>0, 'At risk'=>1, 'Baseline pending'=>2, 'On track'=>3, 'Completed'=>4];
    return ($rank[$a['health'] ?? ''] ?? 5) <=> ($rank[$b['health'] ?? ''] ?? 5);
});
$portfolioRows = array_slice($portfolioRows, 0, 5);

// Count review work according to role: HOD sees all; PM sees PE submissions;
// PE sees only their own pending submissions.
$scopePendingSql = "SELECT COUNT(*) FROM project_scope_progress_submissions s WHERE s.project_id IN ($ids) AND s.status='Pending Review'";
$legacyPendingSql = "SELECT COUNT(*) FROM progress_updates pu WHERE pu.project_id IN ($ids) AND pu.status='Pending Review'";
$scopeParams = [];
$legacyParams = [];
if ($role === 'pm') {
    $scopePendingSql .= " AND EXISTS (SELECT 1 FROM users su WHERE su.id=s.submitted_by AND su.role='exec')";
    $legacyPendingSql .= " AND EXISTS (SELECT 1 FROM users pu_user WHERE pu_user.id=pu.submitted_by AND pu_user.role='exec')";
} elseif ($role === 'exec') {
    $scopePendingSql .= ' AND s.submitted_by=?';
    $legacyPendingSql .= ' AND pu.submitted_by=?';
    $scopeParams[] = (int)$user['id'];
    $legacyParams[] = (int)$user['id'];
}
$scopePendingStmt = db()->prepare($scopePendingSql);
$scopePendingStmt->execute($scopeParams);
$legacyPendingStmt = db()->prepare($legacyPendingSql);
$legacyPendingStmt->execute($legacyParams);
$pending = (int)$scopePendingStmt->fetchColumn() + (int)$legacyPendingStmt->fetchColumn();

$overdueMilestonesStmt = db()->prepare("SELECT COUNT(*) FROM milestones WHERE project_id IN ($ids) AND due_date<CURDATE() AND status NOT IN ('Completed','On Hold')");
$overdueMilestonesStmt->execute();
$overdueMilestones = (int)$overdueMilestonesStmt->fetchColumn();
$openIssuesStmt = db()->prepare("SELECT COUNT(*) FROM issues WHERE project_id IN ($ids) AND status NOT IN ('Resolved','Closed')");
$openIssuesStmt->execute();
$openIssues = (int)$openIssuesStmt->fetchColumn();

$myOpenTasks = 0;
$myOverdueTasks = 0;
$myBlockedTasks = 0;
if ($role === 'exec') {
    $myTasksStmt = db()->prepare("SELECT COUNT(*) AS open_total,
        SUM(CASE WHEN planned_end_date<CURDATE() THEN 1 ELSE 0 END) AS overdue_total,
        SUM(CASE WHEN status='Blocked' THEN 1 ELSE 0 END) AS blocked_total
        FROM project_work_items
        WHERE project_id IN ($ids) AND owner_id=? AND item_type='task' AND status NOT IN ('Completed','On Hold')");
    $myTasksStmt->execute([(int)$user['id']]);
    $taskStats = $myTasksStmt->fetch() ?: [];
    $myOpenTasks = (int)($taskStats['open_total'] ?? 0);
    $myOverdueTasks = (int)($taskStats['overdue_total'] ?? 0);
    $myBlockedTasks = (int)($taskStats['blocked_total'] ?? 0);
}

$greeting = $role === 'hod' ? 'Portfolio overview' : ($role === 'pm' ? 'Your project overview' : 'Your work overview');
$subline = $role === 'hod'
    ? 'A clear view of project health and items requiring attention.'
    : ($role === 'pm' ? 'Monitor your projects, pending reviews and delivery status.' : 'View your assigned projects and tasks that need attention.');
$pageTitle = 'Dashboard';
$activePage = 'dashboard';
$actions = '<a class="btn btn-secondary" href="export.php?module=overview">' . icon('download') . ' Export overview</a>';
if ($role === 'hod') $actions .= '<a class="btn btn-primary" href="projects.php?modal=project">' . icon('plus') . ' New project</a>';
include __DIR__ . '/includes/layout_header.php';
?>
<?= page_heading('PMO WORKSPACE', 'Dashboard', $subline, $actions) ?>

<section class="dashboard-summary-grid" aria-label="Dashboard summary">
  <article class="dashboard-summary-card">
    <span class="dashboard-summary-icon blue"><?= icon('folder-kanban') ?></span>
    <div class="dashboard-summary-copy">
      <span class="dashboard-summary-label"><?= $role === 'hod' ? 'Total projects' : ($role === 'pm' ? 'Managed projects' : 'Assigned projects') ?></span>
      <strong><?= $projectCount ?></strong>
      <small><?= $active ?> active · <?= $completed ?> completed</small>
    </div>
  </article>
  <article class="dashboard-summary-card">
    <span class="dashboard-summary-icon green"><?= icon('chart-no-axes-combined') ?></span>
    <div class="dashboard-summary-copy">
      <span class="dashboard-summary-label">Average progress</span>
      <strong><?= $average ?>%</strong>
      <small>Approved task completion</small>
    </div>
  </article>
  <article class="dashboard-summary-card">
    <span class="dashboard-summary-icon <?= $role === 'exec' ? 'purple' : 'amber' ?>"><?= $role === 'exec' ? icon('list-checks') : icon('clipboard-check') ?></span>
    <div class="dashboard-summary-copy">
      <span class="dashboard-summary-label"><?= $role === 'exec' ? 'My open tasks' : 'Pending reviews' ?></span>
      <strong><?= $role === 'exec' ? $myOpenTasks : $pending ?></strong>
      <small><?= $role === 'exec' ? 'Tasks assigned to you' : ($pending ? 'Awaiting your review' : 'Nothing awaiting review') ?></small>
    </div>
  </article>
</section>

<section class="dashboard-clean-grid">
  <section class="panel dashboard-project-panel">
    <div class="panel-header">
      <div>
        <div class="panel-title"><?= $role === 'exec' ? 'My projects' : 'Project portfolio' ?></div>
        <div class="panel-subtitle">Project progress and current health</div>
      </div>
      <a class="dashboard-panel-link" href="projects.php">All projects <?= icon('arrow-up-right') ?></a>
    </div>
    <div class="dashboard-project-list">
      <?php if (!$portfolioRows): ?>
        <div class="dashboard-empty">
          <span><?= icon('folder-open') ?></span>
          <strong><?= $role === 'hod' ? 'No projects registered' : 'No projects assigned yet' ?></strong>
          <small><?= $role === 'hod' ? 'Create a project to begin monitoring the portfolio.' : 'Projects assigned to you will appear here.' ?></small>
        </div>
      <?php endif; ?>
      <?php foreach ($portfolioRows as $p):
        $variance = $p['schedule_variance'] ?? null;
        $health = (string)($p['health'] ?? 'Baseline pending');
        $healthClass = match($health) {
            'Needs intervention' => 'critical',
            'At risk' => 'warning',
            'Completed' => 'complete',
            'On track' => 'good',
            default => 'neutral'
        };
        $actual = min(100, max(0, (float)($p['actual_progress'] ?? 0)));
        $planned = $p['planned_progress'] ?? null;
      ?>
        <a class="dashboard-project-row" href="progress.php?project_id=<?= (int)$p['id'] ?>">
          <div class="dashboard-project-main">
            <div class="dashboard-project-name"><strong><?= h($p['project_name']) ?></strong><small><?= h($p['project_code']) ?></small></div>
            <span class="dashboard-health-pill <?= $healthClass ?>"><?= h($health) ?></span>
          </div>
          <div class="dashboard-project-progress">
            <div class="dashboard-project-progress-label"><span>Actual <strong><?= number_format($actual, 0) ?>%</strong></span><span>Plan <strong><?= $planned === null ? '—' : number_format((float)$planned, 0) . '%' ?></strong></span></div>
            <div class="dashboard-project-progress-track"><span style="width:<?= $actual ?>%"></span><?php if ($planned !== null): ?><i style="left:<?= min(100, max(0, (float)$planned)) ?>%"></i><?php endif; ?></div>
          </div>
          <div class="dashboard-project-meta">
            <span><?= $variance === null ? 'No approved baseline' : 'Variance ' . (($variance > 0 ? '+' : '') . number_format((float)$variance, 1) . ' pp') ?></span>
            <span><?= (int)($p['blocked_tasks'] ?? 0) ?> blocked · <?= (int)($p['overdue_tasks'] ?? 0) ?> overdue</span>
          </div>
          <span class="dashboard-project-arrow"><?= icon('chevron-right') ?></span>
        </a>
      <?php endforeach; ?>
    </div>
  </section>

  <aside class="panel dashboard-attention-panel">
    <div class="panel-header">
      <div>
        <div class="panel-title"><?= $role === 'exec' ? 'My tasks' : 'Needs attention' ?></div>
        <div class="panel-subtitle"><?= $role === 'exec' ? 'Your assigned work that needs action' : 'Items requiring project follow-up' ?></div>
      </div>
      <span class="dashboard-attention-icon"><?= icon($role === 'exec' ? 'clipboard-list' : 'activity') ?></span>
    </div>
    <?php if ($role === 'exec'): ?>
      <a class="dashboard-attention-row" href="progress.php">
        <span class="dashboard-attention-symbol amber"><?= icon('calendar-clock') ?></span>
        <span class="dashboard-attention-copy"><strong>Overdue tasks</strong><small>Assigned tasks past their planned end date</small></span>
        <strong class="dashboard-attention-value <?= $myOverdueTasks ? 'is-alert' : '' ?>"><?= $myOverdueTasks ?></strong>
      </a>
      <a class="dashboard-attention-row" href="progress.php">
        <span class="dashboard-attention-symbol red"><?= icon('ban') ?></span>
        <span class="dashboard-attention-copy"><strong>Blocked tasks</strong><small>Tasks waiting for an issue to be resolved</small></span>
        <strong class="dashboard-attention-value <?= $myBlockedTasks ? 'is-alert' : '' ?>"><?= $myBlockedTasks ?></strong>
      </a>
      <a class="dashboard-attention-row" href="progress.php">
        <span class="dashboard-attention-symbol blue"><?= icon('send') ?></span>
        <span class="dashboard-attention-copy"><strong>Pending submissions</strong><small>Your updates awaiting PM review</small></span>
        <strong class="dashboard-attention-value"><?= $pending ?></strong>
      </a>
      <a class="dashboard-attention-footer" href="progress.php">Open Progress Tracking <?= icon('arrow-up-right') ?></a>
    <?php else: ?>
      <a class="dashboard-attention-row" href="projects.php">
        <span class="dashboard-attention-symbol red"><?= icon('shield-alert') ?></span>
        <span class="dashboard-attention-copy"><strong>Projects at risk</strong><small>Projects needing intervention or review</small></span>
        <strong class="dashboard-attention-value <?= ($needsIntervention + $atRiskProjects) ? 'is-alert' : '' ?>"><?= $needsIntervention + $atRiskProjects ?></strong>
      </a>
      <a class="dashboard-attention-row" href="project_health.php?view=detected">
        <span class="dashboard-attention-symbol amber"><?= icon('ticket') ?></span>
        <span class="dashboard-attention-copy"><strong>Open tickets</strong><small>Issues that have not been resolved</small></span>
        <strong class="dashboard-attention-value <?= $openIssues ? 'is-alert' : '' ?>"><?= $openIssues ?></strong>
      </a>
      <a class="dashboard-attention-row" href="milestones.php">
        <span class="dashboard-attention-symbol blue"><?= icon('calendar-clock') ?></span>
        <span class="dashboard-attention-copy"><strong>Overdue milestones</strong><small>Deliverables past their due date</small></span>
        <strong class="dashboard-attention-value <?= $overdueMilestones ? 'is-alert' : '' ?>"><?= $overdueMilestones ?></strong>
      </a>
      <a class="dashboard-attention-footer" href="project_health.php">Open Project Health <?= icon('arrow-up-right') ?></a>
    <?php endif; ?>
  </aside>
</section>
<?php include __DIR__ . '/includes/layout_footer.php'; ?>
