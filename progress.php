<?php
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/project_lifecycle.php';
$user = require_login();
$projects = visible_projects();
$projectIds = array_map('intval', array_column($projects, 'id'));
$selectedProjectId = (int)($_GET['project_id'] ?? ($projects[0]['id'] ?? 0));
$project = null;
if ($selectedProjectId > 0) {
    $project = get_project($selectedProjectId);
    if (!$project || !can_access_project($selectedProjectId)) {
        http_response_code(403);
        exit('Project not found or access denied.');
    }
}
$view = (($_GET['view'] ?? 'scopes') === 'timeline') ? 'timeline' : 'scopes';
$canManage = $project ? can_manage_project($selectedProjectId) : false;
$hasTimeline = $project && !empty($project['timeline_generated_at']);
if ($hasTimeline) {
    // Reconcile linked open issues to task/scope/phase Blocked states on entry.
    calculate_project_lifecycle_progress($selectedProjectId);
    $project = get_project($selectedProjectId) ?: $project;
}
$phases = [];
$items = [];
$itemsById = [];
$scopesByPhase = [];
$tasksByScope = [];
$members = [];
$pendingScopeUpdates = [];
$reviewQueueUpdates = [];
$legacyUpdates = [];
$baseline = null;
$baselineItems = [];
$performanceSnapshot = null;
$modal = (string)($_GET['modal'] ?? '');
$editingItem = null;
$modalPhase = null;
$modalParent = null;
$predecessorOptions = [];
$selectedItemId = (int)($_GET['edit_item'] ?? 0);

if ($hasTimeline) {
    $st = db()->prepare('SELECT * FROM project_phases WHERE project_id=? ORDER BY sequence_no,id');
    $st->execute([$selectedProjectId]);
    $phases = $st->fetchAll();

    $st = db()->prepare('SELECT w.*,u.full_name AS owner_name,d.predecessor_work_item_id,pred.item_name AS predecessor_name,(SELECT COUNT(*) FROM project_scope_progress_submissions ps WHERE ps.work_item_id=w.id) AS submission_count FROM project_work_items w LEFT JOIN users u ON u.id=w.owner_id LEFT JOIN project_work_item_dependencies d ON d.work_item_id=w.id LEFT JOIN project_work_items pred ON pred.id=d.predecessor_work_item_id WHERE w.project_id=? ORDER BY w.phase_id,w.parent_id,w.sequence_no,w.id');
    $st->execute([$selectedProjectId]);
    $items = $st->fetchAll();
    foreach ($items as $item) {
        $itemsById[(int)$item['id']] = $item;
        if ($item['item_type'] === 'scope') $scopesByPhase[(int)$item['phase_id']][] = $item;
        if ($item['item_type'] === 'task') $tasksByScope[(int)$item['parent_id']][] = $item;
    }

    $baseline = get_current_project_schedule_baseline($selectedProjectId);
    $performanceSnapshot = lifecycle_project_performance_snapshot($selectedProjectId);
    if ($baseline) {
        $st = db()->prepare('SELECT * FROM project_schedule_baseline_items WHERE baseline_id=?');
        $st->execute([(int)$baseline['id']]);
        foreach ($st->fetchAll() as $baselineItem) {
            $baselineItems[$baselineItem['source_type'].':'.(int)$baselineItem['source_id']] = $baselineItem;
        }
    }

    $st = db()->prepare("SELECT s.*,w.item_name,w.phase_id,u.full_name AS submitter_name,u.role AS submitter_role FROM project_scope_progress_submissions s JOIN project_work_items w ON w.id=s.work_item_id JOIN users u ON u.id=s.submitted_by WHERE s.project_id=? AND s.status='Pending Review' ORDER BY s.submitted_at ASC");
    $st->execute([$selectedProjectId]);
    // Keep every pending row for task-level duplicate-submission protection, but
    // show each role only the review items it is authorised to action.
    $pendingScopeUpdates = $st->fetchAll();
    if ($user['role'] === 'hod') {
        $reviewQueueUpdates = $pendingScopeUpdates;
    } elseif ($user['role'] === 'pm') {
        $reviewQueueUpdates = array_values(array_filter($pendingScopeUpdates, static fn($row) => $row['submitter_role'] === 'exec'));
    } elseif ($user['role'] === 'exec') {
        $reviewQueueUpdates = array_values(array_filter($pendingScopeUpdates, static fn($row) => (int)$row['submitted_by'] === (int)$user['id']));
    }
    $members = project_members($selectedProjectId, ['pm','exec']);
    foreach ($phases as $phase) $modalPhase[(int)$phase['id']] = $phase;
}

if ($selectedItemId > 0 && $project) {
    $st = db()->prepare('SELECT w.*,d.predecessor_work_item_id FROM project_work_items w LEFT JOIN project_work_item_dependencies d ON d.work_item_id=w.id WHERE w.id=? AND w.project_id=?');
    $st->execute([$selectedItemId, $selectedProjectId]);
    $editingItem = $st->fetch() ?: null;
    if (!$editingItem) { http_response_code(404); exit('The selected scope or task was not found.'); }
}
if ($modal === 'item' && $project) {
    if (!$canManage) { http_response_code(403); exit('Only the HOD or assigned Project Manager can manage project scopes.'); }
    $phaseId = (int)($_GET['phase_id'] ?? ($editingItem['phase_id'] ?? 0));
    $st = db()->prepare('SELECT * FROM project_phases WHERE id=? AND project_id=?');
    $st->execute([$phaseId, $selectedProjectId]);
    $modalPhase = $st->fetch() ?: null;
    if (!$modalPhase) { http_response_code(404); exit('The selected project phase was not found.'); }
    $parentId = (int)($_GET['parent_id'] ?? ($editingItem['parent_id'] ?? 0));
    if ($parentId > 0) {
        $st = db()->prepare("SELECT * FROM project_work_items WHERE id=? AND project_id=? AND phase_id=? AND item_type='scope'");
        $st->execute([$parentId, $selectedProjectId, $phaseId]);
        $modalParent = $st->fetch() ?: null;
        if (!$modalParent) { http_response_code(404); exit('The selected parent scope was not found.'); }
    }
    $st = db()->prepare("SELECT w.id,w.item_name,w.planned_end_date FROM project_work_items w WHERE w.project_id=? AND w.item_type='task' AND w.id<? ORDER BY w.id DESC");
    $st->execute([$selectedProjectId, $editingItem ? (int)$editingItem['id'] : PHP_INT_MAX]);
    $predecessorOptions = $st->fetchAll();
}
if ($modal === 'submit' && $project) {
    $submitItemId = (int)($_GET['item_id'] ?? 0);
    $st = db()->prepare("SELECT * FROM project_work_items WHERE id=? AND project_id=? AND item_type='task'");
    $st->execute([$submitItemId,$selectedProjectId]);
    $submitItem = $st->fetch();
    if (!$submitItem || !in_array($user['role'],['pm','exec'],true) || ($user['role']==='exec' && (int)$submitItem['owner_id'] !== (int)$user['id']) || ($user['role']==='pm' && !$canManage)) {
        http_response_code(403); exit('You do not have permission to submit progress for this task.');
    }
} else {
    $submitItem = null;
}
if ($project) {
    $st = db()->prepare('SELECT pu.*,u.full_name AS submitter_name FROM progress_updates pu JOIN users u ON u.id=pu.submitted_by WHERE pu.project_id=? ORDER BY pu.created_at DESC LIMIT 8');
    $st->execute([$selectedProjectId]);
    $legacyUpdates = $st->fetchAll();
}

$pageTitle = 'Progress Tracking';
$activePage = 'progress';
include __DIR__ . '/includes/layout_header.php';
?>
<?= page_heading('PROJECT DELIVERY','Progress Tracking','Manage project phases, nested scopes, approved completion and the generated delivery timeline.','<a class="btn btn-secondary" href="export.php?module=progress">'.icon('download').' Export</a>') ?>

<?php if (!$projects): ?>
  <div class="settings-panel"><div class="empty-state"><?= icon('folder-open') ?><strong>No accessible projects</strong><p>Projects assigned to your account will appear here.</p></div></div>
<?php else: ?>
  <div class="progress-project-toolbar">
    <form method="get" action="progress.php" class="progress-project-select">
      <label for="progressProject">Project</label>
      <select class="field-select" name="project_id" id="progressProject" onchange="this.form.submit()">
        <?php foreach ($projects as $p): ?><option value="<?= (int)$p['id'] ?>" <?= (int)$p['id']===$selectedProjectId?'selected':'' ?>><?= h($p['project_code'].' · '.$p['project_name']) ?></option><?php endforeach; ?>
      </select>
      <input type="hidden" name="view" value="<?= h($view) ?>">
    </form>
    <?php if ($project): ?>
      <div class="progress-project-meta"><span><?= h($project['client']) ?></span><span><?= badge($project['status']) ?></span></div>
    <?php endif; ?>
  </div>

  <?php if ($hasTimeline && $reviewQueueUpdates && in_array($user['role'],['hod','pm'],true)): ?>
      <section class="panel lifecycle-review-panel lifecycle-review-panel--top" id="pendingTaskReviews" aria-labelledby="pendingTaskReviewsTitle">
        <div class="panel-header"><div><div class="panel-title" id="pendingTaskReviewsTitle"><?= $user['role']==='pm'?'PE task progress awaiting review':'Task progress awaiting review' ?></div><div class="panel-subtitle"><?= $user['role']==='pm'?'Review submissions from your assigned Project Executives.':'Review submitted task completion before it affects the weighted project progress.' ?></div></div><span class="role-label lifecycle-review-count"><?= count($reviewQueueUpdates) ?> pending <?= count($reviewQueueUpdates)===1?'submission':'submissions' ?></span></div>
        <div class="table-wrap"><table><thead><tr><th>Task</th><th>Submitted by</th><th>Claimed completion</th><th>Remarks / evidence</th><th>Review</th></tr></thead><tbody>
          <?php foreach ($reviewQueueUpdates as $submission): $canReview=$user['role']==='hod'||($user['role']==='pm'&&$submission['submitter_role']==='exec'&&$canManage); ?>
            <tr><td><div class="table-primary"><?= h($submission['item_name']) ?></div><div class="table-secondary"><?= h($project['project_code']) ?></div></td><td><?= h($submission['submitter_name']) ?><div class="table-secondary"><?= h(role_label($submission['submitter_role'])) ?></div></td><td><strong><?= number_format((float)$submission['completion_percent'],1) ?>%</strong></td><td><?= h(mb_strimwidth($submission['remarks'],0,110,'…')) ?><?php if($submission['evidence_reference']): ?><div class="table-secondary">Evidence: <?= h($submission['evidence_reference']) ?></div><?php endif; ?></td><td><?php if($canReview): ?><form method="post" action="actions.php" class="scope-review-actions"><?= csrf_field() ?><input type="hidden" name="action" value="review_scope_progress"><input type="hidden" name="submission_id" value="<?= (int)$submission['id'] ?>"><input class="field-input scope-review-note" name="review_note" placeholder="Optional review note"><button class="btn btn-primary btn-small" name="decision" value="approve" type="submit"><?= icon('check') ?> Approve</button><button class="btn btn-secondary btn-small" name="decision" value="return" type="submit">Return</button></form><?php else: ?><span class="muted">Awaiting HOD review</span><?php endif; ?></td></tr>
          <?php endforeach; ?>
        </tbody></table></div>
      </section>
  <?php endif; ?>

  <?php if (!$hasTimeline): ?>
    <div class="lifecycle-intro-card">
      <div class="lifecycle-intro-copy">
        <span class="eyebrow">PROJECT LIFECYCLE SETUP</span>
        <h2>Generate the project scope and delivery timeline</h2>
        <p>Record the date the project kick-off was completed. e-SPRINT will create the seven standard lifecycle phases, their main scopes and tasks, working-day durations and finish-to-start dependencies.</p>
        <div class="lifecycle-phase-chips"><span>01 Initiation</span><span>02 Planning</span><span>03 Analysis &amp; Design</span><span>04 Development</span><span>05 Testing &amp; UAT</span><span>06 Go-Live</span><span>07 Maintenance</span></div>
      </div>
      <?php if ($canManage): ?>
        <form class="lifecycle-generate-form" method="post" action="actions.php">
          <?= csrf_field() ?><input type="hidden" name="action" value="generate_project_timeline"><input type="hidden" name="project_id" value="<?= $selectedProjectId ?>">
          <div class="field-group"><label for="kickoffDate">Actual kick-off completion date <em>*</em></label><input class="field-input" id="kickoffDate" type="date" name="kickoff_date" max="<?= date('Y-m-d') ?>" required value="<?= h($project['start_date'] ?: date('Y-m-d')) ?>"></div>
          <div class="notice-box">The generated schedule uses Monday–Friday working days. Public holidays are not automatically excluded in this release. The generated timeline remains a draft until the HOD approves its baseline.</div>
          <button class="btn btn-primary" type="submit"><?= icon('calendar-clock') ?> Generate lifecycle &amp; Gantt timeline</button>
        </form>
      <?php else: ?>
        <div class="notice-box">The assigned Project Manager must record the completed kick-off date and generate this project's timeline.</div>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <?php
      $projectProgress = (float)$project['progress'];
      $totalPhases = count($phases);
      $completedPhases = count(array_filter($phases, static fn($phase) => (float)$phase['progress_percent'] >= 99.995));
      $taskCount = count(array_filter($items, static fn($item) => $item['item_type']==='task'));
      $projectPending = count($reviewQueueUpdates);
      $scheduleStatus = (string)($project['schedule_status'] ?? 'Pending Approval');
      $statusLabel = $user['role']==='hod' ? 'PM and PE submissions' : ($user['role']==='pm' ? 'PE submissions' : 'Your submissions');
    ?>
    <div class="lifecycle-summary-grid">
      <div class="lifecycle-summary-card"><span>Weighted project completion</span><strong><?= number_format($projectProgress,2) ?>%</strong><div class="progress-line"><span style="width:<?= min(100,max(0,$projectProgress)) ?>%"></span></div></div>
      <div class="lifecycle-summary-card"><span>Lifecycle phases</span><strong><?= $completedPhases ?> / <?= $totalPhases ?></strong><small>Phases completed</small></div>
      <div class="lifecycle-summary-card"><span>Work tasks</span><strong><?= $taskCount ?></strong><small>Task-level deliverables</small></div>
      <div class="lifecycle-summary-card"><span>Pending task reviews</span><strong><?= $projectPending ?></strong><small><?= h($statusLabel) ?></small></div>
    </div>

    <?php if ($performanceSnapshot): ?>
      <section class="lifecycle-performance-strip">
        <div><span>Planned completion</span><strong><?= $performanceSnapshot['planned_progress']===null?'No approved baseline':number_format((float)$performanceSnapshot['planned_progress'],1).'%' ?></strong></div>
        <div><span>Schedule variance</span><strong class="<?= $performanceSnapshot['schedule_variance']===null?'':($performanceSnapshot['schedule_variance']<0?'is-negative':'is-positive') ?>"><?= $performanceSnapshot['schedule_variance']===null?'—':(($performanceSnapshot['schedule_variance']>0?'+':'').number_format((float)$performanceSnapshot['schedule_variance'],1).' pp') ?></strong></div>
        <div><span>Overdue tasks</span><strong class="<?= $performanceSnapshot['overdue_tasks']?'is-negative':'' ?>"><?= (int)$performanceSnapshot['overdue_tasks'] ?></strong></div>
        <div><span>Blocked tasks</span><strong class="<?= $performanceSnapshot['blocked_tasks']?'is-negative':'' ?>"><?= (int)$performanceSnapshot['blocked_tasks'] ?></strong></div>
        <div><span>Open issues</span><strong><?= (int)$performanceSnapshot['open_issues'] ?></strong></div>
      </section>
    <?php endif; ?>


    <div class="lifecycle-toolbar">
      <div class="lifecycle-view-tabs">
        <a class="<?= $view==='scopes'?'active':'' ?>" href="progress.php?project_id=<?= $selectedProjectId ?>&amp;view=scopes"><?= icon('list-tree') ?> Scope &amp; Progress</a>
        <a class="<?= $view==='timeline'?'active':'' ?>" href="progress.php?project_id=<?= $selectedProjectId ?>&amp;view=timeline"><?= icon('gantt-chart') ?> Gantt Timeline</a>
      </div>
      <div class="lifecycle-toolbar-actions">
        <?php if ($user['role']==='hod' && in_array($scheduleStatus,['Pending Approval','Revisions','Not Generated'],true)): ?>
          <form method="post" action="actions.php" onsubmit="return confirm('Approve the current schedule as the official baseline? The current dates and scope weights will be saved as a versioned baseline.')"><?= csrf_field() ?><input type="hidden" name="action" value="approve_project_schedule"><input type="hidden" name="project_id" value="<?= $selectedProjectId ?>"><button class="btn btn-primary btn-small" type="submit"><?= icon('shield-check') ?> <?= $scheduleStatus==='Revisions'?'Approve revised baseline':'Approve schedule baseline' ?></button></form>
        <?php endif; ?>
        <?php if ($canManage && $view==='scopes' && $phases): ?><a class="btn btn-secondary btn-small" href="progress.php?project_id=<?= $selectedProjectId ?>&amp;view=scopes&amp;modal=item&amp;phase_id=<?= (int)$phases[0]['id'] ?>"><?= icon('plus') ?> Add main scope</a><?php endif; ?>
      </div>
    </div>

    <?php if ($scheduleStatus==='Revisions'): ?>
      <div class="notice-box lifecycle-revision-notice"><strong>Schedule changed after baseline approval.</strong> The approved baseline is retained as a reference. The dates currently shown are the latest forecast; the HOD can approve a new baseline version after review.</div>
    <?php elseif ($scheduleStatus==='Pending Approval'): ?>
      <div class="notice-box lifecycle-revision-notice"><strong>Draft schedule awaiting HOD approval.</strong> The PM can review and edit the scope structure and dates. It is not yet the approved schedule baseline.</div>
    <?php elseif ($scheduleStatus==='Approved'): ?>
      <div class="notice-box lifecycle-approved-notice"><strong>Approved schedule baseline<?= $baseline?' · Version '.(int)$baseline['version_no']:'' ?>.</strong> Future schedule edits are treated as forecast revisions and do not overwrite the saved baseline.</div>
    <?php endif; ?>

    <?php if ($view==='scopes'): ?>
      <div class="lifecycle-phase-list">
        <?php foreach ($phases as $phase):
          $phaseScopes = $scopesByPhase[(int)$phase['id']] ?? [];
          $phaseProgress = (float)$phase['progress_percent'];
        ?>
          <section class="lifecycle-phase-card">
            <div class="lifecycle-phase-header">
              <div class="lifecycle-phase-number"><?= sprintf('%02d',(int)$phase['sequence_no']) ?></div>
              <div class="lifecycle-phase-title"><h2><?= h($phase['phase_name']) ?></h2><p><?= h($phase['description']) ?></p><small><?= h(date_display($phase['planned_start_date'])) ?> – <?= h(date_display($phase['planned_end_date'])) ?> · <?= number_format((float)$phase['weight_percent'],2) ?>% project weight</small></div>
              <div class="lifecycle-phase-progress"><strong><?= number_format($phaseProgress,1) ?>%</strong><?= badge(lifecycle_display_status($phase)) ?><div class="progress-line"><span style="width:<?= min(100,max(0,$phaseProgress)) ?>%"></span></div></div>
            </div>
            <div class="lifecycle-scope-list">
              <?php foreach ($phaseScopes as $scope): $scopeTasks=$tasksByScope[(int)$scope['id']]??[]; $scopeProgress=(float)$scope['progress_percent']; ?>
                <div class="lifecycle-scope-block">
                  <div class="lifecycle-scope-heading">
                    <div class="lifecycle-scope-name"><span class="lifecycle-tree-marker"></span><div><strong><?= h($scope['item_name']) ?></strong><small><?= number_format((float)$scope['weight_percent'],2) ?>% of phase · <?= h(date_display($scope['planned_start_date'],true)) ?> – <?= h(date_display($scope['planned_end_date'],true)) ?> · Accountable: <?= h($scope['owner_name']??'Unassigned') ?></small></div></div>
                    <div class="lifecycle-scope-metrics"><strong><?= number_format($scopeProgress,1) ?>%</strong><?= badge(lifecycle_display_status($scope)) ?><?php if ($canManage): ?><a class="row-actions" href="progress.php?project_id=<?= $selectedProjectId ?>&amp;view=scopes&amp;modal=item&amp;edit_item=<?= (int)$scope['id'] ?>" title="Edit scope"><?= icon('pencil') ?></a><a class="btn btn-quiet btn-small" href="progress.php?project_id=<?= $selectedProjectId ?>&amp;view=scopes&amp;modal=item&amp;phase_id=<?= (int)$phase['id'] ?>&amp;parent_id=<?= (int)$scope['id'] ?>"><?= icon('plus') ?> Add task</a><?php if(!$scopeTasks && (int)$scope['submission_count']===0): ?><form method="post" action="actions.php" onsubmit="return confirm('Delete this empty main scope?')"><?= csrf_field() ?><input type="hidden" name="action" value="delete_project_work_item"><input type="hidden" name="project_id" value="<?= $selectedProjectId ?>"><input type="hidden" name="work_item_id" value="<?= (int)$scope['id'] ?>"><button class="row-actions" type="submit" title="Delete empty scope"><?= icon('trash-2') ?></button></form><?php endif; ?><?php endif; ?></div>
                  </div>
                  <div class="lifecycle-task-list">
                    <?php foreach ($scopeTasks as $task):
                      $taskProgress=(float)$task['progress_percent'];
                      $canSubmit=($user['role']==='pm'&&$canManage)||($user['role']==='exec'&&(int)$task['owner_id']===(int)$user['id']);
                      $pendingForTask=false;foreach($pendingScopeUpdates as $pendingRow){if((int)$pendingRow['work_item_id']===(int)$task['id']){$pendingForTask=true;break;}}
                    ?>
                      <div class="lifecycle-task-row<?= ($task['status']??'')==='Blocked'?' is-blocked':'' ?>">
                        <div class="lifecycle-task-main"><span class="lifecycle-task-marker"></span><div class="lifecycle-task-copy"><strong><?= h($task['item_name']) ?></strong><small><?= h($task['owner_name']??'Unassigned') ?> · <?= (int)$task['duration_days'] ?> working day(s)<?= $task['predecessor_name']?' · Depends on: '.h($task['predecessor_name']):'' ?><?= $task['actual_start_date']?' · Actual start: '.h(date_display($task['actual_start_date'],true)):'' ?><?= $task['actual_end_date']?' · Actual finish: '.h(date_display($task['actual_end_date'],true)):'' ?></small><div class="progress-line"><span style="width:<?= min(100,max(0,$taskProgress)) ?>%"></span></div></div></div>
                        <div class="lifecycle-task-date"><span>Planned</span><strong><?= h(date_display($task['planned_start_date'],true)) ?> – <?= h(date_display($task['planned_end_date'],true)) ?></strong></div>
                        <div class="lifecycle-task-progress"><strong><?= number_format($taskProgress,1) ?>%</strong><?= badge(lifecycle_display_status($task)) ?></div>
                        <div class="lifecycle-task-actions">
                          <?php if ($canSubmit && !$pendingForTask): ?><a class="btn btn-primary btn-small" href="progress.php?project_id=<?= $selectedProjectId ?>&amp;view=scopes&amp;modal=submit&amp;item_id=<?= (int)$task['id'] ?>"><?= icon('upload') ?> Update</a><?php elseif ($pendingForTask): ?><span class="muted lifecycle-pending-label">Pending review</span><?php endif; ?>
                          <?php if ($canManage): ?><a class="row-actions" href="progress.php?project_id=<?= $selectedProjectId ?>&amp;view=scopes&amp;modal=item&amp;edit_item=<?= (int)$task['id'] ?>" title="Edit task"><?= icon('pencil') ?></a><?php if((int)$task['submission_count']===0): ?><form method="post" action="actions.php" onsubmit="return confirm('Delete this task from the project scope?')"><?= csrf_field() ?><input type="hidden" name="action" value="delete_project_work_item"><input type="hidden" name="project_id" value="<?= $selectedProjectId ?>"><input type="hidden" name="work_item_id" value="<?= (int)$task['id'] ?>"><button class="row-actions" type="submit" title="Delete task"><?= icon('trash-2') ?></button></form><?php endif; ?><?php endif; ?>
                        </div>
                      </div>
                    <?php endforeach; ?>
                    <?php if (!$scopeTasks): ?><div class="lifecycle-no-tasks">No tasks have been added to this scope yet.</div><?php endif; ?>
                  </div>
                </div>
              <?php endforeach; ?>
              <?php if (!$phaseScopes): ?><div class="lifecycle-no-tasks">No main scopes are recorded for this phase.</div><?php endif; ?>
            </div>
            <?php if ($canManage): ?><div class="lifecycle-phase-footer"><a href="progress.php?project_id=<?= $selectedProjectId ?>&amp;view=scopes&amp;modal=item&amp;phase_id=<?= (int)$phase['id'] ?>"><?= icon('plus') ?> Add main scope to this phase</a></div><?php endif; ?>
          </section>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <?php
        $allDates = [];
        if (!empty($project['kickoff_date'])) $allDates[]=$project['kickoff_date'];
        foreach ($phases as $phase) { $allDates[]=$phase['planned_start_date']; $allDates[]=$phase['planned_end_date']; }
        $timelineStart = $allDates ? min($allDates) : ($project['kickoff_date'] ?? date('Y-m-d'));
        $timelineEnd = $allDates ? max($allDates) : $timelineStart;
        $gridStart = (new DateTimeImmutable($timelineStart))->modify('monday this week');
        $gridEnd = (new DateTimeImmutable($timelineEnd))->modify('sunday this week');
        $totalDays = max(7,(int)$gridStart->diff($gridEnd)->format('%a')+1);
        $weekCount = max(1,(int)ceil($totalDays/7));
        $ganttWidth = max(760,$weekCount*76);
        $today = new DateTimeImmutable(date('Y-m-d'));
        $todayOffset = (int)$gridStart->diff($today)->format('%r%a');
        $todayPosition = ($todayOffset>=0 && $todayOffset<$totalDays) ? ($todayOffset/$totalDays*100) : null;
        $kickoffPosition = null;
        if (!empty($project['kickoff_date'])) { $kickoffOffset=(int)$gridStart->diff(new DateTimeImmutable($project['kickoff_date']))->format('%r%a'); if($kickoffOffset>=0 && $kickoffOffset<$totalDays) $kickoffPosition=$kickoffOffset/$totalDays*100; }
        $positionFor = static function(string $start,string $end) use ($gridStart,$totalDays): array {
            $s=new DateTimeImmutable($start);$e=new DateTimeImmutable($end);
            $left=(int)$gridStart->diff($s)->format('%r%a');$duration=max(1,(int)$s->diff($e)->format('%a')+1);
            return ['left'=>max(0,min(100,$left/$totalDays*100)),'width'=>max(.8,min(100,$duration/$totalDays*100))];
        };
        $renderGanttRow = static function(array $row,string $type,int $indent=0,array $baselineItems=[],?float $todayPosition=null,?float $kickoffPosition=null) use ($positionFor,$ganttWidth,$weekCount): void {
            $position=$positionFor($row['planned_start_date'],$row['planned_end_date']);
            $baselineKey=($type==='phase'?'phase:':'work_item:').(int)$row['id'];
            $baseline=$baselineItems[$baselineKey]??null;
            $baselinePosition=$baseline?$positionFor($baseline['planned_start_date'],$baseline['planned_end_date']):null;
            $actualMarker=null;if(!empty($row['actual_end_date'])){$actualMarker=$positionFor($row['actual_end_date'],$row['actual_end_date']);}elseif(!empty($row['actual_start_date'])){$actualMarker=$positionFor($row['actual_start_date'],$row['actual_start_date']);}
            $progress=$type==='phase'?(float)$row['progress_percent']:(float)($row['progress_percent']??0);
            $class='gantt-bar gantt-bar-'.$type;
            $isBlocked = $type==='task' && (($row['status']??'')==='Blocked');
            $title=$row['item_name']??$row['phase_name'];
            ?>
            <div class="gantt-row gantt-row-<?= h($type) ?>">
              <div class="gantt-label" style="padding-left:<?= 12+($indent*18) ?>px" title="<?= h($type==='task'&&!empty($row['predecessor_name'])?'Finish-to-start after: '.$row['predecessor_name']:$title) ?>"><span><?= $type==='phase'?sprintf('%02d',(int)$row['sequence_no']):($type==='scope'?icon('folder') : icon('list-todo')) ?></span><strong><?= h($title) ?></strong></div>
              <div class="gantt-track" style="width:<?= (int)$ganttWidth ?>px;background-size:<?= round(100/max(1,$weekCount),3) ?>% 100%">
                <?php if($baselinePosition): ?><span class="gantt-baseline-bar" style="left:<?= round($baselinePosition['left'],3) ?>%;width:<?= round($baselinePosition['width'],3) ?>%" title="Approved baseline: <?= h(date_display($baseline['planned_start_date'])) ?> – <?= h(date_display($baseline['planned_end_date'])) ?>"></span><?php endif; ?>
                <?php $isCompleted = $progress >= 99.995; $barStatus = $isBlocked ? 'Blocked by linked issue' : ($isCompleted ? 'Completed' : ($progress > 0 ? 'In progress' : 'Not started')); ?>
                <span class="<?= $class ?><?= $isCompleted ? ' gantt-bar-completed' : ($isBlocked ? ' gantt-bar-blocked' : '') ?>" style="left:<?= round($position['left'],3) ?>%;width:<?= round($position['width'],3) ?>%" title="<?= h($title.' · '.date_display($row['planned_start_date']).' – '.date_display($row['planned_end_date']).' · '.number_format($progress,1).'% complete · '.$barStatus.' · Hover to highlight') ?>" aria-label="<?= h($title.'; '.$barStatus.'; '.number_format($progress,1).'% complete') ?>"><span style="width:<?= min(100,max(0,$progress)) ?>%"></span></span>
                <?php if($actualMarker && $type==='task'): ?><i class="gantt-actual-marker" style="left:<?= round($actualMarker['left'],3) ?>%" title="Actual <?= !empty($row['actual_end_date'])?'finish':'start' ?>: <?= h(date_display($row['actual_end_date']??$row['actual_start_date'])) ?>"></i><?php endif; ?>
                <?php if($kickoffPosition!==null): ?><i class="gantt-kickoff-line" style="left:<?= round($kickoffPosition,3) ?>%" title="Completed project kick-off"></i><?php endif; ?>
                <?php if($todayPosition!==null): ?><i class="gantt-today-line" style="left:<?= round($todayPosition,3) ?>%"></i><?php endif; ?>
              </div>
            </div>
            <?php
        };
      ?>
      <div class="gantt-legend"><?php if($kickoffPosition!==null): ?><span><i class="gantt-legend-kickoff"></i> Completed kick-off</span><?php endif; ?><span><i class="gantt-legend-baseline"></i> Approved baseline</span><span><i class="gantt-legend-schedule"></i> Current schedule / forecast</span><span><i class="gantt-legend-progress"></i> Approved task completion</span><span><i class="gantt-legend-actual"></i> Actual task date</span><?php if($todayPosition!==null): ?><span><i class="gantt-legend-today"></i> Today</span><?php endif; ?></div>
      <div class="gantt-scroll-wrap">
        <div class="gantt-board" style="--gantt-width:<?= (int)$ganttWidth ?>px">
          <div class="gantt-header-row"><div class="gantt-header-label">Phase / work item</div><div class="gantt-header-track" style="width:<?= (int)$ganttWidth ?>px">
            <?php for($w=0;$w<$weekCount;$w++): $weekDate=$gridStart->modify('+'.($w*7).' days'); ?><div class="gantt-week-label"><strong>W<?= sprintf('%02d',$w+1) ?></strong><small><?= h($weekDate->format('d M')) ?></small></div><?php endfor; ?>
          </div></div>
          <?php foreach($phases as $phase):
            $renderGanttRow($phase,'phase',0,$baselineItems,$todayPosition,$kickoffPosition);
            foreach(($scopesByPhase[(int)$phase['id']]??[]) as $scope):
              $renderGanttRow($scope,'scope',1,$baselineItems,$todayPosition,$kickoffPosition);
              foreach(($tasksByScope[(int)$scope['id']]??[]) as $task): $renderGanttRow($task,'task',2,$baselineItems,$todayPosition,$kickoffPosition); endforeach;
            endforeach;
          endforeach; ?>
        </div>
      </div>
      <div class="gantt-footnote">The dashed marker represents the completed kick-off date. The thin muted bar represents the approved baseline. The main bar represents the current planned forecast; its filled portion reflects approved task completion. Dependencies are finish-to-start (FS). Change task duration or start date in Scope &amp; Progress to recalculate dependent dates.</div>
    <?php endif; ?>


  <?php endif; ?>

  <?php if ($legacyUpdates): ?>
    <section class="panel lifecycle-legacy-panel">
      <div class="panel-header"><div><div class="panel-title">Earlier percentage-based submissions</div><div class="panel-subtitle">Historical records from before this project's scope-based tracking timeline was generated.</div></div></div>
      <div class="table-wrap"><table><thead><tr><th>Submitted by</th><th>Date</th><th>Progress change</th><th>Remarks</th><th>Status</th></tr></thead><tbody>
        <?php foreach ($legacyUpdates as $legacy): ?><tr><td><?= h($legacy['submitter_name']) ?></td><td><?= h(date_display(substr($legacy['created_at'],0,10))) ?></td><td>+<?= number_format((float)$legacy['delta_percent'],2) ?>%</td><td><?= h(mb_strimwidth($legacy['remarks'],0,90,'…')) ?></td><td><?= badge($legacy['status']) ?></td></tr><?php endforeach; ?>
      </tbody></table></div>
    </section>
  <?php endif; ?>
<?php endif; ?>

<?php if ($modal==='item' && $project && $modalPhase):
    $itemType = $editingItem['item_type'] ?? ($modalParent ? 'task' : 'scope');
    $isEditing = (bool)$editingItem;
    $defaultStart = $editingItem['planned_start_date'] ?? ($modalParent['planned_start_date'] ?? $modalPhase['planned_start_date']);
    $selectedOwner = (int)($editingItem['owner_id'] ?? ($modalParent['owner_id'] ?? 0));
?>
<div class="overlay"><section class="modal lifecycle-modal" role="dialog" aria-modal="true" aria-labelledby="workItemModalTitle"><div class="modal-header"><div><div class="eyebrow">PROJECT SCOPE MANAGEMENT</div><h2 id="workItemModalTitle"><?= $isEditing?'Edit '.($itemType==='scope'?'main scope':'task / deliverable'):($itemType==='scope'?'Add main scope':'Add task / deliverable') ?></h2><p><?= h($modalPhase['phase_name']) ?><?= $modalParent?' · '.h($modalParent['item_name']):'' ?></p></div><a class="icon-btn" href="progress.php?project_id=<?= $selectedProjectId ?>&amp;view=scopes" aria-label="Close"><?= icon('x') ?></a></div>
  <form method="post" action="actions.php"><div class="modal-body"><?= csrf_field() ?><input type="hidden" name="action" value="save_project_work_item"><input type="hidden" name="project_id" value="<?= $selectedProjectId ?>"><input type="hidden" name="work_item_id" value="<?= (int)($editingItem['id']??0) ?>"><input type="hidden" name="phase_id" value="<?= (int)$modalPhase['id'] ?>"><input type="hidden" name="parent_id" value="<?= (int)($modalParent['id']??($editingItem['parent_id']??0)) ?>"><input type="hidden" name="item_type" value="<?= h($itemType) ?>">
    <div class="field-group"><label><?= $itemType==='scope'?'Main scope name':'Task / deliverable name' ?> <em>*</em></label><input class="field-input" name="item_name" maxlength="220" required value="<?= h($editingItem['item_name']??'') ?>" placeholder="e.g. Requirements validation"></div>
    <div class="field-group"><label>Description / expected output</label><textarea class="field-textarea" name="description" placeholder="Describe the scope or expected deliverable..."><?= h($editingItem['description']??'') ?></textarea></div>
    <div class="form-grid"><div class="field-group"><label>Weight within parent (%) <em>*</em></label><input class="field-input" type="number" name="weight_percent" min="0.01" max="100" step="0.01" required value="<?= h($editingItem['weight_percent']??100) ?>"><span class="field-hint">Weights are normalised within the same parent when calculating progress.</span></div><div class="field-group"><label><?= $itemType==='scope'?'Accountable owner':'Assigned owner' ?></label><select class="field-select" name="owner_id"><option value="">Unassigned</option><?php foreach($members as $member): ?><option value="<?= (int)$member['id'] ?>" <?= $selectedOwner===(int)$member['id']?'selected':'' ?>><?= h($member['full_name'].' · '.role_label($member['role'])) ?></option><?php endforeach; ?></select></div><?php if($itemType==='task'): ?><div class="field-group"><label>Duration (working days) <em>*</em></label><input class="field-input" type="number" name="duration_days" min="1" max="730" required value="<?= h($editingItem['duration_days']??5) ?>"></div><div class="field-group"><label>Planned start date <em>*</em></label><input class="field-input" type="date" name="planned_start_date" required value="<?= h($defaultStart) ?>"></div><?php else: ?><input type="hidden" name="duration_days" value="<?= (int)($editingItem['duration_days']??1) ?>"><input type="hidden" name="planned_start_date" value="<?= h($defaultStart) ?>"><div class="field-hint">Main-scope dates and duration are calculated automatically from the child task schedule.</div><?php endif; ?></div>
    <?php if ($itemType==='task'): ?><div class="field-group"><label>Finish-to-start predecessor (optional)</label><select class="field-select" name="predecessor_id"><option value="0">No predecessor</option><?php foreach($predecessorOptions as $option): ?><option value="<?= (int)$option['id'] ?>" <?= (int)($editingItem['predecessor_work_item_id']??0)===(int)$option['id']?'selected':'' ?>><?= h($option['item_name'].' · planned end '.date_display($option['planned_end_date'])) ?></option><?php endforeach; ?></select><span class="field-hint">A selected predecessor must finish before this task can begin. The system prevents a circular link by only allowing an earlier-created task.</span></div><?php endif; ?>
  </div><div class="modal-footer"><a class="btn btn-quiet" href="progress.php?project_id=<?= $selectedProjectId ?>&amp;view=scopes">Cancel</a><button class="btn btn-primary" type="submit"><?= icon('save') ?> Save <?= $itemType==='scope'?'scope':'task' ?></button></div></form></section></div>
<?php endif; ?>

<?php if ($modal==='submit' && $project && $submitItem): ?>
<div class="overlay"><section class="modal" role="dialog" aria-modal="true" aria-labelledby="submitScopeTitle"><div class="modal-header"><div><div class="eyebrow">TASK PROGRESS UPDATE</div><h2 id="submitScopeTitle">Submit task completion</h2><p><?= h($submitItem['item_name']) ?></p></div><a class="icon-btn" href="progress.php?project_id=<?= $selectedProjectId ?>&amp;view=scopes"><?= icon('x') ?></a></div>
  <form method="post" action="actions.php"><div class="modal-body"><?= csrf_field() ?><input type="hidden" name="action" value="submit_scope_progress"><input type="hidden" name="project_id" value="<?= $selectedProjectId ?>"><input type="hidden" name="work_item_id" value="<?= (int)$submitItem['id'] ?>">
    <div class="task-progress-guidance">
      <div class="task-progress-current"><span>Current approved completion for this task</span><strong><?= number_format((float)$submitItem['progress_percent'],1) ?>%</strong></div>
      <p><strong>How to choose the percentage:</strong> report how much of <em>this task only</em> has actually been completed. This is not the task's weight and it is not the overall project completion. There is no fixed percentage required for a kick-off meeting; use the actual work completed and its evidence.</p>
      <div class="task-progress-scale">
        <span><strong>0%</strong> Not started</span>
        <span><strong>25%</strong> Started</span>
        <span><strong>50%</strong> About halfway</span>
        <span><strong>75%</strong> Nearly complete</span>
        <span><strong>100%</strong> Fully completed</span>
      </div>
      <small>Example: for a kick-off meeting task, report 100% only after the meeting has taken place and the required minutes/action record or other agreed evidence is available. If preparation is underway but the meeting has not happened, report the actual partial completion.</small>
    </div>
    <div class="field-group"><label>Your task completion (%) <em>*</em></label><input class="field-input" type="number" name="completion_percent" min="<?= h($submitItem['progress_percent']) ?>" max="100" step="0.01" required value="<?= h($submitItem['progress_percent']) ?>"><span class="field-hint">Enter a value from the current approved completion up to 100%. Only the assigned task's completion is shown here.</span></div>
    <div class="field-group"><label>Progress remarks <em>*</em></label><textarea class="field-textarea" name="remarks" required placeholder="Describe the work completed and the current result..."></textarea></div>
    <div class="field-group"><label>Evidence reference (optional)</label><input class="field-input" name="evidence_reference" maxlength="255" placeholder="Document name, document ID or reference"></div>
  </div><div class="modal-footer"><a class="btn btn-quiet" href="progress.php?project_id=<?= $selectedProjectId ?>&amp;view=scopes">Cancel</a><button class="btn btn-primary" type="submit"><?= icon('send') ?> Submit for review</button></div></form></section></div>
<?php endif; ?>

<?php include __DIR__ . '/includes/layout_footer.php'; ?>
